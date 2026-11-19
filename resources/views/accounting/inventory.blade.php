@extends('adminlte::page')

@section('title', 'Inventario al Cierre')

@section('content')

<div class="container-fluid list-page">

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
        <div>
            <h1 class="page-title mb-0">Inventario valorizado al cierre</h1>
            <div class="text-muted">Existencia y costo de cada producto al {{ $date->format('d/m/Y') }}</div>
        </div>
        <form method="GET" class="form-inline">
            <select name="period" class="form-control mr-2 mb-2" onchange="this.form.submit()">
                @foreach ($periods as $key => $label)
                    <option value="{{ $key }}" {{ $period === $key ? 'selected' : '' }}>{{ $label }}</option>
                @endforeach
            </select>
            <a href="{{ route('reports.inventory-close', ['period' => $period, 'export' => 'csv']) }}" class="btn btn-outline-success mb-2"><i class="fas fa-file-excel mr-1"></i> Excel</a>
        </form>
    </div>

    @include('partials.flash')

    @if ($estimated)
        <div class="alert alert-warning">
            <strong>Estimado:</strong> no hay foto guardada de este mes. La existencia se reconstruyó desde el kardex,
            pero el costo es el <u>actual</u> (pudo cambiar con compras posteriores). La foto exacta se guarda sola el día 1 de cada mes.
            @can('reports.fiscal')
                @if ($period === now()->format('Ym') || $period === now()->subMonth()->format('Ym'))
                    <form method="POST" action="{{ route('reports.inventory-close.snapshot', ['period' => $period]) }}" class="d-inline ml-2"
                        onsubmit="return confirm('¿Guardar el inventario de este momento como cierre de {{ $periods[$period] ?? $period }}?')">
                        @csrf
                        <button class="btn btn-sm btn-warning">Guardar foto ahora</button>
                    </form>
                @endif
            @endcan
        </div>
    @endif

    <div class="card shadow-sm mb-3">
        <div class="card-body d-flex justify-content-between">
            <div><div class="stat-label">Productos</div><div class="stat-value">{{ number_format($rows->count()) }}</div></div>
            <div class="text-right"><div class="stat-label">Valor del inventario (a costo)</div><div class="stat-value">RD$ {{ number_format($total, 2) }}</div></div>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-body p-0">
            <table class="table table-sm table-hover mb-0 list-table">
                <thead><tr><th>Producto</th><th>Categoría</th><th class="text-right">Existencia</th><th class="text-right">Costo unit.</th><th class="text-right">Valor</th></tr></thead>
                <tbody>
                    @forelse ($rows as $r)
                        <tr class="{{ $r['stock'] < 0 ? 'text-danger' : '' }}">
                            <td>{{ $r['product']?->name }}</td>
                            <td class="text-muted">{{ $r['product']?->category?->name }}</td>
                            <td class="text-right">{{ $r['product'] ? $r['product']->formatQuantity($r['stock']) : $r['stock'] }} <small class="text-muted">{{ $r['product']?->unit !== 'unit' ? $r['product']?->unit : '' }}</small></td>
                            <td class="text-right">{{ number_format($r['cost'], 2) }}</td>
                            <td class="text-right font-weight-bold">{{ number_format($r['value'], 2) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted py-4">Sin datos de inventario para este período.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

@stop

@section('css')
    @include('partials.list-page-styles')
@stop
