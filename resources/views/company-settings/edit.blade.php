@extends('adminlte::page')

@section('title', 'Editar Empresa')

@section('content')

<div class="container-fluid company-page">

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
        <div>
            <h1 class="page-title mb-0">Editar Empresa</h1>
            <div class="text-muted">Estos datos aparecerán en tus recibos y comprobantes fiscales</div>
        </div>

        <a href="{{ route('company-settings.index') }}" class="btn btn-outline-secondary">
            <i class="fas fa-arrow-left mr-1"></i> Volver
        </a>
    </div>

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

    <form method="POST" action="{{ route('company-settings.update', $companySetting->id) }}"
        enctype="multipart/form-data">

        @csrf
        @method('PUT')

        @include('company-settings.form')

        <button class="btn btn-success px-4">
            <i class="fas fa-save mr-1"></i> Actualizar
        </button>

    </form>

</div>

@stop

@section('css')
    <style>
        .company-page .page-title {
            font-weight: 600;
            font-size: 1.6rem;
        }

        .company-page .card {
            border: none;
            border-radius: 0.6rem;
        }
    </style>
@stop
