@extends('adminlte::page')

@section('title', $supplier->exists ? 'Editar Suplidor' : 'Nuevo Suplidor')

@section('content')

<div class="container-fluid list-page">

    <h1 class="page-title mb-4">{{ $supplier->exists ? 'Editar Suplidor' : 'Nuevo Suplidor' }}</h1>

    @include('partials.flash', ['hideErrorList' => true])

    <form method="POST" action="{{ $supplier->exists ? route('suppliers.update', $supplier) : route('suppliers.store') }}">
        @csrf
        @if ($supplier->exists) @method('PUT') @endif

        <div class="card shadow-sm" style="max-width: 760px;">
            <div class="card-body">
                <div class="form-group">
                    <label>Nombre / Razón social</label>
                    <input type="text" name="name" class="form-control text-upper @error('name') is-invalid @enderror" value="{{ old('name', $supplier->name) }}" required maxlength="150">
                    @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>

                <div class="form-row">
                    <div class="form-group col-md-4">
                        <label>Tipo de documento</label>
                        <select name="document_type" class="form-control">
                            <option value="rnc" {{ old('document_type', $supplier->document_type) === 'rnc' ? 'selected' : '' }}>RNC</option>
                            <option value="cedula" {{ old('document_type', $supplier->document_type) === 'cedula' ? 'selected' : '' }}>Cédula</option>
                        </select>
                    </div>
                    <div class="form-group col-md-8">
                        <label>Número <span class="text-muted font-weight-normal">(necesario para el reporte 606)</span></label>
                        <input type="text" name="document_number" maxlength="13" class="form-control @error('document_number') is-invalid @enderror"
                            value="{{ old('document_number', $supplier->document_number) }}"
                            data-mask="doc" data-doc-type-from="select[name=document_type]" placeholder="1-31-12345-6">
                        @error('document_number') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group col-md-6">
                        <label>Persona de contacto</label>
                        <input type="text" name="contact_name" class="form-control text-upper" value="{{ old('contact_name', $supplier->contact_name) }}" maxlength="150">
                    </div>
                    <div class="form-group col-md-6">
                        <label>Teléfono</label>
                        <input type="tel" name="phone" class="form-control @error('phone') is-invalid @enderror" value="{{ old('phone', $supplier->phone) }}"
                            maxlength="12" data-mask="phone" placeholder="809-555-1234">
                        @error('phone') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group col-md-8">
                        <label>Correo</label>
                        <input type="email" name="email" class="form-control @error('email') is-invalid @enderror" value="{{ old('email', $supplier->email) }}" maxlength="150">
                        @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="form-group col-md-4">
                        <label>Días de crédito</label>
                        <input type="number" min="0" max="365" name="credit_days" class="form-control" value="{{ old('credit_days', $supplier->credit_days ?? 0) }}">
                    </div>
                </div>

                <div class="form-group">
                    <label>Dirección</label>
                    <input type="text" name="address" class="form-control text-upper" value="{{ old('address', $supplier->address) }}" maxlength="500">
                </div>

                <div class="form-group">
                    <label>Notas</label>
                    <textarea name="notes" rows="2" class="form-control text-upper" maxlength="1000">{{ old('notes', $supplier->notes) }}</textarea>
                </div>

                <div class="custom-control custom-switch">
                    <input type="checkbox" class="custom-control-input" id="active" name="active" value="1" {{ old('active', $supplier->active) ? 'checked' : '' }}>
                    <label class="custom-control-label" for="active">Activo</label>
                </div>
            </div>
            <div class="card-footer bg-white d-flex justify-content-between">
                <a href="{{ route('suppliers.index') }}" class="btn btn-light">Cancelar</a>
                <button class="btn btn-primary"><i class="fas fa-save mr-1"></i> Guardar</button>
            </div>
        </div>
    </form>

</div>

@stop

@section('css')
    @include('partials.list-page-styles')
@stop
