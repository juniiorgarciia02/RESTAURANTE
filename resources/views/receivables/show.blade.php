@extends('adminlte::page')

@section('title', 'Estado de cuenta - ' . $customer->full_name)

@section('content')

<div class="container-fluid list-page">

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
        <div>
            <h1 class="page-title mb-0">{{ $customer->full_name }}</h1>
            <div class="text-muted">
                {{ $customer->document_number ? strtoupper((string) $customer->document_type) . ' ' . $customer->document_number . ' · ' : '' }}
                Límite RD$ {{ number_format((float) $customer->credit_limit, 2) }} · {{ $customer->credit_days }} días
            </div>
        </div>
        <div>
            <a href="{{ route('receivables.statement', $customer) }}" class="btn btn-outline-primary" target="_blank"><i class="fas fa-file-invoice mr-1"></i> Estado de cuenta</a>
            <button onclick="window.print()" class="btn btn-outline-secondary"><i class="fas fa-print mr-1"></i> Imprimir</button>
            <a href="{{ route('receivables.index') }}" class="btn btn-light">Volver</a>
        </div>
    </div>

    @include('partials.flash')

    <div class="row">
        <div class="col-lg-8 mb-3">
            <div class="card shadow-sm mb-3">
                <div class="card-header bg-white d-flex justify-content-between">
                    <h6 class="text-uppercase text-muted mb-0">Facturas pendientes</h6>
                    <span class="font-weight-bold">Debe: RD$ {{ number_format($balance, 2) }}</span>
                </div>
                <div class="card-body p-0">
                    <table class="table mb-0 list-table">
                        <thead><tr><th>Factura</th><th>NCF</th><th>Fecha</th><th>Vence</th><th class="text-right">Total</th><th class="text-right">Pendiente</th></tr></thead>
                        <tbody>
                            @forelse ($pending as $sale)
                                <tr>
                                    <td><a href="{{ route('sales.show', $sale) }}">{{ $sale->invoice_number }}</a></td>
                                    <td>{{ $sale->ncf_number ?? '—' }}</td>
                                    <td>{{ $sale->created_at->format('d/m/Y') }}</td>
                                    <td class="{{ $sale->due_date && $sale->due_date->lt(today()) ? 'text-danger font-weight-bold' : '' }}">{{ $sale->due_date?->format('d/m/Y') }}</td>
                                    <td class="text-right">{{ number_format((float) $sale->total, 2) }}</td>
                                    <td class="text-right font-weight-bold">{{ number_format((float) $sale->balance_due, 2) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="text-center text-muted py-4">El cliente no tiene facturas pendientes.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="card shadow-sm">
                <div class="card-header bg-white"><h6 class="text-uppercase text-muted mb-0">Abonos recientes</h6></div>
                <div class="card-body p-0">
                    <table class="table table-sm mb-0 list-table">
                        <thead><tr><th>Recibo</th><th>Fecha</th><th>Forma</th><th>Aplicado a</th><th class="text-right">Monto</th><th></th></tr></thead>
                        <tbody>
                            @forelse ($payments as $payment)
                                <tr>
                                    <td>{{ $payment->number }}</td>
                                    <td>{{ $payment->created_at->format('d/m/Y h:i A') }}</td>
                                    <td>{{ $payment->method_label }} {{ $payment->reference ? '#' . $payment->reference : '' }}</td>
                                    <td class="small">{{ $payment->allocations->map(fn ($a) => $a->sale->invoice_number)->implode(', ') }}</td>
                                    <td class="text-right">{{ number_format((float) $payment->amount, 2) }}</td>
                                    <td class="text-right"><a href="{{ route('receivables.receipt', $payment) }}" target="_blank" class="btn btn-sm btn-light"><i class="fas fa-print"></i></a></td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="text-center text-muted py-3">Sin abonos.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            @if ($balance > 0)
                <div class="card shadow-sm">
                    <div class="card-header bg-white"><h6 class="text-uppercase text-muted mb-0">Registrar abono</h6></div>
                    <div class="card-body">
                        <form method="POST" action="{{ route('receivables.store', $customer) }}">
                            @csrf
                            <div class="form-group">
                                <label>Monto</label>
                                <div class="input-group">
                                    <input type="number" step="0.01" min="0.01" max="{{ $balance }}" name="amount" class="form-control form-control-lg"
                                        value="{{ old('amount') }}" required>
                                    <div class="input-group-append">
                                        <button type="button" class="btn btn-outline-secondary" onclick="this.closest('.input-group').querySelector('input').value='{{ $balance }}'">Todo</button>
                                    </div>
                                </div>
                            </div>
                            <div class="form-group">
                                <label>Aplicar primero a</label>
                                <select name="sale_id" class="form-control">
                                    <option value="">Las facturas más antiguas</option>
                                    @foreach ($pending as $sale)
                                        <option value="{{ $sale->id }}">{{ $sale->invoice_number }} (RD$ {{ number_format((float) $sale->balance_due, 2) }})</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="form-row">
                                <div class="form-group col-6">
                                    <label>Forma de pago</label>
                                    <select name="method" class="form-control">
                                        @foreach (\App\Models\CustomerPayment::METHODS as $key => $label)
                                            <option value="{{ $key }}" {{ old('method') === $key ? 'selected' : '' }}>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="form-group col-6">
                                    <label>Referencia</label>
                                    <input type="text" name="reference" maxlength="50" class="form-control" value="{{ old('reference') }}">
                                </div>
                            </div>
                            <div class="form-group">
                                <label>Notas</label>
                                <input type="text" name="notes" maxlength="500" class="form-control" value="{{ old('notes') }}">
                            </div>
                            <button class="btn btn-success btn-block"><i class="fas fa-check mr-1"></i> Registrar abono</button>
                            <small class="text-muted d-block mt-2">El efectivo entra a su turno de caja abierto.</small>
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

@section('js')
    @include('partials.auto-print')
@stop
