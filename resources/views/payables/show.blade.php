@extends('adminlte::page')

@section('title', 'Cuenta - ' . $supplier->name)

@section('content')

<div class="container-fluid list-page">

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
        <div>
            <h1 class="page-title mb-0">{{ $supplier->name }}</h1>
            <div class="text-muted">RNC {{ $supplier->document_number ?? '—' }} · Crédito {{ $supplier->credit_days }} días</div>
        </div>
        <div>
            <button onclick="window.print()" class="btn btn-outline-secondary"><i class="fas fa-print mr-1"></i> Imprimir</button>
            <a href="{{ route('payables.index') }}" class="btn btn-light">Volver</a>
        </div>
    </div>

    @include('partials.flash')

    <div class="row">
        <div class="col-lg-8 mb-3">
            <div class="card shadow-sm mb-3">
                <div class="card-header bg-white d-flex justify-content-between">
                    <h6 class="text-uppercase text-muted mb-0">Compras pendientes</h6>
                    <span class="font-weight-bold">Se debe: RD$ {{ number_format($balance, 2) }}</span>
                </div>
                <div class="card-body p-0">
                    <table class="table mb-0 list-table">
                        <thead><tr><th>Compra</th><th>Factura / NCF</th><th>Fecha</th><th>Vence</th><th class="text-right">Total</th><th class="text-right">Pagado</th><th class="text-right">Pendiente</th></tr></thead>
                        <tbody>
                            @forelse ($pending as $purchase)
                                <tr>
                                    <td><a href="{{ route('purchases.show', $purchase) }}">{{ $purchase->number }}</a></td>
                                    <td>{{ $purchase->supplier_invoice }}<div class="small text-muted">{{ $purchase->supplier_ncf }}</div></td>
                                    <td>{{ $purchase->purchase_date->format('d/m/Y') }}</td>
                                    <td class="{{ $purchase->due_date && $purchase->due_date->lt(today()) ? 'text-danger font-weight-bold' : '' }}">{{ $purchase->due_date?->format('d/m/Y') }}</td>
                                    <td class="text-right">{{ number_format((float) $purchase->total, 2) }}
                                        @if ((float) $purchase->itbis_withheld + (float) $purchase->isr_withheld > 0)
                                            <div class="small text-muted">Retenido: {{ number_format((float) $purchase->itbis_withheld + (float) $purchase->isr_withheld, 2) }}</div>
                                        @endif
                                    </td>
                                    <td class="text-right text-muted">{{ number_format((float) $purchase->paid_amount, 2) }}</td>
                                    <td class="text-right font-weight-bold">{{ number_format($purchase->balance, 2) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="text-center text-muted py-4">No hay compras pendientes.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="card shadow-sm">
                <div class="card-header bg-white"><h6 class="text-uppercase text-muted mb-0">Pagos recientes</h6></div>
                <div class="card-body p-0">
                    <table class="table table-sm mb-0 list-table">
                        <thead><tr><th>Pago</th><th>Fecha</th><th>Forma</th><th>Aplicado a</th><th class="text-right">Monto</th></tr></thead>
                        <tbody>
                            @forelse ($payments as $payment)
                                <tr>
                                    <td>{{ $payment->number }}</td>
                                    <td>{{ $payment->payment_date->format('d/m/Y') }}</td>
                                    <td>{{ $payment->method_label }} {{ $payment->reference ? '#' . $payment->reference : '' }}</td>
                                    <td class="small">{{ $payment->allocations->map(fn ($a) => $a->purchase->number)->implode(', ') }}</td>
                                    <td class="text-right">{{ number_format((float) $payment->amount, 2) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-center text-muted py-3">Sin pagos registrados.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            @if ($balance > 0)
                <div class="card shadow-sm">
                    <div class="card-header bg-white"><h6 class="text-uppercase text-muted mb-0">Registrar pago</h6></div>
                    <div class="card-body">
                        <form method="POST" action="{{ route('payables.store', $supplier) }}">
                            @csrf
                            <div class="form-group">
                                <label>Monto</label>
                                <div class="input-group">
                                    <input type="number" step="0.01" min="0.01" max="{{ $balance }}" name="amount" class="form-control form-control-lg" value="{{ old('amount') }}" required>
                                    <div class="input-group-append">
                                        <button type="button" class="btn btn-outline-secondary" onclick="this.closest('.input-group').querySelector('input').value='{{ $balance }}'">Todo</button>
                                    </div>
                                </div>
                            </div>
                            <div class="form-group">
                                <label>Aplicar primero a</label>
                                <select name="purchase_id" class="form-control">
                                    <option value="">Las compras más antiguas</option>
                                    @foreach ($pending as $purchase)
                                        <option value="{{ $purchase->id }}">{{ $purchase->number }} (RD$ {{ number_format($purchase->balance, 2) }})</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="form-row">
                                <div class="form-group col-6">
                                    <label>Forma de pago</label>
                                    <select name="method" class="form-control">
                                        @foreach (\App\Models\SupplierPayment::METHODS as $key => $label)
                                            <option value="{{ $key }}" {{ old('method') === $key ? 'selected' : '' }}>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="form-group col-6">
                                    <label>Fecha</label>
                                    <input type="date" name="payment_date" class="form-control" value="{{ old('payment_date', now()->toDateString()) }}" max="{{ now()->toDateString() }}" required>
                                </div>
                            </div>
                            <div class="form-group">
                                <label>Referencia (No. cheque / transferencia)</label>
                                <input type="text" name="reference" maxlength="50" class="form-control" value="{{ old('reference') }}">
                            </div>
                            <div class="form-group">
                                <label>Notas</label>
                                <input type="text" name="notes" maxlength="500" class="form-control" value="{{ old('notes') }}">
                            </div>
                            <button class="btn btn-success btn-block"><i class="fas fa-check mr-1"></i> Registrar pago</button>
                            <small class="text-muted d-block mt-2">"Efectivo (de caja)" sale de su turno abierto.</small>
                        </form>
                    </div>
                </div>
            @endif
        </div>
    </div>

</div>

@stop

@section('css')
    @include('partials.list-page-styles')
@stop
