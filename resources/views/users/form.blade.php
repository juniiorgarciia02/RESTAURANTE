@extends('adminlte::page')

@section('title', $user->exists ? 'Editar Usuario' : 'Nuevo Usuario')

@section('content')

<div class="container-fluid list-page">

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
        <div>
            <h1 class="page-title mb-0">{{ $user->exists ? 'Editar Usuario' : 'Nuevo Usuario' }}</h1>
            <div class="text-muted">
                {{ $user->exists ? 'Actualiza los datos y el rol de este usuario' : 'Crea un usuario con acceso al sistema' }}
            </div>
        </div>

        <a href="{{ route('users.index') }}" class="btn btn-outline-secondary">
            <i class="fas fa-arrow-left mr-1"></i> Volver
        </a>
    </div>

    @include('partials.flash', ['hideErrorList' => true])

    @if ($errors->any())
        <div class="alert alert-danger">
            <strong>Revisa los siguientes campos:</strong>
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST"
          action="{{ $user->exists ? route('users.update', $user) : route('users.store') }}">

        @csrf

        @if ($user->exists)
            @method('PUT')
        @endif

        <div class="card shadow-sm" style="max-width: 550px;">
            <div class="card-body">

                <div class="mb-3">
                    <label>Nombre</label>
                    <input type="text" name="name" class="form-control @error('name') is-invalid @enderror"
                        value="{{ old('name', $user->name) }}">
                    @error('name')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div class="mb-3">
                    <label>Email</label>
                    <input type="email" name="email" class="form-control @error('email') is-invalid @enderror"
                        value="{{ old('email', $user->email) }}">
                    @error('email')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div class="mb-3">
                    <label>
                        Contraseña
                        @if ($user->exists)
                            <small class="text-muted">(dejar vacío para no cambiar)</small>
                        @endif
                    </label>
                    <input type="password" name="password" class="form-control @error('password') is-invalid @enderror">
                    @error('password')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div class="mb-3">
                    <label>Confirmar Contraseña</label>
                    <input type="password" name="password_confirmation" class="form-control">
                </div>

                <div class="mb-3">
                    <label>Rol</label>
                    <select name="role" class="form-control @error('role') is-invalid @enderror">
                        <option value="">Sin rol (sin acceso)</option>
                        @foreach ($roles as $role)
                            <option value="{{ $role->name }}"
                                @selected(old('role', $user->roles->first()?->name) === $role->name)>
                                {{ $role->name }}
                            </option>
                        @endforeach
                    </select>
                    @error('role')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                @if ($user->exists && $user->id !== auth()->id())
                    <div class="custom-control custom-switch">
                        <input type="checkbox" class="custom-control-input" id="active" name="active" value="1"
                            {{ old('active', $user->active) ? 'checked' : '' }}>
                        <label class="custom-control-label" for="active">Activo (puede iniciar sesión)</label>
                    </div>
                @endif

            </div>

            <div class="card-footer bg-white text-right">
                <a href="{{ route('users.index') }}" class="btn btn-outline-secondary">Cancelar</a>
                <button class="btn btn-primary px-4">
                    <i class="fas fa-save mr-1"></i> {{ $user->exists ? 'Actualizar' : 'Guardar' }}
                </button>
            </div>
        </div>

    </form>

</div>

@stop

@section('css')
    @include('partials.list-page-styles')
@stop
