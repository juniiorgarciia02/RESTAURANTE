@extends('adminlte::page')

@section('title', 'Abrir Turno')

@section('content')

<div class="container-fluid list-page">

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
        <div>
            <h1 class="page-title mb-0">Abrir Turno de Caja</h1>
            <div class="text-muted">Seleccione la caja en la que va a trabajar</div>
        </div>

        <a href="{{ route('cash-sessions.history') }}" class="btn btn-outline-secondary">
            <i class="fas fa-history mr-1"></i> Historial de Turnos
        </a>
    </div>

    @include('partials.flash')

    @if ($registers->isEmpty())
        <div class="alert alert-warning">
            No hay cajas activas.
            @can('cash-registers.manage')
                <a href="{{ route('cash-registers.create') }}">Crear una caja</a>.
            @else
                Pida al administrador que cree una.
            @endcan
        </div>
    @else
        <form method="POST" action="{{ route('cash-sessions.open') }}">
            @csrf

            <div class="row">
                @foreach ($registers as $register)
                    @php($busy = (bool) $register->openSession)
                    <div class="col-md-4 col-lg-3 mb-3">
                        <label class="card shadow-sm h-100 register-option {{ $busy ? 'busy' : '' }}">
                            <input type="radio" name="cash_register_id" value="{{ $register->id }}" class="d-none"
                                {{ $busy ? 'disabled' : '' }} {{ old('cash_register_id') == $register->id ? 'checked' : '' }} required>
                            <div class="card-body text-center">
                                <i class="fas fa-cash-register fa-2x mb-2 {{ $busy ? 'text-muted' : 'text-primary' }}"></i>
                                <div class="font-weight-bold">{{ $register->name }}</div>
                                <div class="text-muted small">{{ $register->code }}</div>
                                @if ($busy)
                                    <span class="badge badge-warning mt-2">En uso: {{ $register->openSession->user->name }}</span>
                                @else
                                    <span class="badge badge-success mt-2">Disponible</span>
                                @endif
                            </div>
                        </label>
                    </div>
                @endforeach
            </div>

            <div class="card shadow-sm" style="max-width: 420px;">
                <div class="card-body">
                    <div class="form-group">
                        <label>Fondo inicial en efectivo</label>
                        <div class="input-group">
                            <div class="input-group-prepend"><span class="input-group-text">RD$</span></div>
                            <input type="number" step="0.01" min="0" name="opening_balance" class="form-control form-control-lg"
                                value="{{ old('opening_balance', '0.00') }}" required>
                        </div>
                    </div>

                    <button class="btn btn-success btn-block btn-lg">
                        <i class="fas fa-lock-open mr-1"></i> Abrir Turno
                    </button>
                </div>
            </div>
        </form>
    @endif

</div>

@stop

@section('css')
    @include('partials.list-page-styles')
    <style>
        .register-option { cursor: pointer; border: 2px solid transparent !important; }
        .register-option.busy { cursor: not-allowed; opacity: .6; }
        .register-option:has(input:checked) { border-color: #28a745 !important; background: #f3fbf5; }
    </style>
@stop
