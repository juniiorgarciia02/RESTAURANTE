@php
    $logoUrl = isset($companySetting) && $companySetting->logo ? asset('storage/' . $companySetting->logo) : null;
@endphp

<div class="card shadow-sm mb-4">
    <div class="card-header bg-white">
        <h6 class="text-uppercase text-muted mb-0"><i class="fas fa-building mr-1"></i> Datos Generales</h6>
    </div>
    <div class="card-body">
        <div class="row">

            <div class="col-md-6 mb-3">
                <label>Nombre Empresa</label>
                <input type="text" name="name" class="form-control @error('name') is-invalid @enderror"
                    value="{{ old('name', $companySetting->name ?? '') }}">
                @error('name')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>

            <div class="col-md-6 mb-3">
                <label>Nombre Comercial</label>
                <input type="text" name="commercial_name" class="form-control"
                    value="{{ old('commercial_name', $companySetting->commercial_name ?? '') }}">
            </div>

            <div class="col-md-4 mb-3">
                <label>RNC</label>
                <input type="text" name="rnc" class="form-control"
                    value="{{ old('rnc', $companySetting->rnc ?? '') }}">
            </div>

            <div class="col-md-4 mb-3">
                <label>Moneda</label>
                <input type="text" name="currency" class="form-control" maxlength="3"
                    value="{{ old('currency', $companySetting->currency ?? 'DOP') }}">
            </div>

        </div>
    </div>
</div>

<div class="card shadow-sm mb-4">
    <div class="card-header bg-white">
        <h6 class="text-uppercase text-muted mb-0"><i class="fas fa-receipt mr-1"></i> Facturación Fiscal (NCF)</h6>
    </div>
    <div class="card-body">
        <div class="custom-control custom-switch">
            <input type="checkbox" class="custom-control-input" id="ncf_enabled" name="ncf_enabled" value="1"
                {{ old('ncf_enabled', $companySetting->ncf_enabled ?? false) ? 'checked' : '' }}>
            <label class="custom-control-label" for="ncf_enabled">
                Vender con Comprobantes Fiscales (NCF)
            </label>
        </div>
        <small class="text-muted d-block mt-2">
            Si está <strong>apagado</strong>, el punto de venta no pide ni asigna NCF. Actívalo cuando ya
            tengas rangos autorizados por la DGII registrados en "Comprobantes (NCF)".
        </small>

        <div class="custom-control custom-switch mt-3">
            <input type="checkbox" class="custom-control-input" id="ecf_enabled" name="ecf_enabled" value="1"
                {{ old('ecf_enabled', $companySetting->ecf_enabled ?? false) ? 'checked' : '' }}>
            <label class="custom-control-label" for="ecf_enabled">
                Emisor electrónico (e-CF: E31, E32...)
            </label>
        </div>
        <small class="text-muted d-block mt-2">
            Actívalo solo cuando la empresa esté habilitada por la DGII como emisor electrónico y el
            proveedor (PSFE) esté configurado. Con esto activo, el punto de venta usa los tipos E31/E32
            en lugar de B01/B02.
        </small>

        <div class="bg-light rounded p-3 mt-3">
            <div class="font-weight-bold mb-2"><i class="fas fa-plug mr-1"></i> Envío de facturación electrónica</div>
            @php $provider = old('ecf_provider', $companySetting->ecf_provider ?? 'sandbox'); @endphp
            <div class="row">
                <div class="col-md-6 mb-3">
                    <label>Conector</label>
                    <select name="ecf_provider" class="form-control @error('ecf_provider') is-invalid @enderror">
                        <option value="sandbox" {{ $provider === 'sandbox' ? 'selected' : '' }}>Sandbox (simulado, no envía a la DGII)</option>
                        <option value="dgii" {{ $provider === 'dgii' ? 'selected' : '' }}>DGII directo (con certificado digital propio)</option>
                        <option value="http" {{ $provider === 'http' ? 'selected' : '' }}>PSFE por API (proveedor certificado)</option>
                    </select>
                    @error('ecf_provider') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-md-6 mb-3">
                    <label>Ambiente DGII</label>
                    <select name="ecf_environment" class="form-control">
                        @foreach (['test' => 'Pruebas (TesteCF)', 'cert' => 'Certificación (CerteCF)', 'prod' => 'Producción (eCF)'] as $key => $label)
                            <option value="{{ $key }}" {{ old('ecf_environment', $companySetting->ecf_environment ?? 'test') === $key ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-6 mb-3">
                    <label>URL de la API del PSFE</label>
                    <input type="url" name="ecf_api_url" class="form-control @error('ecf_api_url') is-invalid @enderror"
                        value="{{ old('ecf_api_url', $companySetting->ecf_api_url ?? '') }}" placeholder="https://api.proveedor.com/v1">
                    @error('ecf_api_url') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-md-6 mb-3">
                    <label>Clave / token de la API</label>
                    <input type="password" name="ecf_api_key" class="form-control" autocomplete="new-password"
                        placeholder="{{ ($companySetting->exists ?? false) && $companySetting->ecf_api_key ? '•••••••• (guardada; dejar vacío para mantenerla)' : 'Pegue aquí la clave' }}">
                </div>
            </div>
            <div class="row">
                <div class="col-md-6 mb-3">
                    <label>Certificado digital (.p12) <small class="text-muted">— solo para "DGII directo"</small></label>
                    <input type="file" name="ecf_certificate" accept=".p12,.pfx" class="form-control-file @error('ecf_certificate') is-invalid @enderror">
                    @error('ecf_certificate') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                    @if (($companySetting->exists ?? false) && $companySetting->ecf_certificate_path)
                        @php
                            try {
                                $certInfo = \App\Services\Ecf\Dgii\XmlSigner::fromPkcs12(
                                    \Illuminate\Support\Facades\Storage::disk('local')->path($companySetting->ecf_certificate_path),
                                    (string) $companySetting->ecf_certificate_password)->info();
                            } catch (\Throwable $e) {
                                $certInfo = null;
                            }
                        @endphp
                        @if ($certInfo)
                            <small class="d-block mt-1 {{ $certInfo['vencido'] || $certInfo['hasta']->lt(now()->addDays(30)) ? 'text-danger font-weight-bold' : 'text-success' }}">
                                <i class="fas fa-certificate"></i> {{ $certInfo['nombre'] }} — vence {{ $certInfo['hasta']->format('d/m/Y') }}
                            </small>
                        @else
                            <small class="d-block mt-1 text-danger font-weight-bold">El certificado guardado no abre: súbalo de nuevo con su contraseña.</small>
                        @endif
                    @endif
                </div>
                <div class="col-md-6 mb-3">
                    <label>Contraseña del certificado</label>
                    <input type="password" name="ecf_certificate_password" class="form-control" autocomplete="new-password"
                        placeholder="{{ ($companySetting->exists ?? false) && $companySetting->ecf_certificate_path ? '•••••••• (guardada; dejar vacío para mantenerla)' : 'Contraseña del .p12' }}">
                </div>
            </div>
            <small class="text-muted">
                Las claves se guardan cifradas y el certificado en una carpeta no accesible desde la web.
                Con un PSFE, el certificado lo administra el proveedor. Los documentos se envían
                automáticamente; si no hay conexión quedan en contingencia y se reintentan cada minuto
                (requiere la tarea programada <code>php artisan schedule:run</code>).
            </small>
        </div>
    </div>
</div>

<div class="card shadow-sm mb-4">
    <div class="card-header bg-white">
        <h6 class="text-uppercase text-muted mb-0"><i class="fas fa-weight mr-1"></i> Etiquetas de balanza</h6>
    </div>
    <div class="card-body">
        <div class="custom-control custom-switch mb-3">
            <input type="checkbox" class="custom-control-input" id="scale_barcode_enabled" name="scale_barcode_enabled" value="1"
                {{ old('scale_barcode_enabled', $companySetting->scale_barcode_enabled ?? false) ? 'checked' : '' }}>
            <label class="custom-control-label" for="scale_barcode_enabled">
                Leer peso/precio desde la etiqueta impresa por la balanza
            </label>
        </div>

        <div class="row">
            <div class="col-md-3 mb-3">
                <label>Prefijo</label>
                <input type="text" name="scale_barcode_prefix" maxlength="2" class="form-control"
                    value="{{ old('scale_barcode_prefix', $companySetting->scale_barcode_prefix ?? '2') }}">
            </div>
            <div class="col-md-3 mb-3">
                <label>Dígitos del código (PLU)</label>
                <input type="number" min="4" max="6" name="scale_item_code_length" class="form-control"
                    value="{{ old('scale_item_code_length', $companySetting->scale_item_code_length ?? 5) }}">
            </div>
            <div class="col-md-3 mb-3">
                <label>La etiqueta contiene</label>
                <select name="scale_value_type" class="form-control">
                    <option value="weight" {{ old('scale_value_type', $companySetting->scale_value_type ?? 'weight') === 'weight' ? 'selected' : '' }}>Peso</option>
                    <option value="price" {{ old('scale_value_type', $companySetting->scale_value_type ?? 'weight') === 'price' ? 'selected' : '' }}>Precio</option>
                </select>
            </div>
            <div class="col-md-3 mb-3">
                <label>Decimales del peso</label>
                <input type="number" min="0" max="4" name="scale_value_decimals" class="form-control"
                    value="{{ old('scale_value_decimals', $companySetting->scale_value_decimals ?? 3) }}">
            </div>
        </div>
        <small class="text-muted">
            La etiqueta es un EAN-13: prefijo + código del artículo + valor + dígito verificador.
            Con prefijo <code>2</code> y código de 5 dígitos: <code>2 00123 001250 X</code> = PLU 00123, 1.250.
            Con prefijo <code>20</code>: <code>20 00123 01250 X</code>.
            El PLU debe coincidir con el "código interno" del producto. Confirma el formato con la configuración de la balanza.
        </small>

        <div class="bg-light rounded p-3 mt-3">
            <label class="mb-1"><i class="fas fa-vial mr-1"></i> Probar una etiqueta</label>
            <div class="input-group">
                <input type="text" id="scaleTestCode" class="form-control" maxlength="20"
                    placeholder="Escanee aquí una etiqueta impresa por la balanza">
                <div class="input-group-append">
                    <button type="button" class="btn btn-outline-primary" id="scaleTestBtn">Probar</button>
                </div>
            </div>
            <div id="scaleTestResult" class="mt-2 small"></div>
            <small class="text-muted">Usa los valores que están en pantalla, aunque no los haya guardado.</small>
        </div>
    </div>
</div>

<div class="card shadow-sm mb-4">
    <div class="card-header bg-white">
        <h6 class="text-uppercase text-muted mb-0"><i class="fas fa-shopping-basket mr-1"></i> Punto de venta</h6>
    </div>
    <div class="card-body">
        <div class="custom-control custom-switch">
            <input type="checkbox" class="custom-control-input" id="allow_negative_stock" name="allow_negative_stock" value="1"
                {{ old('allow_negative_stock', $companySetting->allow_negative_stock ?? true) ? 'checked' : '' }}>
            <label class="custom-control-label" for="allow_negative_stock">
                Permitir vender productos sin existencia en el sistema
            </label>
        </div>
        <small class="text-muted d-block mt-2">
            <strong>Activado (recomendado):</strong> la venta no se detiene si el inventario del sistema está desfasado;
            el cajero ve un aviso, la existencia queda negativa y se corrige con un ajuste. El producto aparece en
            "Stock bajo".<br>
            <strong>Desactivado:</strong> el sistema rechaza la venta de productos sin existencia.
        </small>
    </div>
</div>

<div class="card shadow-sm mb-4">
    <div class="card-header bg-white">
        <h6 class="text-uppercase text-muted mb-0"><i class="fas fa-utensils mr-1"></i> Restaurante</h6>
    </div>
    <div class="card-body">
        <div class="row">
            <div class="col-md-3 mb-3">
                <label>Inventario de recetas</label>
                <select name="inventory_mode" class="form-control">
                    @foreach (\App\Models\CompanySetting::INVENTORY_MODES as $key => $label)
                        <option value="{{ $key }}" {{ old('inventory_mode', $companySetting->inventory_mode ?? 'none') === $key ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3 mb-3">
                <label>Propina legal (%)</label>
                <input type="number" name="service_charge_rate" class="form-control" min="0" max="100" step="0.01"
                    value="{{ old('service_charge_rate', $companySetting->service_charge_rate ?? 10) }}">
            </div>
            <div class="col-md-3 mb-3">
                <label>Salida de cocina</label>
                <select name="kitchen_output" class="form-control">
                    @foreach (\App\Models\CompanySetting::STATION_OUTPUTS as $key => $label)
                        <option value="{{ $key }}" {{ old('kitchen_output', $companySetting->kitchen_output ?? 'screen') === $key ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3 mb-3">
                <label>Salida del bar</label>
                <select name="bar_output" class="form-control">
                    @foreach (\App\Models\CompanySetting::STATION_OUTPUTS as $key => $label)
                        <option value="{{ $key }}" {{ old('bar_output', $companySetting->bar_output ?? 'screen') === $key ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <small class="text-muted">
            La pantalla de cocina/bar ya funciona. La impresión requiere configurar la impresora local o de red.
        </small>
    </div>
</div>

<div class="card shadow-sm mb-4">
    <div class="card-header bg-white">
        <h6 class="text-uppercase text-muted mb-0"><i class="fas fa-lock mr-1"></i> Cierre de período fiscal</h6>
    </div>
    <div class="card-body">
        <div class="form-group mb-1" style="max-width:260px">
            <label for="closed_until">Período cerrado hasta</label>
            <input type="date" id="closed_until" name="closed_until" class="form-control @error('closed_until') is-invalid @enderror"
                max="{{ now()->subDay()->toDateString() }}"
                value="{{ old('closed_until', optional($companySetting->closed_until ?? null)->toDateString()) }}">
            @error('closed_until') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
        <small class="text-muted d-block">
            Después de presentar el 606/607/608 de un mes, ponga aquí el último día de ese mes (ej. 31/10).
            A partir de entonces no se podrán anular ventas, ni registrar compras o gastos con fecha de ese período;
            las correcciones se hacen con notas de crédito en el período abierto. Déjelo vacío para no bloquear nada.
        </small>
    </div>
</div>

<script>
    document.getElementById('scaleTestBtn').addEventListener('click', runScaleTest);
    document.getElementById('scaleTestCode').addEventListener('keydown', function (e) {
        if (e.key === 'Enter') { e.preventDefault(); runScaleTest(); }
    });

    async function runScaleTest() {
        const val = (name) => document.querySelector('[name="' + name + '"]').value;
        const out = document.getElementById('scaleTestResult');
        const params = new URLSearchParams({
            code: document.getElementById('scaleTestCode').value.trim(),
            prefix: val('scale_barcode_prefix'),
            item_length: val('scale_item_code_length'),
            value_type: val('scale_value_type'),
            decimals: val('scale_value_decimals'),
        });

        out.className = 'mt-2 small text-muted';
        out.textContent = 'Probando...';

        try {
            const res = await fetch(@json(route('company-settings.scale-test')) + '?' + params, {headers: {'Accept': 'application/json'}});
            const data = await res.json();

            if (!res.ok) {
                out.className = 'mt-2 small text-danger';
                out.textContent = Object.values(data.errors || {}).flat().join(' ') || 'Datos inválidos.';
                return;
            }

            const parts = [];
            if (data.item_code) parts.push('Código: <b>' + data.item_code + '</b>');
            if (data.weight !== undefined) parts.push('Peso: <b>' + data.weight + '</b>');
            if (data.price !== undefined) parts.push('Precio: <b>RD$ ' + data.price.toFixed(2) + '</b>');

            if (data.ok) {
                const esc = (s) => String(s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
                parts.push('Producto: <b>' + esc(data.product) + '</b>', 'Cantidad: <b>' + data.quantity + ' ' + esc(data.unit) + '</b>','Total: <b>RD$ ' + data.total.toFixed(2) + '</b>');
                out.className = 'mt-2 small text-success';
                out.innerHTML = '<i class="fas fa-check-circle mr-1"></i>' + parts.join(' · ');
            } else {
                out.className = 'mt-2 small text-danger';
                out.innerHTML = '<i class="fas fa-times-circle mr-1"></i>' + data.reason.replace(/</g, '&lt;') + (parts.length ? '<br>' + parts.join(' · ') : '');
            }
        } catch (e) {
            out.className = 'mt-2 small text-danger';
            out.textContent = 'No se pudo conectar con el servidor.';
        }
    }
</script>

<div class="card shadow-sm mb-4">
    <div class="card-header bg-white">
        <h6 class="text-uppercase text-muted mb-0"><i class="fas fa-address-card mr-1"></i> Contacto</h6>
    </div>
    <div class="card-body">
        <div class="row">

            <div class="col-md-4 mb-3">
                <label>Teléfono</label>
                <input type="text" name="phone" class="form-control"
                    value="{{ old('phone', $companySetting->phone ?? '') }}">
            </div>

            <div class="col-md-4 mb-3">
                <label>Correo</label>
                <input type="email" name="email" class="form-control @error('email') is-invalid @enderror"
                    value="{{ old('email', $companySetting->email ?? '') }}">
                @error('email')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>

            <div class="col-md-4 mb-3">
                <label>Sitio Web</label>
                <input type="text" name="website" class="form-control"
                    value="{{ old('website', $companySetting->website ?? '') }}">
            </div>

            <div class="col-md-12 mb-3">
                <label>Dirección</label>
                <textarea name="address" class="form-control" rows="2">{{ old('address', $companySetting->address ?? '') }}</textarea>
            </div>

        </div>
    </div>
</div>

<div class="card shadow-sm mb-4">
    <div class="card-header bg-white">
        <h6 class="text-uppercase text-muted mb-0"><i class="fas fa-share-alt mr-1"></i> Redes Sociales</h6>
    </div>
    <div class="card-body">
        <div class="row">

            <div class="col-md-6 mb-3">
                <label><i class="fab fa-facebook text-primary mr-1"></i> Facebook</label>
                <input type="text" name="facebook" class="form-control"
                    value="{{ old('facebook', $companySetting->facebook ?? '') }}">
            </div>

            <div class="col-md-6 mb-3">
                <label><i class="fab fa-instagram text-danger mr-1"></i> Instagram</label>
                <input type="text" name="instagram" class="form-control"
                    value="{{ old('instagram', $companySetting->instagram ?? '') }}">
            </div>

        </div>
    </div>
</div>

<div class="card shadow-sm mb-4">
    <div class="card-header bg-white">
        <h6 class="text-uppercase text-muted mb-0"><i class="fas fa-receipt mr-1"></i> Ticket / Recibo</h6>
    </div>
    <div class="card-body">
        <div class="row">

            <div class="col-md-12 mb-3">
                <label>Pie de Ticket</label>
                <textarea name="receipt_footer" class="form-control" rows="2">{{ old('receipt_footer', $companySetting->receipt_footer ?? '') }}</textarea>
                <small class="text-muted">Se imprime al final de cada recibo de venta.</small>
            </div>

            <div class="col-md-12">
                <label>Logo</label>

                <div class="d-flex align-items-center">
                    @if ($logoUrl)
                        <img src="{{ $logoUrl }}" id="logoPreview" class="logo-preview mr-3">
                    @else
                        <div id="logoPreview" class="logo-preview-placeholder mr-3">
                            <i class="fas fa-image"></i>
                        </div>
                    @endif

                    <input type="file" name="logo" class="form-control-file" accept="image/*"
                        onchange="previewLogo(this)">
                </div>

                @error('logo')
                    <div class="text-danger small mt-1">{{ $message }}</div>
                @enderror
            </div>

        </div>
    </div>
</div>

<style>
    .logo-preview {
        width: 64px;
        height: 64px;
        object-fit: cover;
        border-radius: .5rem;
        border: 1px solid #edf0f3;
    }

    .logo-preview-placeholder {
        width: 64px;
        height: 64px;
        border-radius: .5rem;
        background: #f1f3f6;
        color: #b7c0cc;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.5rem;
    }
</style>

<script>
    function previewLogo(input) {
        if (!input.files || !input.files[0]) {
            return;
        }

        let preview = document.getElementById('logoPreview');
        let url = URL.createObjectURL(input.files[0]);

        if (preview.tagName === 'IMG') {
            preview.src = url;
        } else {
            let img = document.createElement('img');
            img.id = 'logoPreview';
            img.className = 'logo-preview mr-3';
            img.src = url;
            preview.replaceWith(img);
        }
    }
</script>
