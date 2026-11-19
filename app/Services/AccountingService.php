<?php

namespace App\Services;

use App\Models\CreditNote;
use App\Models\CustomerPayment;
use App\Models\Expense;
use App\Models\InventoryMovement;
use App\Models\InventorySnapshot;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Reportes para el contador: inventario al cierre, antigüedad de saldos,
 * estado de cuenta de clientes y libros de ventas/compras.
 */
class AccountingService
{
    /* ------------------------------------------------------------------ */
    /* Inventario valorizado al cierre de mes                              */
    /* ------------------------------------------------------------------ */

    /**
     * Guarda la foto del inventario (existencia y costo actuales) como cierre
     * del período indicado. Se ejecuta sola el día 1 a primera hora.
     */
    public function takeSnapshot(string $period, ?Carbon $date = null): int
    {
        $date ??= Carbon::createFromFormat('Ym', $period)->endOfMonth();

        return DB::transaction(function () use ($period, $date) {
            InventorySnapshot::where('period', $period)->delete();

            $count = 0;

            Product::query()->orderBy('id')->chunk(500, function ($products) use ($period, $date, &$count) {
                $rows = $products
                    ->filter(fn ($p) => $p->active || (float) $p->stock != 0)
                    ->map(fn ($p) => [
                        'period' => $period,
                        'snapshot_date' => $date->toDateString(),
                        'product_id' => $p->id,
                        'stock' => (float) $p->stock,
                        'cost_price' => (float) $p->cost_price,
                        'value' => round(max(0, (float) $p->stock) * (float) $p->cost_price, 2),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ])->values()->all();

                InventorySnapshot::insert($rows);
                $count += count($rows);
            });

            return $count;
        });
    }

    /**
     * Inventario al cierre del período: la foto guardada si existe; si no,
     * se reconstruye la existencia desde el kardex (último movimiento hasta
     * esa fecha) con el costo actual, marcado como estimado.
     *
     * @return array{rows: Collection, estimated: bool, date: Carbon}
     */
    public function inventoryAt(string $period): array
    {
        $end = Carbon::createFromFormat('Ym', $period)->endOfMonth();
        $snapshot = InventorySnapshot::with('product.category')->where('period', $period)->get();

        if ($snapshot->isNotEmpty()) {
            return [
                'rows' => $snapshot->map(fn ($s) => [
                    'product' => $s->product,
                    'stock' => (float) $s->stock,
                    'cost' => (float) $s->cost_price,
                    'value' => (float) $s->value,
                ])->sortBy(fn ($r) => $r['product']?->name)->values(),
                'estimated' => false,
                'date' => $snapshot->first()->snapshot_date,
            ];
        }

        // Existencia al cierre = stock_after del último movimiento hasta esa fecha
        $lastMovement = InventoryMovement::query()
            ->where('created_at', '<=', $end)
            ->selectRaw('product_id, MAX(id) as last_id')
            ->groupBy('product_id');

        $stocks = InventoryMovement::joinSub($lastMovement, 'lm', 'lm.last_id', '=', 'inventory_movements.id')
            ->pluck('inventory_movements.stock_after', 'inventory_movements.product_id');

        $products = Product::with('category')->whereIn('id', $stocks->keys())->get();

        return [
            'rows' => $products->map(fn ($p) => [
                'product' => $p,
                'stock' => (float) $stocks[$p->id],
                'cost' => (float) $p->cost_price,
                'value' => round(max(0, (float) $stocks[$p->id]) * (float) $p->cost_price, 2),
            ])->filter(fn ($r) => $r['stock'] != 0)->sortBy(fn ($r) => $r['product']->name)->values(),
            'estimated' => true,
            'date' => $end,
        ];
    }

    /* ------------------------------------------------------------------ */
    /* Antigüedad de saldos                                                */
    /* ------------------------------------------------------------------ */

    public const AGING_BUCKETS = ['current' => 'Por vencer', 'd30' => '1-30 días', 'd60' => '31-60 días', 'd90' => '61-90 días', 'over' => 'Más de 90'];

    /**
     * Saldos por cliente (receivables) o suplidor (payables) repartidos por
     * días de vencidos.
     */
    public function aging(string $type): Collection
    {
        $today = today();

        $documents = $type === 'payables'
            ? Purchase::with('supplier')->where('payment_status', '!=', 'paid')->get()
                ->map(fn ($p) => ['party' => $p->supplier, 'due' => $p->due_date ?? $p->purchase_date, 'balance' => $p->balance])
            : Sale::with('customer')->where('status', 'completed')->where('balance_due', '>', 0)->get()
                ->map(fn ($s) => ['party' => $s->customer, 'due' => $s->due_date ?? $s->created_at, 'balance' => (float) $s->balance_due]);

        return $documents
            ->filter(fn ($d) => $d['party'] && $d['balance'] > 0)
            ->groupBy(fn ($d) => $d['party']->id)
            ->map(function ($docs) use ($today) {
                $row = ['party' => $docs->first()['party'], 'documents' => $docs->count(), 'total' => 0] + array_fill_keys(array_keys(self::AGING_BUCKETS), 0.0);

                foreach ($docs as $d) {
                    $days = Carbon::parse($d['due'])->startOfDay()->diffInDays($today, false);
                    $bucket = $days <= 0 ? 'current' : ($days <= 30 ? 'd30' : ($days <= 60 ? 'd60' : ($days <= 90 ? 'd90' : 'over')));
                    $row[$bucket] = round($row[$bucket] + $d['balance'], 2);
                    $row['total'] = round($row['total'] + $d['balance'], 2);
                }

                return $row;
            })
            ->sortByDesc('total')
            ->values();
    }

    /* ------------------------------------------------------------------ */
    /* Estado de cuenta de cliente                                         */
    /* ------------------------------------------------------------------ */

    /**
     * Movimientos de crédito del cliente con saldo corrido: facturas a crédito
     * (cargo), abonos y notas de crédito a la cuenta (abono).
     */
    public function customerStatement(\App\Models\Customer $customer, Carbon $from, Carbon $to): array
    {
        $creditSales = fn ($q) => $q->where('customer_id', $customer->id)->where('status', 'completed')
            ->whereHas('payments', fn ($p) => $p->where('method', 'credit'));

        $creditAmount = fn (Sale $s) => (float) $s->payments->where('method', 'credit')->sum('amount');

        // Saldo anterior: cargos - abonos antes de la fecha inicial
        $before = fn ($q) => $q->where('created_at', '<', $from);
        $opening = (float) Sale::with('payments')->where($creditSales)->where($before)->get()->sum($creditAmount)
            - (float) CustomerPayment::where('customer_id', $customer->id)->where($before)->sum('amount')
            - (float) CreditNote::whereHas('sale', fn ($q) => $q->where('customer_id', $customer->id))
                ->where($before)->get()->sum(fn ($n) => $this->noteToAccount($n));

        $between = fn ($q) => $q->whereBetween('created_at', [$from, $to]);
        $lines = collect();

        foreach (Sale::with('payments')->where($creditSales)->where($between)->get() as $sale) {
            $lines->push(['date' => $sale->created_at, 'document' => $sale->invoice_number . ($sale->ncf_number ? ' / ' . $sale->ncf_number : ''),
                'concept' => 'Factura a crédito' . ($sale->due_date ? ' (vence ' . $sale->due_date->format('d/m/Y') . ')' : ''),
                'charge' => $creditAmount($sale), 'credit' => 0.0]);
        }

        foreach (CustomerPayment::where('customer_id', $customer->id)->where($between)->get() as $payment) {
            $lines->push(['date' => $payment->created_at, 'document' => $payment->number,
                'concept' => 'Abono (' . (CustomerPayment::METHODS[$payment->method] ?? $payment->method) . ')' . ($payment->reference ? ' ref. ' . $payment->reference : ''),
                'charge' => 0.0, 'credit' => (float) $payment->amount]);
        }

        foreach (CreditNote::with('sale')->whereHas('sale', fn ($q) => $q->where('customer_id', $customer->id))->where($between)->get() as $note) {
            // Solo lo que rebajó la cuenta (el resto se devolvió en dinero)
            $toAccount = $this->noteToAccount($note);

            if ($toAccount > 0) {
                $lines->push(['date' => $note->created_at, 'document' => $note->number . ($note->ncf_number ? ' / ' . $note->ncf_number : ''),
                    'concept' => 'Nota de crédito (devolución)', 'charge' => 0.0, 'credit' => $toAccount]);
            }
        }

        $balance = round($opening, 2);
        $lines = $lines->sortBy('date')->values()->map(function ($l) use (&$balance) {
            $balance = round($balance + $l['charge'] - $l['credit'], 2);

            return $l + ['balance' => $balance];
        });

        return ['opening' => round($opening, 2), 'lines' => $lines, 'closing' => $balance];
    }

    /** Parte de una nota de crédito que rebajó la cuenta del cliente. */
    private function noteToAccount(CreditNote $note): float
    {
        $refunded = (float) \App\Models\CashMovement::where('reference_type', 'credit_note')->where('reference_id', $note->id)->sum('amount');

        return max(0, round((float) $note->total - $refunded, 2));
    }


    /* ------------------------------------------------------------------ */
    /* Libros de ventas y compras (Excel)                                  */
    /* ------------------------------------------------------------------ */

    /** @return array{headers: array, rows: array} */
    public function salesBook(Carbon $from, Carbon $to): array
    {
        $rows = [];

        $sales = Sale::with('payments')->whereBetween('created_at', [$from, $to])->orderBy('id')->get();

        foreach ($sales as $s) {
            $by = $s->payments->groupBy('method')->map(fn ($p) => (float) $p->sum('amount'));
            $voided = $s->status === 'voided';

            $rows[] = [
                $s->created_at->format('d/m/Y'), $s->invoice_number, $s->ncf_number, $s->ncf_type,
                $s->customer_name, $s->customer_document_number,
                $voided ? 0 : (float) $s->subtotal, $voided ? 0 : (float) $s->tax, $voided ? 0 : (float) $s->total,
                $voided ? 0 : ($by['cash'] ?? 0), $voided ? 0 : ($by['card'] ?? 0),
                $voided ? 0 : (($by['transfer'] ?? 0) + ($by['check'] ?? 0)), $voided ? 0 : ($by['credit'] ?? 0),
                $voided ? 'ANULADA' : 'Emitida',
            ];
        }

        foreach (CreditNote::with('sale')->whereBetween('created_at', [$from, $to])->orderBy('id')->get() as $n) {
            $rows[] = [
                $n->created_at->format('d/m/Y'), $n->number, $n->ncf_number, $n->ncf_type,
                $n->sale?->customer_name, $n->sale?->customer_document_number,
                -(float) $n->subtotal, -(float) $n->tax, -(float) $n->total,
                0, 0, 0, 0,
                'Nota de crédito de ' . $n->modified_ncf,
            ];
        }

        return [
            'headers' => ['Fecha', 'Documento', 'NCF', 'Tipo', 'Cliente', 'RNC/Cédula', 'Monto sin ITBIS', 'ITBIS', 'Total',
                'Efectivo', 'Tarjeta', 'Transferencia/Cheque', 'Crédito', 'Estado'],
            'rows' => $rows,
        ];
    }

    /** @return array{headers: array, rows: array} */
    public function purchasesBook(Carbon $from, Carbon $to): array
    {
        $rows = [];

        foreach (Purchase::with('supplier')->whereBetween('purchase_date', [$from->toDateString(), $to->toDateString()])->orderBy('purchase_date')->get() as $p) {
            $rows[] = [
                $p->purchase_date->format('d/m/Y'), 'Compra ' . $p->number, $p->supplier_ncf, $p->supplier?->name, $p->supplier?->document_number,
                (float) $p->subtotal, (float) $p->tax, (float) $p->total, (float) $p->itbis_withheld, (float) $p->isr_withheld,
                $p->payment_status === 'paid' ? 'Pagada' : 'Pendiente (' . number_format($p->balance, 2) . ')',
            ];
        }

        foreach (Expense::with('category')->whereBetween('expense_date', [$from->toDateString(), $to->toDateString()])->orderBy('expense_date')->get() as $e) {
            $rows[] = [
                $e->expense_date->format('d/m/Y'), 'Gasto: ' . ($e->category?->name ?? '') . ($e->description ? ' - ' . $e->description : ''),
                $e->ncf, $e->supplier_name, $e->supplier_document_number,
                round((float) $e->amount - (float) $e->tax, 2), (float) $e->tax, (float) $e->amount, (float) $e->itbis_withheld, (float) $e->isr_withheld,
                'Pagado',
            ];
        }

        return [
            'headers' => ['Fecha', 'Documento', 'NCF', 'Suplidor', 'RNC/Cédula', 'Monto sin ITBIS', 'ITBIS', 'Total', 'ITBIS retenido', 'ISR retenido', 'Estado'],
            'rows' => $rows,
        ];
    }

    /** CSV que Excel abre bien en español (BOM UTF-8, separador ;, decimales con punto). */
    public static function toCsv(array $headers, iterable $rows): string
    {
        $out = fopen('php://temp', 'r+');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, $headers, ';');

        foreach ($rows as $row) {
            fputcsv($out, array_map(fn ($v) => is_float($v) ? number_format($v, 2, '.', '') : $v, $row), ';');
        }

        rewind($out);

        return stream_get_contents($out);
    }
}
