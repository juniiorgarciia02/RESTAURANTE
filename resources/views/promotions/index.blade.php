@extends('adminlte::page')

@section('title', 'Ofertas')

@section('content')

<div class="container-fluid list-page">

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
        <div>
            <h1 class="page-title mb-0">Ofertas</h1>
            <div class="text-muted">Se aplican solas en la caja mientras estén vigentes.</div>
        </div>
        <a href="{{ route('promotions.create') }}" class="btn btn-primary"><i class="fas fa-plus mr-1"></i> Nueva oferta</a>
    </div>

    @include('partials.flash')

    <ul class="nav nav-pills mb-3">
        @foreach (['current' => 'Vigentes hoy', 'upcoming' => 'Próximas', 'ended' => 'Terminadas', 'all' => 'Todas'] as $key => $label)
            <li class="nav-item"><a class="nav-link {{ $filter === $key ? 'active' : '' }}" href="{{ route('promotions.index', ['filter' => $key]) }}">{{ $label }}</a></li>
        @endforeach
    </ul>

    <div class="card shadow-sm">
        <div class="card-body p-0">
            <table class="table table-hover mb-0 list-table">
                <thead>
                    <tr><th>Oferta</th><th>Producto</th><th>Condición</th><th class="text-right">Precio normal</th><th>Vigencia</th><th>Estado</th><th></th></tr>
                </thead>
                <tbody>
                    @forelse ($promotions as $promotion)
                        <tr>
                            <td class="font-weight-bold">{{ $promotion->name }}</td>
                            <td>{{ $promotion->product?->name }}</td>
                            <td>
                                @if ($promotion->type === 'bundle')
                                    Lleve <strong>{{ $promotion->bundle_qty }}</strong> por <strong>RD$ {{ number_format((float) $promotion->bundle_price, 2) }}</strong>
                                @else
                                    Precio especial <strong>RD$ {{ number_format((float) $promotion->price, 2) }}</strong>
                                    @if ($promotion->product?->is_weighted) <small class="text-muted">/ {{ $promotion->product->unit }}</small> @endif
                                @endif
                            </td>
                            <td class="text-right text-muted">{{ number_format((float) $promotion->product?->sale_price, 2) }}</td>
                            <td>{{ $promotion->starts_at->format('d/m/Y') }} – {{ $promotion->ends_at->format('d/m/Y') }}</td>
                            <td>
                                @if (!$promotion->active)
                                    <span class="badge badge-secondary">Terminada</span>
                                @elseif ($promotion->is_current)
                                    <span class="badge badge-success">Vigente</span>
                                @elseif ($promotion->starts_at->isFuture())
                                    <span class="badge badge-info">Próxima</span>
                                @else
                                    <span class="badge badge-secondary">Vencida</span>
                                @endif
                            </td>
                            <td class="text-right text-nowrap">
                                <a href="{{ route('promotions.edit', $promotion) }}" class="btn btn-sm btn-light" title="Editar"><i class="fas fa-edit"></i></a>
                                @if ($promotion->active)
                                    <form method="POST" action="{{ route('promotions.destroy', $promotion) }}" class="d-inline" onsubmit="return confirm('¿Terminar esta oferta?')">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-sm btn-light text-danger" title="Terminar"><i class="fas fa-stop-circle"></i></button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-4">No hay ofertas en esta vista.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-3">{{ $promotions->links() }}</div>
</div>

@stop

@section('css')
    @include('partials.list-page-styles')
@stop
