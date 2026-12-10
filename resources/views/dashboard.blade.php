@extends('adminlte::page')

@section('title', 'Dashboard')

@section('content')

<div class="container-fluid list-page">

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
        <div>
            <h1 class="page-title mb-0">Dashboard</h1>
            <div class="text-muted">{{ ucfirst(now()->locale('es')->isoFormat('dddd D [de] MMMM YYYY')) }}</div>
        </div>
        @can('sales.create')
            <a href="{{ route('pos.index') }}" class="btn btn-success btn-lg"><i class="fas fa-shopping-basket mr-1"></i> Punto de Venta</a>
        @endcan
    </div>

    <div class="row">
        <div class="col-md-6 col-xl-3 mb-3">
            <div class="card stat-card border-left-success shadow-sm h-100"><div class="card-body d-flex justify-content-between align-items-center">
                <div><div class="stat-label">Ventas de hoy</div><div class="stat-value">RD$ {{ number_format($todayStats['total'], 2) }}</div>
                    <div class="small text-muted">ITBIS RD$ {{ number_format($todayStats['tax'], 2) }}</div></div>
                <div class="stat-icon bg-success-soft text-success"><i class="fas fa-dollar-sign"></i></div>
            </div></div>
        </div>
        <div class="col-md-6 col-xl-3 mb-3">
            <div class="card stat-card border-left-primary shadow-sm h-100"><div class="card-body d-flex justify-content-between align-items-center">
                <div><div class="stat-label">Facturas / ticket promedio</div><div class="stat-value">{{ number_format($todayStats['count']) }}</div>
                    <div class="small text-muted">RD$ {{ number_format($todayStats['average'], 2) }} por factura</div></div>
                <div class="stat-icon bg-primary-soft text-primary"><i class="fas fa-receipt"></i></div>
            </div></div>
        </div>
        <div class="col-md-6 col-xl-3 mb-3">
            <div class="card stat-card border-left-info shadow-sm h-100"><div class="card-body d-flex justify-content-between align-items-center">
                <div><div class="stat-label">Ganancia bruta hoy</div><div class="stat-value">RD$ {{ number_format($todayStats['profit'], 2) }}</div>
                    <div class="small text-muted">Margen {{ number_format($todayStats['margin'], 1) }}%</div></div>
                <div class="stat-icon bg-info-soft text-info"><i class="fas fa-chart-line"></i></div>
            </div></div>
        </div>
        <div class="col-md-6 col-xl-3 mb-3">
            <a href="{{ route('products.index', ['filter' => 'low']) }}" class="card stat-card border-left-danger shadow-sm h-100 text-reset"><div class="card-body d-flex justify-content-between align-items-center">
                <div><div class="stat-label">Stock bajo</div><div class="stat-value">{{ number_format($lowStockCount) }}</div>
                    <div class="small text-muted">productos por reponer</div></div>
                <div class="stat-icon bg-danger-soft text-danger"><i class="fas fa-exclamation-triangle"></i></div>
            </div></a>
        </div>
    </div>

    <div class="row">
        <div class="col-md-4 mb-3">
            <div class="card stat-card border-left-warning shadow-sm h-100"><div class="card-body d-flex justify-content-between align-items-center">
                <div><div class="stat-label">Cuentas abiertas</div><div class="stat-value">{{ $restaurantStats['open_orders'] }}</div></div>
                <div class="stat-icon bg-warning-soft text-warning"><i class="fas fa-utensils"></i></div>
            </div></div>
        </div>
        <div class="col-md-4 mb-3">
            <div class="card stat-card border-left-secondary shadow-sm h-100"><div class="card-body d-flex justify-content-between align-items-center">
                <div><div class="stat-label">Deliveries abiertos</div><div class="stat-value">{{ $restaurantStats['delivery_orders'] }}</div></div>
                <div class="stat-icon bg-secondary-soft text-secondary"><i class="fas fa-motorcycle"></i></div>
            </div></div>
        </div>
        <div class="col-md-4 mb-3">
            <div class="card stat-card border-left-info shadow-sm h-100"><div class="card-body d-flex justify-content-between align-items-center">
                <div><div class="stat-label">Reservaciones hoy</div><div class="stat-value">{{ $restaurantStats['reservations_today'] }}</div></div>
                <div class="stat-icon bg-info-soft text-info"><i class="fas fa-calendar-check"></i></div>
            </div></div>
        </div>
    </div>

    <div class="row">
        <div class="col-lg-8 mb-3">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white"><h6 class="text-uppercase text-muted mb-0">Ventas últimos 7 días</h6></div>
                <div class="card-body">
                    @php($max = max(1, $salesTrend->max('total')))
                    <div class="trend">
                        @foreach ($salesTrend as $day)
                            <div class="trend-col">
                                <div class="trend-value">{{ $day['total'] > 0 ? number_format($day['total'] / 1000, 1) . 'k' : '' }}</div>
                                <div class="trend-bar" style="height: {{ max(2, $day['total'] / $max * 100) }}%" title="RD$ {{ number_format($day['total'], 2) }}"></div>
                                <div class="trend-label">{{ $day['label'] }}</div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-4 mb-3">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white"><h6 class="text-uppercase text-muted mb-0">Cajas en uso ({{ $openSessions->count() }})</h6></div>
                <div class="card-body p-0">
                    <table class="table table-sm mb-0">
                        @forelse ($openSessions as $session)
                            <tr>
                                <td><i class="fas fa-cash-register text-success mr-1"></i> {{ $session->cashRegister->name }}</td>
                                <td>{{ $session->user->name }}</td>
                                <td class="text-muted small text-right">desde {{ $session->opened_at->format('h:i A') }}</td>
                            </tr>
                        @empty
                            <tr><td class="text-center text-muted py-4">No hay turnos abiertos.</td></tr>
                        @endforelse
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-lg-7 mb-3">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white"><h6 class="text-uppercase text-muted mb-0">Ventas por mesero hoy</h6></div>
                <div class="card-body p-0">
                    <table class="table table-sm mb-0 list-table">
                        <thead><tr><th>Mesero</th><th class="text-right">Facturas</th><th class="text-right">Propinas</th><th class="text-right">Ventas</th></tr></thead>
                        <tbody>
                            @forelse ($waiterStats as $row)
                                <tr>
                                    <td>{{ $row->waiter->name ?? 'Sin asignar' }}</td>
                                    <td class="text-right">{{ $row->sales_count }}</td>
                                    <td class="text-right">{{ number_format((float) $row->tips, 2) }}</td>
                                    <td class="text-right font-weight-bold">{{ number_format((float) $row->sales_total, 2) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-center text-muted py-4">Aún no hay ventas de restaurante.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-lg-7 mb-3">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white"><h6 class="text-uppercase text-muted mb-0">Más vendidos (30 días)</h6></div>
                <div class="card-body p-0">
                    <table class="table table-sm mb-0 list-table">
                        <thead><tr><th>Producto</th><th class="text-right">Cantidad</th><th class="text-right">Venta</th><th class="text-right">Ganancia</th></tr></thead>
                        <tbody>
                            @forelse ($topProducts as $row)
                                <tr>
                                    <td>{{ $row->description }}</td>
                                    <td class="text-right">{{ rtrim(rtrim(number_format((float) $row->qty, 3), '0'), '.') }}</td>
                                    <td class="text-right">{{ number_format((float) $row->revenue, 2) }}</td>
                                    <td class="text-right {{ (float) $row->profit < 0 ? 'text-danger' : 'text-success' }}">{{ number_format((float) $row->profit, 2) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-center text-muted py-4">Aún no hay ventas.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-5 mb-3">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white"><h6 class="text-uppercase text-muted mb-0">Por reponer</h6></div>
                <div class="card-body p-0">
                    <table class="table table-sm mb-0 list-table">
                        <thead><tr><th>Producto</th><th class="text-right">Existencia</th><th class="text-right">Mínimo</th></tr></thead>
                        <tbody>
                            @forelse ($lowStockProducts as $product)
                                <tr>
                                    <td>{{ $product->name }}</td>
                                    <td class="text-right text-danger font-weight-bold">{{ $product->formatQuantity($product->stock) }}</td>
                                    <td class="text-right text-muted">{{ $product->formatQuantity($product->min_stock) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="text-center text-muted py-4">Todo en orden.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

</div>

@stop

@section('css')
    @include('partials.list-page-styles')
    <style>
        .trend { display: flex; align-items: flex-end; height: 220px; gap: 12px; }
        .trend-col { flex: 1; display: flex; flex-direction: column; justify-content: flex-end; align-items: center; height: 100%; }
        .trend-bar { width: 100%; max-width: 56px; background: #28a745; border-radius: 4px 4px 0 0; opacity: .85; }
        .trend-value { font-size: .75rem; color: #6c757d; margin-bottom: 4px; }
        .trend-label { font-size: .75rem; color: #8892a0; margin-top: 6px; white-space: nowrap; }
    </style>
@stop
