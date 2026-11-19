@extends('adminlte::page')

@section('title', 'Pre-cuentas')

@section('content')

<div class="container-fluid list-page">

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
        <div>
            <h1 class="page-title mb-0">Pre-cuentas</h1>
            <div class="text-muted">Papeles de precios "NO ES FACTURA". No mueven inventario ni caja: solo la factura lo hace.</div>
        </div>
        <form method="GET" class="form-inline">
            <input type="hidden" name="status" value="{{ $status }}">
            <input type="text" name="search" value="{{ $search }}" class="form-control mr-2 mb-2" placeholder="Número o cliente">
            <button class="btn btn-primary mb-2"><i class="fas fa-search"></i></button>
        </form>
    </div>

    @include('partials.flash')

    <div class="row mb-2">
        <div class="col-md-4 mb-2"><div class="card stat-card shadow-sm"><div class="card-body">
            <div class="stat-label">Pendientes vigentes</div><div class="stat-value">{{ number_format($stats['pending']) }}</div>
        </div></div></div>
        <div class="col-md-4 mb-2"><div class="card stat-card shadow-sm"><div class="card-body">
            <div class="stat-label">Emitidas (30 días)</div><div class="stat-value">{{ number_format($stats['total']) }}</div>
        </div></div></div>
        <div class="col-md-4 mb-2"><div class="card stat-card shadow-sm"><div class="card-body">
            <div class="stat-label">Convertidas en venta (30 días)</div>
            <div class="stat-value">{{ $stats['total'] > 0 ? number_format($stats['invoiced'] / $stats['total'] * 100, 0) : 0 }}%</div>
        </div></div></div>
    </div>

    <ul class="nav nav-pills mb-3">
        @foreach (['all' => 'Todas', 'pending' => 'Pendientes', 'invoiced' => 'Facturadas', 'expired' => 'Vencidas', 'voided' => 'Anuladas'] as $key => $label)
            <li class="nav-item"><a class="nav-link {{ $status === $key ? 'active' : '' }}" href="{{ route('quotes.index', ['status' => $key, 'search' => $search]) }}">{{ $label }}</a></li>
        @endforeach
    </ul>

    <div class="card shadow-sm">
        <div class="card-body p-0">
            <table class="table table-hover mb-0 list-table">
                <thead><tr><th>Número</th><th>Fecha</th><th>Cliente</th><th>Emitió</th><th class="text-right">Total</th><th>Válida hasta</th><th>Estado</th><th></th></tr></thead>
                <tbody>
                    @forelse ($quotes as $quote)
                        @php($st = $quote->effective_status)
                        <tr>
                            <td class="font-weight-bold">{{ $quote->number }}</td>
                            <td>{{ $quote->created_at->format('d/m/Y h:i A') }}</td>
                            <td>{{ $quote->customer_name ?: '—' }}</td>
                            <td class="text-muted">{{ $quote->creator?->name }}</td>
                            <td class="text-right">{{ number_format((float) $quote->total, 2) }}</td>
                            <td>{{ $quote->valid_until->format('d/m/Y') }}</td>
                            <td>
                                <span class="badge badge-{{ ['pending' => 'info', 'invoiced' => 'success', 'expired' => 'secondary', 'voided' => 'dark'][$st] }}">{{ $quote->status_label }}</span>
                                @if ($st === 'invoiced' && $quote->sale)
                                    <a href="{{ route('sales.show', $quote->sale) }}" class="small d-block">{{ $quote->sale->invoice_number }}</a>
                                @elseif ($st === 'voided')
                                    <div class="small text-muted">{{ $quote->void_reason }}</div>
                                @endif
                            </td>
                            <td class="text-right text-nowrap">
                                <a href="{{ route('quotes.print', [$quote, 'noprint' => 1]) }}" target="_blank" class="btn btn-sm btn-light" title="Ver / reimprimir"><i class="fas fa-print"></i></a>
                                @if ($st !== 'voided')
                                    <a href="{{ route('quotes.whatsapp', $quote) }}" target="_blank" class="btn btn-sm btn-light text-success js-whatsapp"
                                        data-phone="{{ $quote->customer?->phone }}" title="Enviar por WhatsApp"><i class="fab fa-whatsapp"></i></a>
                                @endif
                                @if ($quote->status === 'pending')
                                    @can('sales.void')
                                        <form method="POST" action="{{ route('quotes.void', $quote) }}" class="d-inline"
                                            onsubmit="const r = prompt('Motivo de la anulación'); if (!r) return false; this.reason.value = r;">
                                            @csrf
                                            <input type="hidden" name="reason">
                                            <button class="btn btn-sm btn-light text-danger" title="Anular"><i class="fas fa-ban"></i></button>
                                        </form>
                                    @endcan
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center text-muted py-4">No hay pre-cuentas.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-3">{{ $quotes->links() }}</div>
</div>

@stop

@section('css')
    @include('partials.list-page-styles')
@stop

@section('js')
<script>
    // Pide el teléfono (trae el del cliente si lo tiene) y abre WhatsApp con la pre-cuenta
    document.querySelectorAll('.js-whatsapp').forEach(link => link.addEventListener('click', (e) => {
        e.preventDefault();
        const phone = prompt('Teléfono de WhatsApp del cliente (vacío para elegir el contacto en WhatsApp):', link.dataset.phone || '');
        if (phone === null) return;
        if (phone.trim() && phone.replace(/\D/g, '').length < 10) { alert('Teléfono incompleto: escriba los 10 dígitos.'); return; }
        window.open(link.href + (phone.trim() ? '?phone=' + encodeURIComponent(phone.trim()) : ''), '_blank');
    }));
</script>
@stop
