@extends('adminlte::page')

@section('title', 'Productos')

@section('content')

<div class="container-fluid list-page">

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
        <div>
            <h1 class="page-title mb-0">Productos</h1>
            <div class="text-muted">{{ number_format($stats['total']) }} producto(s) registrado(s)</div>
        </div>

        <div>
            <a href="{{ route('products.import') }}" class="btn btn-outline-primary">
                <i class="fas fa-file-import mr-1"></i> Importar desde Excel
            </a>
            <a href="{{ route('products.create') }}" class="btn btn-primary">
                <i class="fas fa-plus mr-1"></i> Nuevo Producto
            </a>
        </div>
    </div>

    @include('partials.flash')

    <div class="row">
        <div class="col-md-4 mb-3">
            <a href="{{ route('products.index') }}" class="card stat-card border-left-primary shadow-sm h-100 text-reset">
                <div class="card-body d-flex align-items-center justify-content-between">
                    <div><div class="stat-label">Total</div><div class="stat-value">{{ number_format($stats['total']) }}</div></div>
                    <div class="stat-icon bg-primary-soft text-primary"><i class="fas fa-box"></i></div>
                </div>
            </a>
        </div>
        <div class="col-md-4 mb-3">
            <div class="card stat-card border-left-success shadow-sm h-100">
                <div class="card-body d-flex align-items-center justify-content-between">
                    <div><div class="stat-label">Activos</div><div class="stat-value">{{ number_format($stats['active']) }}</div></div>
                    <div class="stat-icon bg-success-soft text-success"><i class="fas fa-check-circle"></i></div>
                </div>
            </div>
        </div>
        <div class="col-md-4 mb-3">
            <a href="{{ route('products.index', ['filter' => 'low']) }}" class="card stat-card border-left-danger shadow-sm h-100 text-reset">
                <div class="card-body d-flex align-items-center justify-content-between">
                    <div><div class="stat-label">Stock bajo</div><div class="stat-value">{{ number_format($stats['low']) }}</div></div>
                    <div class="stat-icon bg-danger-soft text-danger"><i class="fas fa-exclamation-triangle"></i></div>
                </div>
            </a>
        </div>
    </div>

    <div class="card shadow-sm mb-3">
        <div class="card-body">
            <form method="GET" class="form-row">
                <div class="col-md-6 mb-2 search-input-group">
                    <i class="fas fa-search" style="left:20px"></i>
                    <input type="text" name="search" value="{{ $search }}" class="form-control" autofocus
                        placeholder="Nombre, código de barras o código interno">
                </div>
                <div class="col-md-3 mb-2">
                    <select name="category_id" class="form-control" onchange="this.form.submit()">
                        <option value="">Todas las categorías</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->id }}" {{ request('category_id') == $category->id ? 'selected' : '' }}>{{ $category->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3 mb-2">
                    <select name="filter" class="form-control" onchange="this.form.submit()">
                        <option value="">Todos</option>
                        <option value="low" {{ request('filter') === 'low' ? 'selected' : '' }}>Stock bajo</option>
                        <option value="inactive" {{ request('filter') === 'inactive' ? 'selected' : '' }}>Inactivos</option>
                    </select>
                </div>
            </form>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0 list-table">
                    <thead>
                        <tr>
                            <th>Producto</th>
                            <th>Código</th>
                            <th>Categoría</th>
                            <th class="text-right">Costo</th>
                            <th class="text-right">Precio</th>
                            <th class="text-center">ITBIS</th>
                            <th class="text-right">Existencia</th>
                            <th class="text-center">Estado</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($products as $product)
                            <tr>
                                <td class="font-weight-bold">
                                    {{ $product->name }}
                                    @if ($product->is_weighted)<span class="badge badge-info ml-1">por {{ $product->unit }}</span>@endif
                                </td>
                                <td class="small">
                                    {{ $product->barcode ?? '' }}
                                    @if ($product->internal_code)<div class="text-muted">PLU {{ $product->internal_code }}</div>@endif
                                </td>
                                <td>{{ $product->category?->name ?? '—' }}</td>
                                <td class="text-right text-muted">{{ number_format((float) $product->cost_price, 2) }}</td>
                                <td class="text-right">{{ number_format((float) $product->sale_price, 2) }}</td>
                                <td class="text-center">{{ (float) $product->tax_rate > 0 ? (float) $product->tax_rate . '%' : 'Exento' }}</td>
                                <td class="text-right">
                                    <span class="badge {{ $product->is_low_stock ? 'badge-danger' : 'badge-light' }}" style="font-size:.85rem">
                                        {{ $product->formatQuantity($product->stock) }}
                                    </span>
                                </td>
                                <td class="text-center">
                                    <span class="badge {{ $product->active ? 'badge-success' : 'badge-secondary' }}">{{ $product->active ? 'Activo' : 'Inactivo' }}</span>
                                </td>
                                <td class="text-right text-nowrap">
                                    <a href="{{ route('inventory-movements.index', ['product_id' => $product->id]) }}" class="btn btn-light btn-sm" title="Kardex">
                                        <i class="fas fa-stream"></i>
                                    </a>
                                    <a href="{{ route('products.edit', $product) }}" class="btn btn-light btn-sm" title="Editar">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    <form action="{{ route('products.destroy', $product) }}" method="POST" class="d-inline">
                                        @csrf
                                        @method('DELETE')
                                        <button class="btn btn-light btn-sm text-danger" title="Eliminar"
                                            onclick="return confirm('¿Eliminar producto? Si tiene movimientos se desactivará.')">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="text-center text-muted py-4">
                                    {{ $search ? 'No se encontraron productos para "' . $search . '".' : 'No existen productos registrados.' }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @if ($products->hasPages())
            <div class="card-footer bg-white">{{ $products->links() }}</div>
        @endif
    </div>

</div>

@stop

@section('css')
    @include('partials.list-page-styles')
@stop
