@extends('adminlte::page')

@section('title', 'Ajuste de Inventario')

@section('content')

<div class="container-fluid list-page">

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
        <div>
            <h1 class="page-title mb-0">Ajuste / Conteo Físico</h1>
            <div class="text-muted">Escanee el producto e indique la existencia real contada</div>
        </div>
        <a href="{{ route('inventory-adjustments.index') }}" class="btn btn-outline-secondary">
            <i class="fas fa-list mr-1"></i> Historial
        </a>
    </div>

    @include('partials.flash')

    <div class="card shadow-sm" style="max-width: 640px;">
        <div class="card-body">
            <div class="form-group">
                <label>Producto</label>
                <div>
                    <input type="text" id="productSearch" class="form-control form-control-lg" placeholder="Código de barras o nombre" autofocus autocomplete="off">
                </div>
            </div>

            <form method="POST" action="{{ route('inventory-adjustments.store') }}" id="adjustForm"
                class="{{ $product || old('product_id') ? '' : 'd-none' }}">
                @csrf
                <input type="hidden" name="product_id" id="productId" value="{{ old('product_id', $product?->id) }}">

                <div class="bg-light rounded p-3 mb-3">
                    <div class="h5 mb-1" id="productName">{{ $product?->name }}</div>
                    <div class="text-muted">Existencia en sistema: <strong id="productStock">{{ $product ? $product->formatQuantity($product->stock) : '' }}</strong> <span id="productUnit">{{ $product?->unit }}</span></div>
                </div>

                <div class="form-row">
                    <div class="form-group col-md-6">
                        <label>Existencia física</label>
                        <input type="number" step="0.001" min="0" name="physical_stock" id="physical" class="form-control form-control-lg"
                            value="{{ old('physical_stock') }}" required>
                    </div>
                    <div class="form-group col-md-6">
                        <label>Diferencia</label>
                        <input type="text" id="difference" class="form-control form-control-lg font-weight-bold" readonly>
                    </div>
                </div>

                <div class="form-group">
                    <label>Motivo</label>
                    <input type="text" name="description" class="form-control" list="reasons" value="{{ old('description', 'Conteo físico') }}" required maxlength="255">
                    <datalist id="reasons">
                        <option value="Conteo físico">
                        <option value="Producto dañado">
                        <option value="Producto vencido">
                        <option value="Merma">
                        <option value="Robo / pérdida">
                        <option value="Consumo interno">
                    </datalist>
                </div>

                <button class="btn btn-primary"><i class="fas fa-save mr-1"></i> Registrar ajuste</button>
            </form>
        </div>
    </div>

</div>

@stop

@section('css')
    @include('partials.list-page-styles')
@stop

@section('js')
    @include('partials.product-picker-js')
    <script>
        let systemStock = {{ $product ? (float) $product->stock : 0 }};

        productPicker(document.getElementById('productSearch'), function (p) {
            systemStock = Number(p.stock);
            document.getElementById('productId').value = p.id;
            document.getElementById('productName').textContent = p.name;
            document.getElementById('productStock').textContent = p.unit === 'unit' ? Number(p.stock) : Number(p.stock).toFixed(3);
            document.getElementById('productUnit').textContent = p.unit === 'unit' ? 'unidades' : p.unit;
            document.getElementById('adjustForm').classList.remove('d-none');
            document.getElementById('physical').step = p.unit === 'unit' ? '1' : '0.001';
            document.getElementById('physical').value = '';
            document.getElementById('difference').value = '';
            document.getElementById('physical').focus();
        });

        document.getElementById('physical').addEventListener('input', function () {
            const diff = (parseFloat(this.value) || 0) - systemStock;
            const out = document.getElementById('difference');
            out.value = (diff > 0 ? '+' : '') + (Math.round(diff * 1000) / 1000);
            out.classList.toggle('text-danger', diff < 0);
            out.classList.toggle('text-success', diff > 0);
        });
    </script>
@stop
