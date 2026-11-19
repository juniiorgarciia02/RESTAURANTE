@extends('adminlte::page')

@section('title', $register->exists ? 'Editar Caja' : 'Nueva Caja')

@section('content')

<div class="container-fluid list-page">

    <h1 class="page-title mb-4">{{ $register->exists ? 'Editar Caja' : 'Nueva Caja' }}</h1>

    @include('partials.flash')

    <div class="card shadow-sm" style="max-width: 560px;">
        <div class="card-body">
            <form method="POST"
                action="{{ $register->exists ? route('cash-registers.update', $register) : route('cash-registers.store') }}">
                @csrf
                @if ($register->exists)
                    @method('PUT')
                @endif

                <div class="form-row">
                    <div class="form-group col-md-4">
                        <label>Código</label>
                        <input type="text" name="code" maxlength="10" class="form-control text-uppercase @error('code') is-invalid @enderror"
                            value="{{ old('code', $register->code) }}" placeholder="C01" required>
                        @error('code') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="form-group col-md-8">
                        <label>Nombre</label>
                        <input type="text" name="name" class="form-control @error('name') is-invalid @enderror"
                            value="{{ old('name', $register->name) }}" placeholder="Caja 1" required>
                        @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                </div>

                <div class="form-group">
                    <label>Ubicación <span class="text-muted font-weight-normal">(opcional)</span></label>
                    <input type="text" name="location" class="form-control"
                        value="{{ old('location', $register->location) }}" placeholder="Entrada principal">
                </div>

                <div class="custom-control custom-switch mb-3">
                    <input type="checkbox" class="custom-control-input" id="active" name="active" value="1"
                        {{ old('active', $register->active) ? 'checked' : '' }}>
                    <label class="custom-control-label" for="active">Caja activa</label>
                </div>

                <div class="d-flex justify-content-between">
                    <a href="{{ route('cash-registers.index') }}" class="btn btn-light">Cancelar</a>
                    <button class="btn btn-primary"><i class="fas fa-save mr-1"></i> Guardar</button>
                </div>
            </form>
        </div>
    </div>

</div>

@stop

@section('css')
    @include('partials.list-page-styles')
@stop
