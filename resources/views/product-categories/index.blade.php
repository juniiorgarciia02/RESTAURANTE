@extends('adminlte::page')

@section('title', 'Categorías')

@section('content')

<div class="container-fluid list-page">

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
        <div>
            <h1 class="page-title mb-0">Categorías de Productos</h1>
            <div class="text-muted">{{ $categories->total() }} categoría(s) registrada(s)</div>
        </div>

        <a href="{{ route('product-categories.create') }}" class="btn btn-primary">
            <i class="fas fa-plus mr-1"></i> Nueva Categoría
        </a>
    </div>

    @include('partials.flash')

    <div class="card shadow-sm">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0 list-table">
                    <thead>
                        <tr>
                            <th>Nombre</th>
                            <th>Descripción</th>
                            <th class="text-center">Estado</th>
                            <th class="text-center">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($categories as $category)
                            <tr>
                                <td class="font-weight-bold">{{ $category->name }}</td>
                                <td class="text-muted">{{ $category->description ?: '—' }}</td>
                                <td class="text-center">
                                    @if ($category->active)
                                        <span class="badge badge-success">Activa</span>
                                    @else
                                        <span class="badge badge-secondary">Inactiva</span>
                                    @endif
                                </td>
                                <td class="text-center">
                                    <a href="{{ route('product-categories.edit', $category) }}"
                                        class="btn btn-light btn-sm" title="Editar">
                                        <i class="fas fa-edit"></i>
                                    </a>

                                    <form action="{{ route('product-categories.destroy', $category) }}" method="POST"
                                        style="display:inline;">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-light btn-sm text-danger" title="Eliminar"
                                            onclick="return confirm('¿Eliminar categoría?')">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="text-center text-muted py-4">
                                    No existen categorías registradas.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @if ($categories->hasPages())
            <div class="card-footer bg-white">
                {{ $categories->links() }}
            </div>
        @endif
    </div>

</div>

@stop

@section('css')
    @include('partials.list-page-styles')
@stop
