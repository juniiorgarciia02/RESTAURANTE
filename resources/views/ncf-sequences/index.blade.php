@extends('adminlte::page')

@section('title', 'Comprobantes Fiscales (NCF)')

@section('content')

<div class="container-fluid list-page">

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
        <h1 class="page-title mb-0">Comprobantes Fiscales (NCF)</h1>
        @can('ncf-sequences.manage')
            <a href="{{ route('ncf-sequences.create') }}" class="btn btn-primary"><i class="fas fa-plus mr-1"></i> Nuevo rango</a>
        @endcan
    </div>

    @include('partials.flash')

    @foreach ($alerts as $alert)
        <div class="alert alert-{{ $alert['level'] }} py-2">
            <i class="fas fa-exclamation-triangle mr-1"></i> {{ $alert['message'] }}
        </div>
    @endforeach

    <div class="card shadow-sm">
        <div class="card-body p-0">
            <table class="table table-hover mb-0 list-table">
                <thead>
                    <tr>
                        <th>Tipo</th>
                        <th>Rango</th>
                        <th>Próximo</th>
                        <th class="text-right">Disponibles</th>
                        <th>Vence</th>
                        <th>Estado</th>
                        @can('ncf-sequences.manage')
                            <th class="text-right">Acciones</th>
                        @endcan
                    </tr>
                </thead>
                <tbody>
                    @forelse ($ncfSequences as $sequence)
                        <tr>
                            <td><span class="font-weight-bold">{{ $sequence->ncf_type }}</span> - {{ $sequence->type_label }}</td>
                            <td>{{ number_format($sequence->range_from) }} - {{ number_format($sequence->range_to) }}</td>
                            <td>{{ \App\Models\NcfSequence::format($sequence->ncf_type, $sequence->next_number) }}</td>
                            <td class="text-right">{{ number_format($sequence->remaining) }}</td>
                            <td>{{ $sequence->expiration_date->format('d/m/Y') }}</td>
                            <td>
                                @if (!$sequence->active)
                                    <span class="badge badge-secondary">Desactivado</span>
                                @elseif ($sequence->is_exhausted)
                                    <span class="badge badge-danger">Agotado</span>
                                @elseif ($sequence->is_expired)
                                    <span class="badge badge-danger">Vencido</span>
                                @elseif ($sequence->remaining <= 50)
                                    <span class="badge badge-warning">Por agotarse</span>
                                @elseif (now()->diffInDays($sequence->expiration_date, false) <= 30)
                                    <span class="badge badge-warning">Por vencer</span>
                                @else
                                    <span class="badge badge-success">Activo</span>
                                @endif
                            </td>

                            @can('ncf-sequences.manage')
                                <td class="text-right text-nowrap">
                                    @unless ($sequence->is_exhausted)
                                        <form action="{{ route('ncf-sequences.expiration', $sequence) }}" method="POST" class="d-inline-flex align-items-center mr-1"
                                            onsubmit="return confirm('¿Cambiar la fecha de vencimiento? Hágalo solo si la DGII prorrogó el rango.')">
                                            @csrf
                                            @method('PUT')
                                            <input type="date" name="expiration_date" class="form-control form-control-sm" style="width:150px"
                                                min="{{ now()->addDay()->toDateString() }}" value="{{ $sequence->expiration_date->toDateString() }}" required>
                                            <button class="btn btn-outline-secondary btn-sm ml-1" title="Guardar nuevo vencimiento"><i class="fas fa-calendar-check"></i></button>
                                        </form>
                                    @endunless

                                    @if ($sequence->active)
                                        <form action="{{ route('ncf-sequences.deactivate', $sequence) }}" method="POST" class="d-inline">
                                            @csrf
                                            @method('PUT')
                                            <button class="btn btn-outline-danger btn-sm" onclick="return confirm('¿Desactivar este rango? Las ventas dejarán de usarlo.')">Desactivar</button>
                                        </form>
                                    @elseif (!$sequence->is_exhausted)
                                        <form action="{{ route('ncf-sequences.activate', $sequence) }}" method="POST" class="d-inline">
                                            @csrf
                                            @method('PUT')
                                            <button class="btn btn-outline-success btn-sm" onclick="return confirm('¿Reactivar este rango?')">Reactivar</button>
                                        </form>
                                    @endif
                                </td>
                            @endcan
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-4">No hay rangos registrados.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-3">{{ $ncfSequences->links() }}</div>

</div>

@stop

@section('css')
    @include('partials.list-page-styles')
@stop
