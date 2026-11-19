@extends('adminlte::page')

@section('title', 'Nuevo Gasto')

@section('content')

<div class="container-fluid list-page">

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
        <div>
            <h1 class="page-title mb-0">Nuevo Gasto</h1>
            <div class="text-muted">Registra un gasto operativo</div>
        </div>

        <a href="{{ route('expenses.index') }}" class="btn btn-outline-secondary">
            <i class="fas fa-arrow-left mr-1"></i> Volver
        </a>
    </div>

    @include('partials.flash')

    <form method="POST" action="{{ route('expenses.store') }}">
        @csrf

        <div class="card shadow-sm" style="max-width: 600px;">
            <div class="card-body">
                <div class="form-row">
                    <div class="form-group col-md-7">
                        <label>Categoría</label>
                        <select name="expense_category_id" class="form-control" required>
                            <option value="">Seleccione</option>
                            @foreach ($categories as $category)
                                <option value="{{ $category->id }}" {{ old('expense_category_id') == $category->id ? 'selected' : '' }}>
                                    {{ $category->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group col-md-5">
                        <label>Fecha</label>
                        <input type="date" name="expense_date" class="form-control" value="{{ old('expense_date', now()->toDateString()) }}" max="{{ now()->toDateString() }}">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group col-md-6">
                        <label>Monto total</label>
                        <input type="number" step="0.01" min="0.01" name="amount" class="form-control" value="{{ old('amount') }}" required>
                    </div>
                    <div class="form-group col-md-6">
                        <label>ITBIS incluido <span class="text-muted font-weight-normal">(si aplica)</span></label>
                        <input type="number" step="0.01" min="0" name="tax" class="form-control" value="{{ old('tax', 0) }}">
                    </div>
                </div>

                <details class="mb-3" {{ old('ncf') || old('issue_b13') || old('itbis_withheld') || old('isr_withheld') ? 'open' : '' }}>
                    <summary class="font-weight-bold text-primary" style="cursor:pointer">Comprobante fiscal del suplidor (para el 606)</summary>
                    <div class="pt-2">
                        <div class="form-row">
                            <div class="form-group col-md-7">
                                <label>Suplidor</label>
                                <input type="text" name="supplier_name" class="form-control" value="{{ old('supplier_name') }}" maxlength="150" placeholder="Ej. EDESUR">
                            </div>
                            <div class="form-group col-md-5">
                                <label>RNC / Cédula</label>
                                <input type="text" name="supplier_document_number" class="form-control" value="{{ old('supplier_document_number') }}" maxlength="13">
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="form-group col-md-5">
                                <label>NCF</label>
                                <input type="text" name="ncf" class="form-control text-uppercase" value="{{ old('ncf') }}" maxlength="13" placeholder="B0100000001">
                            </div>
                            <div class="form-group col-md-7">
                                <label>Tipo de gasto</label>
                                <select name="expense_type" class="form-control">
                                    @foreach (\App\Support\Dgii::EXPENSE_TYPES as $code => $label)
                                        <option value="{{ $code }}" {{ old('expense_type', '02') === $code ? 'selected' : '' }}>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        @php($b13Type = \App\Models\NcfSequence::minorExpenseType(\App\Models\CompanySetting::current()))
                        @if ($b13Type)
                            <div class="custom-control custom-switch mb-3">
                                <input type="checkbox" class="custom-control-input" id="issue_b13" name="issue_b13" value="1" {{ old('issue_b13') ? 'checked' : '' }}>
                                <label class="custom-control-label" for="issue_b13">
                                    Gasto menor sin comprobante: el supermercado emite el <strong>{{ $b13Type }}</strong>
                                    <small class="text-muted">(pasajes, parqueos, compras menores; deje el NCF vacío)</small>
                                </label>
                            </div>
                        @endif
                        <div class="form-row">
                            <div class="form-group col-md-3">
                                <label class="small">ITBIS retenido</label>
                                <input type="number" step="0.01" min="0" name="itbis_withheld" class="form-control form-control-sm" value="{{ old('itbis_withheld') }}">
                            </div>
                            <div class="form-group col-md-3">
                                <label class="small">ISR retenido</label>
                                <input type="number" step="0.01" min="0" name="isr_withheld" class="form-control form-control-sm" value="{{ old('isr_withheld') }}">
                            </div>
                            <div class="form-group col-md-6">
                                <label class="small">Tipo de retención ISR</label>
                                <select name="isr_withholding_type" class="form-control form-control-sm">
                                    <option value="">—</option>
                                    @foreach (\App\Support\Dgii::ISR_WITHHOLDING_TYPES as $code => $label)
                                        <option value="{{ $code }}" {{ old('isr_withholding_type') === $code ? 'selected' : '' }}>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="form-group mb-0">
                            <label>Forma de pago <span class="text-muted font-weight-normal">(si no se paga de caja)</span></label>
                            <select name="payment_method" class="form-control">
                                @foreach (['transfer' => 'Transferencia', 'check' => 'Cheque', 'card' => 'Tarjeta', 'cash' => 'Efectivo (fuera de caja)'] as $key => $label)
                                    <option value="{{ $key }}" {{ old('payment_method', 'transfer') === $key ? 'selected' : '' }}>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </details>

                <div class="form-group">
                    <label>Descripción</label>
                    <textarea name="description" class="form-control" rows="2" maxlength="500">{{ old('description') }}</textarea>
                </div>

                <div class="custom-control custom-switch">
                    <input type="checkbox" class="custom-control-input" id="paid_from_cash" name="paid_from_cash" value="1"
                        {{ old('paid_from_cash', $session ? 1 : 0) ? 'checked' : '' }} {{ $session ? '' : 'disabled' }}>
                    <label class="custom-control-label" for="paid_from_cash">
                        Pagado con efectivo de la caja
                        @if ($session)
                            <span class="text-muted">({{ $session->cashRegister->name }}, turno #{{ $session->id }})</span>
                        @else
                            <span class="text-muted">(no tiene turno abierto)</span>
                        @endif
                    </label>
                </div>
            </div>

            <div class="card-footer bg-white text-right">
                <a href="{{ route('expenses.index') }}" class="btn btn-outline-secondary">Cancelar</a>
                <button class="btn btn-danger px-4"><i class="fas fa-save mr-1"></i> Guardar Gasto</button>
            </div>
        </div>
    </form>

</div>

@stop

@section('css')
    @include('partials.list-page-styles')
@stop
