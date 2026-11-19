@extends('adminlte::page')

@section('title', 'Editar Categoría de Gasto')

@section('content')

<div class="container-fluid list-page">

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
        <div>
            <h1 class="page-title mb-0">Editar: {{ $expenseCategory->name }}</h1>
            <div class="text-muted">Categoría para clasificar los gastos</div>
        </div>

        <a href="{{ route('expense-categories.index') }}" class="btn btn-outline-secondary">
            <i class="fas fa-arrow-left mr-1"></i> Volver
        </a>
    </div>

    @include('partials.flash')

    <form method="POST" action="{{ route('expense-categories.update', $expenseCategory) }}">
        @csrf
        @method('PUT')

        <div class="card shadow-sm" style="max-width: 500px;">
            <div class="card-body">

                <div class="mb-3">
                    <label>Nombre</label>
                    <input type="text" name="name" class="form-control" maxlength="100" value="{{ old('name', $expenseCategory->name) }}" required>
                </div>

                <div class="custom-control custom-switch">
                    <input type="checkbox" class="custom-control-input" id="active" name="active" value="1"
                        {{ old('active', $expenseCategory->active) ? 'checked' : '' }}>
                    <label class="custom-control-label" for="active">Activo</label>
                </div>

            </div>

            <div class="card-footer bg-white text-right">
                <a href="{{ route('expense-categories.index') }}" class="btn btn-outline-secondary">Cancelar</a>
                <button class="btn btn-success px-4">
                    <i class="fas fa-save mr-1"></i> Guardar
                </button>
            </div>
        </div>
    </form>

</div>

@stop

@section('css')
    @include('partials.list-page-styles')
@stop
