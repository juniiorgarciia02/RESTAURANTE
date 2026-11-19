@extends('adminlte::page')

@section('title', 'Importar Productos')

@section('content')

<div class="container-fluid list-page">

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
        <div>
            <h1 class="page-title mb-0">Importar Productos</h1>
            <div class="text-muted">Cargue el catálogo desde Excel (CSV)</div>
        </div>
        <a href="{{ route('products.index') }}" class="btn btn-outline-secondary"><i class="fas fa-arrow-left mr-1"></i> Productos</a>
    </div>

    @include('partials.flash')

    @if ($result = session('import_result'))
        <div class="card shadow-sm mb-3">
            <div class="card-body">
                <div class="row text-center">
                    <div class="col"><div class="stat-label">Nuevos</div><div class="stat-value text-success">{{ $result['created'] }}</div></div>
                    <div class="col"><div class="stat-label">Actualizados</div><div class="stat-value text-primary">{{ $result['updated'] }}</div></div>
                    <div class="col"><div class="stat-label">Con error</div><div class="stat-value {{ $result['skipped'] ? 'text-danger' : '' }}">{{ $result['skipped'] }}</div></div>
                </div>
                @if (!empty($result['errors']))
                    <hr>
                    <div class="small" style="max-height: 240px; overflow:auto">
                        @foreach ($result['errors'] as $line => $message)
                            <div><strong>Fila {{ $line }}:</strong> {{ $message }}</div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    @endif

    <div class="row">
        <div class="col-lg-6 mb-3">
            <div class="card shadow-sm h-100">
                <div class="card-body">
                    <form method="POST" action="{{ route('products.import.store') }}" enctype="multipart/form-data">
                        @csrf
                        <div class="form-group">
                            <label>Archivo CSV</label>
                            <input type="file" name="file" accept=".csv,text/csv" class="form-control-file" required>
                        </div>
                        <div class="custom-control custom-checkbox mb-3">
                            <input type="checkbox" class="custom-control-input" id="update_stock" name="update_stock" value="1">
                            <label class="custom-control-label" for="update_stock">
                                Actualizar también la existencia de productos que ya existen (registra un ajuste)
                            </label>
                        </div>
                        <button class="btn btn-primary" onclick="this.disabled=true;this.form.submit();">
                            <i class="fas fa-file-import mr-1"></i> Importar
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-6 mb-3">
            <div class="card shadow-sm h-100">
                <div class="card-body">
                    <h6 class="font-weight-bold">Cómo preparar el archivo</h6>
                    <ol class="small pl-3">
                        <li><a href="{{ route('products.import.template') }}">Descargue la plantilla</a> y ábrala en Excel.</li>
                        <li>Llene una fila por producto. Solo <strong>nombre</strong> y <strong>precio</strong> son obligatorios.</li>
                        <li>Guarde como <strong>CSV UTF-8</strong> (Archivo &gt; Guardar como).</li>
                    </ol>
                    <table class="table table-sm small mb-0">
                        <tr><td><code>codigo_barras</code></td><td>EAN/UPC. Si ya existe, el producto se actualiza.</td></tr>
                        <tr><td><code>codigo_interno</code></td><td>PLU de balanza / código propio.</td></tr>
                        <tr><td><code>categoria</code></td><td>Se crea si no existe.</td></tr>
                        <tr><td><code>unidad</code></td><td>unidad, lb, oz o kg.</td></tr>
                        <tr><td><code>precio</code></td><td>Precio de venta con ITBIS.</td></tr>
                        <tr><td><code>costo</code></td><td>Costo sin ITBIS.</td></tr>
                        <tr><td><code>itbis</code></td><td>18, 16 o exento (vacío = 18).</td></tr>
                        <tr><td><code>existencia</code></td><td>Existencia inicial (productos nuevos).</td></tr>
                        <tr><td><code>minimo</code></td><td>Existencia mínima para alertas.</td></tr>
                    </table>
                </div>
            </div>
        </div>
    </div>

</div>

@stop

@section('css')
    @include('partials.list-page-styles')
@stop
