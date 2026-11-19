@extends('adminlte::page')

@section('title', $customer->exists ? 'Editar Cliente' : 'Nuevo Cliente')

@section('content')

<div class="container-fluid list-page">

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
        <div>
            <h1 class="page-title mb-0">{{ $customer->exists ? 'Editar Cliente' : 'Nuevo Cliente' }}</h1>
            <div class="text-muted">Para facturar con crédito fiscal o vender a crédito</div>
        </div>
        <a href="{{ route('customers.index') }}" class="btn btn-outline-secondary"><i class="fas fa-arrow-left mr-1"></i> Volver</a>
    </div>

    @include('partials.flash', ['hideErrorList' => true])

    <form method="POST" action="{{ $customer->exists ? route('customers.update', $customer) : route('customers.store') }}">
        @csrf
        @if ($customer->exists) @method('PUT') @endif

        <div class="card shadow-sm" style="max-width: 760px;">
            <div class="card-body">
                <div class="form-group">
                    <label>Nombre / Razón social</label>
                    <input type="text" name="full_name" class="form-control text-upper @error('full_name') is-invalid @enderror"
                        value="{{ old('full_name', $customer->full_name) }}" required maxlength="150">
                    @error('full_name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>

                <div class="form-row">
                    <div class="form-group col-md-4">
                        <label>Tipo de documento</label>
                        <select name="document_type" class="form-control">
                            @foreach (\App\Models\Customer::DOCUMENT_TYPES as $key => $label)
                                <option value="{{ $key }}" {{ old('document_type', $customer->document_type) === $key ? 'selected' : '' }}>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group col-md-8">
                        <label>Número</label>
                        <input type="text" name="document_number" class="form-control @error('document_number') is-invalid @enderror"
                            value="{{ old('document_number', $customer->document_number) }}" maxlength="20"
                            data-mask="doc" data-doc-type-from="select[name=document_type]" placeholder="001-0000000-1 / 1-31-12345-6">
                        @error('document_number') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group col-md-6">
                        <label>Teléfono</label>
                        <input type="tel" name="phone" class="form-control @error('phone') is-invalid @enderror" value="{{ old('phone', $customer->phone) }}"
                            maxlength="12" data-mask="phone" placeholder="809-555-1234">
                        @error('phone') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="form-group col-md-6">
                        <label>Correo</label>
                        <input type="email" name="email" class="form-control @error('email') is-invalid @enderror" value="{{ old('email', $customer->email) }}" maxlength="150">
                        @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                </div>

                <div class="form-group">
                    <label>Dirección</label>
                    <input type="text" name="address" class="form-control text-upper" value="{{ old('address', $customer->address) }}" maxlength="500">
                </div>

                <div class="bg-light rounded p-3 mb-3">
                    <div class="font-weight-bold mb-2"><i class="fas fa-hand-holding-usd mr-1"></i> Crédito</div>
                    <div class="form-row">
                        <div class="form-group col-md-6 mb-0">
                            <label>Límite de crédito (RD$)</label>
                            <input type="number" step="0.01" min="0" max="99999999" name="credit_limit" class="form-control @error('credit_limit') is-invalid @enderror"
                                value="{{ old('credit_limit', (float) $customer->credit_limit) }}">
                            <small class="text-muted">0 = no se le vende a crédito.</small>
                        </div>
                        <div class="form-group col-md-6 mb-0">
                            <label>Días para pagar</label>
                            <input type="number" min="0" max="365" name="credit_days" class="form-control"
                                value="{{ old('credit_days', $customer->credit_days ?? 30) }}">
                        </div>
                    </div>
                    @if ($customer->exists && (float) $customer->credit_limit > 0)
                        <div class="small mt-2">Debe actualmente: <strong>RD$ {{ number_format($customer->balance(), 2) }}</strong></div>
                    @endif
                    <div class="custom-control custom-switch mt-3">
                        <input type="checkbox" class="custom-control-input" id="wholesale" name="wholesale" value="1"
                            {{ old('wholesale', $customer->wholesale) ? 'checked' : '' }}>
                        <label class="custom-control-label" for="wholesale">Cliente mayorista <small class="text-muted">(colmados, negocios: se le cobra el precio por mayor)</small></label>
                    </div>
                </div>

                <div class="form-group">
                    <label>Notas</label>
                    <textarea name="notes" class="form-control text-upper" rows="2" maxlength="1000">{{ old('notes', $customer->notes) }}</textarea>
                </div>

                <div class="custom-control custom-switch">
                    <input type="checkbox" class="custom-control-input" id="active" name="active" value="1" {{ old('active', $customer->active ?? true) ? 'checked' : '' }}>
                    <label class="custom-control-label" for="active">Activo</label>
                </div>
            </div>
            <div class="card-footer bg-white d-flex justify-content-between">
                <a href="{{ route('customers.index') }}" class="btn btn-light">Cancelar</a>
                <button class="btn btn-primary"><i class="fas fa-save mr-1"></i> Guardar</button>
            </div>
        </div>
    </form>

</div>

@stop

@section('css')
    @include('partials.list-page-styles')
@stop
