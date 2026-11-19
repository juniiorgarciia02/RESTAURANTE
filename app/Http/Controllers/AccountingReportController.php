<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\CompanySetting;
use App\Models\Customer;
use App\Services\AccountingService;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * Reportes para el contador.
 */
class AccountingReportController extends Controller
{
    public function __construct(private AccountingService $accounting)
    {
    }

    private function period(Request $request): string
    {
        return preg_match('/^\d{6}$/', (string) $request->query('period'))
            ? $request->query('period')
            : now()->subMonth()->format('Ym');
    }

    private function periods(): array
    {
        return collect(range(0, 12))
            ->mapWithKeys(fn ($i) => [now()->subMonths($i)->format('Ym') => ucfirst(now()->subMonths($i)->locale('es')->isoFormat('MMMM YYYY'))])
            ->all();
    }

    private function csv(string $filename, array $headers, iterable $rows)
    {
        return response(AccountingService::toCsv($headers, $rows), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    /* ---------------- Inventario al cierre ---------------- */

    public function inventory(Request $request)
    {
        $period = $this->period($request);
        $data = $this->accounting->inventoryAt($period);

        if ($request->query('export') === 'csv') {
            return $this->csv("inventario_cierre_{$period}.csv",
                ['Código', 'Producto', 'Categoría', 'Unidad', 'Existencia', 'Costo unitario', 'Valor'],
                $data['rows']->map(fn ($r) => [
                    $r['product']?->barcode ?: $r['product']?->internal_code, $r['product']?->name, $r['product']?->category?->name,
                    $r['product']?->unit, round($r['stock'], 4), round($r['cost'], 4), $r['value'],
                ]));
        }

        return view('accounting.inventory', $data + ['period' => $period, 'periods' => $this->periods(), 'total' => $data['rows']->sum('value')]);
    }

    public function snapshot(Request $request)
    {
        $period = $this->period($request);
        $count = $this->accounting->takeSnapshot($period, now());

        ActivityLog::record('inventory.snapshot', "Guardó manualmente el inventario de {$period} ({$count} productos)");

        return back()->with('success', "Se guardó el inventario actual como cierre de {$period} ({$count} productos).");
    }

    /* ---------------- Antigüedad de saldos ---------------- */

    public function aging(Request $request)
    {
        $type = $request->query('type') === 'payables' ? 'payables' : 'receivables';
        $rows = $this->accounting->aging($type);

        if ($request->query('export') === 'csv') {
            return $this->csv("antiguedad_{$type}_" . now()->format('Ymd') . '.csv',
                array_merge([$type === 'payables' ? 'Suplidor' : 'Cliente', 'RNC/Cédula', 'Documentos'], array_values(AccountingService::AGING_BUCKETS), ['Total']),
                $rows->map(fn ($r) => array_merge(
                    [$r['party']->name ?? $r['party']->full_name, $r['party']->document_number, $r['documents']],
                    array_map(fn ($k) => $r[$k], array_keys(AccountingService::AGING_BUCKETS)),
                    [$r['total']]
                )));
        }

        $totals = collect(array_keys(AccountingService::AGING_BUCKETS) + ['x' => 'total'])
            ->mapWithKeys(fn ($k) => [$k => round($rows->sum($k), 2)])->all();

        return view('accounting.aging', ['rows' => $rows, 'type' => $type, 'totals' => $totals, 'buckets' => AccountingService::AGING_BUCKETS]);
    }

    /* ---------------- Estado de cuenta ---------------- */

    public function statement(Request $request, Customer $customer)
    {
        $from = $request->filled('from') ? Carbon::parse($request->from)->startOfDay() : now()->subMonths(3)->startOfMonth();
        $to = $request->filled('to') ? Carbon::parse($request->to)->endOfDay() : now()->endOfDay();

        return view('accounting.statement', $this->accounting->customerStatement($customer, $from, $to) + [
            'customer' => $customer,
            'from' => $from,
            'to' => $to,
            'company' => CompanySetting::current(),
        ]);
    }

    /* ---------------- Libros de ventas y compras ---------------- */

    public function books(Request $request)
    {
        $period = $this->period($request);
        $from = Carbon::createFromFormat('Ym', $period)->startOfMonth();
        $to = $from->copy()->endOfMonth();

        if (in_array($request->query('book'), ['sales', 'purchases'], true)) {
            $book = $request->query('book') === 'sales'
                ? $this->accounting->salesBook($from, $to)
                : $this->accounting->purchasesBook($from, $to);

            ActivityLog::record('report.book', 'Exportó el libro de ' . ($request->query('book') === 'sales' ? 'ventas' : 'compras') . " de {$period}");

            return $this->csv('libro_' . ($request->query('book') === 'sales' ? 'ventas' : 'compras') . "_{$period}.csv", $book['headers'], $book['rows']);
        }

        $sales = $this->accounting->salesBook($from, $to);
        $purchases = $this->accounting->purchasesBook($from, $to);

        $sum = fn (array $rows, int $col) => round(collect($rows)->sum(fn ($r) => (float) $r[$col]), 2);

        return view('accounting.books', [
            'period' => $period,
            'periods' => $this->periods(),
            'summary' => [
                'Ventas netas (sin ITBIS, menos devoluciones)' => $sum($sales['rows'], 6),
                'ITBIS cobrado (neto)' => $sum($sales['rows'], 7),
                'Compras y gastos (sin ITBIS)' => $sum($purchases['rows'], 5),
                'ITBIS pagado en compras y gastos' => $sum($purchases['rows'], 6),
                'ITBIS retenido a suplidores' => $sum($purchases['rows'], 8),
                'ISR retenido a suplidores' => $sum($purchases['rows'], 9),
            ],
            'salesCount' => count($sales['rows']),
            'purchasesCount' => count($purchases['rows']),
        ]);
    }
}
