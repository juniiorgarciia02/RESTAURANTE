@extends('adminlte::page')

@section('title', 'Cajas')

@section('content')

<div class="container-fluid list-page">

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
        <div>
            <h1 class="page-title mb-0">Cajas</h1>
            <div class="text-muted">Terminales de venta del supermercado</div>
        </div>

        <a href="{{ route('cash-registers.create') }}" class="btn btn-primary">
            <i class="fas fa-plus mr-1"></i> Nueva Caja
        </a>
    </div>

    @include('partials.flash')

    <div class="row">
        @forelse ($registers as $register)
            <div class="col-md-6 col-lg-4 mb-3">
                <div class="card shadow-sm h-100 stat-card {{ $register->openSession ? 'border-left-success' : ($register->active ? 'border-left-primary' : 'border-left-danger') }}">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <div class="stat-label">{{ $register->code }}</div>
                                <div class="stat-value" style="font-size:1.2rem">{{ $register->name }}</div>
                                @if ($register->location)
                                    <div class="text-muted small">{{ $register->location }}</div>
                                @endif
                            </div>
                            <div class="stat-icon {{ $register->openSession ? 'bg-success-soft text-success' : 'bg-primary-soft text-primary' }}">
                                <i class="fas fa-cash-register"></i>
                            </div>
                        </div>

                        <div class="mt-3">
                            @if (!$register->active)
                                <span class="badge badge-secondary">Desactivada</span>
                            @elseif ($register->openSession)
                                <span class="badge badge-success">En uso</span>
                                <span class="text-muted small ml-1">
                                    {{ $register->openSession->user->name }} desde {{ $register->openSession->opened_at->format('h:i A') }}
                                </span>
                            @else
                                <span class="badge badge-light">Disponible</span>
                            @endif
                        </div>
                    </div>
                    <div class="card-footer bg-white d-flex justify-content-between">
                        <a href="{{ route('cash-sessions.history', ['cash_register_id' => $register->id]) }}" class="btn btn-sm btn-light">
                            <i class="fas fa-history mr-1"></i> {{ $register->sessions_count }} turno(s)
                        </a>
                        <div>
                            <a href="{{ route('cash-registers.edit', $register) }}" class="btn btn-sm btn-light" title="Editar">
                                <i class="fas fa-edit"></i>
                            </a>
                            @if ($register->sessions_count === 0)
                                <form action="{{ route('cash-registers.destroy', $register) }}" method="POST" class="d-inline">
                                    @csrf
                                    @method('DELETE')
                                    <button class="btn btn-sm btn-light text-danger" title="Eliminar"
                                        onclick="return confirm('¿Eliminar esta caja?')">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </form>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        @empty
            <div class="col-12">
                <div class="card shadow-sm">
                    <div class="card-body text-center text-muted py-5">
                        No hay cajas registradas. Cree la primera para poder abrir turnos.
                    </div>
                </div>
            </div>
        @endforelse
    </div>

</div>

@stop

@section('css')
    @include('partials.list-page-styles')
@stop
