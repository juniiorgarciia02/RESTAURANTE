<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $note->number }}</title>
    <style>
        @page { margin: 0; }
        body { font-family: 'Courier New', monospace; font-size: 12px; width: 280px; margin: 0 auto; padding: 8px; color: #000; }
        .c { text-align: center; } .r { text-align: right; } .b { font-weight: bold; } .big { font-size: 16px; }
        hr { border: none; border-top: 1px dashed #000; margin: 6px 0; }
        table { width: 100%; border-collapse: collapse; } td { padding: 1px 0; vertical-align: top; }
        @media print { .no-print { display: none; } }
    </style>
</head>
<body>
    <div class="c">
        <div class="b big">{{ $companySetting->commercial_name ?: $companySetting->name }}</div>
        @if ($companySetting->rnc)<div>RNC: {{ $companySetting->rnc }}</div>@endif
        @if ($companySetting->address)<div>{{ $companySetting->address }}</div>@endif
    </div>
    <hr>
    <div class="c b">NOTA DE CRÉDITO</div>
    @if ($note->ncf_number)
        <div>{{ \App\Models\NcfSequence::isElectronic($note->ncf_type) ? 'e-NCF' : 'NCF' }}: <span class="b">{{ $note->ncf_number }}</span></div>
        @if ($note->ncf_expiration_date)<div>Válido hasta: {{ $note->ncf_expiration_date->format('d/m/Y') }}</div>@endif
        <div>NCF modificado: {{ $note->modified_ncf }}</div>
    @endif
    <div>Número: {{ $note->number }}</div>
    <div>Factura: {{ $note->sale->invoice_number }}</div>
    <div>Fecha: {{ $note->created_at->format('d/m/Y h:i A') }}</div>
    <div>Cliente: {{ $note->sale->customer_name }}</div>
    @if ($note->sale->customer_document_number)
        <div>{{ $note->sale->customer_document_type === 'cedula' ? 'Cédula' : 'RNC' }}: {{ $note->sale->customer_document_number }}</div>
    @endif
    <hr>
    <table>
        @foreach ($note->items as $item)
            <tr><td colspan="2">{{ $item->description }}</td></tr>
            <tr><td>&nbsp;&nbsp;{{ $item->formatted_quantity }}</td><td class="r">{{ number_format((float) $item->total, 2) }}</td></tr>
        @endforeach
    </table>
    <hr>
    <table>
        <tr><td>Subtotal</td><td class="r">{{ number_format((float) $note->subtotal, 2) }}</td></tr>
        <tr><td>ITBIS</td><td class="r">{{ number_format((float) $note->tax, 2) }}</td></tr>
        <tr class="b big"><td>TOTAL</td><td class="r">RD$ {{ number_format((float) $note->total, 2) }}</td></tr>
    </table>
    @include('partials.ecf-stamp', ['document' => $note])
    <hr>
    <div>Motivo: {{ $note->reason }}</div>
    <div>Reembolso: {{ $note->refund_method_label }}</div>
    <br><br>
    <div class="c">______________________<br>Firma del cliente</div>

    <div class="c no-print" style="margin-top:12px"><button onclick="window.print()">Imprimir</button></div>
    <script>
        window.addEventListener('load', () => window.print());
        window.addEventListener('afterprint', () => window.close());
    </script>
</body>
</html>
