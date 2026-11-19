<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Estado de cuenta - {{ $customer->full_name }}</title>
    <style>
        body { font-family: Arial, Helvetica, sans-serif; font-size: 12px; color: #222; margin: 24px; }
        h1 { font-size: 18px; margin: 0; }
        .muted { color: #666; }
        .head { display: flex; justify-content: space-between; border-bottom: 2px solid #222; padding-bottom: 8px; margin-bottom: 12px; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        th, td { padding: 5px 6px; border-bottom: 1px solid #ddd; text-align: left; }
        th { background: #f2f2f2; font-size: 11px; text-transform: uppercase; }
        .r { text-align: right; }
        .total td { font-weight: bold; border-top: 2px solid #222; font-size: 14px; }
        .toolbar { margin-bottom: 16px; }
        @media print { .toolbar { display: none; } body { margin: 0; } }
    </style>
</head>
<body>

<div class="toolbar">
    <form method="GET">
        Desde <input type="date" name="from" value="{{ $from->toDateString() }}">
        Hasta <input type="date" name="to" value="{{ $to->toDateString() }}">
        <button>Ver</button>
        <button type="button" onclick="window.print()">Imprimir</button>
        <a href="{{ route('receivables.show', $customer) }}">Volver</a>
    </form>
</div>

<div class="head">
    <div>
        <h1>{{ $company->commercial_name ?: $company->name }}</h1>
        <div class="muted">{{ $company->rnc ? 'RNC ' . $company->rnc : '' }} {{ $company->address }}</div>
        <div class="muted">{{ $company->phone }}</div>
    </div>
    <div class="r">
        <h1>ESTADO DE CUENTA</h1>
        <div>{{ $from->format('d/m/Y') }} al {{ $to->format('d/m/Y') }}</div>
        <div class="muted">Emitido {{ now()->format('d/m/Y h:i A') }}</div>
    </div>
</div>

<div>
    <strong>{{ $customer->full_name }}</strong>
    @if ($customer->document_number) · {{ strtoupper($customer->document_type) }} {{ $customer->document_number }} @endif
    <div class="muted">Límite de crédito: RD$ {{ number_format((float) $customer->credit_limit, 2) }} · Días de crédito: {{ $customer->credit_days }}</div>
</div>

<table>
    <thead>
        <tr><th>Fecha</th><th>Documento</th><th>Concepto</th><th class="r">Cargos</th><th class="r">Abonos</th><th class="r">Saldo</th></tr>
    </thead>
    <tbody>
        <tr><td>{{ $from->format('d/m/Y') }}</td><td></td><td>Saldo anterior</td><td></td><td></td><td class="r">{{ number_format($opening, 2) }}</td></tr>
        @foreach ($lines as $l)
            <tr>
                <td>{{ $l['date']->format('d/m/Y') }}</td>
                <td>{{ $l['document'] }}</td>
                <td>{{ $l['concept'] }}</td>
                <td class="r">{{ $l['charge'] > 0 ? number_format($l['charge'], 2) : '' }}</td>
                <td class="r">{{ $l['credit'] > 0 ? number_format($l['credit'], 2) : '' }}</td>
                <td class="r">{{ number_format($l['balance'], 2) }}</td>
            </tr>
        @endforeach
        <tr class="total"><td colspan="5">SALDO AL {{ $to->format('d/m/Y') }}</td><td class="r">RD$ {{ number_format($closing, 2) }}</td></tr>
    </tbody>
</table>

</body>
</html>
