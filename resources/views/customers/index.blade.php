@extends('adminlte::page')

@section('title', 'Clientes')

@section('content')

<div class="container-fluid list-page">

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
        <div>
            <h1 class="page-title mb-0">Clientes</h1>
            <div class="text-muted">{{ $customers->total() }} cliente(s) registrado(s)</div>
        </div>

        <a href="{{ route('customers.create') }}" class="btn btn-primary">
            <i class="fas fa-user-plus mr-1"></i> Crear Cliente
        </a>
    </div>

    @include('partials.flash')

    <div class="card shadow-sm mb-3">
        <div class="card-body">
            <form method="GET" action="{{ route('customers.index') }}" class="search-input-group">
                <i class="fas fa-search"></i>
                <input type="text" name="search" value="{{ $search }}" class="form-control"
                    placeholder="Buscar por nombre, teléfono, correo o documento...">
            </form>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0 list-table">
                    <thead>
                        <tr>
                            <th>Cliente</th>
                            <th>Documento</th>
                            <th>Teléfono</th>
                            <th>Email</th>
                            <th class="text-center">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($customers as $customer)
                            <tr>
                                <td>
                                    <div class="d-flex align-items-center">
                                        <div class="avatar-circle mr-2">
                                            {{ strtoupper(substr($customer->full_name, 0, 1)) }}
                                        </div>
                                        {{ $customer->full_name }}
                                    </div>
                                </td>
                                <td>
                                    @if ($customer->document_number)
                                        <span class="badge badge-light border text-uppercase">
                                            {{ $customer->document_type ?? 'doc' }}
                                        </span>
                                        {{ $customer->document_number }}
                                    @else
                                        <span class="text-muted">—</span>
                                    @endif
                                </td>
                                <td>{{ $customer->phone ?: '—' }}</td>
                                <td>{{ $customer->email ?: '—' }}</td>
                                <td class="text-center">
                                    <a href="{{ route('customers.edit', $customer) }}" class="btn btn-light btn-sm"
                                        title="Editar">
                                        <i class="fas fa-edit"></i>
                                    </a>

                                    <form action="{{ route('customers.destroy', $customer) }}" method="POST"
                                        style="display:inline">
                                        @csrf
                                        @method('DELETE')
                                        <button class="btn btn-light btn-sm text-danger" title="Eliminar"
                                            onclick="return confirm('¿Eliminar este cliente?')">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="text-center text-muted py-4">
                                    @if ($search)
                                        No se encontraron clientes para "{{ $search }}".
                                    @else
                                        No hay clientes registrados todavía.
                                    @endif
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @if ($customers->hasPages())
            <div class="card-footer bg-white">
                {{ $customers->links() }}
            </div>
        @endif
    </div>

</div>

@stop

@section('css')
    @include('partials.list-page-styles')
@stop
