@extends('adminlte::page')

@section('title', 'Reporte de Ventas')

@section('content')

<div class="container-fluid list-page">

    @php
        $groups = ['product' => 'Producto', 'category' => 'Categoría', 'cashier' => 'Cajero', 'day' => 'Día', 'payment' => 'Forma de pago'];
        $sumTotal = (float) $rows->sum('total');
    @endphp

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
        <div>
            <h1 class="page-title mb-0">Ventas por {{ strtolower($groups[$group]) }}</h1>
            <div class="text-muted">{{ \Carbon\Carbon::parse($from)->format('d/m/Y') }} al {{ \Carbon\Carbon::parse($to)->format('d/m/Y') }}</div>
        </div>
        <a href="{{ request()->fullUrlWithQuery(['export' => 'csv']) }}" class="btn btn-outline-success"><i class="fas fa-file-excel mr-1"></i> Exportar CSV</a>
    </div>

    <div class="card shadow-sm mb-3">
        <div class="card-body">
            <form method="GET" class="form-row align-items-end">
                <div class="col-md-3 mb-2">
                    <label class="small text-muted mb-0">Desde</label>
                    <input type="date" name="from" value="{{ $from }}" class="form-control">
                </div>
                <div class="col-md-3 mb-2">
                    <label class="small text-muted mb-0">Hasta</label>
                    <input type="date" name="to" value="{{ $to }}" class="form-control">
                </div>
                <div class="col-md-4 mb-2">
                    <label class="small text-muted mb-0">Agrupar por</label>
                    <select name="group" class="form-control">
                        @foreach ($groups as $key => $label)
                            <option value="{{ $key }}" {{ $group === $key ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2 mb-2">
                    <button class="btn btn-primary btn-block"><i class="fas fa-filter"></i> Ver</button>
                </div>
            </form>
        </div>
    </div>

    <div class="row">
        <div class="col-md-4 mb-3"><div class="card stat-card border-left-success shadow-sm h-100"><div class="card-body">
            <div class="stat-label">Ventas</div><div class="stat-value">RD$ {{ number_format($sumTotal, 2) }}</div>
        </div></div></div>
        <div class="col-md-4 mb-3"><div class="card stat-card border-left-danger shadow-sm h-100"><div class="card-body">
            <div class="stat-label">Devoluciones</div><div class="stat-value">RD$ {{ number_format($returns, 2) }}</div>
        </div></div></div>
        <div class="col-md-4 mb-3"><div class="card stat-card border-left-primary shadow-sm h-100"><div class="card-body">
            <div class="stat-label">Venta neta</div><div class="stat-value">RD$ {{ number_format($sumTotal - $returns, 2) }}</div>
        </div></div></div>
    </div>

    <div class="card shadow-sm">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover table-sm mb-0 list-table">
                    <thead>
                        <tr>
                            <th>{{ $groups[$group] }}</th>
                            @if ($group !== 'payment')<th class="text-right">Cantidad</th>@endif
                            <th class="text-right">Facturas</th>
                            <th class="text-right">Venta</th>
                            <th class="text-right">% del total</th>
                            @if ($group !== 'payment')
                                <th class="text-right">ITBIS</th>
                                <th class="text-right">Ganancia bruta</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($rows as $row)
                            <tr>
                                <td>{{ $group === 'day' ? \Carbon\Carbon::parse($row->label)->format('d/m/Y') : $row->label }}</td>
                                @if ($group !== 'payment')
                                    <td class="text-right">{{ rtrim(rtrim(number_format((float) $row->qty, 3), '0'), '.') }}</td>
                                @endif
                                <td class="text-right">{{ number_format((int) $row->invoices) }}</td>
                                <td class="text-right font-weight-bold">{{ number_format((float) $row->total, 2) }}</td>
                                <td class="text-right text-muted">{{ $sumTotal > 0 ? number_format((float) $row->total / $sumTotal * 100, 1) : 0 }}%</td>
                                @if ($group !== 'payment')
                                    <td class="text-right">{{ number_format((float) $row->tax, 2) }}</td>
                                    <td class="text-right {{ (float) $row->profit < 0 ? 'text-danger' : 'text-success' }}">{{ number_format((float) $row->profit, 2) }}</td>
                                @endif
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center text-muted py-4">No hay ventas en este período.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

</div>

@stop

@section('css')
    @include('partials.list-page-styles')
@stop
