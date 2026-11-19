@extends('adminlte::page')

@section('title', 'Cuentas por Cobrar')

@section('content')

<div class="container-fluid list-page">

    <h1 class="page-title mb-4">Cuentas por Cobrar</h1>

    @include('partials.flash')

    <div class="row">
        <div class="col-md-6 mb-3">
            <div class="card stat-card border-left-primary shadow-sm h-100"><div class="card-body">
                <div class="stat-label">Total por cobrar</div><div class="stat-value">RD$ {{ number_format($totals['balance'], 2) }}</div>
            </div></div>
        </div>
        <div class="col-md-6 mb-3">
            <div class="card stat-card border-left-danger shadow-sm h-100"><div class="card-body">
                <div class="stat-label">Vencido</div><div class="stat-value text-danger">RD$ {{ number_format($totals['overdue'], 2) }}</div>
            </div></div>
        </div>
    </div>

    <div class="card shadow-sm mb-3">
        <div class="card-body">
            <form method="GET" class="search-input-group">
                <i class="fas fa-search"></i>
                <input type="text" name="search" value="{{ $search }}" class="form-control" placeholder="Cliente o documento">
            </form>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0 list-table">
                    <thead>
                        <tr>
                            <th>Cliente</th>
                            <th>Documento</th>
                            <th class="text-right">Límite</th>
                            <th class="text-right">Debe</th>
                            <th>Vencimiento más antiguo</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($customers as $customer)
                            @php($overdue = $customer->oldest_due && \Carbon\Carbon::parse($customer->oldest_due)->lt(today()))
                            <tr>
                                <td class="font-weight-bold">{{ $customer->full_name }}</td>
                                <td>{{ $customer->document_number ?? '—' }}</td>
                                <td class="text-right text-muted">{{ number_format((float) $customer->credit_limit, 2) }}</td>
                                <td class="text-right font-weight-bold">{{ number_format((float) $customer->balance, 2) }}</td>
                                <td class="{{ $overdue ? 'text-danger font-weight-bold' : '' }}">
                                    {{ $customer->oldest_due ? \Carbon\Carbon::parse($customer->oldest_due)->format('d/m/Y') : '—' }}
                                    @if ($overdue) <span class="badge badge-danger">Vencido</span> @endif
                                </td>
                                <td class="text-right">
                                    <a href="{{ route('receivables.show', $customer) }}" class="btn btn-sm btn-primary">Estado de cuenta / Abonar</a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-muted py-4">No hay clientes con saldo pendiente.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if ($customers->hasPages())
            <div class="card-footer bg-white">{{ $customers->links() }}</div>
        @endif
    </div>

</div>

@stop

@section('css')
    @include('partials.list-page-styles')
@stop
