@extends('adminlte::page')

@section('title', 'Valor del Inventario')

@section('content')

<div class="container-fluid list-page">

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
        <div>
            <h1 class="page-title mb-0">Valor del Inventario</h1>
            <div class="text-muted">Al {{ now()->format('d/m/Y h:i A') }} · solo productos activos con existencia positiva</div>
        </div>
        <button onclick="window.print()" class="btn btn-outline-secondary"><i class="fas fa-print mr-1"></i> Imprimir</button>
    </div>

    @php($cost = (float) $rows->sum('cost_value'))
    @php($sale = (float) $rows->sum('sale_value'))

    <div class="row">
        <div class="col-md-4 mb-3"><div class="card stat-card border-left-primary shadow-sm h-100"><div class="card-body">
            <div class="stat-label">Valor a costo</div><div class="stat-value">RD$ {{ number_format($cost, 2) }}</div>
        </div></div></div>
        <div class="col-md-4 mb-3"><div class="card stat-card border-left-success shadow-sm h-100"><div class="card-body">
            <div class="stat-label">Valor a precio de venta</div><div class="stat-value">RD$ {{ number_format($sale, 2) }}</div>
        </div></div></div>
        <div class="col-md-4 mb-3"><div class="card stat-card border-left-info shadow-sm h-100"><div class="card-body">
            <div class="stat-label">Ganancia potencial (con ITBIS)</div><div class="stat-value">RD$ {{ number_format($sale - $cost, 2) }}</div>
        </div></div></div>
    </div>

    <div class="card shadow-sm mb-3">
        <div class="card-body p-0">
            <table class="table table-hover mb-0 list-table">
                <thead>
                    <tr><th>Categoría</th><th class="text-right">Productos</th><th class="text-right">A costo</th><th class="text-right">A venta</th><th class="text-right">Stock bajo</th><th class="text-right">Negativos</th></tr>
                </thead>
                <tbody>
                    @forelse ($rows as $row)
                        <tr>
                            <td class="font-weight-bold">{{ $row->category }}</td>
                            <td class="text-right">{{ number_format((int) $row->products) }}</td>
                            <td class="text-right">{{ number_format((float) $row->cost_value, 2) }}</td>
                            <td class="text-right">{{ number_format((float) $row->sale_value, 2) }}</td>
                            <td class="text-right {{ $row->low > 0 ? 'text-warning font-weight-bold' : 'text-muted' }}">{{ (int) $row->low }}</td>
                            <td class="text-right {{ $row->negatives > 0 ? 'text-danger font-weight-bold' : 'text-muted' }}">{{ (int) $row->negatives }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted py-4">No hay productos.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if ($negativeProducts->isNotEmpty())
        <div class="card shadow-sm">
            <div class="card-header bg-white"><h6 class="text-uppercase text-danger mb-0">Productos con existencia negativa (requieren ajuste)</h6></div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0">
                    @foreach ($negativeProducts as $product)
                        <tr>
                            <td>{{ $product->name }}</td>
                            <td class="text-right text-danger font-weight-bold">{{ $product->formatQuantity($product->stock) }}</td>
                            <td class="text-right">
                                @can('inventory.manage')
                                    <a href="{{ route('inventory-adjustments.create', ['product_id' => $product->id]) }}" class="btn btn-sm btn-light">Ajustar</a>
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                </table>
            </div>
        </div>
    @endif

</div>

@stop

@section('css')
    @include('partials.list-page-styles')
@stop
