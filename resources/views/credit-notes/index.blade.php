@extends('adminlte::page')

@section('title', 'Devoluciones')

@section('content')

<div class="container-fluid list-page">

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
        <div>
            <h1 class="page-title mb-0">Devoluciones</h1>
            <div class="text-muted">Notas de crédito emitidas. Para devolver, abra la venta y presione "Devolver".</div>
        </div>
    </div>

    @include('partials.flash')

    <div class="card shadow-sm mb-3">
        <div class="card-body">
            <form method="GET" class="search-input-group">
                <i class="fas fa-search"></i>
                <input type="text" name="search" value="{{ request('search') }}" class="form-control" placeholder="Número, NCF de la nota o de la factura">
            </form>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0 list-table">
                    <thead>
                        <tr>
                            <th>Número</th>
                            <th>NCF</th>
                            <th>Fecha</th>
                            <th>Factura / NCF modificado</th>
                            <th>Motivo</th>
                            <th>Reembolso</th>
                            <th class="text-right">Total</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($notes as $note)
                            <tr>
                                <td class="font-weight-bold">{{ $note->number }}</td>
                                <td>
                                    {{ $note->ncf_number ?? '—' }}
                                    @if ($note->ecf_status) @include('sales._ecf-badge', ['status' => $note->ecf_status]) @endif
                                </td>
                                <td>{{ $note->created_at->format('d/m/Y h:i A') }}<div class="small text-muted">{{ $note->user?->name }}</div></td>
                                <td>
                                    <a href="{{ route('sales.show', $note->sale) }}">{{ $note->sale->invoice_number }}</a>
                                    <div class="small text-muted">{{ $note->modified_ncf }}</div>
                                </td>
                                <td>{{ $note->reason }}</td>
                                <td>{{ $note->refund_method_label }}</td>
                                <td class="text-right font-weight-bold">{{ number_format((float) $note->total, 2) }}</td>
                                <td class="text-right text-nowrap">
                                    <a href="{{ route('credit-notes.show', $note) }}" class="btn btn-sm btn-light"><i class="fas fa-eye"></i></a>
                                    <a href="{{ route('credit-notes.receipt', $note) }}" target="_blank" class="btn btn-sm btn-light"><i class="fas fa-print"></i></a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="text-center text-muted py-4">No hay devoluciones registradas.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if ($notes->hasPages())
            <div class="card-footer bg-white">{{ $notes->links() }}</div>
        @endif
    </div>

</div>

@stop

@section('css')
    @include('partials.list-page-styles')
@stop
