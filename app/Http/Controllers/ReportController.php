<?php

namespace App\Http\Controllers;

use App\Models\CashMovement;
use App\Models\Expense;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\SaleItem;
use Carbon\Carbon;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    /**
     * Reportes DGII 606 / 607 / 608: vista previa del período.
     */
    public function dgii(Request $request, \App\Services\DgiiReportService $service)
    {
        $period = preg_match('/^\d{6}$/', (string) $request->query('period'))
            ? $request->query('period')
            : now()->subMonth()->format('Ym');

        $type = in_array($request->query('type'), ['606', '607', '608'], true) ? $request->query('type') : '607';
        $includeElectronic = $request->query('electronic', '1') === '1';

        $report = $service->build($type, $period, $includeElectronic);

        $periods = collect(range(0, 12))->map(fn ($i) => now()->startOfMonth()->subMonths($i))
            ->mapWithKeys(fn ($d) => [$d->format('Ym') => ucfirst($d->locale('es')->isoFormat('MMMM YYYY'))]);

        return view('reports.dgii', compact('report', 'period', 'type', 'periods', 'includeElectronic'));
    }

    public function dgiiExport(Request $request, string $type, string $format, \App\Services\DgiiReportService $service)
    {
        abort_unless(in_array($type, ['606', '607', '608'], true) && in_array($format, ['txt', 'csv'], true), 404);

        $period = preg_match('/^\d{6}$/', (string) $request->query('period')) ? $request->query('period') : now()->subMonth()->format('Ym');
        $report = $service->build($type, $period, $request->query('electronic', '1') === '1');

        $content = $format === 'txt' ? $service->toTxt($report) : $service->toCsv($report);

        \App\Models\ActivityLog::record('report.dgii', "Exportó el formato {$type} del período {$period} ({$format})");

        return response($content, 200, [
            'Content-Type' => $format === 'txt' ? 'text/plain; charset=UTF-8' : 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $service->filename($report, $format) . '"',
        ]);
    }

    /**
     * Ventas del período agrupadas por producto, categoría, cajero, día o forma de pago.
     */
    public function sales(Request $request)
    {
        $from = $request->filled('from') ? Carbon::parse($request->from)->startOfDay() : now()->startOfMonth();
        $to = $request->filled('to') ? Carbon::parse($request->to)->endOfDay() : now()->endOfDay();
        $group = in_array($request->query('group'), ['product', 'category', 'cashier', 'day', 'payment'], true)
            ? $request->query('group') : 'product';

        $items = SaleItem::query()
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.status', 'completed')
            ->whereBetween('sales.created_at', [$from, $to]);

        // Cantidades y costo en unidad base (una caja de 24 cuenta 24 unidades)
        $metrics = 'SUM(sale_items.base_quantity) as qty, SUM(sale_items.total) as total, SUM(sale_items.tax) as tax, '
            . 'SUM(sale_items.subtotal - sale_items.base_quantity * sale_items.cost_price) as profit, COUNT(DISTINCT sales.id) as invoices';

        $rows = match ($group) {
            'product' => $items->selectRaw("sale_items.description as label, {$metrics}")
                ->groupBy('sale_items.description')->orderByDesc('total')->limit(500)->get(),
            'category' => $items->join('products', 'products.id', '=', 'sale_items.product_id')
                ->join('product_categories', 'product_categories.id', '=', 'products.category_id')
                ->selectRaw("product_categories.name as label, {$metrics}")
                ->groupBy('product_categories.name')->orderByDesc('total')->get(),
            'cashier' => $items->join('users', 'users.id', '=', 'sales.created_by')
                ->selectRaw("users.name as label, {$metrics}")
                ->groupBy('users.name')->orderByDesc('total')->get(),
            'day' => $items->selectRaw("DATE(sales.created_at) as label, {$metrics}")
                ->groupBy('label')->orderBy('label')->get(),
            'payment' => \App\Models\SalePayment::query()
                ->join('sales', 'sales.id', '=', 'sale_payments.sale_id')
                ->where('sales.status', 'completed')
                ->whereBetween('sales.created_at', [$from, $to])
                ->selectRaw('sale_payments.method as label, NULL as qty, SUM(sale_payments.amount) as total, NULL as tax, NULL as profit, COUNT(DISTINCT sales.id) as invoices')
                ->groupBy('sale_payments.method')->orderByDesc('total')->get()
                ->each(fn ($r) => $r->label = Sale::PAYMENT_METHODS[$r->label] ?? $r->label),
        };

        $returns = (float) \App\Models\CreditNote::whereBetween('created_at', [$from, $to])->sum('total');

        if ($request->query('export') === 'csv') {
            $out = fopen('php://temp', 'r+');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Grupo', 'Cantidad', 'Facturas', 'Venta', 'ITBIS', 'Ganancia'], ';');
            foreach ($rows as $r) {
                fputcsv($out, [$r->label, $r->qty, $r->invoices, round((float) $r->total, 2), round((float) $r->tax, 2), round((float) $r->profit, 2)], ';');
            }
            rewind($out);

            return response(stream_get_contents($out), 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="ventas_' . $group . '_' . $from->format('Ymd') . '_' . $to->format('Ymd') . '.csv"',
            ]);
        }

        return view('reports.sales', [
            'rows' => $rows,
            'group' => $group,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'returns' => $returns,
        ]);
    }

    /**
     * Valor del inventario a costo y a precio de venta.
     */
    public function inventory(Request $request)
    {
        $rows = \App\Models\Product::query()
            ->join('product_categories', 'product_categories.id', '=', 'products.category_id')
            ->where('products.active', true)
            ->selectRaw('product_categories.name as category, COUNT(*) as products, '
                . 'SUM(CASE WHEN products.stock > 0 THEN products.stock * products.cost_price ELSE 0 END) as cost_value, '
                . 'SUM(CASE WHEN products.stock > 0 THEN products.stock * products.sale_price ELSE 0 END) as sale_value, '
                . 'SUM(CASE WHEN products.stock < 0 THEN 1 ELSE 0 END) as negatives, '
                . 'SUM(CASE WHEN products.stock <= products.min_stock THEN 1 ELSE 0 END) as low')
            ->groupBy('product_categories.name')
            ->orderByDesc('cost_value')
            ->get();

        $negativeProducts = \App\Models\Product::where('active', true)->where('stock', '<', 0)->orderBy('stock')->limit(50)->get();

        return view('reports.inventory', compact('rows', 'negativeProducts'));
    }

    /**
     * Estado de resultados simplificado del período.
     */
    public function profit(Request $request)
    {
        $from = $request->filled('from') ? Carbon::parse($request->from)->startOfDay() : now()->startOfMonth();
        $to = $request->filled('to') ? Carbon::parse($request->to)->endOfDay() : now()->endOfDay();

        $sales = Sale::where('status', 'completed')->whereBetween('created_at', [$from, $to]);

        // Devoluciones (notas de crédito) del período: restan venta, ITBIS y,
        // si la mercancía volvió al inventario, también el costo.
        $notes = \App\Models\CreditNote::whereBetween('created_at', [$from, $to]);
        $devoluciones = (float) (clone $notes)->sum('total');
        $devolucionesItbis = (float) (clone $notes)->sum('tax');
        $devolucionesNetas = (float) (clone $notes)->sum('subtotal');

        $costoDevuelto = (float) \App\Models\CreditNoteItem::query()
            ->join('credit_notes', 'credit_notes.id', '=', 'credit_note_items.credit_note_id')
            ->join('sale_items', 'sale_items.id', '=', 'credit_note_items.sale_item_id')
            ->whereBetween('credit_notes.created_at', [$from, $to])
            ->where('credit_note_items.restocked', true)
            ->selectRaw('COALESCE(SUM(credit_note_items.base_quantity * sale_items.cost_price), 0) as total')
            ->value('total');

        $ventasBrutas = (float) (clone $sales)->sum('total');   // con ITBIS, antes de devoluciones
        $itbisCobrado = (float) (clone $sales)->sum('tax') - $devolucionesItbis;
        $ventasNetas = (float) (clone $sales)->sum('subtotal') - $devolucionesNetas; // sin ITBIS
        $facturas = (clone $sales)->count();

        $costoVentas = (float) SaleItem::whereHas('sale', fn ($q) => $q->where('status', 'completed')->whereBetween('created_at', [$from, $to]))
            ->selectRaw('COALESCE(SUM(base_quantity * cost_price), 0) as total')
            ->value('total') - $costoDevuelto;

        $gananciaBruta = $ventasNetas - $costoVentas;

        $gastos = (float) Expense::whereBetween('expense_date', [$from->toDateString(), $to->toDateString()])->sum('amount');

        $gananciaNeta = $gananciaBruta - $gastos;

        $margin = $ventasNetas > 0 ? $gananciaBruta / $ventasNetas * 100 : 0;

        $purchases = Purchase::whereBetween('purchase_date', [$from->toDateString(), $to->toDateString()]);
        $compras = (float) (clone $purchases)->sum('total');
        $itbisPagado = (float) (clone $purchases)->sum('tax');

        // Solo efectivo: las ventas a crédito no son dinero (entra luego con el abono)
        $entradasCaja = (float) CashMovement::where('type', 'income')->where('payment_method', 'cash')->whereBetween('created_at', [$from, $to])->sum('amount');
        $salidasCaja = (float) CashMovement::where('type', 'expense')->where('payment_method', 'cash')->whereBetween('created_at', [$from, $to])->sum('amount');

        return view('reports.profit', [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'ventasBrutas' => $ventasBrutas,
            'devoluciones' => $devoluciones,
            'ventasNetas' => $ventasNetas,
            'itbisCobrado' => $itbisCobrado,
            'facturas' => $facturas,
            'costoVentas' => $costoVentas,
            'gananciaBruta' => $gananciaBruta,
            'gastos' => $gastos,
            'gananciaNeta' => $gananciaNeta,
            'margin' => $margin,
            'compras' => $compras,
            'itbisPagado' => $itbisPagado,
            'entradasCaja' => $entradasCaja,
            'salidasCaja' => $salidasCaja,
        ]);
    }
}
