@extends('adminlte::page')

@section('title', 'Roles y Permisos')

@section('content')

<div class="container-fluid list-page">

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
        <div>
            <h1 class="page-title mb-0">Roles y Permisos</h1>
            <div class="text-muted">{{ $roles->count() }} rol(es) configurado(s)</div>
        </div>

        <div>
            <a href="{{ route('users.index') }}" class="btn btn-outline-secondary mr-2">
                <i class="fas fa-users mr-1"></i> Usuarios
            </a>
            <a href="{{ route('roles.create') }}" class="btn btn-primary">
                <i class="fas fa-plus mr-1"></i> Nuevo Rol
            </a>
        </div>
    </div>

    @include('partials.flash')

    <div class="card shadow-sm">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0 list-table">
                    <thead>
                        <tr>
                            <th style="width:180px">Rol</th>
                            <th>Permisos</th>
                            <th class="text-center" style="width:100px">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($roles as $role)
                            <tr>
                                <td class="font-weight-bold">{{ $role->name }}</td>
                                <td>
                                    @forelse ($role->permissions as $perm)
                                        <span class="badge badge-light border mr-1 mb-1">{{ $perm->name }}</span>
                                    @empty
                                        <span class="text-muted">Sin permisos asignados</span>
                                    @endforelse
                                </td>
                                <td class="text-center">
                                    @if ($role->name === 'Administrador')
                                        <span class="badge badge-light" title="Rol fijo del sistema: siempre tiene todos los permisos"><i class="fas fa-lock"></i> Fijo</span>
                                    @else
                                        <a href="{{ route('roles.edit', $role->id) }}" class="btn btn-light btn-sm"
                                            title="Editar">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="3" class="text-center text-muted py-4">
                                    No hay roles registrados.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

</div>

@stop

@section('css')
    @include('partials.list-page-styles')
@stop
