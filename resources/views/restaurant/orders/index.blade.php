@extends('adminlte::page')

@section('title', 'Pedidos del restaurante')

@section('content')
<div class="container-fluid">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
        <div>
            <h1 class="mb-0">Pedidos</h1>
            <div class="text-muted">Mesas y cuentas abiertas</div>
        </div>
        <button class="btn btn-primary" data-toggle="modal" data-target="#newOrderModal">
            <i class="fas fa-plus mr-1"></i> Nueva cuenta
        </button>
    </div>

    @include('partials.flash')

    <div id="kitchen-alert-banner" class="alert alert-warning shadow-sm d-none" role="alert" aria-live="assertive">
        <strong><i class="fas fa-bell mr-1"></i> Tienes avisos pendientes de cocina</strong>
        <ul id="kitchen-alert-list" class="mb-1 mt-2 pl-4"></ul>
        <div id="kitchen-alert-poll-error" class="small text-danger d-none">
            No se pudieron consultar los avisos de cocina. Verifica tu conexión.
        </div>
    </div>

    @php($configuredAreas = $areas->filter(fn ($area) => $area->tables->isNotEmpty()))

    <div class="row mb-3">
        <div class="col-6 col-md-3 mb-2">
            <button type="button" class="btn btn-outline-success btn-block py-3"
                data-order-type="dine_in" data-toggle="modal" data-target="#newOrderModal">
                <i class="fas fa-chair d-block mb-1"></i> Mesa
            </button>
        </div>
        <div class="col-6 col-md-3 mb-2">
            <button type="button" class="btn btn-outline-primary btn-block py-3"
                data-order-type="takeout" data-toggle="modal" data-target="#newOrderModal">
                <i class="fas fa-shopping-bag d-block mb-1"></i> Para llevar
            </button>
        </div>
        <div class="col-6 col-md-3 mb-2">
            <button type="button" class="btn btn-outline-info btn-block py-3"
                data-order-type="delivery" data-toggle="modal" data-target="#newOrderModal">
                <i class="fas fa-motorcycle d-block mb-1"></i> Delivery
            </button>
        </div>
        <div class="col-6 col-md-3 mb-2">
            <a href="{{ route('restaurant.reservations.index') }}" class="btn btn-outline-warning btn-block py-3">
                <i class="fas fa-calendar-check d-block mb-1"></i> Reservaciones
            </a>
        </div>
    </div>

    @forelse ($configuredAreas as $area)
        <div class="card shadow-sm">
            <div class="card-header">
                <strong>{{ $area->name }}</strong>
            </div>
            <div class="card-body">
                <div class="row">
                    @forelse ($area->tables as $table)
                        @php($order = $table->openOrder)
                        @php($tableNames = $order?->diningTables->pluck('name') ?? collect())
                        @php($isJoined = $tableNames->count() > 1)
                        @php($tableLabel = $isJoined ? 'Mesas unidas en ' . $tableNames->implode(', ') : 'Mesa ' . $table->name)
                        @php($canSeeOrder = $order && ($order->waiter_id === auth()->id() || auth()->user()->can('orders.all')))
                        @php($pendingKitchenAlerts = $canSeeOrder
                            ? $order->items->whereNotNull('kitchen_alert_type')->whereNull('kitchen_alert_acknowledged_at')->where('status', '!=', 'cancelled')->count()
                            : 0)
                        <div class="col-6 col-md-3 col-lg-2 mb-3">
                            @if ($canSeeOrder)
                                <a href="{{ route('restaurant.orders.show', $order) }}"
                                    class="btn btn-warning btn-block py-3">
                                    <i class="fas {{ $isJoined ? 'fa-object-group' : 'fa-utensils' }} d-block mb-1"></i>
                                    {{ $tableLabel }}
                                    <small class="d-block">{{ $order->items->count() }} producto(s)</small>
                                    <small class="d-block">Atiende: {{ $order->waiter?->name ?? 'Sin asignar' }}</small>
                                    @if ($pendingKitchenAlerts)
                                        <small class="d-block text-danger font-weight-bold">
                                            <i class="fas fa-bell mr-1"></i>{{ $pendingKitchenAlerts }} aviso(s) de cocina
                                        </small>
                                    @endif
                                </a>
                            @elseif ($order)
                                <div class="btn {{ $isJoined ? 'btn-warning' : 'btn-secondary' }} btn-block py-3 disabled">
                                    <i class="fas {{ $isJoined ? 'fa-object-group' : 'fa-lock' }} d-block mb-1"></i>
                                    {{ $tableLabel }}
                                    <small class="d-block">Ocupada</small>
                                    <small class="d-block">Atiende: {{ $order->waiter?->name ?? 'Sin asignar' }}</small>
                                </div>
                            @else
                                <button type="button" class="btn btn-outline-success btn-block py-3"
                                    data-table-id="{{ $table->id }}" data-toggle="modal" data-target="#newOrderModal">
                                    <i class="fas fa-chair d-block mb-1"></i>
                                    Mesa {{ $table->name }}
                                    <small class="d-block">{{ $table->seats }} puestos</small>
                                </button>
                            @endif
                        </div>
                    @empty
                        <div class="col text-muted">No hay mesas activas en esta área.</div>
                    @endforelse
                </div>
            </div>
        </div>
    @empty
        <div class="alert alert-warning d-flex flex-wrap justify-content-between align-items-center">
            <span><strong>No hay mesas configuradas.</strong> Configure el salón antes de abrir cuentas de mesa.</span>
            <a href="{{ route('restaurant.config.index') }}" class="btn btn-sm btn-primary mt-2 mt-md-0">
                <i class="fas fa-cog mr-1"></i> Configurar mesas
            </a>
        </div>
    @endforelse

    @if ($orders->isNotEmpty())
        <div class="card shadow-sm">
            <div class="card-header"><strong>Cuentas abiertas</strong></div>
            <div class="list-group list-group-flush">
                @foreach ($orders as $order)
                    <a href="{{ route('restaurant.orders.show', $order) }}"
                        class="list-group-item list-group-item-action d-flex justify-content-between">
                        <span><strong>{{ $order->label }}</strong> · {{ $order->number }}</span>
                        <span class="text-right">
                            @if ($order->pending_kitchen_alerts_count)
                                <span class="badge badge-danger mr-1">{{ $order->pending_kitchen_alerts_count }} aviso(s) de cocina</span>
                            @endif
                            <span class="text-muted">{{ $order->waiter->name }}</span>
                        </span>
                    </a>
                @endforeach
            </div>
        </div>
    @endif
</div>

<div class="modal fade" id="newOrderModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="{{ route('restaurant.orders.store') }}" class="modal-content">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title">Abrir cuenta</h5>
                <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <div class="modal-body">
                <div class="form-group">
                    <label for="order-type">Tipo</label>
                    <select name="type" id="order-type" class="form-control" required>
                        @foreach (\App\Models\Order::TYPES as $type => $label)
                            <option value="{{ $type }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group" id="table-field">
                    <label for="order-table">Mesa</label>
                    <select name="dining_table_id" id="order-table" class="form-control">
                        <option value="">Seleccione una mesa</option>
                        @foreach ($areas as $area)
                            <optgroup label="{{ $area->name }}">
                                @foreach ($area->tables as $table)
                                    @if (!$table->openOrder)
                                        <option value="{{ $table->id }}">Mesa {{ $table->name }}</option>
                                    @endif
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                </div>
                <div class="form-group" id="order-guests-field">
                    <label for="order-guests">Personas</label>
                    <div class="input-group">
                        <input type="number" name="guests" id="order-guests" class="form-control" min="1" max="255" value="1" required>
                        <div class="input-group-append">
                            <button type="button" class="btn btn-outline-primary" id="add-order-guest">
                                <i class="fas fa-plus mr-1"></i> Persona
                            </button>
                        </div>
                    </div>
                </div>
                <div class="form-group" id="billing-mode-field">
                    <label>Forma de Pago</label>
                    <div class="btn-group btn-group-toggle w-100" data-toggle="buttons">
                        <label class="btn btn-outline-primary active">
                            <input type="radio" name="billing_mode" value="complete" autocomplete="off" checked>
                            Cuenta completa
                        </label>
                        <label class="btn btn-outline-primary">
                            <input type="radio" name="billing_mode" value="split" autocomplete="off">
                            Cuenta dividida
                        </label>
                    </div>
                    <small class="form-text text-muted">
                        La cuenta dividida crea automáticamente un cliente por cada persona.
                    </small>
                </div>
                <div class="form-group" id="guest-names-field" style="display:none">
                    <label for="guest-names">Nombres de los clientes (opcional)</label>
                    <textarea name="guest_names" id="guest-names" class="form-control" rows="2" maxlength="65535"
                        placeholder="Ana Pérez&#10;Luis Gómez"></textarea>
                    <small class="form-text text-muted">
                        Escribe un nombre por línea. Los que no incluyas se mostrarán como Cliente 1, Cliente 2, etc.
                    </small>
                </div>
                <div class="form-row" id="order-customer-fields" style="display:none">
                    <div class="form-group col-md-6">
                        <label for="customer-name">Cliente</label>
                        <input type="text" name="customer_name" id="customer-name" class="form-control" maxlength="255">
                    </div>
                    <div class="form-group col-md-6">
                        <label for="customer-phone">Teléfono</label>
                        <input type="text" name="customer_phone" id="customer-phone" class="form-control" maxlength="20">
                    </div>
                </div>
                <div class="form-group" id="delivery-address-field" style="display:none">
                    <label for="delivery-address">Dirección de entrega</label>
                    <input type="text" name="delivery_address" id="delivery-address" class="form-control" maxlength="255"
                        placeholder="Calle, sector y referencia">
                </div>
                <div class="form-group">
                    <label for="order-notes">Notas</label>
                    <textarea name="notes" id="order-notes" class="form-control" rows="2" maxlength="255"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                <button class="btn btn-primary">Abrir cuenta</button>
            </div>
        </form>
    </div>
</div>
@stop

@section('js')
<script>
    $(function () {
        $('[data-order-type]').on('click', function () {
            $('#order-type').val($(this).data('order-type')).trigger('change');
        });
        $('[data-table-id]').on('click', function () {
            $('#order-type').val('dine_in').trigger('change');
            $('#order-table').val($(this).data('table-id'));
        });
        $('#add-order-guest').on('click', function () {
            const count = Math.max(1, parseInt($('#order-guests').val(), 10) || 1);
            $('#order-guests').val(Math.min(255, count + 1));
        });
        const updateGuestNamesVisibility = function () {
            const splitByGuest = $('#order-type').val() === 'dine_in'
                && $('input[name="billing_mode"]:checked').val() === 'split';
            $('#guest-names-field').toggle(splitByGuest);
            $('#guest-names-field :input').prop('disabled', !splitByGuest);
        };
        $('#billing-mode-field input[name="billing_mode"]').on('change', updateGuestNamesVisibility);
        $('#order-type').on('change', function () {
            const isDineIn = this.value === 'dine_in';
            $('#table-field').toggle(isDineIn);
            $('#order-guests-field').toggle(isDineIn);
            $('#billing-mode-field').toggle(isDineIn);
            $('#order-customer-fields').toggle(!isDineIn);
            $('#order-guests-field :input').prop('disabled', !isDineIn);
            $('#billing-mode-field :input').prop('disabled', !isDineIn);
            $('#order-customer-fields :input').prop('disabled', isDineIn);
            updateGuestNamesVisibility();
            $('#delivery-address-field').toggle(this.value === 'delivery');
            if (!isDineIn) {
                $('#order-table').val('');
            }
        });
        $('#newOrderModal').on('hidden.bs.modal', function () {
            $(this).find('form')[0].reset();
            $('#order-guests').val(1);
            $('#billing-mode-field label.btn').removeClass('active');
            $('#billing-mode-field input[value="complete"]').closest('label').addClass('active');
            $('#order-type').trigger('change');

            const refreshKitchenAlerts = function () {
                $.getJSON(@json(route('restaurant.orders.kitchen-alerts')))
                    .done(function (response) {
                        const $list = $('#kitchen-alert-list').empty();
                        (response.alerts || []).forEach(function (alert) {
                            const $entry = $('<li>');
                            const $link = $('<a>').attr('href', alert.url)
                                .text(alert.order_label + ' · ' + alert.item_name);
                            const $detail = $('<div class="small text-dark">').text(
                                alert.alert_label + (alert.note ? ': ' + alert.note : '')
                            );
                            $entry.append($link, $detail);
                            $list.append($entry);
                        });
                        $('#kitchen-alert-poll-error').addClass('d-none');
                        $('#kitchen-alert-banner').toggleClass('d-none', !response.alerts || response.alerts.length === 0);
                    })
                    .fail(function () {
                        $('#kitchen-alert-banner').removeClass('d-none');
                        $('#kitchen-alert-poll-error').removeClass('d-none');
                    });
            };
            refreshKitchenAlerts();
            setInterval(refreshKitchenAlerts, 10000);
        });
        $('#order-type').trigger('change');
    });
</script>
@stop
