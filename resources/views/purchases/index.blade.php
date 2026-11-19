@extends('adminlte::page')

@section('title', 'Compras')

@section('content')

<div class="container-fluid list-page">

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
        <h1 class="page-title mb-0">Compras</h1>
        <a href="{{ route('purchases.create') }}" class="btn btn-primary"><i class="fas fa-plus mr-1"></i> Registrar Compra</a>
    </div>

    @include('partials.flash')

    <div class="card shadow-sm mb-3">
        <div class="card-body">
            <form method="GET" class="form-row">
                <div class="col-md-5 mb-2">
                    <select name="supplier_id" class="form-control" onchange="this.form.submit()">
                        <option value="">Todos los suplidores</option>
                        @foreach ($suppliers as $supplier)
                            <option value="{{ $supplier->id }}" {{ request('supplier_id') == $supplier->id ? 'selected' : '' }}>{{ $supplier->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3 mb-2">
                    <select name="payment_status" class="form-control" onchange="this.form.submit()">
                        <option value="">Todos los estados</option>
                        <option value="pending" {{ request('payment_status') === 'pending' ? 'selected' : '' }}>Pendientes de pago</option>
                        <option value="partial" {{ request('payment_status') === 'partial' ? 'selected' : '' }}>Abonadas</option>
                        <option value="paid" {{ request('payment_status') === 'paid' ? 'selected' : '' }}>Pagadas</option>
                    </select>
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
                            <th>Número</th>
                            <th>Fecha</th>
                            <th>Suplidor</th>
                            <th>Factura / NCF</th>
                            <th class="text-right">ITBIS</th>
                            <th class="text-right">Total</th>
                            <th class="text-center">Pago</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($purchases as $purchase)
                            <tr>
                                <td class="font-weight-bold">{{ $purchase->number }}</td>
                                <td>{{ $purchase->purchase_date->format('d/m/Y') }}</td>
                                <td>{{ $purchase->supplier?->name ?? '—' }}</td>
                                <td>{{ $purchase->supplier_invoice }}<div class="small text-muted">{{ $purchase->supplier_ncf }}</div></td>
                                <td class="text-right">{{ number_format((float) $purchase->tax, 2) }}</td>
                                <td class="text-right font-weight-bold">{{ number_format((float) $purchase->total, 2) }}</td>
                                <td class="text-center">
                                    @php($st = ['pending' => ['warning', 'Pendiente'], 'partial' => ['info', 'Abonada'], 'paid' => ['success', 'Pagada']][$purchase->payment_status])
                                    <span class="badge badge-{{ $st[0] }}">{{ $st[1] }}</span>
                                    @if ($purchase->payment_status !== 'paid' && $purchase->due_date)
                                        <div class="small {{ $purchase->due_date->isPast() ? 'text-danger' : 'text-muted' }}">vence {{ $purchase->due_date->format('d/m/Y') }}</div>
                                    @endif
                                </td>
                                <td class="text-right"><a href="{{ route('purchases.show', $purchase) }}" class="btn btn-sm btn-light"><i class="fas fa-eye"></i></a></td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="text-center text-muted py-4">No hay compras registradas.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if ($purchases->hasPages())
            <div class="card-footer bg-white">{{ $purchases->links() }}</div>
        @endif
    </div>

</div>

@stop

@section('css')
    @include('partials.list-page-styles')
@stop
