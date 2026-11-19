@extends('adminlte::page')

@section('title', 'Registrar Compra')

@section('content')

<div class="container-fluid list-page">

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
        <h1 class="page-title mb-0">Registrar Compra</h1>
        <a href="{{ route('purchases.index') }}" class="btn btn-outline-secondary"><i class="fas fa-arrow-left mr-1"></i> Volver</a>
    </div>

    @include('partials.flash')

    @if ($suppliers->isEmpty())
        <div class="alert alert-warning">Primero <a href="{{ route('suppliers.create') }}">registre un suplidor</a>.</div>
    @endif

    <form method="POST" action="{{ route('purchases.store') }}" id="purchaseForm">
        @csrf

        <div class="card shadow-sm mb-3">
            <div class="card-body">
                <div class="form-row">
                    <div class="form-group col-md-4">
                        <label>Suplidor</label>
                        <select name="supplier_id" class="form-control" required>
                            <option value="">Seleccione...</option>
                            @foreach ($suppliers as $supplier)
                                <option value="{{ $supplier->id }}" {{ old('supplier_id') == $supplier->id ? 'selected' : '' }}>
                                    {{ $supplier->name }} {{ $supplier->document_number ? '(' . $supplier->document_number . ')' : '' }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group col-md-2">
                        <label>Fecha</label>
                        <input type="date" name="purchase_date" class="form-control" value="{{ old('purchase_date', now()->toDateString()) }}" max="{{ now()->toDateString() }}" required>
                    </div>
                    <div class="form-group col-md-2">
                        <label>No. factura</label>
                        <input type="text" name="supplier_invoice" class="form-control" value="{{ old('supplier_invoice') }}" maxlength="50">
                    </div>
                    <div class="form-group col-md-2">
                        <label>NCF del suplidor</label>
                        <input type="text" name="supplier_ncf" class="form-control text-uppercase" value="{{ old('supplier_ncf') }}" maxlength="13" placeholder="B0100000001">
                    </div>
                    <div class="form-group col-md-2">
                        <label>Pago</label>
                        <select name="payment_status" id="paymentStatus" class="form-control">
                            <option value="paid" {{ old('payment_status') === 'paid' ? 'selected' : '' }}>Pagada</option>
                            <option value="pending" {{ old('payment_status') === 'pending' ? 'selected' : '' }}>A crédito</option>
                        </select>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group col-md-4" id="paymentMethodGroup">
                        <label>Forma de pago</label>
                        <select name="payment_method" class="form-control">
                            @foreach (['transfer' => 'Transferencia', 'check' => 'Cheque', 'cash' => 'Efectivo de caja (sale del turno)', 'card' => 'Tarjeta'] as $key => $label)
                                <option value="{{ $key }}" {{ old('payment_method', 'transfer') === $key ? 'selected' : '' }}>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group col-md-8">
                        <label>Tipo de compra (606)</label>
                        <select name="expense_type" class="form-control">
                            @foreach (\App\Support\Dgii::EXPENSE_TYPES as $code => $label)
                                <option value="{{ $code }}" {{ old('expense_type', '09') === $code ? 'selected' : '' }}>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                @php($b11Type = \App\Models\NcfSequence::purchaseType(\App\Models\CompanySetting::current()))
                @if ($b11Type)
                    <div class="custom-control custom-switch mb-3">
                        <input type="checkbox" class="custom-control-input" id="issue_b11" name="issue_b11" value="1" {{ old('issue_b11') ? 'checked' : '' }}>
                        <label class="custom-control-label" for="issue_b11">
                            Suplidor informal: el supermercado emite el <strong>comprobante de compras ({{ $b11Type }})</strong>
                            <small class="text-muted">(agricultores, vendedores sin RNC; el suplidor debe tener cédula registrada)</small>
                        </label>
                    </div>
                @endif

                <details class="mb-1" {{ old('itbis_withheld') || old('isr_withheld') ? 'open' : '' }}>
                    <summary class="text-muted small">Retenciones de ITBIS / ISR (servicios y personas físicas)</summary>
                    <div class="form-row mt-2">
                        <div class="form-group col-md-3">
                            <label class="small">ITBIS retenido</label>
                            <input type="number" step="0.01" min="0" name="itbis_withheld" class="form-control form-control-sm" value="{{ old('itbis_withheld') }}">
                        </div>
                        <div class="form-group col-md-3">
                            <label class="small">ISR retenido</label>
                            <input type="number" step="0.01" min="0" name="isr_withheld" class="form-control form-control-sm" value="{{ old('isr_withheld') }}">
                        </div>
                        <div class="form-group col-md-6">
                            <label class="small">Tipo de retención ISR</label>
                            <select name="isr_withholding_type" class="form-control form-control-sm">
                                <option value="">—</option>
                                @foreach (\App\Support\Dgii::ISR_WITHHOLDING_TYPES as $code => $label)
                                    <option value="{{ $code }}" {{ old('isr_withholding_type') === $code ? 'selected' : '' }}>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12 small text-muted">Lo retenido se descuenta de lo que se le paga al suplidor y se declara en el IR-17. Confirme los porcentajes con su contador.</div>
                    </div>
                </details>
            </div>
        </div>

        <div class="card shadow-sm mb-3">
            <div class="card-body">
                <div class="mb-3">
                    <input type="text" id="productSearch" class="form-control form-control-lg" placeholder="Escanee o busque un producto para agregarlo" autocomplete="off">
                </div>

                <table class="table table-sm list-table">
                    <thead>
                        <tr>
                            <th>Producto</th>
                            <th style="width:110px" class="text-right">Cantidad</th>
                            <th style="width:150px">Unidad</th>
                            <th style="width:140px" class="text-right">Costo por unidad (sin ITBIS)</th>
                            <th style="width:110px">ITBIS</th>
                            <th class="text-right">Subtotal</th>
                            <th class="text-right">ITBIS</th>
                            <th class="text-right">Total</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody id="rows"></tbody>
                    <tfoot>
                        <tr class="font-weight-bold">
                            <td colspan="5" class="text-right">Totales</td>
                            <td class="text-right" id="fSubtotal">0.00</td>
                            <td class="text-right" id="fTax">0.00</td>
                            <td class="text-right h5 font-weight-bold" id="fTotal">0.00</td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        <div class="card shadow-sm">
            <div class="card-body">
                <div class="form-group">
                    <label>Notas</label>
                    <textarea name="notes" rows="2" class="form-control">{{ old('notes') }}</textarea>
                </div>
                <button class="btn btn-primary btn-lg"><i class="fas fa-save mr-1"></i> Registrar compra</button>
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
        const rows = document.getElementById('rows');
        const esc = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
        const money = (n) => (Math.round(n * 100) / 100).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
        let idx = 0;

        const baseLabel = (p) => p.unit === 'unit' ? 'unidades' : p.unit;
        const fmtNum = (n) => String(Math.round(n * 10000) / 10000);

        // Unidades de compra del producto (base, lb/oz/kg, Caja x24...)
        const unitsOf = (p) => (p.units && p.units.length) ? p.units : [{key: 'base', label: 'Unidad', factor: 1, integer: p.unit === 'unit'}];
        const unitOf = (tr) => {
            const p = JSON.parse(tr.dataset.json);
            return unitsOf(p).find(u => u.key === tr.querySelector('.unit').value) || unitsOf(p)[0];
        };

        function addRow(p, qty = '', cost = null, taxRate = null, unitKey = null) {
            unitKey = unitKey || p.scanned_unit || 'base';
            const existing = rows.querySelector(`tr[data-product="${p.id}"][data-unit="${unitKey}"]`);
            if (existing) {
                const q = existing.querySelector('.qty');
                q.value = (parseFloat(q.value) || 0) + 1;
                q.focus(); q.select();
                recalc();
                return;
            }
            const i = idx++;
            const rate = taxRate ?? Number(p.tax_rate);
            const units = unitsOf(p);
            const unit = units.find(u => u.key === unitKey) || units[0];
            const tr = document.createElement('tr');
            tr.dataset.product = p.id;
            tr.dataset.unit = unit.key;
            tr.dataset.json = JSON.stringify(p);
            tr.innerHTML = `
                <td><input type="hidden" name="items[${i}][product_id]" value="${p.id}">
                    <div class="font-weight-bold">${esc(p.name)}</div><small class="text-muted">${esc(p.barcode || '')}</small>
                    <div class="small text-info base-info"></div></td>
                <td><input type="number" step="${unit.integer ? '1' : '0.001'}" min="0.001" name="items[${i}][quantity]" class="form-control form-control-sm text-right qty" value="${esc(qty)}" required></td>
                <td><select name="items[${i}][unit]" class="form-control form-control-sm unit">
                        ${units.map(u => `<option value="${esc(u.key)}" ${u.key === unit.key ? 'selected' : ''}>${esc(u.label)}</option>`).join('')}
                    </select></td>
                <td><input type="number" step="0.0001" min="0" name="items[${i}][cost]" class="form-control form-control-sm text-right cost" value="${esc(cost ?? Math.round(Number(p.cost_price) * unit.factor * 10000) / 10000)}" required></td>
                <td><select name="items[${i}][tax_rate]" class="form-control form-control-sm tax">
                        <option value="18" ${rate == 18 ? 'selected' : ''}>18%</option>
                        <option value="16" ${rate == 16 ? 'selected' : ''}>16%</option>
                        <option value="0" ${rate == 0 ? 'selected' : ''}>Exento</option>
                    </select></td>
                <td class="text-right sub">0.00</td>
                <td class="text-right tx">0.00</td>
                <td class="text-right tot font-weight-bold">0.00</td>
                <td><button type="button" class="btn btn-sm btn-light text-danger remove"><i class="fas fa-times"></i></button></td>`;
            rows.appendChild(tr);
            tr.querySelector('.qty').focus();
            recalc();
        }

        function recalc() {
            let s = 0, t = 0;
            rows.querySelectorAll('tr').forEach(tr => {
                const q = parseFloat(tr.querySelector('.qty').value) || 0;
                const c = parseFloat(tr.querySelector('.cost').value) || 0;
                const r = parseFloat(tr.querySelector('.tax').value) || 0;
                const sub = Math.round(q * c * 100) / 100;
                const tax = Math.round(sub * r) / 100;
                // Equivalencia en unidad base: "3 Caja x24 = 72 unidades · costo 60.00 c/u"
                const u = unitOf(tr);
                const p = JSON.parse(tr.dataset.json);
                tr.querySelector('.base-info').textContent = u.key !== 'base' && q > 0
                    ? `= ${fmtNum(q * u.factor)} ${baseLabel(p)} · costo ${money(c / u.factor)} c/u`
                    : '';
                tr.querySelector('.sub').textContent = money(sub);
                tr.querySelector('.tx').textContent = money(tax);
                tr.querySelector('.tot').textContent = money(sub + tax);
                s += sub; t += tax;
            });
            document.getElementById('fSubtotal').textContent = money(s);
            document.getElementById('fTax').textContent = money(t);
            document.getElementById('fTotal').textContent = money(s + t);
        }

        rows.addEventListener('input', recalc);
        rows.addEventListener('change', (e) => {
            // Al cambiar la unidad: ajustar el paso de la cantidad y sugerir el costo de esa unidad
            if (e.target.classList.contains('unit')) {
                const tr = e.target.closest('tr');
                const p = JSON.parse(tr.dataset.json);
                const u = unitOf(tr);
                tr.dataset.unit = u.key;
                tr.querySelector('.qty').step = u.integer ? '1' : '0.001';
                tr.querySelector('.cost').value = Math.round(Number(p.cost_price) * u.factor * 10000) / 10000;
            }
            recalc();
        });
        rows.addEventListener('click', (e) => {
            if (e.target.closest('.remove')) { e.target.closest('tr').remove(); recalc(); }
        });
        rows.addEventListener('keydown', (e) => {
            // Enter en la fila vuelve al buscador (no envía el formulario)
            if (e.key === 'Enter') { e.preventDefault(); document.getElementById('productSearch').focus(); }
        });

        productPicker(document.getElementById('productSearch'), (p) => addRow(p, 1));

        const status = document.getElementById('paymentStatus');
        const toggleMethod = () => document.getElementById('paymentMethodGroup').classList.toggle('d-none', status.value !== 'paid');
        status.addEventListener('change', toggleMethod);
        toggleMethod();

        // Restaurar líneas tras un error de validación
        @json($oldRows).forEach(r => addRow(r.product, r.quantity, r.cost, r.tax_rate, r.unit));

        document.getElementById('purchaseForm').addEventListener('submit', (e) => {
            if (!rows.querySelector('tr')) { e.preventDefault(); alert('Agregue al menos un producto.'); }
        });
    })();
    </script>
@stop
