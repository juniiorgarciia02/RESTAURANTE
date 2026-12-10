<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Pre-cuenta {{ $order->number }}</title>
    <style>
        body { font-family: Arial, sans-serif; max-width: 420px; margin: 20px auto; font-size: 13px; }
        h2, p { text-align: center; margin: 4px 0; }
        table { width: 100%; border-collapse: collapse; margin-top: 16px; }
        td { padding: 5px 0; border-bottom: 1px solid #ddd; }
        td:last-child { text-align: right; }
        .total { font-size: 17px; font-weight: bold; }
        @media print { .no-print { display: none; } body { margin: 0; } }
    </style>
</head>
<body onload="window.print()">
    <h2>{{ $settings->commercial_name ?: $settings->name }}</h2>
    <p>PRE-CUENTA</p>
    <p>{{ $order->label }} · {{ $order->number }}</p>
    <table>
        @foreach ($preview['lines'] as $line)
            <tr>
                <td>{{ $line['quantity'] }} × {{ $line['item']->full_description }}</td>
                <td>${{ number_format($line['total'], 2) }}</td>
            </tr>
        @endforeach
        <tr><td>Subtotal</td><td>${{ number_format($preview['subtotal'], 2) }}</td></tr>
        <tr><td>ITBIS</td><td>${{ number_format($preview['tax'], 2) }}</td></tr>
        <tr><td>Propina legal</td><td>${{ number_format($preview['service_charge'], 2) }}</td></tr>
        <tr class="total"><td>Total</td><td>${{ number_format($preview['total'], 2) }}</td></tr>
    </table>
    <button class="no-print" onclick="window.print()">Imprimir</button>
</body>
</html>
