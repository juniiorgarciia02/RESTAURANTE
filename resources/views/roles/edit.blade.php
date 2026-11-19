@extends('adminlte::page')

@section('title', 'Editar Rol')

@section('content')

<div class="container-fluid list-page">

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
        <div>
            <h1 class="page-title mb-0">Editar Rol: {{ $role->name }}</h1>
            <div class="text-muted">Ajusta el nombre y los permisos de este rol</div>
        </div>

        <a href="{{ route('roles.index') }}" class="btn btn-outline-secondary">
            <i class="fas fa-arrow-left mr-1"></i> Volver
        </a>
    </div>

    @include('partials.flash', ['hideErrorList' => true])

    @if ($errors->any())
        <div class="alert alert-danger">
            <strong>Revisa los siguientes campos:</strong>
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('roles.update', $role->id) }}">
        @csrf
        @method('PUT')

        @include('roles.form')

        <button class="btn btn-success px-4">
            <i class="fas fa-save mr-1"></i> Actualizar
        </button>
    </form>

</div>

@stop

@section('css')
    @include('partials.list-page-styles')
@stop
