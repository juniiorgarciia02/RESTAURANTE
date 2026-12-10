@extends('adminlte::page')

@section('title', $product->exists ? 'Editar Producto' : 'Nuevo Producto')

@section('content')

<div class="container-fluid list-page">

    <h1 class="page-title mb-4">{{ $product->exists ? 'Editar: ' . $product->name : 'Nuevo Producto' }}</h1>

    @include('partials.flash')

    <form method="POST" action="{{ $product->exists ? route('products.update', $product) : route('products.store') }}">
        @csrf
        @if ($product->exists) @method('PUT') @endif

        <div class="row">
            <div class="col-lg-8">
                <div class="card shadow-sm mb-3">
                    <div class="card-body">
                        <div class="form-row">
                            <div class="form-group col-md-6">
                                <label>Código de barras</label>
                                <input type="text" name="barcode" class="form-control @error('barcode') is-invalid @enderror"
                                    value="{{ old('barcode', $product->barcode) }}" placeholder="Escanee aquí" maxlength="50" {{ $product->exists ? '' : 'autofocus' }}>
                                @error('barcode') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="form-group col-md-6">
                                <label>Código interno / PLU <span class="text-muted font-weight-normal">(balanza)</span></label>
                                <input type="text" name="internal_code" class="form-control @error('internal_code') is-invalid @enderror"
                                    value="{{ old('internal_code', $product->internal_code) }}" maxlength="20">
                                @error('internal_code') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                        </div>

                        <div class="form-group">
                            <label>Nombre</label>
                            <input type="text" name="name" class="form-control text-upper @error('name') is-invalid @enderror"
                                value="{{ old('name', $product->name) }}" required maxlength="150">
                            @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="form-row">
                            <div class="form-group col-md-6">
                                <label>Categoría</label>
                                <select name="category_id" class="form-control" required>
                                    <option value="">Seleccione...</option>
                                    @foreach ($categories as $category)
                                        <option value="{{ $category->id }}" {{ old('category_id', $product->category_id) == $category->id ? 'selected' : '' }}>
                                            {{ $category->name }}
                                        </option>
                                    @endforeach
                                </select>
                                @if ($categories->isEmpty())
                                    <small class="text-danger">Primero <a href="{{ route('product-categories.create') }}">cree una categoría</a>.</small>
                                @endif
                            </div>
                            <div class="form-group col-md-6">
                                <label>Unidad base <span class="text-muted font-weight-normal">(inventario y precio)</span></label>
                                <select name="unit" id="unit" class="form-control">
                                    @foreach (\App\Models\Product::UNITS as $key => $label)
                                        <option value="{{ $key }}" {{ old('unit', $product->unit) === $key ? 'selected' : '' }}>{{ $label }}</option>
                                    @endforeach
                                </select>
                                <small class="text-muted" id="unitHelp"></small>
                            </div>
                        </div>

                        <div class="form-group mb-0">
                            <label>Descripción <span class="text-muted font-weight-normal">(opcional)</span></label>
                            <textarea name="description" rows="2" class="form-control text-upper" maxlength="1000">{{ old('description', $product->description) }}</textarea>
                        </div>
                    </div>
                </div>

                <div class="card shadow-sm mb-3">
                    <div class="card-header bg-white"><h6 class="text-uppercase text-muted mb-0">Precio e impuesto</h6></div>
                    <div class="card-body">
                        <div class="form-row">
                            <div class="form-group col-md-4">
                                <label>Costo <small class="text-muted">(sin ITBIS)</small></label>
                                <input type="number" step="0.0001" min="0" name="cost_price" id="cost" class="form-control"
                                    value="{{ old('cost_price', (float) $product->cost_price) }}">
                            </div>
                            <div class="form-group col-md-4">
                                <label>Precio de venta <small class="text-muted">(con ITBIS)</small> <span class="unit-suffix"></span></label>
                                <input type="number" step="0.01" min="0" name="sale_price" id="price" class="form-control @error('sale_price') is-invalid @enderror"
                                    value="{{ old('sale_price', $product->sale_price) }}" required>
                                @error('sale_price') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="form-group col-md-4">
                                <label>ITBIS</label>
                                <select name="tax_rate" id="tax" class="form-control">
                                    @foreach (\App\Models\Product::TAX_RATES as $rate => $label)
                                        <option value="{{ $rate }}" {{ (string) (int) old('tax_rate', $product->tax_rate) === (string) $rate ? 'selected' : '' }}>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="form-group col-md-3">
                                <label>Tipo restaurante</label>
                                <select name="kind" class="form-control">
                                    @foreach (\App\Models\Product::KINDS as $key => $label)
                                        <option value="{{ $key }}" {{ old('kind', $product->kind ?? 'direct') === $key ? 'selected' : '' }}>{{ $key === 'dish' ? 'Plato' : ($key === 'ingredient' ? 'Insumo' : 'Directo') }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="form-group col-md-3">
                                <label>Estación</label>
                                <select name="station" class="form-control">
                                    <option value="">De la categoría</option>
                                    @foreach (\App\Models\ProductCategory::STATIONS as $key => $label)
                                        <option value="{{ $key }}" {{ old('station', $product->station) === $key ? 'selected' : '' }}>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        <div class="bg-light rounded p-2 small" id="priceInfo"></div>

                        <div class="form-row mt-3">
                            <div class="form-group col-md-4 mb-1">
                                <label>Precio por mayor <small class="text-muted">(opcional)</small> <span class="unit-suffix"></span></label>
                                <input type="number" step="0.01" min="0" name="wholesale_price" class="form-control @error('wholesale_price') is-invalid @enderror"
                                    value="{{ old('wholesale_price', $product->wholesale_price) }}">
                                @error('wholesale_price') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="form-group col-md-4 mb-1">
                                <label>Desde <small class="text-muted">(cantidad)</small></label>
                                <input type="number" step="0.001" min="0" name="wholesale_min_qty" class="form-control"
                                    value="{{ old('wholesale_min_qty', $product->wholesale_min_qty !== null ? (float) $product->wholesale_min_qty : '') }}" placeholder="Ej. 12">
                            </div>
                            <div class="col-md-4 small text-muted pt-md-4">
                                Se cobra a <b>clientes mayoristas</b> siempre, y a cualquiera que lleve la cantidad indicada o más.
                            </div>
                        </div>

                        <div class="custom-control custom-switch mt-3">
                            <input type="checkbox" class="custom-control-input" id="allow_price_change" name="allow_price_change" value="1"
                                {{ old('allow_price_change', $product->allow_price_change) ? 'checked' : '' }}>
                            <label class="custom-control-label" for="allow_price_change">Permitir que el cajero cambie el precio al vender</label>
                        </div>
                    </div>
                </div>

                @php
                    $presentationRows = old('presentations', $product->exists
                        ? $product->presentations->map(fn ($p) => [
                            'id' => $p->id, 'name' => $p->name, 'factor' => (float) $p->factor, 'barcode' => $p->barcode,
                            'sale_price' => $p->sale_price, 'sellable' => $p->sellable, 'purchasable' => $p->purchasable,
                        ])->all()
                        : []);
                @endphp

                <div class="card shadow-sm mb-3">
                    <div class="card-header bg-white d-flex justify-content-between align-items-center">
                        <h6 class="text-uppercase text-muted mb-0">Presentaciones <span class="text-lowercase font-weight-normal">(caja, paquete, fardo, saco...)</span></h6>
                        <button type="button" class="btn btn-sm btn-outline-primary" id="addPresentation"><i class="fas fa-plus mr-1"></i> Agregar</button>
                    </div>
                    <div class="card-body p-0">
                        @error('presentations') <div class="alert alert-danger m-2">{{ $message }}</div> @enderror
                        @foreach ($errors->get('presentations.*') as $messages)
                            <div class="alert alert-danger m-2 py-1">{{ $messages[0] }}</div>
                        @endforeach
                        <table class="table table-sm mb-0">
                            <thead class="small text-muted">
                                <tr>
                                    <th style="width:22%">Nombre</th>
                                    <th style="width:14%">Contiene <span class="base-unit-name"></span></th>
                                    <th style="width:22%">Código de barras</th>
                                    <th style="width:16%">Precio <small>(vacío = automático)</small></th>
                                    <th class="text-center">Venta</th>
                                    <th class="text-center">Compra</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody id="presentationRows"></tbody>
                        </table>
                        <div class="small text-muted p-2" id="presentationsEmpty">
                            Ejemplo: <b>Caja</b> que contiene <b>24</b> unidades, con su propio código de barras.
                            Al comprar 3 cajas entran 72 unidades al inventario; al escanear la caja en la caja registradora se venden las 24.
                            Si deja el precio vacío, se cobra contenido × precio base.
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="card shadow-sm mb-3">
                    <div class="card-header bg-white"><h6 class="text-uppercase text-muted mb-0">Inventario</h6></div>
                    <div class="card-body">
                        @if ($product->exists)
                            <div class="stat-label">Existencia actual</div>
                            <div class="stat-value mb-2">{{ $product->formatQuantity($product->stock) }} <small>{{ $product->unit_label }}</small></div>
                            <small class="text-muted d-block mb-3">
                                La existencia cambia con compras, ventas y
                                <a href="{{ route('inventory-adjustments.create', ['product_id' => $product->id]) }}">ajustes de inventario</a>.
                            </small>
                        @else
                            <div class="form-group">
                                <label>Existencia inicial</label>
                                <input type="number" step="0.001" name="initial_stock" class="form-control" value="{{ old('initial_stock', 0) }}">
                            </div>
                        @endif

                        <div class="form-group">
                            <label>Existencia mínima</label>
                            <input type="number" step="0.001" min="0" name="min_stock" class="form-control"
                                value="{{ old('min_stock', (float) $product->min_stock) }}">
                            <small class="text-muted">Avisa cuando quede igual o por debajo.</small>
                        </div>

                        <div class="custom-control custom-switch">
                            <input type="checkbox" class="custom-control-input" id="active" name="active" value="1"
                                {{ old('active', $product->active) ? 'checked' : '' }}>
                            <label class="custom-control-label" for="active">Producto activo</label>
                        </div>
                    </div>
                </div>

                <div class="card shadow-sm">
                    <div class="card-body">
                        <button class="btn btn-primary btn-block"><i class="fas fa-save mr-1"></i> Guardar</button>
                        @unless ($product->exists)
                            <button class="btn btn-outline-primary btn-block" name="create_another" value="1">
                                Guardar y crear otro
                            </button>
                        @endunless
                        <a href="{{ route('products.index') }}" class="btn btn-light btn-block">Cancelar</a>
                    </div>
                </div>
            </div>
        </div>
    </form>

</div>

@stop

@section('css')
    @include('partials.list-page-styles')
@stop

@section('js')
<script>
    (function () {
        const cost = document.getElementById('cost');
        const price = document.getElementById('price');
        const tax = document.getElementById('tax');
        const unit = document.getElementById('unit');
        const info = document.getElementById('priceInfo');

        // Evitar que el Enter del escáner envíe el formulario
        document.querySelector('input[name=barcode]').addEventListener('keydown', e => {
            if (e.key === 'Enter') { e.preventDefault(); document.querySelector('input[name=name]').focus(); }
        });

        function update() {
            const p = parseFloat(price.value) || 0;
            const c = parseFloat(cost.value) || 0;
            const r = parseFloat(tax.value) || 0;
            const base = p / (1 + r / 100);
            const itbis = p - base;
            const margin = base > 0 ? ((base - c) / base) * 100 : 0;
            document.querySelectorAll('.unit-suffix').forEach(el => el.textContent = unit.value === 'unit' ? '' : '/ ' + unit.value);
            info.innerHTML = 'Precio sin ITBIS: <b>' + base.toFixed(2) + '</b> · ITBIS: <b>' + itbis.toFixed(2) + '</b>'
                + ' · Margen: <b class="' + (margin < 0 ? 'text-danger' : 'text-success') + '">' + margin.toFixed(1) + '%</b>';
        }

        [cost, price, tax, unit].forEach(el => el.addEventListener('input', update));
        update();

        /* ---------------- Presentaciones ---------------- */
        const esc = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
        const body = document.getElementById('presentationRows');
        const empty = document.getElementById('presentationsEmpty');
        let pIdx = 0;

        function baseName() {
            return {unit: 'unidades', lb: 'lb', oz: 'oz', kg: 'kg'}[unit.value] || unit.value;
        }

        function refreshPresentations() {
            document.querySelectorAll('.base-unit-name').forEach(el => el.textContent = '(' + baseName() + ')');
            document.getElementById('unitHelp').textContent = unit.value === 'unit'
                ? 'Se vende y se cuenta por unidad.'
                : 'Se vende por peso: en la caja se puede marcar en lb, oz o kg y se convierte solo.';
            const p = parseFloat(price.value) || 0;
            body.querySelectorAll('tr').forEach(tr => {
                const f = parseFloat(tr.querySelector('.p-factor').value) || 0;
                tr.querySelector('.p-price').placeholder = f > 0 ? (p * f).toFixed(2) : '';
            });
            empty.classList.toggle('d-none', body.children.length > 0);
        }

        function addPresentation(r = {}) {
            const i = pIdx++;
            const tr = document.createElement('tr');
            const checked = (v, def) => (v === undefined || v === null ? def : (v === true || v === 1 || v === '1')) ? 'checked' : '';
            tr.innerHTML = `
                <td><input type="hidden" name="presentations[${i}][id]" value="${esc(r.id || '')}">
                    <input type="text" name="presentations[${i}][name]" class="form-control form-control-sm text-upper" maxlength="30" placeholder="Caja" value="${esc(r.name)}" required></td>
                <td><input type="number" step="0.0001" min="0.0001" name="presentations[${i}][factor]" class="form-control form-control-sm text-right p-factor" placeholder="24" value="${esc(r.factor)}" required></td>
                <td><input type="text" name="presentations[${i}][barcode]" class="form-control form-control-sm p-barcode" maxlength="50" placeholder="Escanee" value="${esc(r.barcode)}"></td>
                <td><input type="number" step="0.01" min="0" name="presentations[${i}][sale_price]" class="form-control form-control-sm text-right p-price" value="${esc(r.sale_price)}"></td>
                <td class="text-center"><input type="hidden" name="presentations[${i}][sellable]" value="0"><input type="checkbox" name="presentations[${i}][sellable]" value="1" ${checked(r.sellable, true)}></td>
                <td class="text-center"><input type="hidden" name="presentations[${i}][purchasable]" value="0"><input type="checkbox" name="presentations[${i}][purchasable]" value="1" ${checked(r.purchasable, true)}></td>
                <td class="text-right"><button type="button" class="btn btn-sm btn-light text-danger p-remove" title="Quitar"><i class="fas fa-times"></i></button></td>`;
            body.appendChild(tr);
            refreshPresentations();
            return tr;
        }

        document.getElementById('addPresentation').addEventListener('click', () => addPresentation().querySelector('input[type=text]').focus());
        body.addEventListener('click', (e) => { if (e.target.closest('.p-remove')) { e.target.closest('tr').remove(); refreshPresentations(); } });
        body.addEventListener('input', refreshPresentations);
        // El Enter del escáner no debe enviar el formulario
        body.addEventListener('keydown', (e) => { if (e.key === 'Enter' && e.target.classList.contains('p-barcode')) e.preventDefault(); });
        [price, unit].forEach(el => el.addEventListener('input', refreshPresentations));
        unit.addEventListener('change', refreshPresentations);

        @json(array_values($presentationRows)).forEach(r => addPresentation(r));
        refreshPresentations();
    })();
</script>
@stop
