@extends('adminlte::page')

@section('title', 'Cuentas por Pagar')

@section('content')

<div class="container-fluid list-page">

    <h1 class="page-title mb-4">Cuentas por Pagar</h1>

    @include('partials.flash')

    <div class="row">
        <div class="col-md-4 mb-3">
            <div class="card stat-card border-left-primary shadow-sm h-100"><div class="card-body">
                <div class="stat-label">Total por pagar</div><div class="stat-value">RD$ {{ number_format($totals['balance'], 2) }}</div>
            </div></div>
        </div>
        <div class="col-md-4 mb-3">
            <div class="card stat-card border-left-danger shadow-sm h-100"><div class="card-body">
                <div class="stat-label">Vencido</div><div class="stat-value text-danger">RD$ {{ number_format($totals['overdue'], 2) }}</div>
            </div></div>
        </div>
        <div class="col-md-4 mb-3">
            <div class="card stat-card border-left-warning shadow-sm h-100"><div class="card-body">
                <div class="stat-label">Vence en 7 días</div><div class="stat-value">RD$ {{ number_format($totals['week'], 2) }}</div>
            </div></div>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0 list-table">
                    <thead>
                        <tr><th>Suplidor</th><th>RNC</th><th class="text-right">Se debe</th><th>Vencimiento más antiguo</th><th></th></tr>
                    </thead>
                    <tbody>
                        @forelse ($suppliers as $supplier)
                            @php($overdue = $supplier->oldest_due && \Carbon\Carbon::parse($supplier->oldest_due)->lt(today()))
                            <tr>
                                <td class="font-weight-bold">{{ $supplier->name }}</td>
                                <td>{{ $supplier->document_number ?? '—' }}</td>
                                <td class="text-right font-weight-bold">{{ number_format($supplier->balance_amount, 2) }}</td>
                                <td class="{{ $overdue ? 'text-danger font-weight-bold' : '' }}">
                                    {{ $supplier->oldest_due ? \Carbon\Carbon::parse($supplier->oldest_due)->format('d/m/Y') : '—' }}
                                    @if ($overdue) <span class="badge badge-danger">Vencido</span> @endif
                                </td>
                                <td class="text-right"><a href="{{ route('payables.show', $supplier) }}" class="btn btn-sm btn-primary">Estado de cuenta / Pagar</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-muted py-4">No hay compras pendientes de pago.</td></tr>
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
