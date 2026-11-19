<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\Quote;
use App\Models\QuoteItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Pre-cuentas: se calculan con el mismo motor de precios de la caja (ofertas,
 * por mayor, presentaciones) pero NO tocan inventario, caja ni NCF.
 */
class QuoteService
{
    public function __construct(
        private SaleService $sales,
        private ProductLookupService $lookup,
    ) {
    }

    public function create(array $data, User $user): Quote
    {
        $lines = $this->sales->pricedLines($data, $user);

        if (!$lines) {
            throw ValidationException::withMessages(['items' => 'La pre-cuenta no tiene productos.']);
        }

        $customer = !empty($data['customer_id']) ? Customer::find($data['customer_id']) : null;
        $days = (int) ($data['valid_days'] ?? config('pos.quote_valid_days'));

        return DB::transaction(function () use ($lines, $customer, $data, $days, $user) {
            $quote = Quote::create([
                'number' => 'TMP-' . Str::random(12),
                'customer_id' => $customer?->id,
                'customer_name' => trim((string) ($data['customer_name'] ?? '')) ?: $customer?->full_name,
                'status' => 'pending',
                'valid_until' => today()->addDays(max(0, $days)),
                'subtotal' => round(collect($lines)->sum('subtotal'), 2),
                'discount' => round(collect($lines)->sum('discount'), 2),
                'tax' => round(collect($lines)->sum('tax'), 2),
                'total' => round(collect($lines)->sum('total'), 2),
                'savings' => round(collect($lines)->sum('savings'), 2),
                'notes' => $data['notes'] ?? null,
                'created_by' => $user->id,
            ]);

            $quote->update(['number' => Quote::formatNumber($quote->id)]);

            foreach ($lines as $line) {
                QuoteItem::create([
                    'quote_id' => $quote->id,
                    'product_id' => $line['product']->id,
                    'description' => $line['product']->name,
                    'unit_key' => $line['option']['key'],
                    'unit_name' => $line['option']['key'] === 'base' ? null : $line['option']['label'],
                    'quantity' => $line['quantity'],
                    'unit_price' => $line['unitPrice'],
                    'discount' => $line['manualDiscount'],
                    'total' => $line['total'],
                    'price_label' => $line['priceLabel'],
                ]);
            }

            ActivityLog::record('quote.create', "Emitió la pre-cuenta {$quote->number} por RD$ " . number_format((float) $quote->total, 2), $quote);

            return $quote->load('items');
        });
    }

    /**
     * Datos para volver a cargar la pre-cuenta en la caja, con los precios de
     * HOY (la factura se emite al precio vigente) y la lista de cambios.
     */
    public function recover(Quote $quote, User $user): array
    {
        if ($quote->effective_status === 'invoiced') {
            throw ValidationException::withMessages(['quote' => "La pre-cuenta {$quote->number} ya fue facturada" . ($quote->sale ? ' (' . $quote->sale->invoice_number . ')' : '') . '.']);
        }

        if ($quote->effective_status === 'voided') {
            throw ValidationException::withMessages(['quote' => "La pre-cuenta {$quote->number} fue anulada."]);
        }

        if ($quote->effective_status === 'expired') {
            throw ValidationException::withMessages(['quote' => "La pre-cuenta {$quote->number} venció el " . $quote->valid_until->format('d/m/Y') . '. Escanee los productos de nuevo.']);
        }

        $quote->load('items.product.presentations', 'customer');

        // Solo los productos que siguen activos y con su unidad disponible
        $items = [];
        $missing = [];

        foreach ($quote->items as $item) {
            $product = $item->product;

            if (!$product || !$product->active || !$product->unitOption($item->unit_key)) {
                $missing[] = $item->description;
                continue;
            }

            $items[] = ['item' => $item, 'product' => $product];
        }

        // Precio de hoy de cada línea (sin descuento manual: se vuelve a autorizar en caja)
        $current = $items ? $this->sales->quote([
            'items' => array_map(fn ($i) => [
                'product_id' => $i['product']->id,
                'quantity' => (float) $i['item']->quantity,
                'unit' => $i['item']->unit_key,
            ], $items),
            'customer_id' => $quote->customer_id,
        ], $user) : ['lines' => []];

        $changes = [];

        foreach ($items as $idx => $i) {
            $now = (float) ($current['lines'][$idx]['unit_price'] ?? 0);
            $before = (float) $i['item']->unit_price;

            if (abs($now - $before) > 0.004) {
                $changes[] = $i['item']->description . ($i['item']->unit_name ? ' (' . $i['item']->unit_name . ')' : '')
                    . ': ' . number_format($before, 2) . ' → ' . number_format($now, 2);
            }

            if ((float) $i['item']->discount > 0) {
                $changes[] = $i['item']->description . ': el descuento manual de ' . number_format((float) $i['item']->discount, 2) . ' no se copia (aplíquelo de nuevo si corresponde).';
            }
        }

        return [
            'quote' => ['id' => $quote->id, 'number' => $quote->number, 'total' => (float) $quote->total],
            'customer' => $quote->customer ? [
                'id' => $quote->customer->id,
                'full_name' => $quote->customer->full_name,
                'document_type' => $quote->customer->document_type,
                'document_number' => $quote->customer->document_number,
                'credit_limit' => (float) $quote->customer->credit_limit,
                'available_credit' => $quote->customer->availableCredit(),
                'wholesale' => (bool) $quote->customer->wholesale,
            ] : null,
            'items' => array_map(fn ($i) => [
                'product' => $this->lookup->toArray($i['product'], null, $i['item']->unit_key),
                'unit' => $i['item']->unit_key,
                'quantity' => (float) $i['item']->quantity,
            ], $items),
            'changes' => $changes,
            'missing' => $missing,
        ];
    }

    public function void(Quote $quote, string $reason, User $user): void
    {
        DB::transaction(function () use ($quote, $reason, $user) {
            $quote = Quote::whereKey($quote->id)->lockForUpdate()->firstOrFail();

            if ($quote->status !== 'pending') {
                throw ValidationException::withMessages(['quote' => 'Solo se pueden anular pre-cuentas pendientes.']);
            }

            $quote->update(['status' => 'voided', 'void_reason' => $reason, 'voided_by' => $user->id, 'voided_at' => now()]);

            ActivityLog::record('quote.void', "Anuló la pre-cuenta {$quote->number}. Motivo: {$reason}", $quote);
        });
    }
}
