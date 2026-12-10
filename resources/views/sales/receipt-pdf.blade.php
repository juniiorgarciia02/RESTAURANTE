<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Factura {{ $sale->invoice_number }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #222; }
        .header { width: 100%; margin-bottom: 15px; }
        .header td { vertical-align: top; }
        .company { font-size: 16px; font-weight: bold; }
        .box { border: 1px solid #999; padding: 8px; }
        .title { font-size: 14px; font-weight: bold; }
        table.items { width: 100%; border-collapse: collapse; margin-top: 12px; }
        table.items th { background: #eee; border-bottom: 1px solid #999; padding: 5px; text-align: left; font-size: 10px; }
        table.items td { border-bottom: 1px solid #eee; padding: 5px; }
        .r { text-align: right; }
        .totals { width: 40%; margin-left: 60%; margin-top: 10px; border-collapse: collapse; }
        .totals td { padding: 3px 5px; }
        .grand { font-size: 14px; font-weight: bold; border-top: 2px solid #222; }
        .void { color: #c00; font-size: 22px; font-weight: bold; text-align: center; border: 3px solid #c00; padding: 6px; margin: 10px 0; }
        .footer { margin-top: 30px; text-align: center; color: #666; }
    </style>
</head>
<body>

<table class="header">
    <tr>
        <td style="width:55%">
            <div class="company">{{ $companySetting->commercial_name ?: $companySetting->name }}</div>
            @if ($companySetting->commercial_name && $companySetting->commercial_name !== $companySetting->name)<div>{{ $companySetting->name }}</div>@endif
            @if ($companySetting->rnc)<div>RNC: {{ $companySetting->rnc }}</div>@endif
            @if ($companySetting->address)<div>{{ $companySetting->address }}</div>@endif
            @if ($companySetting->phone)<div>Tel: {{ $companySetting->phone }}</div>@endif
            @if ($companySetting->email)<div>{{ $companySetting->email }}</div>@endif
        </td>
        <td class="box">
            <div class="title">{{ $sale->ncf_number ? strtoupper($sale->ncf_type_label) : 'FACTURA' }}</div>
            @if ($sale->ncf_number)
                <div>{{ \App\Models\NcfSequence::isElectronic($sale->ncf_type) ? 'e-NCF' : 'NCF' }}: <strong>{{ $sale->ncf_number }}</strong></div>
                @if ($sale->ncf_expiration_date)<div>Válido hasta: {{ $sale->ncf_expiration_date->format('d/m/Y') }}</div>@endif
            @endif
            <div>Factura: {{ $sale->invoice_number }}</div>
            <div>Fecha: {{ $sale->created_at->format('d/m/Y h:i A') }}</div>
        </td>
    </tr>
</table>

<div class="box">
    <strong>Cliente:</strong> {{ $sale->customer_name }}
    @if ($sale->customer_document_number)
        &nbsp;&nbsp; <strong>{{ $sale->customer_document_type === 'cedula' ? 'Cédula' : 'RNC' }}:</strong> {{ $sale->customer_document_number }}
    @endif
</div>

@if ($sale->is_voided)
    <div class="void">ANULADA</div>
@endif

<table class="items">
    <thead>
        <tr>
            <th>Descripción</th>
            <th class="r">Cantidad</th>
            <th class="r">Precio</th>
            <th class="r">Descuento</th>
            <th class="r">ITBIS</th>
            <th class="r">Total</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($sale->items as $item)
            <tr>
                <td>{{ $item->description }}</td>
                <td class="r">{{ $item->formatted_quantity }}</td>
                <td class="r">{{ number_format((float) $item->unit_price, 2) }}</td>
                <td class="r">{{ (float) $item->discount > 0 ? number_format((float) $item->discount, 2) : '' }}</td>
                <td class="r">{{ (float) $item->tax_rate > 0 ? number_format((float) $item->tax, 2) : 'E' }}</td>
                <td class="r">{{ number_format((float) $item->total, 2) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

<table class="totals">
    <tr><td>Subtotal</td><td class="r">{{ number_format((float) $sale->subtotal, 2) }}</td></tr>
    @foreach ($sale->taxBreakdown() as $rate => $row)
        @if ((float) $rate > 0)
            <tr><td>ITBIS {{ $rate }}%</td><td class="r">{{ number_format($row['tax'], 2) }}</td></tr>
        @endif
    @endforeach
    @if ((float) $sale->service_charge > 0)
        <tr><td>Propina legal</td><td class="r">{{ number_format((float) $sale->service_charge, 2) }}</td></tr>
    @endif
    <tr class="grand"><td>TOTAL RD$</td><td class="r">{{ number_format((float) $sale->total, 2) }}</td></tr>
</table>

<div class="footer">
    <style>.c { text-align: center; }</style>
    @include('partials.ecf-stamp', ['document' => $sale, 'pdf' => true])
    @if ($companySetting->receipt_footer)<div>{{ $companySetting->receipt_footer }}</div>@endif
</div>

</body>
</html>
