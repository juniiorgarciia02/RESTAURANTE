@extends('adminlte::page')

@section('title', 'Historial de Turnos')

@section('content')

<div class="container-fluid list-page">

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
        <h1 class="page-title mb-0">Historial de Turnos</h1>

        <form method="GET" class="form-inline">
            <select name="cash_register_id" class="form-control" onchange="this.form.submit()">
                <option value="">Todas las cajas</option>
                @foreach ($registers as $register)
                    <option value="{{ $register->id }}" {{ request('cash_register_id') == $register->id ? 'selected' : '' }}>
                        {{ $register->code }} — {{ $register->name }}
                    </option>
                @endforeach
            </select>
        </form>
    </div>

    <div class="card shadow-sm">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0 list-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Caja</th>
                            <th>Cajero</th>
                            <th>Apertura</th>
                            <th>Cierre</th>
                            <th class="text-right">Esperado</th>
                            <th class="text-right">Contado</th>
                            <th class="text-right">Diferencia</th>
                            <th class="text-center">Estado</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($sessions as $session)
                            <tr>
                                <td>{{ $session->id }}</td>
                                <td>{{ $session->cashRegister->name }}</td>
                                <td>{{ $session->user->name }}</td>
                                <td>{{ $session->opened_at->format('d/m/Y h:i A') }}</td>
                                <td>{{ $session->closed_at?->format('d/m/Y h:i A') ?? '—' }}</td>
                                <td class="text-right">{{ $session->expected_cash !== null ? number_format((float) $session->expected_cash, 2) : '—' }}</td>
                                <td class="text-right">{{ $session->counted_cash !== null ? number_format((float) $session->counted_cash, 2) : '—' }}</td>
                                <td class="text-right font-weight-bold {{ (float) $session->difference < 0 ? 'text-danger' : 'text-success' }}">
                                    {{ $session->difference !== null ? number_format((float) $session->difference, 2) : '—' }}
                                </td>
                                <td class="text-center">
                                    <span class="badge {{ $session->status === 'open' ? 'badge-success' : 'badge-secondary' }}">
                                        {{ $session->status === 'open' ? 'Abierto' : 'Cerrado' }}
                                    </span>
                                </td>
                                <td class="text-right">
                                    <a href="{{ route('cash-sessions.show', $session) }}" class="btn btn-sm btn-light">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="10" class="text-center text-muted py-4">No hay turnos registrados.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @if ($sessions->hasPages())
            <div class="card-footer bg-white">{{ $sessions->links() }}</div>
        @endif
    </div>

</div>

@stop

@section('css')
    @include('partials.list-page-styles')
@stop
