@extends('adminlte::page')

@section('title', 'Suplidores')

@section('content')

<div class="container-fluid list-page">

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
        <h1 class="page-title mb-0">Suplidores</h1>
        <a href="{{ route('suppliers.create') }}" class="btn btn-primary"><i class="fas fa-plus mr-1"></i> Nuevo Suplidor</a>
    </div>

    @include('partials.flash')

    <div class="card shadow-sm mb-3">
        <div class="card-body">
            <form method="GET" class="search-input-group">
                <i class="fas fa-search"></i>
                <input type="text" name="search" value="{{ $search }}" class="form-control" placeholder="Nombre o RNC">
            </form>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0 list-table">
                    <thead>
                        <tr>
                            <th>Suplidor</th>
                            <th>RNC / Cédula</th>
                            <th>Contacto</th>
                            <th class="text-center">Crédito</th>
                            <th class="text-center">Compras</th>
                            <th class="text-right">Pendiente</th>
                            <th class="text-center">Estado</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($suppliers as $supplier)
                            <tr>
                                <td class="font-weight-bold">{{ $supplier->name }}</td>
                                <td>{{ $supplier->document_number ?? '—' }}</td>
                                <td>{{ $supplier->contact_name }}<div class="small text-muted">{{ $supplier->phone }}</div></td>
                                <td class="text-center">{{ $supplier->credit_days ? $supplier->credit_days . ' días' : 'Contado' }}</td>
                                <td class="text-center">
                                    <a href="{{ route('purchases.index', ['supplier_id' => $supplier->id]) }}">{{ $supplier->purchases_count }}</a>
                                </td>
                                <td class="text-right {{ (float) $supplier->pending_balance > 0 ? 'text-danger font-weight-bold' : 'text-muted' }}">
                                    {{ number_format((float) $supplier->pending_balance, 2) }}
                                </td>
                                <td class="text-center">
                                    <span class="badge {{ $supplier->active ? 'badge-success' : 'badge-secondary' }}">{{ $supplier->active ? 'Activo' : 'Inactivo' }}</span>
                                </td>
                                <td class="text-right text-nowrap">
                                    <a href="{{ route('suppliers.edit', $supplier) }}" class="btn btn-light btn-sm"><i class="fas fa-edit"></i></a>
                                    <form action="{{ route('suppliers.destroy', $supplier) }}" method="POST" class="d-inline">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-light btn-sm text-danger" onclick="return confirm('¿Eliminar suplidor?')"><i class="fas fa-trash"></i></button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="text-center text-muted py-4">No hay suplidores registrados.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if ($suppliers->hasPages())
            <div class="card-footer bg-white">{{ $suppliers->links() }}</div>
        @endif
    </div>

</div>

@stop

@section('css')
    @include('partials.list-page-styles')
@stop
