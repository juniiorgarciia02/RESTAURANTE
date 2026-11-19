@extends('adminlte::page')

@section('title', 'Punto de Venta')

@section('classes_body', 'sidebar-collapse')

@section('content_header')
@stop

@section('content')

<div class="pos-wrapper">

    {{-- ===================== IZQUIERDA: ESCANEO Y CARRITO ===================== --}}
    <div class="pos-left">

        <div class="pos-topbar">
            <div>
                <span class="badge badge-success"><i class="fas fa-cash-register mr-1"></i>{{ $session->cashRegister->name }}</span>
                <span class="text-muted small ml-2">Turno #{{ $session->id }} · {{ auth()->user()->name }}</span>
            </div>
            <div class="text-muted small d-none d-md-block">
                <kbd>F2</kbd> Buscar · <kbd>F4</kbd> Cliente @can('customers.manage')· <kbd>Alt+N</kbd> Nuevo cliente @endcan· <kbd>F8</kbd> Quitar último · <kbd>F9</kbd> Pre-cuenta · <kbd>F12</kbd> Cobrar
                <span class="ml-1" title="En laptops donde las teclas F hacen otra cosa">(o <kbd>Alt+B</kbd> <kbd>Alt+C</kbd> <kbd>Alt+P</kbd> <kbd>Alt+X</kbd>)</span>
            </div>
        </div>

        <div class="scan-box">
            <i class="fas fa-barcode"></i>
            <input type="text" id="scanInput" class="form-control form-control-lg" autocomplete="off" autofocus
                placeholder="Escanee o escriba código / nombre   (ej. 3*7501234567890 · PC-45 para una pre-cuenta)">
        </div>

        <div id="ecfBanner" class="alert alert-warning py-1 px-2 mb-2 {{ $ecfUnsent > 0 ? '' : 'd-none' }}">
            <i class="fas fa-wifi mr-1"></i>
            <strong id="ecfBannerCount">{{ $ecfUnsent }}</strong> factura(s) electrónica(s) pendiente(s) de envío a la DGII.
            Puede seguir vendiendo: se envían solas cuando vuelva el internet.
        </div>

        <div id="quoteBanner" class="alert alert-info py-1 px-2 mb-2 d-none">
            <div class="d-flex justify-content-between align-items-center">
                <span><i class="fas fa-file-alt mr-1"></i> Cobrando la pre-cuenta <strong id="quoteBannerNumber"></strong></span>
                <button type="button" class="btn btn-sm btn-link p-0" id="quoteBannerClear">Desligar</button>
            </div>
        </div>

        <div class="cart-card">
            <table class="table table-sm mb-0 cart-table">
                <thead>
                    <tr>
                        <th style="width:45%">Producto</th>
                        <th class="text-center" style="width:16%">Cant.</th>
                        <th class="text-right">Precio</th>
                        @if ($canDiscount)<th class="text-right">Desc.</th>@endif
                        <th class="text-right">Total</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody id="cartBody"></tbody>
            </table>
            <div id="cartEmpty" class="text-center text-muted py-5">
                <i class="fas fa-shopping-basket fa-3x mb-3 d-block" style="opacity:.3"></i>
                Escanee un producto para comenzar
            </div>
        </div>
    </div>

    {{-- ===================== DERECHA: CLIENTE, FISCAL Y TOTALES ===================== --}}
    <div class="pos-right">

        <div class="panel">
            <div class="panel-title"><i class="fas fa-user mr-1"></i> Cliente</div>

            <div class="position-relative" id="customerSearchBox">
                <div class="input-group">
                    <input type="text" id="customerSearch" class="form-control" placeholder="Buscar por nombre o RNC/cédula" autocomplete="off">
                    @can('customers.manage')
                        <div class="input-group-append">
                            <button type="button" class="btn btn-outline-primary" id="btnNewCustomer" title="Nuevo cliente (Alt+N)">
                                <i class="fas fa-user-plus"></i>
                            </button>
                        </div>
                    @endcan
                </div>
                <div id="customerResults" class="dropdown-menu w-100"></div>
            </div>

            <div id="customerSelected" class="selected-customer d-none">
                <div>
                    <div class="font-weight-bold" id="customerSelectedName"></div>
                    <div class="small text-muted" id="customerSelectedDoc"></div>
                </div>
                <button type="button" class="btn btn-sm btn-light" id="customerClear" title="Quitar"><i class="fas fa-times"></i></button>
            </div>

            @if ($settings->ncf_enabled)
                <div class="form-group mt-2 mb-2">
                    <label class="small text-muted mb-1">Comprobante</label>
                    <select id="ncfType" class="form-control">
                        @foreach ($ncfTypes as $type)
                            <option value="{{ $type['code'] }}" data-final="{{ $type['final_consumer'] ? 1 : 0 }}"
                                {{ $type['available'] ? '' : 'disabled' }}
                                {{ $type['final_consumer'] && $type['available'] ? 'selected' : '' }}>
                                {{ $type['label'] }}{{ $type['available'] ? '' : ' (sin rango disponible)' }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div id="fiscalFields" class="d-none">
                    <div class="form-row">
                        <div class="col-5">
                            <select id="docType" class="form-control form-control-sm">
                                <option value="rnc">RNC</option>
                                <option value="cedula">Cédula</option>
                            </select>
                        </div>
                        <div class="col-7">
                            <input type="text" id="docNumber" class="form-control form-control-sm" placeholder="Número" maxlength="13" data-mask="doc" data-doc-type-from="#docType">
                        </div>
                    </div>
                    <input type="text" id="customerName" class="form-control form-control-sm mt-1 text-upper" placeholder="Razón social / nombre" maxlength="150">
                </div>
            @endif
        </div>

        <div class="panel totals">
            <div class="d-flex justify-content-between"><span>Artículos</span><span id="tItems">0</span></div>
            <div class="d-flex justify-content-between"><span>Subtotal (sin ITBIS)</span><span id="tSubtotal">0.00</span></div>
            <div class="d-flex justify-content-between" id="tDiscountRow"><span>Descuentos</span><span id="tDiscount">0.00</span></div>
            <div class="d-flex justify-content-between"><span>ITBIS</span><span id="tTax">0.00</span></div>
            <div class="d-flex justify-content-between text-success d-none" id="tSavingsRow"><span><i class="fas fa-tags mr-1"></i>Ahorro en ofertas</span><span id="tSavings">0.00</span></div>
            <div class="grand-total">
                <span>TOTAL</span>
                <span>RD$ <span id="tTotal">0.00</span></span>
            </div>
        </div>

        <button type="button" class="btn btn-success btn-lg btn-block pay-btn" id="btnPay" disabled>
            <i class="fas fa-money-bill-wave mr-2"></i> COBRAR <small>(F12)</small>
        </button>

        <button type="button" class="btn btn-outline-primary btn-block mt-2" id="btnQuote" disabled>
            <i class="fas fa-file-alt mr-1"></i> Pre-cuenta (NO es factura) <small>(F9)</small>
        </button>

        <div class="d-flex mt-2">
            <button type="button" class="btn btn-outline-danger btn-block mr-1" id="btnClear">
                <i class="fas fa-trash mr-1"></i> Cancelar venta
            </button>
            <a href="{{ route('cash-sessions.current') }}" class="btn btn-outline-secondary btn-block ml-1 mt-0">
                <i class="fas fa-cash-register mr-1"></i> Mi turno
            </a>
        </div>
    </div>
</div>

{{-- ===================== MODAL BÚSQUEDA ===================== --}}
<div class="modal fade" id="searchModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <input type="text" id="searchInput" class="form-control form-control-lg" placeholder="Nombre del producto..." autocomplete="off">
            </div>
            <div class="modal-body p-0">
                <table class="table table-hover table-sm mb-0">
                    <tbody id="searchResults"></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

{{-- ===================== MODAL PESO / CANTIDAD ===================== --}}
<div class="modal fade" id="qtyModal" tabindex="-1">
    <div class="modal-dialog modal-sm">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title" id="qtyTitle"></h5></div>
            <div class="modal-body">
                <label id="qtyLabel" class="small text-muted"></label>
                <div class="input-group input-group-lg">
                    <input type="number" step="0.001" min="0.001" id="qtyInput" class="form-control text-right">
                    <div class="input-group-append">
                        <select id="qtyUnit" class="custom-select" style="max-width:90px"></select>
                    </div>
                </div>
                <div class="d-flex mt-2" id="qtyQuick">
                    <button type="button" class="btn btn-outline-secondary flex-fill mr-1 js-quick" data-qty="0.25">¼</button>
                    <button type="button" class="btn btn-outline-secondary flex-fill mr-1 js-quick" data-qty="0.5">½</button>
                    <button type="button" class="btn btn-outline-secondary flex-fill js-quick" data-qty="1">1</button>
                </div>
                <div class="text-right mt-2 text-muted" id="qtyPreview"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-primary" id="qtyOk">Agregar</button>
            </div>
        </div>
    </div>
</div>

{{-- ===================== MODAL COBRO ===================== --}}
<div class="modal fade" id="payModal" tabindex="-1" data-backdrop="static">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h4 class="modal-title">Cobrar RD$ <span id="payTotal"></span></h4>
                <button type="button" class="close" data-dismiss="modal">&times;</button>
            </div>
            <div class="modal-body">

                <div class="mb-3">
                    @foreach ($paymentMethods as $key => $label)
                        <button type="button" class="btn btn-outline-primary mr-1 mb-1 add-payment" data-method="{{ $key }}">
                            <i class="fas fa-plus mr-1"></i>{{ $label }}
                        </button>
                    @endforeach
                </div>

                <table class="table table-sm">
                    <thead><tr><th>Forma de pago</th><th style="width:30%">Monto</th><th>Referencia / aprobación</th><th></th></tr></thead>
                    <tbody id="paymentRows"></tbody>
                </table>

                <div id="quickCash" class="mb-3"></div>

                <div class="row text-center pay-summary">
                    <div class="col"><div class="stat-label">Pagado</div><div id="paidAmount">0.00</div></div>
                    <div class="col"><div class="stat-label">Restante</div><div id="remainingAmount" class="text-danger">0.00</div></div>
                    <div class="col"><div class="stat-label">Cambio</div><div id="changeAmount" class="text-success">0.00</div></div>
                </div>

                <div id="payError" class="alert alert-danger mt-3 d-none"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-dismiss="modal">Volver</button>
                <button type="button" class="btn btn-success btn-lg" id="btnConfirmPay">
                    <i class="fas fa-check mr-1"></i> Confirmar (Enter)
                </button>
            </div>
        </div>
    </div>
</div>

{{-- ===================== MODAL VENTA COMPLETADA ===================== --}}
<div class="modal fade" id="doneModal" tabindex="-1">
    <div class="modal-dialog modal-sm">
        <div class="modal-content text-center">
            <div class="modal-body py-4">
                <i class="fas fa-check-circle fa-4x text-success mb-3"></i>
                <h5 id="doneInvoice"></h5>
                <div class="text-muted" id="doneNcf"></div>
                <div class="display-4 text-success mt-2" id="doneChange"></div>
                <div class="text-muted">Cambio</div>
            </div>
            <div class="modal-footer justify-content-center">
                <button type="button" class="btn btn-outline-secondary" id="btnReprint"><i class="fas fa-print mr-1"></i> Reimprimir</button>
                <button type="button" class="btn btn-primary" data-dismiss="modal">Nueva venta (Enter)</button>
            </div>
        </div>
    </div>
</div>

{{-- ===================== MODAL NUEVO CLIENTE ===================== --}}
@can('customers.manage')
<div class="modal fade" id="newCustomerModal" tabindex="-1" data-backdrop="static">
    <div class="modal-dialog">
        <form class="modal-content" id="newCustomerForm" autocomplete="off" novalidate>
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-user-plus mr-1"></i> Nuevo cliente</h5>
                <button type="button" class="close" data-dismiss="modal">&times;</button>
            </div>
            <div class="modal-body">
                <div class="alert alert-danger d-none" id="ncError"></div>
                <div class="form-group">
                    <label for="ncName">Nombre o razón social <span class="text-danger">*</span></label>
                    <input type="text" id="ncName" class="form-control form-control-lg text-upper" maxlength="150" required>
                </div>
                <div class="form-row">
                    <div class="form-group col-5">
                        <label for="ncDocType">Documento</label>
                        <select id="ncDocType" class="form-control">
                            <option value="">Sin documento</option>
                            <option value="cedula">Cédula</option>
                            <option value="rnc">RNC</option>
                            <option value="pasaporte">Pasaporte</option>
                        </select>
                    </div>
                    <div class="form-group col-7">
                        <label for="ncDocNumber">Número</label>
                        <input type="text" id="ncDocNumber" class="form-control" maxlength="20" disabled data-mask="doc" data-doc-type-from="#ncDocType">
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group col-6">
                        <label for="ncPhone">Teléfono / WhatsApp</label>
                        <input type="tel" id="ncPhone" class="form-control" maxlength="12" data-mask="phone" placeholder="809-555-1234">
                    </div>
                    <div class="form-group col-6">
                        <label for="ncEmail">Correo</label>
                        <input type="email" id="ncEmail" class="form-control" maxlength="150">
                    </div>
                </div>
                <div class="form-group mb-1">
                    <label for="ncAddress">Dirección</label>
                    <input type="text" id="ncAddress" class="form-control text-upper" maxlength="500">
                </div>
                <small class="text-muted">El crédito y el precio por mayor los asigna un supervisor desde <strong>Clientes</strong>.</small>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-dismiss="modal">Cancelar (Esc)</button>
                <button type="submit" class="btn btn-primary" id="ncSave"><i class="fas fa-save mr-1"></i> Guardar y usar (Enter)</button>
            </div>
        </form>
    </div>
</div>
@endcan

{{-- ===================== MODAL PRE-CUENTA CREADA ===================== --}}
<div class="modal fade" id="quoteDoneModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Pre-cuenta <span id="quoteDoneNumber" class="font-weight-bold"></span></h5>
                <button type="button" class="close" data-dismiss="modal">&times;</button>
            </div>
            <div class="modal-body">
                <div class="text-center mb-3">
                    <div class="display-4" id="quoteDoneTotal"></div>
                    <div class="text-muted">NO es venta: no se cobró nada ni se movió inventario.</div>
                </div>
                <button type="button" class="btn btn-outline-secondary btn-block btn-lg" id="btnQuotePrint">
                    <i class="fas fa-print mr-1"></i> Imprimir (Enter)
                </button>
                <hr>
                <label for="quotePhone" class="mb-1"><i class="fab fa-whatsapp text-success mr-1"></i> Enviar por WhatsApp</label>
                <div class="input-group input-group-lg">
                    <input type="tel" id="quotePhone" class="form-control" placeholder="Teléfono, ej. 809-555-1234" autocomplete="off" maxlength="12" data-mask="phone">
                    <div class="input-group-append">
                        <button type="button" class="btn btn-success" id="btnQuoteWhatsapp"><i class="fab fa-whatsapp mr-1"></i> Enviar</button>
                    </div>
                </div>
                <small class="text-muted">Se abre WhatsApp con el mensaje listo; solo pulse "Enviar". Sin teléfono, WhatsApp le deja elegir el contacto.</small>
            </div>
        </div>
    </div>
</div>

@stop

@section('css')
    @include('partials.list-page-styles')
    <style>
        .content-wrapper > .content { padding: .5rem; }
        .pos-wrapper { display: flex; gap: .75rem; height: calc(100vh - 80px); }
        .pos-left { flex: 1 1 auto; display: flex; flex-direction: column; min-width: 0; }
        .pos-right { width: 360px; flex-shrink: 0; display: flex; flex-direction: column; }
        .pos-topbar { display: flex; justify-content: space-between; align-items: center; margin-bottom: .5rem; }
        .scan-box { position: relative; margin-bottom: .5rem; }
        .scan-box i { position: absolute; left: 16px; top: 50%; transform: translateY(-50%); color: #8892a0; font-size: 1.3rem; }
        .scan-box input { padding-left: 3rem; font-size: 1.25rem; border: 2px solid #007bff; }
        .cart-card { flex: 1 1 auto; overflow: auto; background: #fff; border-radius: .6rem; box-shadow: 0 1px 3px rgba(0,0,0,.08); }
        .cart-table thead th { position: sticky; top: 0; background: #f8f9fb; font-size: .75rem; text-transform: uppercase; color: #8892a0; }
        .cart-table td { vertical-align: middle; }
        .cart-table tr.flash { animation: flash .6s; }
        @keyframes flash { from { background: #d4edda; } to { background: transparent; } }
        .cart-table input { max-width: 100px; display: inline-block; }
        .panel { background: #fff; border-radius: .6rem; box-shadow: 0 1px 3px rgba(0,0,0,.08); padding: .75rem; margin-bottom: .75rem; }
        .panel-title { font-size: .75rem; text-transform: uppercase; color: #8892a0; font-weight: 600; margin-bottom: .5rem; }
        .selected-customer { display: flex; justify-content: space-between; align-items: center; background: #eef6ff; border-radius: .4rem; padding: .4rem .6rem; margin-top: .4rem; }
        #customerResults.show { display: block; max-height: 260px; overflow: auto; }
        .totals > div { padding: .15rem 0; }
        .grand-total { display: flex; justify-content: space-between; font-size: 1.8rem; font-weight: 700; border-top: 2px solid #eee; margin-top: .4rem; padding-top: .4rem; color: #1e7e34; }
        .pay-btn { font-size: 1.4rem; padding: 1rem; margin-top: auto; }
        .pay-summary > div > div:last-child { font-size: 1.6rem; font-weight: 700; }
        @media (max-width: 991px) {
            .pos-wrapper { flex-direction: column; height: auto; }
            .pos-right { width: 100%; }
            .cart-card { min-height: 300px; }
        }
    </style>
@stop

@section('js')
<script>
(function () {
    'use strict';

    const URLS = {
        lookup: @json(route('pos.lookup')),
        search: @json(route('pos.search')),
        customers: @json(route('pos.customers')),
        customerStore: @json(route('pos.customers.store')),
        quote: @json(route('pos.quote')),
        quoteStore: @json(route('pos.quotes.store')),
        quoteLookup: @json(route('pos.quotes.lookup')),
        store: @json(route('pos.store')),
    };
    const CSRF = @json(csrf_token());
    const CAN_DISCOUNT = @json($canDiscount);
    const NCF_ENABLED = @json((bool) $settings->ncf_enabled);
    const CAN_CREATE_CUSTOMER = @json(auth()->user()->can('customers.manage'));
    const FINAL_CONSUMER_THRESHOLD = @json($finalConsumerThreshold);
    const PAYMENT_LABELS = @json($paymentMethods);
    const ALLOW_NEGATIVE_STOCK = @json((bool) $settings->allow_negative_stock);

    /* ------------------------------------------------------------------ */
    /* Estado                                                              */
    /* ------------------------------------------------------------------ */
    let cart = [];          // {key, product, unit, quantity, unit_price, discount}  unit = {key,label,factor,price,own_price,integer}
    let payments = [];      // {method, amount, reference}
    let customer = null;    // {id, full_name, document_type, document_number}
    let lastReceiptUrl = null;
    let currentQuote = null; // pre-cuenta que se está cobrando {id, number}
    let keySeq = 0;
    let busy = false;

    const $ = (sel) => document.querySelector(sel);
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const round2 = (n) => Math.round((n + Number.EPSILON) * 100) / 100;
    const money = (n) => round2(n).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    const round4 = (n) => Math.round((n + Number.EPSILON) * 10000) / 10000;
    const fmtNum = (n, max = 3) => String(Math.round(n * 10 ** max) / 10 ** max);
    const fmtQty = (item) => item.unit.integer ? String(item.quantity) : fmtNum(item.quantity);
    const baseQty = (item) => round4(item.quantity * item.unit.factor);
    const fmtStock = (p) => p.is_weighted ? fmtNum(p.stock, 4) + ' ' + p.unit : String(p.stock);

    // Unidades en que se vende el producto (base, lb/oz/kg, Caja x24...)
    function unitsOf(product) {
        return (product.units && product.units.length) ? product.units
            : [{key: 'base', label: product.is_weighted ? product.unit : 'Unidad', factor: 1, price: product.price, own_price: false, integer: !product.is_weighted}];
    }
    function unitOf(product, key) {
        const units = unitsOf(product);
        return units.find(u => u.key === key) || units[0];
    }

    // Mismo cálculo que SaleService::calculateLine (enteros: diezmilésimas x centavos)
    function calcCents(quantity, price) {
        return Math.round(Math.round(quantity * 10000) * Math.round(price * 100) / 10000);
    }

    /* Cotización del servidor (ofertas, por mayor). Cada línea guarda la
       cotización junto con la "firma" del estado con que se pidió; si la
       línea cambió desde entonces se usa el cálculo local hasta que llegue
       la nueva. Al cobrar siempre se pide una cotización fresca. */
    const lineSig = (item) => [item.quantity, item.unit.key, item.price_edited ? item.unit_price : '', item.discount || 0, customer?.id || ''].join('|');
    const quoted = (item) => item.quote && item.quoteSig === lineSig(item) ? item.quote : null;

    function itemsPayload() {
        return cart.map(i => ({
            product_id: i.product.id,
            quantity: i.quantity,
            unit: i.unit.key,
            unit_price: i.product.allow_price_change && i.price_edited ? i.unit_price : null,
            discount: i.discount || 0,
        }));
    }

    let quoteSeq = 0, quoteTimer = null;
    async function requestQuote() {
        clearTimeout(quoteTimer);
        if (!cart.length) return {ok: true};
        const seq = ++quoteSeq;
        const snapshot = cart.map(item => ({item, sig: lineSig(item)}));
        let res, data;
        try {
            res = await fetch(URLS.quote, {
                method: 'POST',
                headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF},
                body: JSON.stringify({items: itemsPayload(), customer_id: customer?.id ?? null}),
            });
            data = await res.json().catch(() => ({}));
        } catch (e) {
            return {ok: false, message: 'Error de conexión con el servidor.'};
        }
        if (seq !== quoteSeq) return {ok: false, stale: true};
        if (!res.ok || !data.success) return {ok: false, message: data.message || 'No se pudo calcular el precio.'};
        snapshot.forEach((s, idx) => {
            if (data.lines[idx] && lineSig(s.item) === s.sig) { s.item.quote = data.lines[idx]; s.item.quoteSig = s.sig; }
        });
        render(null, true);
        return {ok: true, data};
    }
    function scheduleQuote() {
        clearTimeout(quoteTimer);
        if (cart.length) quoteTimer = setTimeout(requestQuote, 150);
    }
    // Cotización fresca y vigente (reintenta si otra cotización se cruzó)
    async function freshQuote() {
        for (let i = 0; i < 3; i++) {
            const r = await requestQuote();
            if (!r.stale) return r;
        }
        return {ok: false, message: 'No se pudo calcular el precio. Intente de nuevo.'};
    }

    // Igual que SaleService: precio manual, precio propio de la presentación,
    // o lo que contiene/pesa en unidad base x precio base. Si hay cotización
    // del servidor para el estado actual de la línea, manda la del servidor.
    function lineCalc(item) {
        const q = quoted(item);
        if (q) return {total: q.total, tax: q.tax, subtotal: q.subtotal, discount: q.discount, savings: q.savings};
        const grossCents = item.product.allow_price_change && item.price_edited ? calcCents(item.quantity, item.unit_price)
            : item.unit.own_price ? calcCents(item.quantity, item.unit.price)
            : calcCents(baseQty(item), item.product.price);
        const discountCents = Math.min(Math.max(Math.round((item.discount || 0) * 100), 0), grossCents);
        const totalCents = grossCents - discountCents;
        const rate = item.product.tax_rate;
        const taxCents = rate > 0 ? Math.round(totalCents * rate / (100 + rate)) : 0;
        return {total: totalCents / 100, tax: taxCents / 100, subtotal: (totalCents - taxCents) / 100, discount: discountCents / 100, savings: 0};
    }

    function totals() {
        let t = {items: 0, subtotal: 0, tax: 0, total: 0, discount: 0, savings: 0};
        cart.forEach(item => {
            const c = lineCalc(item);
            t.items += item.unit.integer ? item.quantity : 1;
            t.subtotal += c.subtotal; t.tax += c.tax; t.total += c.total; t.discount += c.discount; t.savings += c.savings;
        });
        Object.keys(t).forEach(k => t[k] = round2(t[k]));
        return t;
    }

    function beep() {
        try {
            const ctx = new (window.AudioContext || window.webkitAudioContext)();
            const o = ctx.createOscillator(); o.frequency.value = 220; o.connect(ctx.destination);
            o.start(); setTimeout(() => { o.stop(); ctx.close(); }, 250);
        } catch (e) {}
    }

    function toast(msg, type = 'danger') {
        if (window.toastr) { toastr[type === 'danger' ? 'error' : type](msg); return; }
        const div = document.createElement('div');
        div.className = 'alert alert-' + type + ' position-fixed shadow';
        div.style.cssText = 'top:70px;right:20px;z-index:2000;max-width:420px';
        div.textContent = msg;
        document.body.appendChild(div);
        setTimeout(() => div.remove(), 3500);
    }

    /* ------------------------------------------------------------------ */
    /* Carrito                                                             */
    /* ------------------------------------------------------------------ */
    function addToCart(product, quantity, unitKey = null) {
        quantity = Number(quantity);
        if (!(quantity > 0)) return;

        const unit = unitOf(product, unitKey || product.selected_unit || 'base');
        const unitPrice = round2(unit.price);

        if (unit.integer) {
            quantity = Math.max(1, Math.round(quantity));
            const existing = cart.find(i => i.product.id === product.id && i.unit.key === unit.key && !i.discount && i.unit_price === unitPrice);
            if (existing) {
                existing.quantity += quantity;
                render(existing.key);
                return;
            }
        } else {
            quantity = round4(quantity);
        }

        const item = {key: ++keySeq, product, unit, quantity, unit_price: unitPrice, discount: 0};
        cart.push(item);
        render(item.key);
    }

    // Cantidad total de cada producto en el carrito, en unidad base (puede estar en varias líneas y unidades)
    function cartQtyByProduct() {
        const map = {};
        cart.forEach(i => { map[i.product.id] = round4((map[i.product.id] || 0) + baseQty(i)); });
        return map;
    }

    function stockProblems() {
        const qty = cartQtyByProduct();
        return cart.filter(i => qty[i.product.id] > i.product.stock + 0.0005);
    }

    // Etiqueta de oferta / precio por mayor y ahorro de la línea (según cotización)
    function priceTag(item) {
        const q = quoted(item);
        if (!q || !q.label) return '';
        return `<span class="badge badge-success"><i class="fas fa-tag mr-1"></i>${esc(q.label)}</span>`
            + (q.savings > 0 ? ` <small class="text-success">ahorra ${money(q.savings)}</small>` : '');
    }

    function render(flashKey, fromQuote = false) {
        const body = $('#cartBody');

        // Llegó la cotización mientras la cajera escribe en una celda: solo
        // se actualizan montos y etiquetas, sin redibujar (no pierde el foco).
        if (fromQuote && body.contains(document.activeElement)) {
            cart.forEach(item => {
                const tr = body.querySelector(`tr[data-key="${item.key}"]`);
                if (!tr) return;
                tr.querySelector('.js-line-total').textContent = money(lineCalc(item).total);
                tr.querySelector('.js-line-tag').innerHTML = priceTag(item);
                const q = quoted(item);
                const priceEl = tr.querySelector('.js-line-price');
                if (priceEl && q) priceEl.textContent = money(q.unit_price);
            });
            renderTotals();
            return;
        }

        const qtyByProduct = cartQtyByProduct();
        body.innerHTML = cart.map(item => {
            const c = lineCalc(item);
            const q = quoted(item);
            const short = qtyByProduct[item.product.id] > item.product.stock + 0.00005;
            const stockTxt = fmtStock(item.product);
            const units = unitsOf(item.product);
            const unitCell = units.length > 1
                ? `<select class="custom-select custom-select-sm js-unit mt-1" data-key="${item.key}" style="max-width:120px">
                        ${units.map(u => `<option value="${esc(u.key)}" ${u.key === item.unit.key ? 'selected' : ''}>${esc(u.label)}</option>`).join('')}
                   </select>`
                : (item.product.is_weighted ? '<small class="text-muted">' + esc(item.unit.label) + '</small>' : '');
            const baseInfo = item.unit.key !== 'base'
                ? `<div class="small text-info">= ${fmtNum(baseQty(item), 4)} ${item.product.is_weighted ? esc(item.product.unit) : 'unid.'}</div>`
                : '';
            const stockWarn = short
                ? `<span class="badge badge-${ALLOW_NEGATIVE_STOCK ? 'warning' : 'danger'} ml-1" title="Existencia en sistema: ${stockTxt}">
                        <i class="fas fa-exclamation-triangle"></i> Existencia: ${stockTxt}</span>`
                : '';
            const priceCell = item.product.allow_price_change
                ? `<input type="number" step="0.01" min="0" class="form-control form-control-sm text-right js-price" data-key="${item.key}" value="${item.unit_price}">`
                : `<span class="js-line-price">${money(q ? q.unit_price : item.unit_price)}</span>`
                    + (q && q.label && Math.abs(q.unit_price - item.unit_price) > 0.001 ? `<div class="small text-muted"><s>${money(item.unit_price)}</s></div>` : '');
            const discCell = CAN_DISCOUNT
                ? `<td class="text-right"><input type="number" step="0.01" min="0" class="form-control form-control-sm text-right js-disc" data-key="${item.key}" value="${item.discount || ''}" placeholder="0"></td>`
                : '';
            return `<tr data-key="${item.key}" class="${item.key === flashKey ? 'flash' : ''}">
                <td>
                    <div class="font-weight-bold">${esc(item.product.name)}${stockWarn}</div>
                    <div class="small text-muted">${esc(item.product.barcode || item.product.internal_code || '')}
                        ${item.product.tax_rate > 0 ? 'ITBIS ' + item.product.tax_rate + '%' : '<span class="badge badge-light">Exento</span>'}</div>
                    <div class="js-line-tag">${priceTag(item)}</div>
                </td>
                <td class="text-center">
                    <input type="number" class="form-control form-control-sm text-center js-qty" data-key="${item.key}"
                        step="${item.unit.integer ? '1' : '0.001'}" min="${item.unit.integer ? '1' : '0.001'}" value="${fmtQty(item)}">
                    ${unitCell}
                    ${baseInfo}
                </td>
                <td class="text-right">${priceCell}</td>
                ${discCell}
                <td class="text-right font-weight-bold js-line-total">${money(c.total)}</td>
                <td class="text-right"><button class="btn btn-sm btn-light text-danger js-remove" data-key="${item.key}" tabindex="-1"><i class="fas fa-times"></i></button></td>
            </tr>`;
        }).join('');

        $('#cartEmpty').classList.toggle('d-none', cart.length > 0);

        renderTotals();

        const row = flashKey ? body.querySelector(`tr[data-key="${flashKey}"]`) : null;
        if (row) row.scrollIntoView({block: 'nearest'});

        if (!fromQuote) scheduleQuote();
    }

    function renderTotals() {
        const t = totals();
        $('#tItems').textContent = Number.isInteger(t.items) ? t.items : t.items.toFixed(3);
        $('#tSubtotal').textContent = money(t.subtotal);
        $('#tTax').textContent = money(t.tax);
        $('#tDiscount').textContent = money(t.discount);
        $('#tDiscountRow').classList.toggle('d-none', t.discount <= 0);
        $('#tSavings').textContent = money(t.savings);
        $('#tSavingsRow').classList.toggle('d-none', t.savings <= 0);
        $('#tTotal').textContent = money(t.total);
        $('#btnPay').disabled = cart.length === 0;
        $('#btnQuote').disabled = cart.length === 0 || !!currentQuote;
        if (typeof updateFiscalFields === 'function') updateFiscalFields();
    }

    function findItem(key) { return cart.find(i => i.key === Number(key)); }

    $('#cartBody').addEventListener('change', (e) => {
        const item = findItem(e.target.dataset.key);
        if (!item) return;
        const val = parseFloat(e.target.value);

        if (e.target.classList.contains('js-qty')) {
            if (!(val > 0)) { cart = cart.filter(i => i !== item); }
            else { item.quantity = item.unit.integer ? Math.max(1, Math.round(val)) : Math.round(val * 1000) / 1000; }
        } else if (e.target.classList.contains('js-unit')) {
            // Cambiar de unidad: lb ↔ oz, unidad ↔ caja. Se conserva la cantidad escrita.
            item.unit = unitOf(item.product, e.target.value);
            item.unit_price = round2(item.unit.price);
            item.price_edited = false;
            if (item.unit.integer) item.quantity = Math.max(1, Math.round(item.quantity));
        } else if (e.target.classList.contains('js-price')) {
            item.unit_price = val >= 0 ? round2(val) : round2(item.unit.price);
            item.price_edited = true;
        } else if (e.target.classList.contains('js-disc')) {
            item.discount = val > 0 ? round2(val) : 0;
        }
        render();
    });

    $('#cartBody').addEventListener('click', (e) => {
        const btn = e.target.closest('.js-remove');
        if (!btn) return;
        cart = cart.filter(i => i.key !== Number(btn.dataset.key));
        render();
        focusScan();
    });

    function setQuote(q) {
        currentQuote = q;
        $('#quoteBanner').classList.toggle('d-none', !q);
        $('#quoteBannerNumber').textContent = q ? q.number : '';
    }
    $('#quoteBannerClear').addEventListener('click', () => { setQuote(null); render(); focusScan(); });

    function clearSale() {
        cart = []; payments = []; setQuote(null); setCustomer(null);
        if (NCF_ENABLED) {
            const sel = $('#ncfType');
            const finalOpt = [...sel.options].find(o => o.dataset.final === '1' && !o.disabled);
            if (finalOpt) sel.value = finalOpt.value;
            $('#docNumber').value = ''; $('#customerName').value = '';
            updateFiscalFields();
        }
        render();
        focusScan();
    }

    $('#btnClear').addEventListener('click', () => {
        if (cart.length && !confirm('¿Cancelar la venta actual?')) return;
        clearSale();
    });

    /* ------------------------------------------------------------------ */
    /* Escaneo                                                             */
    /* ------------------------------------------------------------------ */
    function focusScan() { setTimeout(() => $('#scanInput').focus(), 50); }

    $('#scanInput').addEventListener('keydown', async (e) => {
        if (e.key !== 'Enter') return;
        e.preventDefault();

        let raw = e.target.value.trim();
        e.target.value = '';
        if (!raw) { if (cart.length) openPayment(); return; }

        // Pre-cuenta: PC-00000045, PC45...
        if (/^PC\s*-?\s*\d+$/i.test(raw)) { loadQuote(raw); return; }

        // Multiplicador: 3*codigo
        let qty = null;
        const m = raw.match(/^(\d+(?:\.\d+)?)\s*\*\s*(.+)$/);
        if (m) { qty = parseFloat(m[1]); raw = m[2].trim(); }

        try {
            const res = await fetch(URLS.lookup + '?code=' + encodeURIComponent(raw), {headers: {'Accept': 'application/json'}});
            if (res.ok) {
                const data = await res.json();
                handleProduct(data.product, qty ?? data.product.quantity);
                return;
            }
        } catch (err) { toast('Error de conexión con el servidor.'); return; }

        // No es un código exacto: si parece texto, buscar por nombre
        if (/[a-zA-Z]/.test(raw)) {
            openSearch(raw, qty);
        } else {
            beep();
            toast('Producto no encontrado: ' + raw);
        }
    });

    /* ------------------------------------------------------------------ */
    /* Pre-cuentas (NO son ventas: solo papel con precios)                 */
    /* ------------------------------------------------------------------ */
    async function createQuote() {
        if (!cart.length) { toast('Agregue productos para hacer la pre-cuenta.', 'warning'); focusScan(); return; }
        if (currentQuote) { toast('Esta venta ya viene de la pre-cuenta ' + currentQuote.number + '. Cóbrela con F12.', 'warning'); return; }
        if (busy) return;
        busy = true;
        $('#btnQuote').disabled = true;
        try {
            const q = await freshQuote();
            if (!q.ok) { beep(); toast(q.message); return; }
            const res = await fetch(URLS.quoteStore, {
                method: 'POST',
                headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF},
                body: JSON.stringify({items: itemsPayload(), customer_id: customer?.id ?? null,
                    customer_name: NCF_ENABLED ? ($('#customerName').value.trim() || null) : null}),
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok || !data.success) { beep(); toast(data.message || 'No se pudo crear la pre-cuenta.'); return; }
            showQuoteDone(data);
            clearSale();
        } catch (e) {
            toast('Error de conexión con el servidor.');
        } finally {
            busy = false;
            render();
        }
    }

    async function loadQuote(code) {
        if (cart.length && !confirm('Hay una venta en curso. ¿Reemplazarla por la pre-cuenta ' + code.toUpperCase() + '?')) { focusScan(); return; }
        let res, data;
        try {
            res = await fetch(URLS.quoteLookup + '?code=' + encodeURIComponent(code), {headers: {'Accept': 'application/json'}});
            data = await res.json().catch(() => ({}));
        } catch (e) { toast('Error de conexión con el servidor.'); return; }
        if (!res.ok || !data.success) { beep(); toast(data.message || 'Pre-cuenta no encontrada.'); focusScan(); return; }

        cart = []; payments = [];
        setCustomer(data.customer || null);
        data.items.forEach(i => addToCart(i.product, i.quantity, i.unit));
        setQuote(data.quote);
        render();

        if (data.missing.length) toast('Ya no están disponibles: ' + data.missing.join(', '), 'warning');
        if (data.changes.length) {
            alert('Precios actualizados desde la pre-cuenta (se cobra el precio de hoy):\n\n' + data.changes.join('\n'));
        }
        focusScan();
    }

    $('#btnQuote').addEventListener('click', createQuote);

    // Ventana "pre-cuenta creada": imprimir o enviar por WhatsApp
    let lastQuote = null;
    function showQuoteDone(data) {
        lastQuote = data;
        $('#quoteDoneNumber').textContent = data.number;
        $('#quoteDoneTotal').textContent = 'RD$ ' + money(data.total);
        $('#quotePhone').value = data.customer_phone || '';
        window.FormMasks?.apply($('#quotePhone'));
        jQuery('#quoteDoneModal').modal('show');
    }
    function printLastQuote() {
        if (!lastQuote) return;
        window.open(lastQuote.print_url, 'receipt', 'width=420,height=700');
        jQuery('#quoteDoneModal').modal('hide');
    }
    function sendLastQuoteWhatsapp() {
        if (!lastQuote) return;
        const phone = $('#quotePhone').value.trim();
        const digits = phone.replace(/\D/g, '');
        if (phone && digits.length < 10) { toast('Teléfono incompleto: escriba los 10 dígitos (809, 829 o 849).', 'warning'); $('#quotePhone').focus(); return; }
        window.open(lastQuote.whatsapp_url + (phone ? '?phone=' + encodeURIComponent(phone) : ''), '_blank');
        jQuery('#quoteDoneModal').modal('hide');
    }
    $('#btnQuotePrint').addEventListener('click', printLastQuote);
    $('#btnQuoteWhatsapp').addEventListener('click', sendLastQuoteWhatsapp);
    jQuery('#quoteDoneModal').on('shown.bs.modal', () => $('#btnQuotePrint').focus());
    jQuery('#quoteDoneModal').on('hidden.bs.modal', focusScan);

    function handleProduct(product, qty) {
        const unit = unitOf(product, product.selected_unit || 'base');
        // Producto por peso sin etiqueta de balanza: pedir el peso (lb, oz o kg)
        if (!unit.integer && !(qty > 0)) {
            askQuantity(product);
            return;
        }
        addToCart(product, qty > 0 ? qty : 1, unit.key);
        focusScan();
    }

    /* Peso manual para productos por libra/onza/kilo sin etiqueta */
    let pendingProduct = null;
    const weightUnits = (product) => unitsOf(product).filter(u => !u.integer);
    function qtyUnit() { return unitOf(pendingProduct, $('#qtyUnit').value); }
    function updateQtyPreview() {
        const q = parseFloat($('#qtyInput').value) || 0;
        if (!pendingProduct) { $('#qtyPreview').textContent = ''; return; }
        const u = qtyUnit();
        const cents = calcCents(round4(q * u.factor), pendingProduct.price);
        $('#qtyPreview').textContent = 'RD$ ' + money(cents / 100) + (u.key !== 'base' && q > 0 ? '  (= ' + fmtNum(q * u.factor, 4) + ' ' + pendingProduct.unit + ')' : '');
        document.querySelectorAll('#qtyQuick .js-quick').forEach(b => {
            b.textContent = ({'0.25': '¼', '0.5': '½', '1': '1'}[b.dataset.qty]) + ' ' + u.label;
        });
    }
    function askQuantity(product) {
        pendingProduct = product;
        $('#qtyTitle').textContent = product.name;
        $('#qtyLabel').textContent = 'Peso (RD$ ' + money(product.price) + ' / ' + product.unit + ')';
        $('#qtyUnit').innerHTML = weightUnits(product)
            .map(u => `<option value="${esc(u.key)}">${esc(u.label)}</option>`).join('');
        $('#qtyInput').value = '';
        updateQtyPreview();
        jQuery('#qtyModal').modal('show');
    }
    jQuery('#qtyModal').on('shown.bs.modal', () => $('#qtyInput').focus());
    jQuery('#qtyModal').on('hidden.bs.modal', focusScan);
    $('#qtyInput').addEventListener('input', updateQtyPreview);
    $('#qtyUnit').addEventListener('change', () => { updateQtyPreview(); $('#qtyInput').focus(); });
    $('#qtyQuick').addEventListener('click', (e) => {
        const b = e.target.closest('.js-quick');
        if (!b) return;
        $('#qtyInput').value = b.dataset.qty;
        confirmQty();
    });
    function confirmQty() {
        const q = parseFloat($('#qtyInput').value);
        if (pendingProduct && q > 0) {
            addToCart(pendingProduct, Math.round(q * 1000) / 1000, qtyUnit().key);
            jQuery('#qtyModal').modal('hide');
        }
    }
    $('#qtyOk').addEventListener('click', confirmQty);
    $('#qtyInput').addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); confirmQty(); } });

    /* ------------------------------------------------------------------ */
    /* Búsqueda por nombre                                                 */
    /* ------------------------------------------------------------------ */
    let searchQty = null, searchTimer = null, searchItems = [];
    function openSearch(term = '', qty = null) {
        searchQty = qty;
        $('#searchInput').value = term;
        jQuery('#searchModal').modal('show');
        runSearch(term);
    }
    jQuery('#searchModal').on('shown.bs.modal', () => $('#searchInput').focus());
    jQuery('#searchModal').on('hidden.bs.modal', focusScan);

    $('#searchInput').addEventListener('input', (e) => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => runSearch(e.target.value), 250);
    });
    $('#searchInput').addEventListener('keydown', (e) => {
        if (e.key === 'Enter' && searchItems.length) { e.preventDefault(); pickSearch(0); }
        if (e.key === 'ArrowDown') { e.preventDefault(); $('#searchResults tr')?.focus(); }
    });

    async function runSearch(term) {
        if (term.trim().length < 2) { $('#searchResults').innerHTML = ''; searchItems = []; return; }
        const res = await fetch(URLS.search + '?q=' + encodeURIComponent(term), {headers: {'Accept': 'application/json'}});
        searchItems = res.ok ? await res.json() : [];
        $('#searchResults').innerHTML = searchItems.length
            ? searchItems.map((p, i) => `<tr tabindex="0" data-index="${i}" style="cursor:pointer">
                    <td><div class="font-weight-bold">${esc(p.name)}</div><small class="text-muted">${esc(p.barcode || p.internal_code || '')}</small></td>
                    <td class="text-right">${p.is_weighted ? '<span class="badge badge-info">' + esc(p.unit) + '</span>' : ''}</td>
                    <td class="text-right font-weight-bold">RD$ ${money(p.price)}</td>
                    <td class="text-right text-muted small">Exist: ${fmtStock(p)}</td>
                </tr>`).join('')
            : '<tr><td class="text-center text-muted py-3">Sin resultados</td></tr>';
    }

    function pickSearch(index) {
        const p = searchItems[index];
        if (!p) return;
        jQuery('#searchModal').modal('hide');
        setTimeout(() => handleProduct(p, searchQty), 200);
    }
    $('#searchResults').addEventListener('click', (e) => {
        const tr = e.target.closest('tr[data-index]');
        if (tr) pickSearch(Number(tr.dataset.index));
    });
    $('#searchResults').addEventListener('keydown', (e) => {
        const tr = e.target.closest('tr[data-index]');
        if (!tr) return;
        if (e.key === 'Enter') pickSearch(Number(tr.dataset.index));
        if (e.key === 'ArrowDown') tr.nextElementSibling?.focus();
        if (e.key === 'ArrowUp') (tr.previousElementSibling || $('#searchInput')).focus();
    });

    /* ------------------------------------------------------------------ */
    /* Cliente y comprobante                                               */
    /* ------------------------------------------------------------------ */
    let customerTimer = null, customerItems = [];
    $('#customerSearch').addEventListener('input', (e) => {
        clearTimeout(customerTimer);
        customerTimer = setTimeout(async () => {
            const term = e.target.value.trim();
            const box = $('#customerResults');
            if (term.length < 2) { box.classList.remove('show'); return; }
            const res = await fetch(URLS.customers + '?q=' + encodeURIComponent(term), {headers: {'Accept': 'application/json'}});
            customerItems = res.ok ? await res.json() : [];
            box.innerHTML = (customerItems.length
                ? customerItems.map((c, i) => `<a href="#" class="dropdown-item" data-index="${i}">
                        <div class="font-weight-bold">${esc(c.full_name)}</div>
                        <small class="text-muted">${esc((c.document_type || '').toUpperCase())} ${esc(c.document_number || '')}</small></a>`).join('')
                : '<span class="dropdown-item-text text-muted">Sin resultados</span>')
                + (CAN_CREATE_CUSTOMER ? `<div class="dropdown-divider"></div><a href="#" class="dropdown-item text-primary" data-new-customer>
                        <i class="fas fa-user-plus mr-1"></i> Crear cliente «${esc(term)}»</a>` : '');
            box.classList.add('show');
        }, 250);
    });
    $('#customerResults').addEventListener('click', (e) => {
        e.preventDefault();
        if (e.target.closest('[data-new-customer]')) { openNewCustomer($('#customerSearch').value.trim()); return; }
        const a = e.target.closest('[data-index]');
        if (a) setCustomer(customerItems[Number(a.dataset.index)]);
    });

    /* Nuevo cliente desde la caja (ventana emergente) */
    function openNewCustomer(prefill = '') {
        if (!CAN_CREATE_CUSTOMER) return;
        $('#customerResults').classList.remove('show');
        $('#newCustomerForm').reset();
        $('#ncError').classList.add('d-none');
        $('#ncDocNumber').disabled = true;
        // Lo escrito en la búsqueda se aprovecha: números → documento, texto → nombre
        const digits = prefill.replace(/\D/g, '');
        if (prefill && digits.length === prefill.replace(/[\s-]/g, '').length && (digits.length === 9 || digits.length === 11)) {
            $('#ncDocType').value = digits.length === 9 ? 'rnc' : 'cedula';
            $('#ncDocNumber').disabled = false;
            $('#ncDocNumber').value = digits;
            window.FormMasks?.apply($('#ncDocNumber'));
        } else {
            $('#ncName').value = prefill.toLocaleUpperCase('es-DO');
        }
        jQuery('#newCustomerModal').modal('show');
    }
    if (CAN_CREATE_CUSTOMER) {
        $('#btnNewCustomer').addEventListener('click', () => openNewCustomer($('#customerSearch').value.trim()));
        $('#ncDocType').addEventListener('change', (e) => {
            $('#ncDocNumber').disabled = !e.target.value;
            if (!e.target.value) $('#ncDocNumber').value = '';
            else $('#ncDocNumber').focus();
        });
        jQuery('#newCustomerModal').on('shown.bs.modal', () => ($('#ncName').value ? $('#ncPhone') : $('#ncName')).focus());
        jQuery('#newCustomerModal').on('hidden.bs.modal', () => { if (!customer) focusScan(); });
        $('#newCustomerForm').addEventListener('submit', async (e) => {
            e.preventDefault();
            const showError = (msg) => { const box = $('#ncError'); box.textContent = msg; box.classList.remove('d-none'); };
            if (!$('#ncName').value.trim()) { showError('Escriba el nombre del cliente.'); $('#ncName').focus(); return; }
            $('#ncSave').disabled = true;
            try {
                const res = await fetch(URLS.customerStore, {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF},
                    body: JSON.stringify({
                        full_name: $('#ncName').value.trim(),
                        document_type: $('#ncDocType').value || null,
                        document_number: $('#ncDocNumber').value.trim() || null,
                        phone: $('#ncPhone').value.trim() || null,
                        email: $('#ncEmail').value.trim() || null,
                        address: $('#ncAddress').value.trim() || null,
                    }),
                });
                const data = await res.json().catch(() => ({}));
                if (res.ok && data.success) {
                    jQuery('#newCustomerModal').modal('hide');
                    setCustomer(data.customer);
                    toast('Cliente ' + data.customer.full_name + ' creado y seleccionado.', 'success');
                } else if (data.duplicate && data.customer) {
                    if (confirm(data.message + '\n\n¿Usar ese cliente en esta venta?')) {
                        jQuery('#newCustomerModal').modal('hide');
                        setCustomer(data.customer);
                    }
                } else {
                    const errors = data.errors ? Object.values(data.errors).flat() : [];
                    showError(errors[0] || data.message || 'No se pudo guardar el cliente.');
                }
            } catch (err) {
                showError('Error de conexión con el servidor.');
            } finally {
                $('#ncSave').disabled = false;
            }
        });
    }
    document.addEventListener('click', (e) => {
        if (!e.target.closest('#customerResults') && e.target.id !== 'customerSearch') $('#customerResults').classList.remove('show');
    });
    $('#customerClear').addEventListener('click', () => setCustomer(null));

    function setCustomer(c) {
        customer = c;
        $('#customerResults').classList.remove('show');
        $('#customerSearch').value = '';
        $('#customerSearchBox').classList.toggle('d-none', !!c);
        $('#customerSelected').classList.toggle('d-none', !c);
        if (c) {
            $('#customerSelectedName').textContent = c.full_name;
            $('#customerSelectedDoc').textContent = (c.document_number ? (c.document_type || '').toUpperCase() + ' ' + c.document_number : 'Sin documento')
                + (c.credit_limit > 0 ? ' · Crédito disponible RD$ ' + money(c.available_credit) : '')
                + (c.wholesale ? ' · MAYORISTA' : '');
            if (NCF_ENABLED) {
                if (c.document_number) {
                    $('#docType').value = c.document_type === 'cedula' ? 'cedula' : 'rnc';
                    $('#docNumber').value = c.document_number;
                    window.FormMasks?.apply($('#docNumber'));
                }
                $('#customerName').value = c.full_name;
                // Si el cliente tiene RNC, sugerir crédito fiscal
                if (c.document_type === 'rnc') {
                    const opt = [...$('#ncfType').options].find(o => o.dataset.final === '0' && !o.disabled && /01$/.test(o.value));
                    if (opt) { $('#ncfType').value = opt.value; updateFiscalFields(); }
                }
            }
        }
        // El cliente puede ser mayorista: recalcular precios
        if (cart.length) render();
        focusScan();
    }

    function selectedNcfIsFinal() {
        if (!NCF_ENABLED) return true;
        const opt = $('#ncfType').selectedOptions[0];
        return !opt || opt.dataset.final === '1';
    }

    function updateFiscalFields() {
        if (!NCF_ENABLED) return;
        const needsId = !selectedNcfIsFinal() || totals().total >= FINAL_CONSUMER_THRESHOLD;
        $('#fiscalFields').classList.toggle('d-none', !needsId && !customer);
    }
    if (NCF_ENABLED) { $('#ncfType').addEventListener('change', updateFiscalFields); updateFiscalFields(); }

    /* ------------------------------------------------------------------ */
    /* Cobro                                                               */
    /* ------------------------------------------------------------------ */
    async function openPayment() {
        if (!cart.length || busy) return;

        // Total confirmado por el servidor (ofertas, por mayor) antes de cobrar
        busy = true;
        $('#btnPay').disabled = true;
        const q = await freshQuote();
        busy = false;
        $('#btnPay').disabled = cart.length === 0;
        if (!q.ok) { beep(); toast(q.message); return; }

        const t = totals();

        if (!ALLOW_NEGATIVE_STOCK) {
            const problems = stockProblems();
            if (problems.length) {
                beep();
                toast('Sin existencia suficiente: ' + [...new Set(problems.map(i => i.product.name))].join(', '));
                return;
            }
        }

        if (NCF_ENABLED) {
            updateFiscalFields();
            if ($('#ncfType').selectedOptions[0]?.disabled || !$('#ncfType').value) {
                toast('No hay rango de NCF disponible para el comprobante seleccionado.'); return;
            }
            const digits = ($('#docNumber').value || '').replace(/\D/g, '');
            const needsId = !selectedNcfIsFinal() || t.total >= FINAL_CONSUMER_THRESHOLD;
            if (needsId && ![9, 11].includes(digits.length)) {
                toast('Este comprobante requiere un RNC (9 dígitos) o cédula (11 dígitos) válido.');
                $('#fiscalFields').classList.remove('d-none');
                $('#docNumber').focus();
                return;
            }
        }

        payments = [{method: 'cash', amount: t.total, reference: ''}];
        $('#payTotal').textContent = money(t.total);
        renderPayments();
        $('#payError').classList.add('d-none');
        jQuery('#payModal').modal('show');
    }

    jQuery('#payModal').on('shown.bs.modal', () => {
        const first = document.querySelector('#paymentRows .js-pay-amount');
        if (first) { first.focus(); first.select(); }
    });
    jQuery('#payModal').on('hidden.bs.modal', () => { if (!jQuery('#doneModal').hasClass('show')) focusScan(); });

    function paidSummary() {
        const total = totals().total;
        const paid = round2(payments.reduce((s, p) => s + (parseFloat(p.amount) || 0), 0));
        const cash = round2(payments.filter(p => p.method === 'cash').reduce((s, p) => s + (parseFloat(p.amount) || 0), 0));
        const remaining = Math.max(0, round2(total - paid));
        const change = Math.max(0, round2(paid - total));
        return {total, paid, cash, remaining, change};
    }

    function renderPayments() {
        $('#paymentRows').innerHTML = payments.map((p, i) => `<tr>
            <td class="align-middle font-weight-bold">${esc(PAYMENT_LABELS[p.method])}</td>
            <td><input type="number" step="0.01" min="0" class="form-control text-right js-pay-amount" data-index="${i}" value="${p.amount}"></td>
            <td>${p.method === 'cash' ? '' : `<input type="text" maxlength="50" class="form-control js-pay-ref" data-index="${i}" value="${esc(p.reference)}" placeholder="${p.method === 'card' ? 'Últimos 4 / aprobación' : 'Referencia'}">`}</td>
            <td class="text-right"><button type="button" class="btn btn-light text-danger js-pay-remove" data-index="${i}" tabindex="-1"><i class="fas fa-times"></i></button></td>
        </tr>`).join('');
        updatePaySummary();

        // Billetes rápidos para efectivo
        const total = totals().total;
        const bills = [...new Set([Math.ceil(total), ...[100, 200, 500, 1000, 2000].map(b => Math.ceil(total / b) * b)])].filter(v => v >= total).slice(0, 5);
        $('#quickCash').innerHTML = payments.some(p => p.method === 'cash')
            ? '<span class="small text-muted mr-2">Efectivo recibido:</span>' + bills.map(b => `<button type="button" class="btn btn-sm btn-outline-success mr-1 js-bill" data-amount="${b}">${money(b)}</button>`).join('')
            : '';
    }

    function updatePaySummary() {
        const s = paidSummary();
        $('#paidAmount').textContent = money(s.paid);
        $('#remainingAmount').textContent = money(s.remaining);
        $('#changeAmount').textContent = money(s.change);
    }

    $('#paymentRows').addEventListener('input', (e) => {
        const i = Number(e.target.dataset.index);
        if (e.target.classList.contains('js-pay-amount')) payments[i].amount = e.target.value;
        if (e.target.classList.contains('js-pay-ref')) payments[i].reference = e.target.value;
        updatePaySummary();
    });
    $('#paymentRows').addEventListener('click', (e) => {
        const btn = e.target.closest('.js-pay-remove');
        if (!btn) return;
        payments.splice(Number(btn.dataset.index), 1);
        renderPayments();
    });
    $('#quickCash').addEventListener('click', (e) => {
        const btn = e.target.closest('.js-bill');
        if (!btn) return;
        const cashRow = payments.find(p => p.method === 'cash');
        if (cashRow) cashRow.amount = round2(Number(btn.dataset.amount));
        renderPayments();
    });
    document.querySelectorAll('.add-payment').forEach(btn => btn.addEventListener('click', () => {
        const method = btn.dataset.method;
        if (method === 'credit' && !customer) { toast('Seleccione un cliente para vender a crédito.'); return; }
        if (method === 'credit' && !(customer.credit_limit > 0)) { toast(customer.full_name + ' no tiene crédito autorizado.'); return; }
        const s = paidSummary();
        // Al agregar otro medio, se sugiere lo que falta (o todo si el efectivo era el monto por defecto)
        let amount = s.remaining;
        if (amount === 0 && payments.length === 1 && payments[0].method === 'cash' && round2(parseFloat(payments[0].amount)) === s.total) {
            payments = []; amount = s.total;
        }
        payments.push({method, amount, reference: ''});
        renderPayments();
        const inputs = document.querySelectorAll('#paymentRows .js-pay-amount');
        inputs[inputs.length - 1]?.select();
    }));

    async function confirmPayment() {
        if (busy) return;
        const s = paidSummary();
        const err = $('#payError');
        err.classList.add('d-none');

        if (s.remaining > 0) { err.textContent = 'Falta cubrir RD$ ' + money(s.remaining); err.classList.remove('d-none'); return; }
        if (s.change > s.cash + 0.001) { err.textContent = 'Solo se puede dar cambio sobre efectivo. Revise los montos con tarjeta/transferencia.'; err.classList.remove('d-none'); return; }

        busy = true;
        $('#btnConfirmPay').disabled = true;

        const payload = {
            quote_id: currentQuote?.id ?? null,
            items: itemsPayload(),
            payments: payments.map(p => ({method: p.method, amount: parseFloat(p.amount) || 0, reference: p.reference || null})),
            customer_id: customer?.id ?? null,
        };

        if (NCF_ENABLED) {
            payload.ncf_type = $('#ncfType').value;
            const digits = ($('#docNumber').value || '').replace(/\D/g, '');
            if (digits) {
                payload.customer_document_type = $('#docType').value;
                payload.customer_document_number = digits;
            }
            if ($('#customerName').value.trim()) payload.customer_name = $('#customerName').value.trim();
        }

        try {
            const res = await fetch(URLS.store, {
                method: 'POST',
                headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF},
                body: JSON.stringify(payload),
            });
            const data = await res.json().catch(() => ({}));

            if (!res.ok || !data.success) {
                err.textContent = data.message || 'No se pudo registrar la venta.';
                err.classList.remove('d-none');
                beep();
                return;
            }

            lastReceiptUrl = data.receipt_url;
            window.open(lastReceiptUrl, 'receipt', 'width=420,height=700');

            if (typeof data.ecf_unsent === 'number') {
                $('#ecfBannerCount').textContent = data.ecf_unsent;
                $('#ecfBanner').classList.toggle('d-none', data.ecf_unsent === 0);
            }

            jQuery('#payModal').modal('hide');
            $('#doneInvoice').textContent = data.invoice_number;
            $('#doneNcf').textContent = data.ncf_number ? 'NCF ' + data.ncf_number : '';
            $('#doneChange').textContent = money(data.change);
            jQuery('#doneModal').modal('show');
            clearSale();
        } catch (e) {
            err.textContent = 'Error de conexión. Verifique la red y vuelva a intentar.';
            err.classList.remove('d-none');
        } finally {
            busy = false;
            $('#btnConfirmPay').disabled = false;
        }
    }

    $('#btnPay').addEventListener('click', openPayment);
    $('#btnConfirmPay').addEventListener('click', confirmPayment);
    $('#btnReprint').addEventListener('click', () => { if (lastReceiptUrl) window.open(lastReceiptUrl, 'receipt', 'width=420,height=700'); });
    jQuery('#doneModal').on('hidden.bs.modal', focusScan);

    /* ------------------------------------------------------------------ */
    /* Atajos de teclado                                                   */
    /* ------------------------------------------------------------------ */
    function focusCustomer() {
        const input = $('#customerSearch');
        $('#customerSearchBox').classList.remove('d-none');
        input.scrollIntoView({block: 'nearest'});
        input.focus();
        input.select();
    }

    // Se escucha en fase de captura (antes que cualquier otro elemento) y se
    // acepta la tecla por nombre o por código físico. Alt+letra sirve como
    // alternativa en teclados de laptop donde F4/F9 son teclas multimedia.
    window.addEventListener('keydown', (e) => {
        const payOpen = jQuery('#payModal').hasClass('show');
        const doneOpen = jQuery('#doneModal').hasClass('show');
        const quoteOpen = jQuery('#quoteDoneModal').hasClass('show');
        // Con la ventana de nuevo cliente abierta, el teclado es del formulario (Enter guarda)
        if (jQuery('#newCustomerModal').hasClass('show')) return;

        if (quoteOpen) {
            if (e.key === 'Enter') {
                e.preventDefault();
                e.target.id === 'quotePhone' || e.target.id === 'btnQuoteWhatsapp' ? sendLastQuoteWhatsapp() : printLastQuote();
            }
            return;
        }
        if (doneOpen && e.key === 'Enter') { e.preventDefault(); jQuery('#doneModal').modal('hide'); return; }
        if (payOpen && e.key === 'Enter' && !e.target.classList.contains('add-payment')) { e.preventDefault(); confirmPayment(); return; }
        if (payOpen || doneOpen) return;

        const key = /^F\d+$/.test(e.key) ? e.key : (e.code && /^F\d+$/.test(e.code) ? e.code : null);
        const alt = e.altKey && !e.ctrlKey ? (e.key || '').toLowerCase() : null;
        const shortcut = key === 'F2' || alt === 'b' ? 'search'
            : key === 'F4' || alt === 'c' ? 'customer'
            : alt === 'n' && CAN_CREATE_CUSTOMER ? 'newCustomer'
            : key === 'F8' ? 'remove'
            : key === 'F9' || alt === 'p' ? 'quote'
            : key === 'F12' || alt === 'x' ? 'pay'
            : null;

        if (!shortcut) return;
        e.preventDefault();
        e.stopPropagation();

        if (shortcut === 'search') openSearch('');
        if (shortcut === 'customer') focusCustomer();
        if (shortcut === 'newCustomer') openNewCustomer();
        if (shortcut === 'remove') { cart.pop(); render(); focusScan(); }
        if (shortcut === 'quote') createQuote();
        if (shortcut === 'pay') openPayment();
    }, true);

    // Avisar antes de salir con una venta en curso
    window.addEventListener('beforeunload', (e) => { if (cart.length) { e.preventDefault(); e.returnValue = ''; } });

    render();
})();
</script>
@stop
