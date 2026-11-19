<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $payment->number }}</title>
    <style>
        @page { margin: 0; }
        body { font-family: 'Courier New', monospace; font-size: 12px; width: 280px; margin: 0 auto; padding: 8px; color: #000; }
        .c { text-align: center; } .r { text-align: right; } .b { font-weight: bold; } .big { font-size: 16px; }
        hr { border: none; border-top: 1px dashed #000; margin: 6px 0; }
        table { width: 100%; border-collapse: collapse; }
        @media print { .no-print { display: none; } }
    </style>
</head>
<body>
    <div class="c">
        <div class="b big">{{ $companySetting->commercial_name ?: $companySetting->name }}</div>
        @if ($companySetting->rnc)<div>RNC: {{ $companySetting->rnc }}</div>@endif
    </div>
    <hr>
    <div class="c b">RECIBO DE ABONO</div>
    <div>Recibo: {{ $payment->number }}</div>
    <div>Fecha: {{ $payment->created_at->format('d/m/Y h:i A') }}</div>
    <div>Cliente: {{ $payment->customer->full_name }}</div>
    <hr>
    <table>
        @foreach ($payment->allocations as $allocation)
            <tr><td>Factura {{ $allocation->sale->invoice_number }}</td><td class="r">{{ number_format((float) $allocation->amount, 2) }}</td></tr>
        @endforeach
    </table>
    <hr>
    <table>
        <tr class="b big"><td>ABONO</td><td class="r">RD$ {{ number_format((float) $payment->amount, 2) }}</td></tr>
        <tr><td>Forma</td><td class="r">{{ $payment->method_label }} {{ $payment->reference ? '#' . $payment->reference : '' }}</td></tr>
        <tr><td>Balance pendiente</td><td class="r">{{ number_format($balance, 2) }}</td></tr>
    </table>
    <hr>
    <div>Recibido por: {{ $payment->user?->name }}</div>
    <div class="c no-print" style="margin-top:12px"><button onclick="window.print()">Imprimir</button></div>
    <script>
        window.addEventListener('load', () => window.print());
        window.addEventListener('afterprint', () => window.close());
    </script>
</body>
</html>
