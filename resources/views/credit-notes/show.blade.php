@extends('adminlte::page')

@section('title', 'Devolución ' . $note->number)

@section('content')

<div class="container-fluid list-page">

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
        <div>
            <h1 class="page-title mb-0">Devolución {{ $note->number }}</h1>
            <div class="text-muted">{{ $note->created_at->format('d/m/Y h:i A') }} · {{ $note->user?->name }}</div>
        </div>
        <div>
            <a href="{{ route('credit-notes.receipt', $note) }}" target="_blank" class="btn btn-outline-secondary"><i class="fas fa-print mr-1"></i> Imprimir</a>
            <a href="{{ route('sales.show', $note->sale) }}" class="btn btn-light">Ver factura</a>
        </div>
    </div>

    @include('partials.flash')

    <div class="row">
        <div class="col-lg-8 mb-3">
            <div class="card shadow-sm">
                <div class="card-body p-0">
                    <table class="table mb-0 list-table">
                        <thead>
                            <tr><th>Producto</th><th class="text-right">Cantidad</th><th class="text-right">ITBIS</th><th class="text-right">Total</th><th class="text-center">Inventario</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($note->items as $item)
                                <tr>
                                    <td>{{ $item->description }}</td>
                                    <td class="text-right">{{ $item->formatted_quantity }}</td>
                                    <td class="text-right">{{ number_format((float) $item->tax, 2) }}</td>
                                    <td class="text-right font-weight-bold">{{ number_format((float) $item->total, 2) }}</td>
                                    <td class="text-center">
                                        @if ($item->restocked)
                                            <span class="badge badge-success">Repuesto</span>
                                        @else
                                            <span class="badge badge-secondary">Merma</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="card shadow-sm">
                <div class="card-body">
                    @if ($note->ncf_number)
                        <div class="h5 mb-0">{{ $note->ncf_number }}</div>
                        <div class="text-muted">{{ $note->ncf_type_label }}</div>
                        <div class="small">Modifica: {{ $note->modified_ncf }}</div>
                        @if ($note->ecf_status)<div class="mt-1">@include('sales._ecf-badge', ['status' => $note->ecf_status])</div>@endif
                        <hr>
                    @endif
                    <div><strong>Factura:</strong> {{ $note->sale->invoice_number }}</div>
                    <div><strong>Cliente:</strong> {{ $note->sale->customer_name }}</div>
                    <div><strong>Motivo:</strong> {{ $note->reason }}</div>
                    <div><strong>Reembolso:</strong> {{ $note->refund_method_label }}</div>
                    <hr>
                    <div class="d-flex justify-content-between"><span>Subtotal</span><span>{{ number_format((float) $note->subtotal, 2) }}</span></div>
                    <div class="d-flex justify-content-between"><span>ITBIS</span><span>{{ number_format((float) $note->tax, 2) }}</span></div>
                    <div class="d-flex justify-content-between h4 font-weight-bold border-top pt-2 mt-2"><span>Total</span><span>RD$ {{ number_format((float) $note->total, 2) }}</span></div>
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
