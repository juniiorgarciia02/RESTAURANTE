@extends('adminlte::page')

@section('title', 'Ventas')

@section('content')

<div class="container-fluid list-page">

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
        <div>
            <h1 class="page-title mb-0">Ventas</h1>
            <div class="text-muted">
                {{ \Carbon\Carbon::parse($from)->format('d/m/Y') }}
                @if ($from !== $to) al {{ \Carbon\Carbon::parse($to)->format('d/m/Y') }} @endif
            </div>
        </div>

        @can('sales.create')
            <a href="{{ route('pos.index') }}" class="btn btn-success">
                <i class="fas fa-shopping-basket mr-1"></i> Punto de Venta
            </a>
        @endcan
    </div>

    @include('partials.flash')

    <div class="row">
        <div class="col-md-3 mb-3">
            <div class="card stat-card border-left-primary shadow-sm h-100"><div class="card-body">
                <div class="stat-label">Facturas</div><div class="stat-value">{{ number_format($stats['count']) }}</div>
            </div></div>
        </div>
        <div class="col-md-3 mb-3">
            <div class="card stat-card border-left-success shadow-sm h-100"><div class="card-body">
                <div class="stat-label">Total vendido</div><div class="stat-value">RD$ {{ number_format($stats['total'], 2) }}</div>
            </div></div>
        </div>
        <div class="col-md-3 mb-3">
            <div class="card stat-card border-left-info shadow-sm h-100"><div class="card-body">
                <div class="stat-label">ITBIS</div><div class="stat-value">RD$ {{ number_format($stats['tax'], 2) }}</div>
            </div></div>
        </div>
        <div class="col-md-3 mb-3">
            <div class="card stat-card border-left-danger shadow-sm h-100"><div class="card-body">
                <div class="stat-label">Anuladas</div><div class="stat-value">{{ number_format($stats['voided']) }}</div>
            </div></div>
        </div>
    </div>

    <div class="card shadow-sm mb-3">
        <div class="card-body">
            <form method="GET" class="form-row align-items-end">
                <div class="col-md-2 mb-2">
                    <label class="small text-muted mb-0">Desde</label>
                    <input type="date" name="from" value="{{ $from }}" class="form-control">
                </div>
                <div class="col-md-2 mb-2">
                    <label class="small text-muted mb-0">Hasta</label>
                    <input type="date" name="to" value="{{ $to }}" class="form-control">
                </div>
                <div class="col-md-2 mb-2">
                    <label class="small text-muted mb-0">Caja</label>
                    <select name="cash_register_id" class="form-control">
                        <option value="">Todas</option>
                        @foreach ($registers as $register)
                            <option value="{{ $register->id }}" {{ request('cash_register_id') == $register->id ? 'selected' : '' }}>{{ $register->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2 mb-2">
                    <label class="small text-muted mb-0">Estado</label>
                    <select name="status" class="form-control">
                        <option value="">Todos</option>
                        <option value="completed" {{ request('status') === 'completed' ? 'selected' : '' }}>Completadas</option>
                        <option value="voided" {{ request('status') === 'voided' ? 'selected' : '' }}>Anuladas</option>
                    </select>
                </div>
                <div class="col-md-3 mb-2">
                    <label class="small text-muted mb-0">Buscar</label>
                    <input type="text" name="search" value="{{ $search }}" class="form-control" placeholder="Factura, NCF, cliente, RNC">
                </div>
                <div class="col-md-1 mb-2">
                    <button class="btn btn-primary btn-block"><i class="fas fa-search"></i></button>
                </div>
            </form>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0 list-table">
                    <thead>
                        <tr>
                            <th>Factura</th>
                            <th>NCF</th>
                            <th>Fecha</th>
                            <th>Caja / Cajero</th>
                            <th>Cliente</th>
                            <th>Pago</th>
                            <th class="text-right">Total</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($sales as $sale)
                            <tr class="{{ $sale->is_voided ? 'text-muted' : '' }}">
                                <td class="font-weight-bold">{{ $sale->invoice_number }}</td>
                                <td>
                                    {{ $sale->ncf_number ?? '—' }}
                                    @if ($sale->ecf_status)
                                        @include('sales._ecf-badge', ['status' => $sale->ecf_status])
                                    @endif
                                </td>
                                <td>{{ $sale->created_at->format('d/m/Y h:i A') }}</td>
                                <td>{{ $sale->cashRegister?->name }}<div class="small text-muted">{{ $sale->cashier?->name }}</div></td>
                                <td>{{ $sale->customer_name }}
                                    @if ($sale->customer_document_number)<div class="small text-muted">{{ $sale->customer_document_number }}</div>@endif
                                </td>
                                <td>{{ $sale->payment_summary }}</td>
                                <td class="text-right font-weight-bold">
                                    @if ($sale->is_voided)
                                        <del>RD$ {{ number_format((float) $sale->total, 2) }}</del>
                                        <div><span class="badge badge-danger">Anulada</span></div>
                                    @else
                                        RD$ {{ number_format((float) $sale->total, 2) }}
                                    @endif
                                </td>
                                <td class="text-right text-nowrap">
                                    <a href="{{ route('sales.show', $sale) }}" class="btn btn-sm btn-light" title="Ver"><i class="fas fa-eye"></i></a>
                                    <a href="{{ route('sales.receipt', $sale) }}" target="_blank" class="btn btn-sm btn-light" title="Imprimir"><i class="fas fa-print"></i></a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="text-center text-muted py-4">No hay ventas en este período.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @if ($sales->hasPages())
            <div class="card-footer bg-white">{{ $sales->links() }}</div>
        @endif
    </div>

</div>

@stop

@section('css')
    @include('partials.list-page-styles')
@stop
