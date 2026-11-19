{{-- Resumen de un turno. Espera $session y $summary --}}
<div class="row">
    <div class="col-md-3 mb-3">
        <div class="card stat-card border-left-info shadow-sm h-100">
            <div class="card-body">
                <div class="stat-label">Fondo inicial</div>
                <div class="stat-value">RD$ {{ number_format((float) $session->opening_balance, 2) }}</div>
            </div>
        </div>
    </div>
    <div class="col-md-3 mb-3">
        <div class="card stat-card border-left-primary shadow-sm h-100">
            <div class="card-body">
                <div class="stat-label">Ventas ({{ $summary['sales_count'] }})</div>
                <div class="stat-value">RD$ {{ number_format($summary['sales_total'], 2) }}</div>
                <div class="text-muted small">ITBIS: RD$ {{ number_format($summary['tax_total'], 2) }}</div>
            </div>
        </div>
    </div>
    <div class="col-md-3 mb-3">
        <div class="card stat-card border-left-danger shadow-sm h-100">
            <div class="card-body">
                <div class="stat-label">Anuladas</div>
                <div class="stat-value">{{ $summary['voided_count'] }}</div>
            </div>
        </div>
    </div>
    <div class="col-md-3 mb-3">
        <div class="card stat-card border-left-success shadow-sm h-100">
            <div class="card-body">
                <div class="stat-label">Efectivo esperado</div>
                <div class="stat-value">RD$ {{ number_format($summary['expected_cash'], 2) }}</div>
            </div>
        </div>
    </div>
</div>

<div class="card shadow-sm mb-3">
    <div class="card-header bg-white">
        <h6 class="text-uppercase text-muted mb-0"><i class="fas fa-wallet mr-1"></i> Totales por forma de pago (neto)</h6>
    </div>
    <div class="card-body p-0">
        <table class="table mb-0 list-table">
            <tbody>
                @foreach (\App\Models\Sale::PAYMENT_METHODS as $key => $label)
                    @if (isset($summary['by_method'][$key]))
                        <tr>
                            <td>{{ $label }}</td>
                            <td class="text-right font-weight-bold">RD$ {{ number_format($summary['by_method'][$key], 2) }}</td>
                        </tr>
                    @endif
                @endforeach
                @if ($summary['by_method']->isEmpty())
                    <tr><td class="text-muted text-center py-3">Sin movimientos todavía.</td></tr>
                @endif
            </tbody>
        </table>
    </div>
</div>
