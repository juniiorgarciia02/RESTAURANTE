<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\CashMovement;
use App\Models\CashSession;
use App\Models\CreditNote;
use App\Models\CreditNoteItem;
use App\Models\NcfSequence;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Devoluciones (totales o parciales) mediante nota de crédito.
 * Si la factura tenía NCF, la nota lleva B04 (o E34 si era electrónica)
 * y referencia el NCF modificado.
 */
class CreditNoteService
{
    public function __construct(
        private NcfService $ncfService,
        private InventoryService $inventory,
    ) {
    }

    /**
     * @param array<int, array{sale_item_id:int, quantity:float, restock?:bool}> $lines
     */
    public function create(Sale $sale, array $lines, string $reason, string $refundMethod, User $user): CreditNote
    {
        if (!array_key_exists($refundMethod, CreditNote::REFUND_METHODS)) {
            throw ValidationException::withMessages(['refund_method' => 'Forma de reembolso no válida.']);
        }

        return DB::transaction(function () use ($sale, $lines, $reason, $refundMethod, $user) {

            $sale = Sale::whereKey($sale->id)->lockForUpdate()->firstOrFail();
            $sale->load('items.creditNoteItems');

            if ($sale->status !== 'completed') {
                throw ValidationException::withMessages(['sale' => 'Solo se pueden devolver ventas completadas (no anuladas).']);
            }

            /* ---------------- Líneas a devolver ---------------- */

            $requested = collect($lines)
                ->filter(fn ($l) => (float) ($l['quantity'] ?? 0) > 0)
                ->keyBy('sale_item_id');

            if ($requested->isEmpty()) {
                throw ValidationException::withMessages(['items' => 'Indique la cantidad a devolver de al menos un producto.']);
            }

            $noteLines = [];

            foreach ($requested as $saleItemId => $line) {
                $item = $sale->items->firstWhere('id', (int) $saleItemId);

                if (!$item) {
                    throw ValidationException::withMessages(['items' => 'Un producto no pertenece a esta factura.']);
                }

                $quantity = round((float) $line['quantity'], 4);
                $returnable = $item->returnable_quantity;

                if ($item->is_integer_unit && floor($quantity) != $quantity) {
                    throw ValidationException::withMessages(['items' => "{$item->description}: la cantidad debe ser entera."]);
                }

                if ($quantity > $returnable + 0.0005) {
                    throw ValidationException::withMessages([
                        'items' => "{$item->description}: solo se pueden devolver " . rtrim(rtrim(number_format($returnable, 3), '0'), '.') . '.',
                    ]);
                }

                $alreadyTotal = (float) $item->creditNoteItems->sum('total');
                $alreadyTax = (float) $item->creditNoteItems->sum('tax');

                if (abs($quantity - $returnable) < 0.0005) {
                    // Última devolución de la línea: lo que queda exacto
                    $total = round((float) $item->total - $alreadyTotal, 2);
                    $tax = round((float) $item->tax - $alreadyTax, 2);
                    $baseQuantity = round((float) $item->base_quantity - (float) $item->creditNoteItems->sum('base_quantity'), 4);
                } else {
                    $baseQuantity = round($quantity * (float) $item->unit_factor, 4);
                    $totalCents = (int) round((float) $item->total * 100 * $quantity / (float) $item->quantity);
                    $rate = (float) $item->tax_rate;
                    $taxCents = $rate > 0 ? (int) round($totalCents * $rate / (100 + $rate)) : 0;
                    $total = $totalCents / 100;
                    $tax = $taxCents / 100;
                }

                $noteLines[] = [
                    'item' => $item,
                    'quantity' => $quantity,
                    'base_quantity' => $baseQuantity,
                    'total' => $total,
                    'tax' => $tax,
                    'subtotal' => round($total - $tax, 2),
                    'restock' => (bool) ($line['restock'] ?? true),
                ];
            }

            $total = round(collect($noteLines)->sum('total'), 2);
            $tax = round(collect($noteLines)->sum('tax'), 2);

            /* ---------------- Reembolso ---------------- */

            $session = null;

            // Lo que el cliente aún debe de esta factura se rebaja primero;
            // solo el resto (lo que ya pagó) se le reembolsa en dinero. Así una
            // venta a crédito devuelta "en efectivo" no paga y deja la deuda viva.
            $toAccount = round(min($total, max(0, (float) $sale->balance_due)), 2);
            $refund = round($total - $toAccount, 2);

            if ($refund <= 0) {
                $refundMethod = 'account';
            }

            if ($refundMethod === 'account') {
                if ($refund > 0.001) {
                    throw ValidationException::withMessages([
                        'refund_method' => 'El monto (RD$ ' . number_format($total, 2) . ') supera lo que el cliente debe de esta factura (RD$ '
                            . number_format((float) $sale->balance_due, 2) . '). Reembolse la diferencia por otro medio.',
                    ]);
                }
            } else {
                // Igual que en la anulación: el dinero sale del turno de la venta
                // si sigue abierto (p. ej. el supervisor autoriza en la caja de
                // la cajera); si no, del turno abierto de quien hace la devolución.
                $session = CashSession::lockOpen($sale->cash_session_id)
                    ?? CashSession::lockOpenFor($user->id);

                if (!$session) {
                    throw ValidationException::withMessages([
                        'refund_method' => 'El turno de esta venta ya cerró. Abra un turno de caja para reembolsar el dinero.',
                    ]);
                }

                if ($refundMethod === 'cash') {
                    $session->assertCashAvailable($refund, 'refund_method');
                }
            }

            /* ---------------- Comprobante ---------------- */

            $ncfType = null;
            $ncfAssignment = null;

            // La DGII rechaza una E34 que modifica un e-CF que no tiene aceptado
            if ($sale->ncf_type && NcfSequence::isElectronic($sale->ncf_type)
                && !in_array($sale->ecf_status, ['accepted', 'conditional'], true)) {
                throw ValidationException::withMessages([
                    'sale' => $sale->ecf_status === 'rejected'
                        ? 'El e-CF de esta venta fue rechazado por la DGII: no se puede emitir nota de crédito sobre él. Anule la venta.'
                        : 'El e-CF de esta venta aún no ha sido aceptado por la DGII. Espere la aceptación (Monitor e-CF) para hacer la devolución.',
                ]);
            }

            if ($sale->ncf_number) {
                $ncfType = NcfSequence::isElectronic($sale->ncf_type) ? 'E34' : 'B04';

                try {
                    $ncfAssignment = $this->ncfService->assignNext($ncfType);
                } catch (\RuntimeException $e) {
                    throw ValidationException::withMessages(['ncf' => $e->getMessage() . ' Registre un rango de notas de crédito.']);
                }
            }

            /* ---------------- Guardar ---------------- */

            $note = CreditNote::create([
                'number' => 'TMP-' . Str::random(12),
                'sale_id' => $sale->id,
                'cash_session_id' => $session?->id,
                'ncf_sequence_id' => $ncfAssignment['sequence']->id ?? null,
                'ncf_type' => $ncfType,
                'ncf_number' => $ncfAssignment['ncf_number'] ?? null,
                'ncf_expiration_date' => $ncfAssignment['expiration_date'] ?? null,
                'modified_ncf' => $sale->ncf_number,
                'ecf_status' => $ncfType === 'E34' ? 'pending' : null,
                'reason' => $reason,
                'refund_method' => $refundMethod,
                'subtotal' => round($total - $tax, 2),
                'tax' => $tax,
                'total' => $total,
                'created_by' => $user->id,
            ]);

            $note->update(['number' => 'NC-' . str_pad((string) $note->id, 8, '0', STR_PAD_LEFT)]);

            $products = Product::whereIn('id', collect($noteLines)->pluck('item.product_id')->unique())
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            // Restaurante: solo vuelve al inventario lo que se vende tal cual (una cerveza sin abrir),
            // y solo si se lleva inventario. Un plato servido no se puede devolver al almacén.
            $tracks = \App\Models\CompanySetting::current()->tracksInventory();

            foreach ($noteLines as $line) {
                $item = $line['item'];
                $line['restock'] = $line['restock'] && $tracks && $products[$item->product_id]->kind === 'direct';

                CreditNoteItem::create([
                    'credit_note_id' => $note->id,
                    'sale_item_id' => $item->id,
                    'product_id' => $item->product_id,
                    'description' => $item->description,
                    'unit' => $item->unit,
                    'unit_name' => $item->unit_name,
                    'unit_factor' => $item->unit_factor,
                    'quantity' => $line['quantity'],
                    'base_quantity' => $line['base_quantity'],
                    'unit_price' => $item->unit_price,
                    'tax_rate' => $item->tax_rate,
                    'subtotal' => $line['subtotal'],
                    'tax' => $line['tax'],
                    'total' => $line['total'],
                    'restocked' => $line['restock'],
                ]);

                if ($line['restock']) {
                    $this->inventory->move(
                        $products[$item->product_id],
                        $line['base_quantity'],
                        'return',
                        'Devolución ' . $note->number . ' (factura ' . $sale->invoice_number . ')',
                        $note,
                        $user->id
                    );
                }
            }

            if ($toAccount > 0) {
                $sale->update(['balance_due' => round((float) $sale->balance_due - $toAccount, 2)]);
            }

            if ($refund > 0) {
                CashMovement::create([
                    'cash_session_id' => $session->id,
                    'user_id' => $user->id,
                    'type' => 'expense',
                    'payment_method' => $refundMethod,
                    'amount' => $refund,
                    'description' => 'Devolución ' . $note->number . ' (factura ' . $sale->invoice_number . ')',
                    'reference_type' => 'credit_note',
                    'reference_id' => $note->id,
                ]);
            }

            ActivityLog::record(
                'sale.return',
                'Registró la devolución ' . $note->number . ($note->ncf_number ? ' (' . $note->ncf_number . ')' : '')
                    . ' de la factura ' . $sale->invoice_number . ' por RD$ ' . number_format($total, 2) . '. Motivo: ' . $reason,
                $note
            );

            return $note->load('items');
        });
    }
}
