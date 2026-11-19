@extends('adminlte::page')

@section('title', 'Turno #' . $session->id)

@section('content')

<div class="container-fluid list-page">

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
        <div>
            <h1 class="page-title mb-0">{{ $session->cashRegister->name }} — Turno #{{ $session->id }}</h1>
            <div class="text-muted">
                {{ $session->user->name }} ·
                {{ $session->opened_at->format('d/m/Y h:i A') }}
                @if ($session->closed_at)
                    → {{ $session->closed_at->format('d/m/Y h:i A') }}
                @endif
            </div>
        </div>
        <div>
            <a href="{{ route('cash-sessions.print', $session) }}" target="_blank" class="btn btn-outline-secondary">
                <i class="fas fa-print mr-1"></i> {{ $session->status === 'closed' ? 'Imprimir cierre' : 'Corte parcial (X)' }}
            </a>
            <a href="{{ route('cash-sessions.history') }}" class="btn btn-light">Volver</a>
        </div>
    </div>

    @include('partials.flash')

    @include('cash-sessions._summary')

    @if ($session->status === 'closed')
        <div class="card shadow-sm mb-3">
            <div class="card-body d-flex flex-wrap justify-content-around text-center">
                <div><div class="stat-label">Esperado</div><div class="stat-value">RD$ {{ number_format((float) $session->expected_cash, 2) }}</div></div>
                <div><div class="stat-label">Contado</div><div class="stat-value">RD$ {{ number_format((float) $session->counted_cash, 2) }}</div></div>
                <div>
                    <div class="stat-label">Diferencia</div>
                    <div class="stat-value {{ (float) $session->difference < 0 ? 'text-danger' : 'text-success' }}">
                        RD$ {{ number_format((float) $session->difference, 2) }}
                    </div>
                </div>
            </div>
            @if ($session->closing_notes)
                <div class="card-footer bg-white text-muted">Notas: {{ $session->closing_notes }}</div>
            @endif
        </div>
    @endif

    <div class="row">
        <div class="col-lg-6 mb-3">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white"><h6 class="text-uppercase text-muted mb-0">Ventas</h6></div>
                <div class="card-body p-0" style="max-height: 480px; overflow:auto">
                    <table class="table table-sm mb-0 list-table">
                        <thead><tr><th>Factura</th><th>NCF</th><th>Hora</th><th class="text-right">Total</th></tr></thead>
                        <tbody>
                            @forelse ($sales as $sale)
                                <tr class="{{ $sale->is_voided ? 'text-muted' : '' }}">
                                    <td><a href="{{ route('sales.show', $sale) }}">{{ $sale->invoice_number }}</a></td>
                                    <td>{{ $sale->ncf_number ?? '—' }}</td>
                                    <td>{{ $sale->created_at->format('h:i A') }}</td>
                                    <td class="text-right">
                                        @if ($sale->is_voided)
                                            <del>{{ number_format((float) $sale->total, 2) }}</del> <span class="badge badge-danger">Anulada</span>
                                        @else
                                            {{ number_format((float) $sale->total, 2) }}
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-center text-muted py-3">Sin ventas.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-6 mb-3">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white"><h6 class="text-uppercase text-muted mb-0">Movimientos de caja</h6></div>
                <div class="card-body p-0" style="max-height: 480px; overflow:auto">
                    <table class="table table-sm mb-0 list-table">
                        <thead><tr><th>Hora</th><th>Descripción</th><th>Forma</th><th class="text-right">Monto</th></tr></thead>
                        <tbody>
                            @forelse ($movements as $movement)
                                <tr>
                                    <td>{{ $movement->created_at->format('h:i A') }}</td>
                                    <td>{{ $movement->description }}</td>
                                    <td>{{ \App\Models\Sale::PAYMENT_METHODS[$movement->payment_method] ?? $movement->payment_method }}</td>
                                    <td class="text-right {{ $movement->type === 'expense' ? 'text-danger' : 'text-success' }}">
                                        {{ $movement->type === 'expense' ? '-' : '' }}{{ number_format((float) $movement->amount, 2) }}
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-center text-muted py-3">Sin movimientos.</td></tr>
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
@stop

@section('js')
    @include('partials.auto-print')
@stop
