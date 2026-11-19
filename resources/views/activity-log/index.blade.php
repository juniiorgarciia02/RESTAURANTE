@extends('adminlte::page')

@section('title', 'Bitácora de Actividad')

@section('content')

<div class="container-fluid list-page">

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
        <div>
            <h1 class="page-title mb-0">Bitácora de Actividad</h1>
            <div class="text-muted">Registro de acciones sensibles realizadas en el sistema</div>
        </div>
    </div>

    <div class="card shadow-sm mb-3">
        <div class="card-body">
            <form method="GET" action="{{ route('activity-log.index') }}" class="search-input-group">
                <i class="fas fa-search"></i>
                <input type="text" name="search" value="{{ $search }}" class="form-control"
                    placeholder="Buscar por acción o descripción...">
            </form>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0 list-table">
                    <thead>
                        <tr>
                            <th>Fecha</th>
                            <th>Usuario</th>
                            <th>Acción</th>
                            <th>Descripción</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($logs as $log)
                            <tr>
                                <td class="text-muted">{{ $log->created_at->format('d/m/Y h:i A') }}</td>
                                <td>
                                    <div class="d-flex align-items-center">
                                        <div class="avatar-circle mr-2">
                                            {{ strtoupper(substr($log->user->name ?? '?', 0, 1)) }}
                                        </div>
                                        {{ $log->user->name ?? 'Sistema' }}
                                    </div>
                                </td>
                                <td>
                                    <span class="badge badge-light border">{{ $log->action }}</span>
                                </td>
                                <td>{{ $log->description }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="text-center text-muted py-4">
                                    @if ($search)
                                        No se encontraron registros para "{{ $search }}".
                                    @else
                                        No hay actividad registrada todavía.
                                    @endif
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @if ($logs->hasPages())
            <div class="card-footer bg-white">
                {{ $logs->links() }}
            </div>
        @endif
    </div>

</div>

@stop

@section('css')
    @include('partials.list-page-styles')
@stop
