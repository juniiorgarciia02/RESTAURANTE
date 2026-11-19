@extends('adminlte::page')

@section('title', 'Compra ' . $purchase->number)

@section('content')

<div class="container-fluid list-page">

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
        <div>
            <h1 class="page-title mb-0">Compra {{ $purchase->number }}</h1>
            <div class="text-muted">{{ $purchase->purchase_date->format('d/m/Y') }} · registrada por {{ $purchase->user?->name }}</div>
        </div>
        <a href="{{ route('purchases.index') }}" class="btn btn-outline-secondary"><i class="fas fa-arrow-left mr-1"></i> Volver</a>
    </div>

    @include('partials.flash')

    <div class="row">
        <div class="col-lg-8 mb-3">
            <div class="card shadow-sm">
                <div class="card-body p-0">
                    <table class="table mb-0 list-table">
                        <thead>
                            <tr>
                                <th>Producto</th>
                                <th class="text-right">Cantidad</th>
                                <th class="text-right">Costo</th>
                                <th class="text-right">Subtotal</th>
                                <th class="text-right">ITBIS</th>
                                <th class="text-right">Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($purchase->items as $item)
                                <tr>
                                    <td>{{ $item->product?->name }}</td>
                                    <td class="text-right">
                                        @if ($item->unit_name)
                                            {{ rtrim(rtrim(number_format((float) $item->quantity, 3), '0'), '.') }} {{ $item->unit_name }}
                                            <div class="small text-muted">= {{ $item->product ? $item->product->formatQuantity($item->base_quantity) . ' ' . mb_strtolower($item->product->unit_label) : $item->base_quantity }}</div>
                                        @else
                                            {{ $item->product ? $item->product->formatQuantity($item->quantity) : $item->quantity }}
                                        @endif
                                    </td>
                                    <td class="text-right">{{ number_format((float) $item->cost, 2) }}</td>
                                    <td class="text-right">{{ number_format((float) $item->subtotal, 2) }}</td>
                                    <td class="text-right">{{ number_format((float) $item->tax, 2) }} <small class="text-muted">{{ (float) $item->tax_rate }}%</small></td>
                                    <td class="text-right font-weight-bold">{{ number_format((float) $item->total, 2) }}</td>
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
                    <div class="font-weight-bold">{{ $purchase->supplier?->name }}</div>
                    <div class="text-muted">RNC {{ $purchase->supplier?->document_number ?? '—' }}</div>
                    <hr>
                    <div class="d-flex justify-content-between"><span>Factura</span><span>{{ $purchase->supplier_invoice ?? '—' }}</span></div>
                    <div class="d-flex justify-content-between"><span>NCF</span><span>{{ $purchase->supplier_ncf ?? '—' }}</span></div>
                    <div class="d-flex justify-content-between"><span>Vence</span><span>{{ $purchase->due_date?->format('d/m/Y') ?? '—' }}</span></div>
                    <hr>
                    <div class="d-flex justify-content-between"><span>Subtotal</span><span>{{ number_format((float) $purchase->subtotal, 2) }}</span></div>
                    <div class="d-flex justify-content-between"><span>ITBIS</span><span>{{ number_format((float) $purchase->tax, 2) }}</span></div>
                    <div class="d-flex justify-content-between h4 font-weight-bold border-top pt-2 mt-2"><span>Total</span><span>RD$ {{ number_format((float) $purchase->total, 2) }}</span></div>
                    <div class="d-flex justify-content-between"><span>Pagado</span><span>{{ number_format((float) $purchase->paid_amount, 2) }}</span></div>
                    @if ($purchase->notes)<hr><div class="text-muted">{{ $purchase->notes }}</div>@endif
                </div>
            </div>
        </div>
    </div>

</div>

@stop

@section('css')
    @include('partials.list-page-styles')
@stop
