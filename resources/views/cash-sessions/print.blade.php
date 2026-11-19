<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Cierre turno #{{ $session->id }}</title>
    <style>
        @page { margin: 0; }
        body { font-family: 'Courier New', monospace; font-size: 12px; width: 280px; margin: 0 auto; padding: 8px; color: #000; }
        .c { text-align: center; } .r { text-align: right; } .b { font-weight: bold; } .big { font-size: 16px; }
        hr { border: none; border-top: 1px dashed #000; margin: 6px 0; }
        table { width: 100%; border-collapse: collapse; } td { padding: 1px 0; vertical-align: top; }
        h4 { margin: 6px 0 2px; font-size: 12px; }
        @media print { .no-print { display: none; } }
    </style>
</head>
<body>
    @php($m = fn ($v) => number_format((float) $v, 2))

    <div class="c">
        <div class="b big">{{ $companySetting->commercial_name ?: $companySetting->name }}</div>
        @if ($companySetting->rnc)<div>RNC: {{ $companySetting->rnc }}</div>@endif
    </div>
    <hr>
    <div class="c b">{{ $session->status === 'closed' ? 'CIERRE DE CAJA (Z)' : 'CORTE PARCIAL (X)' }}</div>
    <div>Caja: {{ $session->cashRegister->name }} ({{ $session->cashRegister->code }})</div>
    <div>Turno: #{{ $session->id }}</div>
    <div>Cajero: {{ $session->user->name }}</div>
    <div>Apertura: {{ $session->opened_at->format('d/m/Y h:i A') }}</div>
    @if ($session->closed_at)<div>Cierre: {{ $session->closed_at->format('d/m/Y h:i A') }}</div>@endif
    <div>Impreso: {{ now()->format('d/m/Y h:i A') }}</div>
    <hr>

    <h4>VENTAS</h4>
    <table>
        <tr><td>Facturas</td><td class="r">{{ $summary['sales_count'] }}</td></tr>
        <tr><td>Total vendido</td><td class="r">{{ $m($summary['sales_total']) }}</td></tr>
        <tr><td>ITBIS</td><td class="r">{{ $m($summary['tax_total']) }}</td></tr>
        @foreach (\App\Models\Sale::PAYMENT_METHODS as $key => $label)
            @if (isset($report['sales_by_method'][$key]))
                <tr><td>&nbsp;&nbsp;{{ $label }}</td><td class="r">{{ $m($report['sales_by_method'][$key]) }}</td></tr>
            @endif
        @endforeach
        <tr><td>Anuladas ({{ $report['voided_count'] }})</td><td class="r">{{ $m($report['voided_total']) }}</td></tr>
        <tr><td>Devoluciones ({{ $report['returns_count'] }})</td><td class="r">-{{ $m($report['returns_total']) }}</td></tr>
    </table>

    @if ($report['ncf_ranges']->isNotEmpty())
        <h4>COMPROBANTES</h4>
        <table>
            @foreach ($report['ncf_ranges'] as $range)
                <tr><td colspan="2">{{ $range->ncf_type }} ({{ $range->count }})</td></tr>
                <tr><td colspan="2">&nbsp;&nbsp;{{ $range->first }} - {{ $range->last }}</td></tr>
            @endforeach
        </table>
    @endif

    <hr>
    <h4>EFECTIVO</h4>
    <table>
        <tr><td>Fondo inicial</td><td class="r">{{ $m($session->opening_balance) }}</td></tr>
        <tr><td>(+) Ventas en efectivo</td><td class="r">{{ $m($report['sales_by_method']['cash'] ?? 0) }}</td></tr>
        @if ($report['customer_payments_cash'] > 0)<tr><td>(+) Abonos de clientes</td><td class="r">{{ $m($report['customer_payments_cash']) }}</td></tr>@endif
        @if ($report['cash_in'] > 0)<tr><td>(+) Entradas</td><td class="r">{{ $m($report['cash_in']) }}</td></tr>@endif
        @if ($report['cash_out'] > 0)<tr><td>(-) Retiros</td><td class="r">{{ $m($report['cash_out']) }}</td></tr>@endif
        @if ($report['expenses'] > 0)<tr><td>(-) Gastos</td><td class="r">{{ $m($report['expenses']) }}</td></tr>@endif
        @if ($report['supplier_payments'] > 0)<tr><td>(-) Pagos a suplidores</td><td class="r">{{ $m($report['supplier_payments']) }}</td></tr>@endif
        @if ($report['voids_out'] > 0)<tr><td>(-) Anulaciones</td><td class="r">{{ $m($report['voids_out']) }}</td></tr>@endif
        @if ($report['returns_cash'] > 0)<tr><td>(-) Devoluciones</td><td class="r">{{ $m($report['returns_cash']) }}</td></tr>@endif
        <tr class="b"><td>Esperado en caja</td><td class="r">{{ $m($summary['expected_cash']) }}</td></tr>
        @if ($session->status === 'closed')
            <tr class="b"><td>Contado</td><td class="r">{{ $m($session->counted_cash) }}</td></tr>
            <tr class="b big"><td>{{ (float) $session->difference < 0 ? 'FALTANTE' : ((float) $session->difference > 0 ? 'SOBRANTE' : 'CUADRE') }}</td>
                <td class="r">{{ $m(abs((float) $session->difference)) }}</td></tr>
        @endif
    </table>

    <hr>
    <h4>OTROS MEDIOS (neto)</h4>
    <table>
        @foreach (\App\Models\Sale::PAYMENT_METHODS as $key => $label)
            @if ($key !== 'cash' && isset($summary['by_method'][$key]))
                <tr><td>{{ $label }}</td><td class="r">{{ $m($summary['by_method'][$key]) }}</td></tr>
            @endif
        @endforeach
    </table>

    @if ($session->closing_notes)
        <hr>
        <div>Notas: {{ $session->closing_notes }}</div>
    @endif

    <br><br>
    <div class="c">______________________<br>Cajero</div>
    <br>
    <div class="c">______________________<br>Supervisor</div>

    <div class="c no-print" style="margin-top:12px"><button onclick="window.print()">Imprimir</button></div>
    <script>
        window.addEventListener('load', () => window.print());
    </script>
</body>
</html>
