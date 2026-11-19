@extends('adminlte::page')

@section('title', 'Certificación DGII')

@section('content')

<div class="container-fluid list-page">

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
        <div>
            <h1 class="page-title mb-0">Certificación e-CF con la DGII</h1>
            <div class="text-muted">Paso "Pruebas de Datos e-CF" del portal de certificación · ambiente de certificación (CerteCF)</div>
        </div>
        <a href="{{ route('ecf.index') }}" class="btn btn-light mb-2"><i class="fas fa-arrow-left mr-1"></i> Facturación electrónica</a>
    </div>

    @include('partials.flash')

    {{-- 1. Certificado --}}
    <div class="card shadow-sm mb-3">
        <div class="card-body">
            <h5 class="mb-2"><span class="badge badge-primary mr-1">1</span> Certificado digital</h5>
            @if ($certInfo)
                <div class="text-success">
                    <i class="fas fa-certificate mr-1"></i> <strong>{{ $certInfo['nombre'] }}</strong>
                    @if ($certInfo['cedula_rnc']) ({{ $certInfo['cedula_rnc'] }}) @endif
                    · vence {{ $certInfo['hasta']->format('d/m/Y') }}
                </div>
                <small class="text-muted">Debe ser del dueño o de la persona que él autorizó en la DGII. Se cambia en
                    <a href="{{ route('company-settings.edit', $settings) }}">Empresa</a>.</small>
            @else
                <div class="alert alert-danger mb-2">{{ $certError }}</div>
                @if ($settings->exists)
                    <a href="{{ route('company-settings.edit', $settings) }}" class="btn btn-primary"><i class="fas fa-upload mr-1"></i> Subir certificado en Empresa</a>
                @endif
            @endif
        </div>
    </div>

    {{-- 2. Set de Datos --}}
    <div class="card shadow-sm mb-3">
        <div class="card-body">
            <h5 class="mb-2"><span class="badge badge-primary mr-1">2</span> Archivo del portal</h5>
            @if ($excelName)
                <div class="mb-2">Archivo cargado: <strong>{{ $excelName }}</strong> · {{ count($rows) }} casos</div>
            @endif
            <form method="POST" action="{{ route('ecf.certification.upload') }}" enctype="multipart/form-data" class="d-flex flex-wrap align-items-center">
                @csrf
                <input type="file" name="set" accept=".xlsx" class="form-control-file mr-2 mb-2" style="max-width: 360px" required {{ $certInfo ? '' : 'disabled' }}>
                <button class="btn btn-secondary mb-2" {{ $certInfo ? '' : 'disabled' }}><i class="fas fa-file-excel mr-1"></i> {{ $excelName ? 'Cargar de nuevo' : 'Cargar y revisar' }}</button>
            </form>
            <small class="text-muted">Es el Excel que baja el portal en cada paso ("DESCARGAR COMPROBANTES" o "DESCARGAR APROBACIONES COMERCIALES"). Al cargarlo se generan, firman y revisan
                los XML; <strong>todavía no se envía nada</strong>.</small>

            <hr>
            <div class="font-weight-bold mb-1"><i class="fas fa-flask mr-1"></i> Paso 4 del portal: Pruebas Simulación e-CF</div>
            <small class="text-muted d-block mb-2">El portal no da archivo en este paso. Suba el Excel del paso 2 ("Pruebas de Datos e-CF"): se usa como
                modelo para emitir la misma cantidad de comprobantes por tipo, con <strong>secuencias nuevas</strong>, fecha de hoy y los datos de la empresa.</small>
            <form method="POST" action="{{ route('ecf.certification.simulate') }}" enctype="multipart/form-data" class="d-flex flex-wrap align-items-center">
                @csrf
                <input type="file" name="set" accept=".xlsx" class="form-control-file mr-2 mb-2" style="max-width: 360px" required {{ $certInfo ? '' : 'disabled' }}>
                <button class="btn btn-secondary mb-2" {{ $certInfo ? '' : 'disabled' }}><i class="fas fa-cogs mr-1"></i> Generar simulación</button>
            </form>
        </div>
    </div>

    @if ($rows)
        {{-- 3. Enviar --}}
        <div class="card shadow-sm mb-3">
            <div class="card-body">
                <h5 class="mb-3"><span class="badge badge-primary mr-1">3</span> Enviar a la DGII</h5>
                <div class="d-flex flex-wrap align-items-center">
                    @if ($ecfTotal)
                        <div class="mr-4 mb-2"><span class="h4">{{ $ecfOk }}</span>/{{ $ecfTotal }} comprobantes aceptados</div>
                    @endif
                    @if ($rfceTotal)
                        <div class="mr-4 mb-2"><span class="h4">{{ $rfceOk }}</span>/{{ $rfceTotal }} resúmenes de consumo aceptados</div>
                    @endif
                    @if ($approvalTotal)
                        <div class="mr-4 mb-2"><span class="h4">{{ $approvalOk }}</span>/{{ $approvalTotal }} aprobaciones comerciales aceptadas</div>
                    @endif
                    <button type="button" id="btnSend" class="btn btn-success btn-lg mb-2" {{ $invalid || !$certInfo || ($ecfOk + $rfceOk + $approvalOk === $ecfTotal + $rfceTotal + $approvalTotal) ? 'disabled' : '' }}>
                        <i class="fas fa-paper-plane mr-1"></i> Enviar a la DGII
                    </button>
                </div>
                <div id="sendStatus" class="alert d-none mt-2 mb-0"></div>
                @if ($invalid)
                    <div class="alert alert-danger mt-2 mb-0">{{ $invalid }} caso(s) con errores (en rojo abajo): no se puede enviar.</div>
                @endif
            </div>
        </div>

        {{-- 4. Portal --}}
        @if ($portalRows)
            <div class="card shadow-sm mb-3">
                <div class="card-body">
                    <h5 class="mb-2"><span class="badge badge-primary mr-1">4</span> Facturas de consumo &lt; 250 mil: subirlas en el portal</h5>
                    @if ($rfceOk === $rfceTotal)
                        <div class="text-success mb-2"><i class="fas fa-check mr-1"></i> Los resúmenes ya están aceptados. Descargue cada archivo y súbalo en el portal,
                            recuadro <strong>"Facturas de consumo &lt; 250Mil"</strong> (Browse → Enviar).</div>
                    @else
                        <div class="text-muted mb-2">Primero deben estar aceptados los {{ $rfceTotal }} resúmenes (paso 3). Después se suben estos archivos en el portal.</div>
                    @endif
                    @foreach ($portalRows as $r)
                        <a href="{{ route('ecf.certification.download', basename($r['archivo'])) }}" class="btn btn-outline-primary btn-sm mr-2 mb-2 {{ $rfceOk === $rfceTotal ? '' : 'disabled' }}">
                            <i class="fas fa-download mr-1"></i> {{ basename($r['archivo']) }}
                        </a>
                    @endforeach
                </div>
            </div>
        @endif

        {{-- 5. Representación impresa --}}
        @if ($riSlots)
            <div class="card shadow-sm mb-3">
                <div class="card-body">
                    <h5 class="mb-2"><span class="badge badge-primary mr-1">5</span> Representación impresa (paso 5 del portal)</h5>
                    <div class="text-muted small mb-2">Un PDF por cada espacio del portal, hecho con el e-CF tal como se envió en la simulación,
                        con su código QR. Descárguelos y súbalos cada uno en su espacio; después pulse "ENVIAR ARCHIVOS" en el portal.</div>
                    <div class="row">
                        @foreach ($riSlots as $slot)
                            <div class="col-md-6 col-lg-4 mb-2">
                                @if ($slot['row'])
                                    <a href="{{ route('ecf.certification.representation', $slot['row']['encf']) }}" class="btn btn-outline-primary btn-sm btn-block text-left">
                                        <i class="fas fa-file-pdf mr-1"></i> {{ $slot['label'] }} · {{ $slot['row']['encf'] }}
                                    </a>
                                @else
                                    <span class="btn btn-light btn-sm btn-block text-left disabled">{{ $slot['label'] }} · todavía no aceptado</span>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        @endif

        {{-- 6. Servicios de recepción (pasos 7 a 11 del portal) --}}
        <div class="card shadow-sm mb-3">
            <div class="card-body">
                <h5 class="mb-2"><span class="badge badge-primary mr-1">6</span> Servicios de recepción (pasos 7 a 11 del portal)</h5>
                <div class="text-muted small mb-2">
                    La DGII le enviará e-CF y aprobaciones comerciales a este sistema. Para eso el sistema debe estar publicado en internet
                    con HTTPS. En el paso 7 del portal escriba en los tres campos <b>solo el dominio</b> (sin "https://" y sin "/fe/..."), por ejemplo:
                    <code>{{ parse_url(config('app.url'), PHP_URL_HOST) ?: 'fe.sudominio.com' }}</code>. El sistema responde en:
                </div>
                <ul class="small mb-2">
                    <li>Autenticación: <code>/fe/autenticacion/api/semilla</code> y <code>/fe/autenticacion/api/ValidacionCertificado</code></li>
                    <li>Recepción: <code>/fe/recepcion/api/ecf</code> (responde con el acuse de recibo ARECF firmado)</li>
                    <li>Aprobación comercial: <code>/fe/aprobacioncomercial/api/ecf</code></li>
                </ul>
                @if ($received->isEmpty())
                    <div class="text-muted small"><i class="fas fa-inbox mr-1"></i> Todavía no ha llegado nada. Lo que la DGII envíe aparecerá aquí.</div>
                @else
                    <table class="table table-sm mb-0">
                        <thead><tr><th>Fecha</th><th>Qué</th><th>Emisor</th><th>e-NCF</th><th>Total</th><th>Estado</th></tr></thead>
                        <tbody>
                            @foreach ($received as $doc)
                                <tr>
                                    <td class="text-nowrap">{{ $doc->created_at->format('d/m/Y h:i a') }}</td>
                                    <td>{{ $doc->kind === 'ecf' ? 'e-CF recibido' : 'Aprobación comercial' }}</td>
                                    <td>{{ $doc->rnc_emisor }}</td>
                                    <td class="text-nowrap">{{ $doc->encf }}</td>
                                    <td>{{ $doc->total !== null ? number_format((float) $doc->total, 2) : '-' }}</td>
                                    <td>
                                        <span class="badge badge-{{ in_array($doc->status, ['received', 'approved'], true) ? 'success' : 'danger' }}">{{ \App\Models\EcfReceivedDocument::STATUS_LABELS[$doc->status] ?? $doc->status }}</span>
                                        @if ($doc->reason) <small class="text-muted">{{ $doc->reason }}</small> @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
        </div>

        {{-- Detalle --}}
        <div class="card shadow-sm">
            <div class="card-body p-0 table-responsive">
                <table class="table table-sm table-hover mb-0 list-table">
                    <thead>
                        <tr>
                            <th>Tipo</th>
                            <th>e-NCF</th>
                            <th>Se envía como</th>
                            <th>Cód. seguridad</th>
                            <th>Resultado</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $r)
                            @php
                                $color = match ($r['estado']) {
                                    'Aceptado', 'Aceptado Condicional' => 'success',
                                    'Rechazado', 'Error' => 'danger',
                                    'En Proceso' => 'info',
                                    null => 'light',
                                    default => 'secondary',
                                };
                            @endphp
                            <tr id="row-{{ $r['tipo'] }}-{{ $r['encf'] }}">
                                <td>{{ $r['tipo'] }}</td>
                                <td class="text-nowrap">{{ $r['encf'] }}</td>
                                <td>{{ ['ecf' => 'e-CF', 'rfce' => 'Resumen (RFCE)', 'firmar' => 'Se sube en el portal', 'acecf' => 'Aprobación comercial'][$r['envio']] ?? $r['envio'] }}</td>
                                <td><code>{{ $r['codigo'] ?? '-' }}</code></td>
                                <td class="resultado">
                                    @if ($r['errores'])
                                        <span class="text-danger">{{ implode(' | ', $r['errores']) }}</span>
                                    @elseif ($r['envio'] === 'firmar')
                                        <span class="text-muted">Firmado y válido</span>
                                    @else
                                        <span class="badge badge-{{ $color }}">{{ $r['estado'] ?? 'Listo para enviar' }}</span>
                                        @if ($r['mensajes']) <small class="d-block text-muted">{{ implode(' | ', $r['mensajes']) }}</small> @endif
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <form method="POST" action="{{ route('ecf.certification.reset') }}" class="mt-3 text-right"
            onsubmit="return confirm('¿Borrar los XML de prueba y empezar de cero? Úselo solo si la DGII le dio otro Set de Datos.')">
            @csrf
            <button class="btn btn-link text-danger btn-sm"><i class="fas fa-redo mr-1"></i> Empezar de cero</button>
        </form>
    @endif
</div>

@stop

@section('css')
    @include('partials.list-page-styles')
@stop

@section('js')
<script>
(function () {
    const btn = document.getElementById('btnSend');
    if (!btn) return;
    const box = document.getElementById('sendStatus');

    function show(type, html) {
        box.className = 'alert alert-' + type + ' mt-2 mb-0';
        box.innerHTML = html;
    }

    async function batch(round) {
        const res = await fetch(@json(route('ecf.certification.send')), {
            method: 'POST',
            headers: {'Accept': 'application/json', 'X-CSRF-TOKEN': @json(csrf_token())},
        });
        const data = await res.json().catch(() => ({}));

        if (!res.ok || !data.ok) {
            throw new Error(data.message || 'Error ' + res.status + ' al enviar.');
        }

        (data.enviados || []).forEach(r => {
            const cell = document.querySelector('#row-' + r.tipo + '-' + r.encf + ' .resultado');
            if (!cell) return;
            const color = ['Aceptado', 'Aceptado Condicional'].includes(r.estado) ? 'success' : (r.estado === 'En Proceso' ? 'info' : 'danger');
            cell.innerHTML = '<span class="badge badge-' + color + '">' + r.estado + '</span>'
                + (r.mensajes.length ? '<small class="d-block text-muted"></small>' : '');
            if (r.mensajes.length) cell.querySelector('small').textContent = r.mensajes.join(' | ');
        });

        if (data.message) throw new Error(data.message);

        if (data.continuar && round < 60) {
            show('info', '<i class="fas fa-spinner fa-spin mr-1"></i> Enviando... faltan ' + data.faltan + '. No cierre esta página.');
            return batch(round + 1);
        }

        return data;
    }

    btn.addEventListener('click', async () => {
        btn.disabled = true;
        show('info', '<i class="fas fa-spinner fa-spin mr-1"></i> Conectando con la DGII... No cierre esta página.');

        try {
            await batch(1);
            show('success', 'Envío terminado. Actualizando...');
            setTimeout(() => location.reload(), 1200);
        } catch (e) {
            show('danger', '');
            box.textContent = e.message;
            btn.disabled = false;
        }
    });
})();
</script>
@stop
