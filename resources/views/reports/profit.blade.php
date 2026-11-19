@extends('adminlte::page')

@section('title', 'Estado de Resultados')

@section('content')

<div class="container-fluid list-page">

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
        <div>
            <h1 class="page-title mb-0">Estado de Resultados</h1>
            <div class="text-muted">{{ \Carbon\Carbon::parse($from)->format('d/m/Y') }} al {{ \Carbon\Carbon::parse($to)->format('d/m/Y') }}</div>
        </div>
        <form method="GET" class="form-inline">
            <input type="date" name="from" value="{{ $from }}" class="form-control mr-2 mb-2">
            <input type="date" name="to" value="{{ $to }}" class="form-control mr-2 mb-2">
            <button class="btn btn-primary mb-2"><i class="fas fa-filter"></i></button>
            <button type="button" onclick="window.print()" class="btn btn-outline-secondary ml-2 mb-2"><i class="fas fa-print"></i></button>
        </form>
    </div>

    <div class="row">
        <div class="col-md-3 mb-3">
            <div class="card stat-card border-left-primary shadow-sm h-100"><div class="card-body">
                <div class="stat-label">Ventas netas</div><div class="stat-value">RD$ {{ number_format($ventasNetas, 2) }}</div>
                <div class="small text-muted">{{ number_format($facturas) }} facturas</div>
            </div></div>
        </div>
        <div class="col-md-3 mb-3">
            <div class="card stat-card border-left-info shadow-sm h-100"><div class="card-body">
                <div class="stat-label">Ganancia bruta</div><div class="stat-value">RD$ {{ number_format($gananciaBruta, 2) }}</div>
                <div class="small text-muted">Margen {{ number_format($margin, 1) }}%</div>
            </div></div>
        </div>
        <div class="col-md-3 mb-3">
            <div class="card stat-card border-left-danger shadow-sm h-100"><div class="card-body">
                <div class="stat-label">Gastos</div><div class="stat-value">RD$ {{ number_format($gastos, 2) }}</div>
            </div></div>
        </div>
        <div class="col-md-3 mb-3">
            <div class="card stat-card {{ $gananciaNeta >= 0 ? 'border-left-success' : 'border-left-danger' }} shadow-sm h-100"><div class="card-body">
                <div class="stat-label">Ganancia neta</div>
                <div class="stat-value {{ $gananciaNeta >= 0 ? 'text-success' : 'text-danger' }}">RD$ {{ number_format($gananciaNeta, 2) }}</div>
            </div></div>
        </div>
    </div>

    <div class="row">
        <div class="col-lg-6 mb-3">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white"><h6 class="text-uppercase text-muted mb-0">Resultado</h6></div>
                <div class="card-body p-0">
                    <table class="table mb-0">
                        <tr><td>Ventas (con ITBIS)</td><td class="text-right">{{ number_format($ventasBrutas, 2) }}</td></tr>
                        @if($devoluciones > 0)
                        <tr><td class="pl-4 text-muted">(-) Devoluciones (notas de crédito)</td><td class="text-right text-muted">{{ number_format($devoluciones, 2) }}</td></tr>
                        @endif
                        <tr><td class="pl-4 text-muted">(-) ITBIS cobrado</td><td class="text-right text-muted">{{ number_format($itbisCobrado, 2) }}</td></tr>
                        <tr class="font-weight-bold"><td>Ventas netas</td><td class="text-right">{{ number_format($ventasNetas, 2) }}</td></tr>
                        <tr><td class="pl-4 text-muted">(-) Costo de lo vendido</td><td class="text-right text-muted">{{ number_format($costoVentas, 2) }}</td></tr>
                        <tr class="font-weight-bold"><td>Ganancia bruta</td><td class="text-right">{{ number_format($gananciaBruta, 2) }}</td></tr>
                        <tr><td class="pl-4 text-muted">(-) Gastos operativos</td><td class="text-right text-muted">{{ number_format($gastos, 2) }}</td></tr>
                        <tr class="font-weight-bold h5 {{ $gananciaNeta >= 0 ? 'text-success' : 'text-danger' }}"><td>Ganancia neta</td><td class="text-right">{{ number_format($gananciaNeta, 2) }}</td></tr>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-6 mb-3">
            <div class="card shadow-sm mb-3">
                <div class="card-header bg-white"><h6 class="text-uppercase text-muted mb-0">ITBIS del período</h6></div>
                <div class="card-body p-0">
                    <table class="table mb-0">
                        <tr><td>ITBIS cobrado en ventas</td><td class="text-right">{{ number_format($itbisCobrado, 2) }}</td></tr>
                        <tr><td>ITBIS pagado en compras</td><td class="text-right">{{ number_format($itbisPagado, 2) }}</td></tr>
                        <tr class="font-weight-bold"><td>Diferencia estimada a pagar</td><td class="text-right">{{ number_format($itbisCobrado - $itbisPagado, 2) }}</td></tr>
                    </table>
                    <div class="small text-muted p-2">Referencial. La declaración IT-1 la valida el contador.</div>
                </div>
            </div>

            <div class="card shadow-sm">
                <div class="card-header bg-white"><h6 class="text-uppercase text-muted mb-0">Compras y caja</h6></div>
                <div class="card-body p-0">
                    <table class="table mb-0">
                        <tr><td>Compras registradas</td><td class="text-right">{{ number_format($compras, 2) }}</td></tr>
                        <tr><td>Entradas de efectivo en caja</td><td class="text-right text-success">{{ number_format($entradasCaja, 2) }}</td></tr>
                        <tr><td>Salidas de efectivo de caja</td><td class="text-right text-danger">{{ number_format($salidasCaja, 2) }}</td></tr>
                    </table>
                </div>
            </div>
        </div>
    </div>

</div>

@stop

@section('css')
    @include('partials.list-page-styles')
@stop
