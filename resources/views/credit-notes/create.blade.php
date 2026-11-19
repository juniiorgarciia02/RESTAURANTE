@extends('adminlte::page')

@section('title', 'Devolución')

@section('content')

<div class="container-fluid list-page">

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
        <div>
            <h1 class="page-title mb-0">Devolución de la factura {{ $sale->invoice_number }}</h1>
            <div class="text-muted">
                {{ $sale->created_at->format('d/m/Y h:i A') }} · {{ $sale->customer_name }}
                @if ($sale->ncf_number) · NCF {{ $sale->ncf_number }} @endif
            </div>
        </div>
        <a href="{{ route('sales.show', $sale) }}" class="btn btn-outline-secondary"><i class="fas fa-arrow-left mr-1"></i> Volver</a>
    </div>

    @include('partials.flash')

    @if ($sale->ncf_number)
        <div class="alert alert-info">
            Se emitirá una nota de crédito
            <strong>{{ \App\Models\NcfSequence::isElectronic($sale->ncf_type) ? 'E34' : 'B04' }}</strong>
            que modifica el comprobante {{ $sale->ncf_number }}.
            @if ($sale->created_at->lt(now()->subDays(30)))
                <br><i class="fas fa-exclamation-triangle mr-1"></i>
                La factura tiene más de 30 días. Consulte con el contador cómo afecta la deducción del ITBIS.
            @endif
        </div>
    @endif

    <form method="POST" action="{{ route('credit-notes.store', $sale) }}" id="returnForm">
        @csrf

        <div class="card shadow-sm mb-3">
            <div class="card-body p-0">
                <table class="table mb-0 list-table">
                    <thead>
                        <tr>
                            <th>Producto</th>
                            <th class="text-right">Vendido</th>
                            <th class="text-right">Ya devuelto</th>
                            <th class="text-right">Precio</th>
                            <th style="width:150px" class="text-right">A devolver</th>
                            <th class="text-center">Vuelve al inventario</th>
                            <th class="text-right">Monto</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($sale->items as $i => $item)
                            @php($returnable = $item->returnable_quantity)
                            <tr class="{{ $returnable <= 0 ? 'text-muted' : '' }}">
                                <td>
                                    {{ $item->description }}
                                    <input type="hidden" name="items[{{ $i }}][sale_item_id]" value="{{ $item->id }}">
                                </td>
                                <td class="text-right">{{ $item->formatted_quantity }}</td>
                                <td class="text-right">{{ $item->returned_quantity > 0 ? rtrim(rtrim(number_format($item->returned_quantity, 3), '0'), '.') : '—' }}</td>
                                <td class="text-right">{{ number_format((float) $item->total / (float) $item->quantity, 2) }}</td>
                                <td>
                                    @if ($returnable > 0)
                                        <div class="input-group input-group-sm">
                                            <input type="number" name="items[{{ $i }}][quantity]" class="form-control text-right qty"
                                                min="0" max="{{ $returnable }}" step="{{ $item->is_integer_unit ? '1' : '0.001' }}"
                                                value="{{ old("items.$i.quantity", 0) }}"
                                                data-max="{{ $returnable }}" data-unit-total="{{ (float) $item->total / (float) $item->quantity }}">
                                            <div class="input-group-append">
                                                <button type="button" class="btn btn-outline-secondary all" title="Todo">Todo</button>
                                            </div>
                                        </div>
                                    @else
                                        <span class="small">Devuelto completo</span>
                                    @endif
                                </td>
                                <td class="text-center">
                                    @if ($returnable > 0)
                                        <input type="hidden" name="items[{{ $i }}][restock]" value="0">
                                        <input type="checkbox" name="items[{{ $i }}][restock]" value="1" {{ old("items.$i.restock", 1) ? 'checked' : '' }}
                                            title="Desmarque si el producto está dañado o vencido">
                                    @endif
                                </td>
                                <td class="text-right font-weight-bold line-total">0.00</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="6" class="text-right font-weight-bold">Total a devolver (aprox.)</td>
                            <td class="text-right h5 font-weight-bold" id="grandTotal">0.00</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        <div class="card shadow-sm" style="max-width: 640px;">
            <div class="card-body">
                <div class="form-group">
                    <label>Motivo</label>
                    <input type="text" name="reason" class="form-control" list="reasons" value="{{ old('reason') }}" required minlength="5" maxlength="255">
                    <datalist id="reasons">
                        <option value="Producto defectuoso">
                        <option value="Producto vencido">
                        <option value="Cliente cambió de opinión">
                        <option value="Error en la facturación">
                        <option value="Cobro duplicado">
                    </datalist>
                </div>

                <div class="form-group">
                    <label>Reembolso</label>
                    <select name="refund_method" class="form-control" required>
                        @foreach (\App\Models\CreditNote::REFUND_METHODS as $key => $label)
                            @if ($key !== 'account' || (float) $sale->balance_due > 0)
                                <option value="{{ $key }}" {{ old('refund_method', (float) $sale->balance_due > 0 ? 'account' : 'cash') === $key ? 'selected' : '' }}>
                                    {{ $label }}
                                    @if ($key === 'account') (debe RD$ {{ number_format((float) $sale->balance_due, 2) }}) @endif
                                </option>
                            @endif
                        @endforeach
                    </select>
                    <small class="text-muted">
                        Pagado con: {{ $sale->payment_summary }}. Efectivo, tarjeta y transferencia salen de su turno de caja.
                    </small>
                </div>

                <button class="btn btn-danger" onclick="return confirm('¿Registrar la devolución?')">
                    <i class="fas fa-undo-alt mr-1"></i> Registrar devolución
                </button>
            </div>
        </div>
    </form>

</div>

@stop

@section('css')
    @include('partials.list-page-styles')
@stop

@section('js')
<script>
    (function () {
        const money = (n) => n.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});

        function recalc() {
            let total = 0;
            document.querySelectorAll('#returnForm tbody tr').forEach(tr => {
                const q = tr.querySelector('.qty');
                const out = tr.querySelector('.line-total');
                if (!q) { out.textContent = '—'; return; }
                const qty = Math.min(parseFloat(q.value) || 0, parseFloat(q.dataset.max));
                const line = Math.round(qty * parseFloat(q.dataset.unitTotal) * 100) / 100;
                out.textContent = money(line);
                total += line;
            });
            document.getElementById('grandTotal').textContent = money(total);
        }

        document.querySelectorAll('.all').forEach(btn => btn.addEventListener('click', () => {
            const q = btn.closest('tr').querySelector('.qty');
            q.value = q.dataset.max;
            recalc();
        }));
        document.querySelectorAll('.qty').forEach(q => q.addEventListener('input', recalc));
        recalc();
    })();
</script>
@stop
