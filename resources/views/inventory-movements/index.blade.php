@extends('adminlte::page')

@section('title', 'Kardex')

@section('content')

<div class="container-fluid list-page">

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
        <div>
            <h1 class="page-title mb-0">Movimientos de Inventario</h1>
            <div class="text-muted">
                @if ($product)
                    Kardex de <strong>{{ $product->name }}</strong> · Existencia actual: {{ $product->formatQuantity($product->stock) }}
                    <a href="{{ route('inventory-movements.index') }}" class="ml-2 small">(ver todos)</a>
                @else
                    Entradas y salidas de todos los productos
                @endif
            </div>
        </div>
    </div>

    <div class="card shadow-sm mb-3">
        <div class="card-body">
            <form method="GET" class="form-row align-items-end">
                @if ($product)<input type="hidden" name="product_id" value="{{ $product->id }}">@endif
                <div class="col-md-3 mb-2">
                    <label class="small text-muted mb-0">Tipo</label>
                    <select name="type" class="form-control">
                        <option value="">Todos</option>
                        @foreach (\App\Models\InventoryMovement::TYPES as $key => $label)
                            <option value="{{ $key }}" {{ request('type') === $key ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3 mb-2">
                    <label class="small text-muted mb-0">Desde</label>
                    <input type="date" name="from" value="{{ request('from') }}" class="form-control">
                </div>
                <div class="col-md-3 mb-2">
                    <label class="small text-muted mb-0">Hasta</label>
                    <input type="date" name="to" value="{{ request('to') }}" class="form-control">
                </div>
                <div class="col-md-3 mb-2">
                    <button class="btn btn-primary btn-block"><i class="fas fa-filter mr-1"></i> Filtrar</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover table-sm mb-0 list-table">
                    <thead>
                        <tr>
                            <th>Fecha</th>
                            @unless ($product)<th>Producto</th>@endunless
                            <th>Tipo</th>
                            <th>Descripción</th>
                            <th class="text-right">Cantidad</th>
                            <th class="text-right">Antes</th>
                            <th class="text-right">Después</th>
                            <th>Usuario</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($movements as $movement)
                            @php($p = $movement->product)
                            <tr>
                                <td class="text-nowrap">{{ $movement->created_at->format('d/m/Y h:i A') }}</td>
                                @unless ($product)
                                    <td><a href="{{ route('inventory-movements.index', ['product_id' => $movement->product_id]) }}">{{ $p?->name ?? '—' }}</a></td>
                                @endunless
                                <td><span class="badge badge-light">{{ $movement->type_label }}</span></td>
                                <td>{{ $movement->description }}</td>
                                <td class="text-right font-weight-bold {{ (float) $movement->quantity < 0 ? 'text-danger' : 'text-success' }}">
                                    {{ (float) $movement->quantity > 0 ? '+' : '' }}{{ $p ? $p->formatQuantity($movement->quantity) : $movement->quantity }}
                                </td>
                                <td class="text-right text-muted">{{ $p ? $p->formatQuantity($movement->stock_before) : $movement->stock_before }}</td>
                                <td class="text-right">{{ $p ? $p->formatQuantity($movement->stock_after) : $movement->stock_after }}</td>
                                <td>{{ $movement->user?->name }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="text-center text-muted py-4">Sin movimientos.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @if ($movements->hasPages())
            <div class="card-footer bg-white">{{ $movements->links() }}</div>
        @endif
    </div>

</div>

@stop

@section('css')
    @include('partials.list-page-styles')
@stop
