@extends('adminlte::page')

@section('title', 'Gastos')

@section('content')

<div class="container-fluid list-page">

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
        <div>
            <h1 class="page-title mb-0">Gastos</h1>
            <div class="text-muted">{{ $expenses->total() }} gasto(s) registrado(s)</div>
        </div>

        <a href="{{ route('expenses.create') }}" class="btn btn-primary">
            <i class="fas fa-plus mr-1"></i> Nuevo Gasto
        </a>
    </div>

    @include('partials.flash')

    <div class="row">
        <div class="col-md-6 mb-3">
            <div class="card stat-card border-left-danger shadow-sm h-100">
                <div class="card-body d-flex align-items-center justify-content-between">
                    <div>
                        <div class="stat-label">Total Gastado</div>
                        <div class="stat-value">RD$ {{ number_format($totalAmount, 2) }}</div>
                    </div>
                    <div class="stat-icon bg-danger-soft text-danger">
                        <i class="fas fa-money-bill-wave"></i>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-md-6 mb-3">
            <div class="card stat-card border-left-primary shadow-sm h-100">
                <div class="card-body d-flex align-items-center justify-content-between">
                    <div>
                        <div class="stat-label">Registros</div>
                        <div class="stat-value">{{ number_format($expenses->total()) }}</div>
                    </div>
                    <div class="stat-icon bg-primary-soft text-primary">
                        <i class="fas fa-receipt"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0 list-table">
                    <thead>
                        <tr>
                            <th>Categoría</th>
                            <th class="text-right">Monto</th>
                            <th>Descripción</th>
                            <th>Fecha</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($expenses as $expense)
                            <tr>
                                <td>
                                    <span class="badge badge-light border">{{ $expense->category->name ?? '—' }}</span>
                                </td>
                                <td class="text-right font-weight-bold text-danger">
                                    RD$ {{ number_format($expense->amount, 2) }}
                                </td>
                                <td>{{ $expense->description ?: '—' }}</td>
                                <td class="text-muted">{{ $expense->created_at->format('d/m/Y h:i A') }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="text-center text-muted py-4">
                                    No hay gastos registrados.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @if ($expenses->hasPages())
            <div class="card-footer bg-white">
                {{ $expenses->links() }}
            </div>
        @endif
    </div>

</div>

@stop

@section('css')
    @include('partials.list-page-styles')
@stop
