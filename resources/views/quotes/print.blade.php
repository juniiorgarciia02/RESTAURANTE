<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $quote->number }}</title>
    <style>
        @page { margin: 0; }
        body { font-family: 'Courier New', monospace; font-size: 12px; width: 280px; margin: 0 auto; padding: 8px; color: #000; }
        .c { text-align: center; }
        .r { text-align: right; }
        .b { font-weight: bold; }
        hr { border: none; border-top: 1px dashed #000; margin: 6px 0; }
        table { width: 100%; border-collapse: collapse; }
        td { padding: 1px 0; vertical-align: top; }
        .big { font-size: 16px; }
        .notice { border: 2px solid #000; padding: 4px; text-align: center; margin: 6px 0; }
        .notice .t { font-size: 18px; font-weight: bold; }
        @media print { .no-print { display: none; } }
    </style>
</head>
<body>

    <div class="c">
        <div class="b big">{{ $companySetting->commercial_name ?: $companySetting->name }}</div>
        @if ($companySetting->rnc)<div>RNC: {{ $companySetting->rnc }}</div>@endif
        @if ($companySetting->address)<div>{{ $companySetting->address }}</div>@endif
        @if ($companySetting->phone)<div>Tel: {{ $companySetting->phone }}</div>@endif
    </div>

    <div class="notice">
        <div class="t">PRE-CUENTA</div>
        <div class="b">NO ES FACTURA</div>
        <div>No válida para crédito fiscal ni como comprobante de pago</div>
    </div>

    @if ($quote->effective_status === 'voided')
        <div class="notice"><div class="t">*** ANULADA ***</div></div>
    @elseif ($quote->effective_status === 'invoiced')
        <div class="notice"><div class="b">FACTURADA {{ $quote->sale?->invoice_number }}</div></div>
    @endif

    <div>No.: <span class="b">{{ $quote->number }}</span></div>
    <div>Fecha: {{ $quote->created_at->format('d/m/Y h:i A') }}</div>
    <div>Precios válidos hasta: <span class="b">{{ $quote->valid_until->format('d/m/Y') }}</span></div>
    <div>Atendió: {{ $quote->creator?->name }}</div>
    @if ($quote->customer_name)
        <div>Cliente: {{ $quote->customer_name }}</div>
    @endif

    <hr>

    <table>
        @foreach ($quote->items as $item)
            <tr><td colspan="2">{{ $item->description }}</td></tr>
            <tr>
                <td>&nbsp;&nbsp;{{ $item->formatted_quantity }} x {{ number_format((float) $item->unit_price, 2) }}</td>
                <td class="r">{{ number_format((float) $item->total, 2) }}</td>
            </tr>
            @if ($item->price_label)
                <tr><td colspan="2">&nbsp;&nbsp;** {{ $item->price_label }}</td></tr>
            @endif
            @if ((float) $item->discount > 0)
                <tr><td>&nbsp;&nbsp;Descuento</td><td class="r">-{{ number_format((float) $item->discount, 2) }}</td></tr>
            @endif
        @endforeach
    </table>

    <hr>

    <table>
        <tr><td>Subtotal</td><td class="r">{{ number_format((float) $quote->subtotal, 2) }}</td></tr>
        <tr><td>ITBIS</td><td class="r">{{ number_format((float) $quote->tax, 2) }}</td></tr>
        <tr class="b big"><td>TOTAL ESTIMADO</td><td class="r">RD$ {{ number_format((float) $quote->total, 2) }}</td></tr>
        @if ((float) $quote->savings > 0)
            <tr class="b"><td>Ahorro en ofertas</td><td class="r">RD$ {{ number_format((float) $quote->savings, 2) }}</td></tr>
        @endif
    </table>

    <hr>

    <div class="c">
        @inject('ecfService', 'App\Services\Ecf\EcfService')
        <div style="display:inline-block;width:120px;height:120px">{!! $ecfService->qrSvg($quote->number, 120) !!}</div>
        <div class="b big">{{ $quote->number }}</div>
        <div>Presente este papel en caja para facturar.</div>
        <div>Los precios pueden variar después de la fecha indicada.</div>
    </div>

    <div class="c no-print" style="margin-top:12px">
        <button onclick="window.print()">Imprimir</button>
    </div>

    <script>
        window.addEventListener('load', () => { if (!location.search.includes('noprint')) window.print(); });
    </script>
</body>
</html>
