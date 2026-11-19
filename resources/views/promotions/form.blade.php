@extends('adminlte::page')

@section('title', $promotion->exists ? 'Editar oferta' : 'Nueva oferta')

@section('content')

<div class="container-fluid list-page">

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
        <h1 class="page-title mb-0">{{ $promotion->exists ? 'Editar oferta' : 'Nueva oferta' }}</h1>
        <a href="{{ route('promotions.index') }}" class="btn btn-outline-secondary"><i class="fas fa-arrow-left mr-1"></i> Volver</a>
    </div>

    @include('partials.flash')

    <form method="POST" action="{{ $promotion->exists ? route('promotions.update', $promotion) : route('promotions.store') }}" style="max-width:720px">
        @csrf
        @if ($promotion->exists) @method('PUT') @endif

        <div class="card shadow-sm mb-3">
            <div class="card-body">
                <div class="form-group">
                    <label>Producto</label>
                    <input type="hidden" name="product_id" id="productId" value="{{ old('product_id', $promotion->product_id) }}">
                    <div id="productSelected" class="alert alert-light border py-2 mb-2 {{ old('product_id', $promotion->product_id) ? '' : 'd-none' }}">
                        <strong id="productName">{{ $product?->name }}</strong>
                        <span class="text-muted ml-2">Precio normal: RD$ <span id="productPrice">{{ number_format((float) $product?->sale_price, 2) }}</span><span id="productUnit">{{ $product && $product->is_weighted ? ' / ' . $product->unit : '' }}</span></span>
                    </div>
                    <input type="text" id="productSearch" class="form-control" placeholder="Escanee o busque el producto" autocomplete="off">
                </div>

                <div class="form-group">
                    <label>Nombre de la oferta</label>
                    <input type="text" name="name" class="form-control" maxlength="80" required placeholder="Ej. Especial de fin de semana"
                        value="{{ old('name', $promotion->name) }}">
                </div>

                <div class="form-group">
                    <label>Tipo</label>
                    <select name="type" id="type" class="form-control">
                        @foreach (\App\Models\Promotion::TYPES as $key => $label)
                            <option value="{{ $key }}" {{ old('type', $promotion->type) === $key ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="form-row" id="priceFields">
                    <div class="form-group col-md-6">
                        <label>Precio de oferta <small class="text-muted">(con ITBIS, por unidad base)</small></label>
                        <input type="number" step="0.01" min="0" name="price" class="form-control" value="{{ old('price', $promotion->price) }}">
                    </div>
                </div>

                <div class="form-row" id="bundleFields">
                    <div class="form-group col-md-4">
                        <label>Lleve</label>
                        <div class="input-group">
                            <input type="number" step="1" min="2" name="bundle_qty" class="form-control" value="{{ old('bundle_qty', $promotion->bundle_qty) }}">
                            <div class="input-group-append"><span class="input-group-text">unidades</span></div>
                        </div>
                    </div>
                    <div class="form-group col-md-5">
                        <label>por RD$</label>
                        <input type="number" step="0.01" min="0" name="bundle_price" class="form-control" value="{{ old('bundle_price', $promotion->bundle_price) }}">
                    </div>
                    <div class="col-12 small text-muted mb-3">2x1: lleve 2 por el precio de 1. "3 por 100": lleve 3 por RD$ 100. Si lleva 7, se cobran 2 grupos en oferta y 1 a precio normal.</div>
                </div>

                <div class="form-row">
                    <div class="form-group col-md-6">
                        <label>Desde</label>
                        <input type="date" name="starts_at" class="form-control" required value="{{ old('starts_at', optional($promotion->starts_at)->toDateString()) }}">
                    </div>
                    <div class="form-group col-md-6">
                        <label>Hasta <small class="text-muted">(inclusive)</small></label>
                        <input type="date" name="ends_at" class="form-control" required value="{{ old('ends_at', optional($promotion->ends_at)->toDateString()) }}">
                    </div>
                </div>

                <div class="custom-control custom-switch">
                    <input type="hidden" name="active" value="0">
                    <input type="checkbox" class="custom-control-input" id="active" name="active" value="1" {{ old('active', $promotion->active) ? 'checked' : '' }}>
                    <label class="custom-control-label" for="active">Activa</label>
                </div>
            </div>
            <div class="card-footer bg-white text-right">
                <button class="btn btn-primary"><i class="fas fa-save mr-1"></i> Guardar</button>
            </div>
        </div>
    </form>
</div>

@stop

@section('css')
    @include('partials.list-page-styles')
@stop

@section('js')
    @include('partials.product-picker-js')
    <script>
    (function () {
        const type = document.getElementById('type');
        const toggle = () => {
            document.getElementById('priceFields').classList.toggle('d-none', type.value !== 'price');
            document.getElementById('bundleFields').classList.toggle('d-none', type.value !== 'bundle');
        };
        type.addEventListener('change', toggle);
        toggle();

        productPicker(document.getElementById('productSearch'), (p) => {
            document.getElementById('productId').value = p.id;
            document.getElementById('productName').textContent = p.name;
            document.getElementById('productPrice').textContent = Number(p.sale_price).toFixed(2);
            document.getElementById('productUnit').textContent = p.unit !== 'unit' ? ' / ' + p.unit : '';
            document.getElementById('productSelected').classList.remove('d-none');
        });

        // El Enter del escáner no envía el formulario
        document.getElementById('productSearch').addEventListener('keydown', e => { if (e.key === 'Enter') e.preventDefault(); });
    })();
    </script>
@stop
