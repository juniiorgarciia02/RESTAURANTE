@extends('adminlte::page')

@section('title', 'Ajustes de Inventario')

@section('content')

<div class="container-fluid list-page">

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
        <h1 class="page-title mb-0">Ajustes de Inventario</h1>
        <a href="{{ route('inventory-adjustments.create') }}" class="btn btn-primary">
            <i class="fas fa-plus mr-1"></i> Nuevo Ajuste / Conteo
        </a>
    </div>

    @include('partials.flash')

    <div class="card shadow-sm">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0 list-table">
                    <thead>
                        <tr>
                            <th>Fecha</th>
                            <th>Producto</th>
                            <th class="text-right">Sistema</th>
                            <th class="text-right">Físico</th>
                            <th class="text-right">Diferencia</th>
                            <th>Motivo</th>
                            <th>Usuario</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($adjustments as $item)
                            @php($p = $item->product)
                            <tr>
                                <td class="text-nowrap">{{ $item->created_at->format('d/m/Y h:i A') }}</td>
                                <td class="font-weight-bold">{{ $p?->name ?? '—' }}</td>
                                <td class="text-right">{{ $p ? $p->formatQuantity($item->stock_before) : $item->stock_before }}</td>
                                <td class="text-right">{{ $p ? $p->formatQuantity($item->stock_after) : $item->stock_after }}</td>
                                <td class="text-right font-weight-bold {{ (float) $item->quantity < 0 ? 'text-danger' : 'text-success' }}">
                                    {{ (float) $item->quantity > 0 ? '+' : '' }}{{ $p ? $p->formatQuantity($item->quantity) : $item->quantity }}
                                </td>
                                <td>{{ $item->description }}</td>
                                <td>{{ $item->user?->name }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center text-muted py-4">No hay ajustes registrados.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @if ($adjustments->hasPages())
            <div class="card-footer bg-white">{{ $adjustments->links() }}</div>
        @endif
    </div>

</div>

@stop

@section('css')
    @include('partials.list-page-styles')
@stop
