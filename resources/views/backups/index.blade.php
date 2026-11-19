@extends('adminlte::page')

@section('title', 'Respaldos')

@section('content')

<div class="container-fluid list-page">

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
        <div>
            <h1 class="page-title mb-0">Respaldos de la base de datos</h1>
            <div class="text-muted">
                Respaldo automático todos los días a las {{ $backupTime }}. Se conservan los últimos {{ config('pos.backup_keep') }}.
                @if ($copyPath)
                    Cada respaldo se copia también en <strong>{{ $copyPath }}</strong>.
                @else
                    <span class="text-danger">No hay copia en otro disco: configure BACKUP_COPY_PATH (USB o segundo disco).</span>
                @endif
            </div>
        </div>
        <form method="POST" action="{{ route('backup') }}">
            @csrf
            <button class="btn btn-success" onclick="this.disabled=true;this.innerHTML='Creando...';this.form.submit();">
                <i class="fas fa-database mr-1"></i> Crear respaldo ahora
            </button>
        </form>
    </div>

    @include('partials.flash')

    <div class="card shadow-sm">
        <div class="card-body p-0">
            <table class="table table-hover mb-0 list-table">
                <thead><tr><th>Archivo</th><th>Fecha</th><th class="text-right">Tamaño</th><th></th></tr></thead>
                <tbody>
                    @forelse ($backups as $backup)
                        <tr>
                            <td class="font-weight-bold">{{ $backup['name'] }}</td>
                            <td>{{ $backup['date']->format('d/m/Y h:i A') }}</td>
                            <td class="text-right">{{ number_format($backup['size'] / 1024 / 1024, 2) }} MB</td>
                            <td class="text-right">
                                <a href="{{ route('backups.download', $backup['name']) }}" class="btn btn-sm btn-outline-primary">
                                    <i class="fas fa-download mr-1"></i> Descargar
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-muted py-4">Aún no hay respaldos.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>

@stop

@section('css')
    @include('partials.list-page-styles')
@stop
