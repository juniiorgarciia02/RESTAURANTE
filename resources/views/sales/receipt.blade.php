<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $sale->invoice_number }}</title>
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
        .void { border: 2px solid #000; padding: 4px; font-size: 18px; font-weight: bold; text-align: center; margin: 6px 0; }
        @media print { .no-print { display: none; } }
    </style>
</head>
<body>

    <div class="c">
        <div class="b big">{{ $companySetting->commercial_name ?: $companySetting->name }}</div>
        @if ($companySetting->commercial_name && $companySetting->commercial_name !== $companySetting->name)
            <div>{{ $companySetting->name }}</div>
        @endif
        @if ($companySetting->rnc)<div>RNC: {{ $companySetting->rnc }}</div>@endif
        @if ($companySetting->address)<div>{{ $companySetting->address }}</div>@endif
        @if ($companySetting->phone)<div>Tel: {{ $companySetting->phone }}</div>@endif
    </div>

    <hr>

    @if ($sale->ncf_number)
        <div class="c b">{{ strtoupper($sale->ncf_type_label) }}</div>
        <div>{{ \App\Models\NcfSequence::isElectronic($sale->ncf_type) ? 'e-NCF' : 'NCF' }}: <span class="b">{{ $sale->ncf_number }}</span></div>
        @if ($sale->ncf_expiration_date)
            <div>Válido hasta: {{ $sale->ncf_expiration_date->format('d/m/Y') }}</div>
        @endif
    @else
        <div class="c b">FACTURA</div>
    @endif
    <div>Factura: {{ $sale->invoice_number }}</div>
    <div>Fecha: {{ $sale->created_at->format('d/m/Y h:i A') }}</div>
    <div>Caja: {{ $sale->cashRegister?->name }} · {{ $sale->cashier?->name }}</div>

    @if ($sale->customer_document_number || ($sale->customer_name && $sale->customer_name !== 'CONSUMIDOR FINAL'))
        <hr>
        <div>Cliente: {{ $sale->customer_name }}</div>
        @if ($sale->customer_document_number)
            <div>{{ $sale->customer_document_type === 'cedula' ? 'Cédula' : 'RNC' }}: {{ $sale->customer_document_number }}</div>
        @endif
    @endif

    @if ($sale->is_voided)
        <div class="void">*** ANULADA ***</div>
    @endif

    <hr>

    <table>
        @foreach ($sale->items as $item)
            <tr><td colspan="2">{{ $item->description }}{{ (float) $item->tax_rate > 0 ? '' : ' (E)' }}</td></tr>
            <tr>
                <td>&nbsp;&nbsp;{{ $item->formatted_quantity }} x {{ number_format((float) $item->unit_price, 2) }}</td>
                <td class="r">{{ number_format((float) $item->total + (float) $item->discount, 2) }}</td>
            </tr>
            @if ((float) $item->discount > 0)
                <tr><td>&nbsp;&nbsp;{{ $item->promotion_id ? 'Oferta / descuento' : 'Descuento' }}</td><td class="r">-{{ number_format((float) $item->discount, 2) }}</td></tr>
            @endif
            @if (in_array($item->price_source, ['promo', 'wholesale'], true))
                <tr><td colspan="2">&nbsp;&nbsp;** {{ $item->price_source === 'wholesale' ? 'PRECIO POR MAYOR' : 'OFERTA' }} (normal {{ number_format((float) $item->regular_price, 2) }})</td></tr>
            @endif
        @endforeach
    </table>

    <hr>

    <table>
        <tr><td>Subtotal</td><td class="r">{{ number_format((float) $sale->subtotal, 2) }}</td></tr>
        @foreach ($sale->taxBreakdown() as $rate => $row)
            @if ((float) $rate > 0)
                <tr><td>ITBIS {{ $rate }}%</td><td class="r">{{ number_format($row['tax'], 2) }}</td></tr>
            @else
                <tr><td>Exento</td><td class="r">{{ number_format($row['base'], 2) }}</td></tr>
            @endif
        @endforeach
        @if ((float) $sale->service_charge > 0)
            <tr><td>Propina legal</td><td class="r">{{ number_format((float) $sale->service_charge, 2) }}</td></tr>
        @endif
        <tr class="b big"><td>TOTAL</td><td class="r">RD$ {{ number_format((float) $sale->total, 2) }}</td></tr>
        @php($saved = $sale->total_savings)
        @if ($saved > 0)
            <tr class="b"><td>USTED AHORRÓ</td><td class="r">RD$ {{ number_format($saved, 2) }}</td></tr>
        @endif
    </table>

    <hr>

    <table>
        @foreach ($sale->payments as $payment)
            <tr><td>{{ $payment->method_label }}{{ $payment->reference ? ' #' . $payment->reference : '' }}</td><td class="r">{{ number_format((float) $payment->amount, 2) }}</td></tr>
        @endforeach
        @if ((float) $sale->change_amount > 0)
            <tr><td>Recibido</td><td class="r">{{ number_format((float) $sale->amount_received, 2) }}</td></tr>
            <tr class="b"><td>Cambio</td><td class="r">{{ number_format((float) $sale->change_amount, 2) }}</td></tr>
        @endif
    </table>

    @include('partials.ecf-stamp', ['document' => $sale])

    <hr>

    <div class="c">
        @if ($companySetting->receipt_footer)<div>{{ $companySetting->receipt_footer }}</div>@endif
        <div>¡Gracias por su compra!</div>
    </div>

    <div class="c no-print" style="margin-top:12px">
        <button onclick="window.print()">Imprimir</button>
        <a href="{{ route('sales.receipt.pdf', $sale) }}" target="_blank">PDF</a>
    </div>

    <script>
        window.addEventListener('load', () => window.print());
        window.addEventListener('afterprint', () => window.close());
    </script>
</body>
</html>
