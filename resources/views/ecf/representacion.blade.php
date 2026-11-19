{{-- Representación Impresa (RI) de un e-CF. Ver App\Services\Ecf\Dgii\RepresentacionImpresa --}}
@inject('ecfService', 'App\Services\Ecf\EcfService')
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $ri['tipo_nombre'] }} {{ $ri['encf'] }}</title>
    <style>
        @page { margin: 20mm 15mm 20mm 20mm; }
        /* Helvetica es fuente base del PDF: no se incrusta (archivo pequeño; el portal permite 10 MB en total) */
        body { font-family: Helvetica, Arial, sans-serif; font-size: 9pt; color: #000; }
        table { width: 100%; border-collapse: collapse; }
        .head td { vertical-align: top; }
        .right { text-align: right; }
        .title { font-size: 12pt; font-weight: bold; }
        .box { border: 1px solid #000; padding: 6px 8px; }
        .items th { border-bottom: 1px solid #000; border-top: 1px solid #000; padding: 4px 3px; font-size: 8pt; text-align: left; }
        .items td { padding: 3px; border-bottom: 1px solid #ddd; font-size: 8pt; vertical-align: top; }
        .items .n { text-align: right; white-space: nowrap; }
        .totals td { padding: 2px 3px; }
        .muted { color: #444; }
    </style>
</head>
<body>

{{-- Encabezado: emisor a la izquierda, comprobante a la derecha --}}
<table class="head">
    <tr>
        <td style="width: 55%">
            @if ($ri['emisor']['nombre_comercial'])
                <div class="title">{{ $ri['emisor']['nombre_comercial'] }}</div>
            @endif
            <div><b>{{ $ri['emisor']['razon_social'] }}</b></div>
            @if ($ri['emisor']['sucursal']) <div>Sucursal: {{ $ri['emisor']['sucursal'] }}</div> @endif
            <div>RNC: {{ $ri['emisor']['rnc'] }}</div>
            @if ($ri['emisor']['direccion']) <div>{{ $ri['emisor']['direccion'] }}</div> @endif
            @if ($ri['emisor']['municipio'] || $ri['emisor']['provincia'])
                <div>{{ implode(', ', array_filter([$ri['emisor']['municipio'], $ri['emisor']['provincia']])) }}</div>
            @endif
            @if ($ri['emisor']['telefonos']) <div>Tel.: {{ implode(' / ', $ri['emisor']['telefonos']) }}</div> @endif
            <div>Fecha de emisión: {{ $ri['emisor']['fecha_emision'] }}</div>
        </td>
        <td style="width: 45%" class="right">
            <div class="box">
                <div class="title">{{ $ri['tipo_nombre'] }}</div>
                <div>e-NCF: <b>{{ $ri['encf'] }}</b></div>
                @if ($ri['vencimiento']) <div>Fecha de vencimiento: {{ $ri['vencimiento'] }}</div> @endif
                @if ($ri['ncf_modificado'])
                    <div>e-NCF modificado: <b>{{ $ri['ncf_modificado'] }}</b></div>
                    @if ($ri['codigo_modificacion']) <div>{{ $ri['codigo_modificacion'] }}</div> @endif
                @endif
            </div>
        </td>
    </tr>
</table>

{{-- Cliente --}}
@if ($ri['comprador']['razon_social'] || $ri['comprador']['rnc'] || $ri['comprador']['extranjero'])
    <div style="margin-top: 10px">
        @if ($ri['comprador']['razon_social']) <div>Razón social cliente: <b>{{ $ri['comprador']['razon_social'] }}</b></div> @endif
        @if ($ri['comprador']['rnc']) <div>RNC cliente: {{ $ri['comprador']['rnc'] }}</div> @endif
        @if ($ri['comprador']['extranjero']) <div>Identificación (extranjero): {{ $ri['comprador']['extranjero'] }}</div> @endif
    </div>
@endif

{{-- Detalle --}}
<table class="items" style="margin-top: 12px">
    <thead>
        <tr>
            <th class="n">Cantidad</th>
            <th>Descripción</th>
            <th>Unidad</th>
            <th class="n">Precio</th>
            <th class="n">ITBIS</th>
            <th class="n">Descuento</th>
            <th class="n">Recargo</th>
            <th class="n">Valor</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($ri['items'] as $item)
            <tr>
                <td class="n">{{ $item['cantidad'] }}</td>
                <td>@if ($item['exento'])<b>E</b> @endif{{ $item['descripcion'] }}</td>
                <td>{{ $item['unidad'] }}</td>
                <td class="n">{{ $item['precio'] }}</td>
                <td class="n">{{ $item['itbis'] }}</td>
                <td class="n">{{ $item['descuento'] }}</td>
                <td class="n">{{ $item['recargo'] }}</td>
                <td class="n">{{ $item['valor'] }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

{{-- Totales a la derecha; QR abajo a la izquierda --}}
@php $tot = $ri['totales']; @endphp
<table style="margin-top: 12px">
    <tr>
        <td style="width: 50%; vertical-align: bottom">
            {{-- QR: mínimo 22 x 22 mm con margen de 3 mm --}}
            <div style="padding: 3mm; width: 30mm">
                <img src="data:image/svg+xml;base64,{{ base64_encode($ecfService->qrSvg($ri['qr_url'], 200)) }}" style="width: 30mm; height: 30mm" alt="QR">
            </div>
            <div>Código de seguridad: <b>{{ $ri['codigo_seguridad'] }}</b></div>
            <div>Fecha de firma digital: {{ $ri['fecha_firma'] }}</div>
        </td>
        <td style="width: 50%; vertical-align: top">
            <table class="totals">
                @if ($tot['gravado'] !== null) <tr><td>Subtotal gravado</td><td class="right">{{ $tot['gravado'] }}</td></tr> @endif
                @if ($tot['exento'] !== null) <tr><td>Subtotal exento</td><td class="right">{{ $tot['exento'] }}</td></tr> @endif
                @if ($tot['isc'] !== null) <tr><td>Total ISC / impuestos adicionales</td><td class="right">{{ $tot['isc'] }}</td></tr> @endif
                @if ($tot['itbis'] !== null) <tr><td>Total ITBIS</td><td class="right">{{ $tot['itbis'] }}</td></tr> @endif
                <tr><td><b>Total</b></td><td class="right"><b>{{ $tot['total'] }}</b></td></tr>
                @if ($tot['itbis_retenido'] !== null) <tr><td>ITBIS retenido</td><td class="right">{{ $tot['itbis_retenido'] }}</td></tr> @endif
                @if ($tot['isr_retenido'] !== null) <tr><td>ISR retenido</td><td class="right">{{ $tot['isr_retenido'] }}</td></tr> @endif
                @if ($tot['moneda'])
                    <tr><td class="muted">Moneda / tasa</td><td class="right muted">{{ $tot['moneda'] }} / {{ $tot['tipo_cambio'] }}</td></tr>
                    <tr><td class="muted">Total {{ $tot['moneda'] }}</td><td class="right muted">{{ $tot['total_otra_moneda'] }}</td></tr>
                @endif
            </table>
        </td>
    </tr>
</table>

</body>
</html>
