@extends('adminlte::page')

@section('title', 'Cobrar '.$order->label)

@section('content')
<div class="container-fluid">
    <a href="{{ route('restaurant.cashier.index') }}" class="text-muted">
        <i class="fas fa-arrow-left mr-1"></i> Cuentas abiertas
    </a>
    <div class="d-flex flex-wrap justify-content-between align-items-center mt-2 mb-3">
        <div>
            <h1 class="mb-1">{{ $order->label }}</h1>
            <div class="text-muted">{{ $order->number }} · Mesero: {{ $order->waiter->name }}</div>
        </div>
        @if (auth()->user()->hasRole('Administrador') || $order->waiter_id === auth()->id())
            <a href="{{ route('restaurant.orders.show', $order) }}" class="btn btn-outline-primary">
                <i class="fas fa-utensils mr-1"></i> Volver a la cuenta
            </a>
        @else
            <a href="{{ route('restaurant.cashier.index') }}" class="btn btn-outline-primary">
                <i class="fas fa-cash-register mr-1"></i> Volver a cuentas abiertas
            </a>
        @endif
    </div>
    @include('partials.flash')

    <div class="row">
        <div class="col-lg-7">
            <div class="card shadow-sm">
                <div class="card-header"><strong>Detalle</strong></div>
                <ul class="list-group list-group-flush">
                    @foreach ($preview['lines'] as $line)
                        <li class="list-group-item d-flex justify-content-between">
                            <span>{{ $line['quantity'] }} × {{ $line['item']->full_description }}</span>
                            <span>${{ number_format($line['total'], 2) }}</span>
                        </li>
                    @endforeach
                </ul>
                <div class="card-footer">
                    <div class="d-flex justify-content-between"><span>Subtotal</span><span id="bill-subtotal">${{ number_format($preview['subtotal'], 2) }}</span></div>
                    <div class="d-flex justify-content-between"><span>ITBIS</span><span id="bill-tax">${{ number_format($preview['tax'], 2) }}</span></div>
                    <div class="d-flex justify-content-between"><span>Propina legal</span><span id="bill-service-charge">${{ number_format($preview['service_charge'], 2) }}</span></div>
                    <div class="d-flex justify-content-between h4 mb-0"><strong>Total</strong><strong id="bill-total">${{ number_format($preview['total'], 2) }}</strong></div>
                </div>
            </div>
        </div>
        <div class="col-lg-5">
            <form method="POST" action="{{ route('restaurant.cashier.bill', $order) }}" class="card shadow-sm">
                @csrf
                <div class="card-header d-flex justify-content-between">
                    <strong>Cobrar cuenta</strong>
                    <a href="{{ route('restaurant.cashier.prebill', $order) }}" target="_blank" class="btn btn-outline-secondary btn-sm">
                        <i class="fas fa-print mr-1"></i> Pre-cuenta
                    </a>
                </div>
                <div class="card-body">
                    <div id="bill-preview-error" class="alert alert-danger d-none" role="alert"></div>
                    <div class="alert alert-info py-2">
                        <i class="fas fa-info-circle mr-1"></i>
                        Para cobrar por persona, deja seleccionados solo los artículos y cantidades que consumió. Cada cobro crea su propia factura.
                    </div>
                    @if ($order->type === 'dine_in' && $order->orderGuests->isNotEmpty())
                        <div class="form-group">
                            <label for="billing-guest">Cobrar a un cliente</label>
                            <select name="guest_id" id="billing-guest" class="form-control">
                                <option value="">Cuenta completa / selección manual</option>
                                @foreach ($order->orderGuests as $guest)
                                    <option value="{{ $guest->id }}" data-guest-name="{{ $guest->name }}">
                                        {{ $guest->name }}
                                    </option>
                                @endforeach
                            </select>
                            <small class="form-text text-muted">Al elegir un cliente se seleccionan sus artículos pendientes.</small>
                        </div>
                    @endif
                    <div class="form-group">
                        <label>Nombre de la persona (opcional)</label>
                        <input type="text" name="customer_name" id="customer-name" class="form-control" maxlength="255"
                            value="{{ old('customer_name') }}" placeholder="Ej. Juan Pérez">
                    </div>
                    <div class="form-group">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <label class="mb-0">Artículos de esta factura</label>
                            <div class="btn-group btn-group-sm">
                                <button type="button" class="btn btn-outline-secondary" id="select-all-lines">Cuenta completa</button>
                                <button type="button" class="btn btn-outline-secondary" id="clear-lines">Limpiar</button>
                            </div>
                        </div>
                        @foreach ($order->items->where('status', '!=', 'cancelled') as $item)
                            <div class="input-group input-group-sm mb-1" data-guest-id="{{ $item->guest_id }}">
                                <div class="input-group-prepend">
                                    <span class="input-group-text">
                                        {{ $item->description }} · Pendiente {{ $item->pending_quantity }}
                                        @if ($item->guest) · {{ $item->guest->name }} @endif
                                    </span>
                                </div>
                                <input type="number" name="lines[{{ $item->id }}]" class="form-control"
                                    value="{{ $item->pending_quantity }}" min="0" max="{{ $item->pending_quantity }}"
                                    step="{{ $item->product->is_weighted ? '0.001' : '1' }}">
                                <div class="input-group-append">
                                    <span class="input-group-text">/ {{ $item->pending_quantity }}</span>
                                </div>
                            </div>
                        @endforeach
                        <small class="text-muted">Ajusta las cantidades a lo que consumió esta persona. El total se recalcula automáticamente.</small>
                    </div>
                    @if ($ncfTypes->isNotEmpty())
                        <div class="form-group">
                            <label>Comprobante fiscal</label>
                            <select name="ncf_type" class="form-control">
                                @foreach ($ncfTypes as $type)
                                    <option value="{{ $type }}">{{ $type }} - {{ \App\Models\NcfSequence::TYPES[$type] }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                    <div class="form-group">
                        <label>Pagos</label>
                        <div id="payment-rows">
                            <div class="payment-row border rounded p-2 mb-2">
                                <div class="form-row align-items-end">
                                    <div class="form-group col-12 col-sm-5 mb-2">
                                        <label class="small mb-1">Forma de pago</label>
                                        <select name="payments[0][method]" class="form-control payment-method" required>
                                            @foreach ($paymentMethods as $method => $label)
                                                <option value="{{ $method }}" {{ $method === 'cash' ? 'selected' : '' }}>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="form-group col-8 col-sm-5 mb-2">
                                        <label class="small mb-1 payment-amount-label">Efectivo entregado</label>
                                        <input type="number" name="payments[0][amount]" class="form-control payment-amount"
                                            value="{{ number_format($preview['total'], 2, '.', '') }}" min="0.01" step="0.01" required>
                                    </div>
                                    <div class="form-group col-4 col-sm-2 mb-2">
                                        <button type="button" class="btn btn-outline-secondary btn-block add-payment" title="Agregar otra forma de pago">
                                            <i class="fas fa-plus"></i>
                                        </button>
                                    </div>
                                </div>
                                <div class="form-row payment-reference-field d-none">
                                    <div class="col-12">
                                        <div class="form-group mb-0">
                                            <label class="small mb-1 payment-reference-label"></label>
                                            <input type="text" name="payments[0][reference]" class="form-control payment-reference"
                                                maxlength="100" disabled>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div id="payment-summary" class="bg-light border rounded p-3 mt-3" aria-live="polite">
                            <div class="d-flex justify-content-between">
                                <span>Total a pagar</span>
                                <strong id="payment-total-due">RD$ {{ number_format($preview['total'], 2) }}</strong>
                            </div>
                            <div class="d-flex justify-content-between">
                                <span>Efectivo recibido</span>
                                <span id="payment-cash-received">RD$ {{ number_format($preview['total'], 2) }}</span>
                            </div>
                            <div class="d-flex justify-content-between">
                                <span>Otros medios de pago</span>
                                <span id="payment-other-total">RD$ 0.00</span>
                            </div>
                            <div class="d-flex justify-content-between">
                                <span>Pendiente</span>
                                <span id="payment-pending-total">RD$ 0.00</span>
                            </div>
                            <div class="d-flex justify-content-between text-success font-weight-bold h5 mb-0">
                                <span>Devuelta</span>
                                <span id="payment-change-total">RD$ 0.00</span>
                            </div>
                            <div id="payment-validation-warning" class="small text-danger mt-2 d-none">
                                Los pagos con tarjeta, transferencia, cheque o crédito no pueden exceder el total.
                            </div>
                        </div>
                        <small class="form-text text-muted">
                            En efectivo, indica cuánto entregó el cliente; el cambio se calcula automáticamente.
                            Para tarjeta y transferencia, registra el monto y su referencia.
                        </small>
                    </div>
                    <div class="custom-control custom-checkbox">
                        @if ($canWaiveService)
                            <input type="checkbox" name="service_charge" value="1" class="custom-control-input" id="service-charge" checked>
                        @else
                            <input type="hidden" name="service_charge" value="1">
                            <input type="checkbox" class="custom-control-input" id="service-charge" checked disabled>
                        @endif
                        <label class="custom-control-label" for="service-charge">Incluir propina legal</label>
                    </div>
                </div>
                <div class="card-footer">
                    <button class="btn btn-success btn-block"><i class="fas fa-cash-register mr-1"></i> Cobrar</button>
                </div>
            </form>
        </div>
    </div>
</div>
@stop

@section('js')
<script>
    $(function () {
        let previewRequest;
        let paymentIndex = 1;
        let currentBillTotal = Number(@json($preview['total']));
        let lastPreviewTotal = currentBillTotal;
        const formatMoney = value => 'RD$ ' + (Number(value) || 0).toFixed(2);
        const updatePaymentSummary = function () {
            let cashReceived = 0;
            let otherPayments = 0;

            $('.payment-row').each(function () {
                const amount = Math.max(0, Number($(this).find('.payment-amount').val()) || 0);
                if ($(this).find('.payment-method').val() === 'cash') {
                    cashReceived += amount;
                } else {
                    otherPayments += amount;
                }
            });

            cashReceived = Math.round(cashReceived * 100) / 100;
            otherPayments = Math.round(otherPayments * 100) / 100;
            const nonCashExceedsTotal = otherPayments > currentBillTotal + 0.001;
            const pending = Math.max(0, currentBillTotal - cashReceived - otherPayments);
            const change = nonCashExceedsTotal
                ? 0
                : Math.max(0, cashReceived + otherPayments - currentBillTotal);

            $('#payment-cash-received').text(formatMoney(cashReceived));
            $('#payment-other-total').text(formatMoney(otherPayments));
            $('#payment-pending-total').text(formatMoney(pending));
            $('#payment-change-total').text(formatMoney(change));
            $('#payment-validation-warning').toggleClass('d-none', !nonCashExceedsTotal);
        };
        const updatePaymentRow = function ($row) {
            const method = $row.find('.payment-method').val();
            const amountLabels = {
                cash: 'Efectivo entregado',
                card: 'Monto pagado con tarjeta',
                transfer: 'Monto transferido',
                check: 'Monto del cheque',
                credit: 'Monto a crédito'
            };
            const referenceLabels = {
                card: 'Número de transacción / autorización',
                transfer: 'Número de referencia de transferencia',
                check: 'Número de cheque'
            };
            const referenceLabel = referenceLabels[method];
            const $referenceField = $row.find('.payment-reference-field');
            const $referenceInput = $row.find('.payment-reference');

            $row.find('.payment-amount-label').text(amountLabels[method] || 'Monto del pago');
            if (referenceLabel) {
                $row.find('.payment-reference-label').text(referenceLabel);
                $referenceInput.attr('placeholder', referenceLabel).prop('disabled', false);
                $referenceInput.prop('required', method === 'card' || method === 'transfer');
                $referenceField.removeClass('d-none');
            } else {
                $referenceInput.val('').prop('disabled', true).prop('required', false);
                $referenceField.addClass('d-none');
            }
        };

        $('.payment-row').each(function () {
            updatePaymentRow($(this));
        });
        updatePaymentSummary();
        $(document).on('click', '.add-payment', function () {
            const row = $(this).closest('.payment-row').clone();
            row.find('input, select').val('');
            row.find('.payment-method').val('cash');
            row.find('.payment-amount').attr('name', 'payments[' + paymentIndex + '][amount]').val('');
            row.find('.payment-method').attr('name', 'payments[' + paymentIndex + '][method]');
            row.find('.payment-reference').attr('name', 'payments[' + paymentIndex + '][reference]').val('');
            row.find('.add-payment').removeClass('add-payment btn-outline-secondary').addClass('remove-payment btn-outline-danger')
                .attr('title', 'Quitar forma de pago').html('<i class="fas fa-trash"></i>');
            paymentIndex++;
            $('#payment-rows').append(row);
            updatePaymentRow(row);
            updatePaymentSummary();
        });
        $(document).on('click', '.remove-payment', function () {
            $(this).closest('.payment-row').remove();
            updatePaymentSummary();
        });
        $(document).on('change', '.payment-method', function () {
            updatePaymentRow($(this).closest('.payment-row'));
            updatePaymentSummary();
        });
        $(document).on('input change', '.payment-amount', updatePaymentSummary);
        $('#select-all-lines').on('click', function () {
            $('[name^="lines["]').each(function () {
                const guestId = $('#billing-guest').val();
                const lineGuestId = String($(this).closest('.input-group').data('guest-id') || '');
                this.value = !guestId || lineGuestId === guestId ? this.max : 0;
            });
            refreshPreview();
        });
        $('#clear-lines').on('click', function () {
            $('[name^="lines["]').val(0);
            refreshPreview();
        });
        const refreshPreview = function () {
            if (previewRequest) {
                previewRequest.abort();
            }
            const payload = new URLSearchParams();
            $('[name^="lines["]').each(function () {
                payload.append(this.name, this.value);
            });
            if ($('#billing-guest').val()) {
                payload.append('guest_id', $('#billing-guest').val());
            }
            payload.append('service_charge', $('#service-charge').is(':checked') ? '1' : '0');
            previewRequest = $.ajax({
                url: @json(route('restaurant.cashier.preview', $order)),
                method: 'POST',
                data: payload.toString(),
                contentType: 'application/x-www-form-urlencoded; charset=UTF-8',
                headers: {'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')},
                success: function (totals) {
                    $('#bill-preview-error').addClass('d-none').text('');
                    $('#bill-subtotal').text(formatMoney(totals.subtotal));
                    $('#bill-tax').text(formatMoney(totals.tax));
                    $('#bill-service-charge').text(formatMoney(totals.service_charge));
                    $('#bill-total').text(formatMoney(totals.total));
                    const firstRow = $('.payment-row').first();
                    const firstAmount = firstRow.find('.payment-amount');
                    const enteredAmount = Number(firstAmount.val()) || 0;
                    if (firstRow.find('.payment-method').val() === 'cash'
                        && Math.abs(enteredAmount - lastPreviewTotal) < 0.005) {
                        firstAmount.val(Number(totals.total).toFixed(2));
                    }
                    currentBillTotal = Number(totals.total);
                    lastPreviewTotal = currentBillTotal;
                    $('#payment-total-due').text(formatMoney(currentBillTotal));
                    updatePaymentSummary();
                    $('.btn-success.btn-block').prop('disabled', totals.total <= 0);
                },
                error: function (xhr) {
                    if (xhr.status === 0) {
                        return;
                    }
                    const message = xhr.responseJSON && xhr.responseJSON.message
                        ? xhr.responseJSON.message
                        : 'No se pudo recalcular esta selección. Revise las cantidades e inténtelo de nuevo.';
                    $('#bill-preview-error').removeClass('d-none').text(message);
                    $('.btn-success.btn-block').prop('disabled', true);
                }
            });
        };
        $('[name^="lines["], #service-charge').on('change', refreshPreview);
        $('#billing-guest').on('change', function () {
            const guestId = this.value;
            const guestName = $(this).find(':selected').data('guest-name') || '';
            $('#customer-name').val(guestName);

            $('[name^="lines["]').each(function () {
                const lineGuestId = String($(this).closest('.input-group').data('guest-id') || '');
                const belongsToGuest = !guestId || lineGuestId === guestId;
                this.value = belongsToGuest ? this.max : 0;
                $(this).prop('disabled', !belongsToGuest);
            });

            refreshPreview();
        });
    });
</script>
@stop
