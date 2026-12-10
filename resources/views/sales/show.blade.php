@extends('adminlte::page')

@section('title', 'Venta ' . $sale->invoice_number)

@section('content')

<div class="container-fluid list-page">

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
        <div>
            <h1 class="page-title mb-0">
                Venta {{ $sale->invoice_number }}
                @if ($sale->is_voided)<span class="badge badge-danger align-middle">ANULADA</span>@endif
            </h1>
            <div class="text-muted">
                {{ $sale->created_at->format('d/m/Y h:i A') }} · {{ $sale->cashRegister?->name }} · {{ $sale->cashier?->name }}
            </div>
        </div>
        <div>
            <a href="{{ route('sales.receipt', $sale) }}" target="_blank" class="btn btn-outline-secondary"><i class="fas fa-print mr-1"></i> Ticket</a>
            <a href="{{ route('sales.receipt.pdf', $sale) }}" target="_blank" class="btn btn-outline-secondary"><i class="fas fa-file-pdf mr-1"></i> PDF</a>
            @if ($sale->is_returnable)
                @can('sales.return')
                    <a href="{{ route('credit-notes.create', $sale) }}" class="btn btn-outline-warning"><i class="fas fa-undo-alt mr-1"></i> Devolver</a>
                @endcan
            @endif
            @if (!$sale->is_voided && $sale->creditNotes->isEmpty())
                @can('sales.void')
                    <button class="btn btn-outline-danger" data-toggle="modal" data-target="#voidModal"><i class="fas fa-ban mr-1"></i> Anular</button>
                @endcan
            @endif
        </div>
    </div>

    @include('partials.flash')

    @if ($sale->is_voided)
        <div class="alert alert-danger">
            Anulada el {{ $sale->voided_at->format('d/m/Y h:i A') }} por {{ $sale->voidedByUser?->name }}.
            Motivo: {{ $sale->void_reason }}
        </div>
    @endif

    <div class="row">
        <div class="col-lg-8 mb-3">
            <div class="card shadow-sm">
                <div class="card-body p-0">
                    <table class="table mb-0 list-table">
                        <thead>
                            <tr>
                                <th>Producto</th>
                                <th class="text-right">Cant.</th>
                                <th class="text-right">Precio</th>
                                <th class="text-right">Desc.</th>
                                <th class="text-right">ITBIS</th>
                                <th class="text-right">Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($sale->items as $item)
                                <tr>
                                    <td>{{ $item->description }}<div class="small text-muted">{{ $item->barcode }}</div></td>
                                    <td class="text-right">{{ $item->formatted_quantity }}</td>
                                    <td class="text-right">{{ number_format((float) $item->unit_price, 2) }}</td>
                                    <td class="text-right">{{ (float) $item->discount > 0 ? number_format((float) $item->discount, 2) : '' }}</td>
                                    <td class="text-right">
                                        {{ number_format((float) $item->tax, 2) }}
                                        <div class="small text-muted">{{ (float) $item->tax_rate > 0 ? (float) $item->tax_rate . '%' : 'Exento' }}</div>
                                    </td>
                                    <td class="text-right font-weight-bold">{{ number_format((float) $item->total, 2) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card shadow-sm mb-3">
                <div class="card-header bg-white"><h6 class="text-uppercase text-muted mb-0">Comprobante</h6></div>
                <div class="card-body">
                    @if ($sale->ncf_number)
                        <div class="h5 mb-1">{{ $sale->ncf_number }}</div>
                        <div class="text-muted">{{ $sale->ncf_type_label }}</div>
                        @if ($sale->ncf_expiration_date)
                            <div class="small text-muted">Válido hasta {{ $sale->ncf_expiration_date->format('d/m/Y') }}</div>
                        @endif
                        @if ($sale->ecf_status)
                            <div class="mt-2">@include('sales._ecf-badge', ['status' => $sale->ecf_status])</div>
                        @endif
                    @else
                        <span class="text-muted">Sin comprobante fiscal</span>
                    @endif
                    <hr>
                    <div class="font-weight-bold">{{ $sale->customer_name }}</div>
                    @if ($sale->customer_document_number)
                        <div class="text-muted">{{ strtoupper((string) $sale->customer_document_type) }} {{ $sale->customer_document_number }}</div>
                    @endif
                </div>
            </div>

            <div class="card shadow-sm mb-3">
                <div class="card-body">
                    <div class="d-flex justify-content-between"><span>Subtotal</span><span>{{ number_format((float) $sale->subtotal, 2) }}</span></div>
                    @if ((float) $sale->discount > 0)
                        <div class="d-flex justify-content-between"><span>Descuentos</span><span>{{ number_format((float) $sale->discount, 2) }}</span></div>
                    @endif
                    @foreach ($sale->taxBreakdown() as $rate => $row)
                        @if ((float) $rate > 0)
                            <div class="d-flex justify-content-between text-muted"><span>ITBIS {{ $rate }}%</span><span>{{ number_format($row['tax'], 2) }}</span></div>
                        @endif
                    @endforeach
                    @if ((float) $sale->service_charge > 0)
                        <div class="d-flex justify-content-between text-muted"><span>Propina legal</span><span>{{ number_format((float) $sale->service_charge, 2) }}</span></div>
                    @endif
                    <div class="d-flex justify-content-between h4 font-weight-bold mt-2 border-top pt-2">
                        <span>Total</span><span>RD$ {{ number_format((float) $sale->total, 2) }}</span>
                    </div>
                    <hr>
                    @foreach ($sale->payments as $payment)
                        <div class="d-flex justify-content-between">
                            <span>{{ $payment->method_label }} @if ($payment->reference)<small class="text-muted">({{ $payment->reference }})</small>@endif</span>
                            <span>{{ number_format((float) $payment->amount, 2) }}</span>
                        </div>
                    @endforeach
                    @if ((float) $sale->change_amount > 0)
                        <div class="d-flex justify-content-between text-muted">
                            <span>Recibido {{ number_format((float) $sale->amount_received, 2) }} · Cambio</span>
                            <span>{{ number_format((float) $sale->change_amount, 2) }}</span>
                        </div>
                    @endif
                    @if ((float) $sale->balance_due > 0)
                        <div class="d-flex justify-content-between text-danger font-weight-bold mt-2">
                            <span>Pendiente de cobro (vence {{ $sale->due_date?->format('d/m/Y') }})</span>
                            <span>{{ number_format((float) $sale->balance_due, 2) }}</span>
                        </div>
                        @can('receivables.manage')
                            @if ($sale->customer_id)
                                <a href="{{ route('receivables.show', $sale->customer_id) }}" class="btn btn-sm btn-outline-primary mt-2">Registrar abono</a>
                            @endif
                        @endcan
                    @endif
                </div>
            </div>

            @if ($sale->creditNotes->isNotEmpty())
                <div class="card shadow-sm mb-3">
                    <div class="card-header bg-white"><h6 class="text-uppercase text-muted mb-0">Devoluciones</h6></div>
                    <div class="card-body p-0">
                        <table class="table table-sm mb-0">
                            @foreach ($sale->creditNotes as $note)
                                <tr>
                                    <td><a href="{{ route('credit-notes.show', $note) }}">{{ $note->number }}</a>
                                        <div class="small text-muted">{{ $note->ncf_number }} · {{ $note->created_at->format('d/m/Y') }}</div></td>
                                    <td class="text-right text-danger">-{{ number_format((float) $note->total, 2) }}</td>
                                </tr>
                            @endforeach
                            <tr class="font-weight-bold">
                                <td>Neto de la factura</td>
                                <td class="text-right">{{ number_format((float) $sale->total - $sale->returned_total, 2) }}</td>
                            </tr>
                        </table>
                    </div>
                </div>
            @endif
        </div>
    </div>

</div>

@can('sales.void')
<div class="modal fade" id="voidModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" action="{{ route('sales.void', $sale) }}" class="modal-content">
            @csrf
            <div class="modal-header"><h5 class="modal-title">Anular {{ $sale->invoice_number }}</h5></div>
            <div class="modal-body">
                <p class="text-muted">
                    Se devolverá el inventario y se registrará la salida de RD$ {{ number_format((float) $sale->total, 2) }} en caja.
                    @if ($sale->ncf_number) El comprobante {{ $sale->ncf_number }} quedará anulado (reporte 608). @endif
                </p>
                @if ($sale->ncf_number)
                    <label>Tipo de anulación (reporte 608)</label>
                    <select name="void_type" class="form-control mb-2">
                        @foreach (\App\Support\Dgii::VOID_TYPES as $code => $label)
                            <option value="{{ $code }}" {{ $code === '04' ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                @endif
                <label>Motivo</label>
                <input type="text" name="reason" class="form-control" minlength="5" maxlength="255" required>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-dismiss="modal">Cancelar</button>
                <button class="btn btn-danger">Anular venta</button>
            </div>
        </form>
    </div>
</div>
@endcan

@stop

@section('css')
    @include('partials.list-page-styles')
@stop
