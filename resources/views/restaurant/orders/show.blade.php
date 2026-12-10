@extends('adminlte::page')

@section('title', $order->label)

@section('css')
<style>
.order-hero {
    background: linear-gradient(120deg, #17365d 0%, #21627b 100%);
    border: 0;
    border-radius: .75rem;
    color: #fff;
    overflow: hidden;
}
.order-hero .card-body { padding: 1.25rem 1.5rem; }
.order-eyebrow {
    color: rgba(255,255,255,.72);
    font-size: .75rem;
    font-weight: 700;
    letter-spacing: .1em;
    text-transform: uppercase;
}
.order-hero h1 { font-size: 1.8rem; font-weight: 800; }
.order-hero .order-meta { color: rgba(255,255,255,.82); }
.order-hero .order-total-label { color: rgba(255,255,255,.72); font-size: .75rem; text-transform: uppercase; }
.order-hero .order-total { font-size: 1.55rem; font-weight: 800; }
.order-hero .badge { font-size: .8rem; padding: .45rem .65rem; }
.order-hero .order-actions { margin-left: auto; text-align: right; }
.order-content-card { border: 0; border-radius: .65rem; overflow: hidden; }
.order-content-card > .card-header { background: #fff; padding: .9rem 1rem; }
.order-account-item { border-left: 3px solid #dee2e6; }
.order-account-item.is-pending { border-left-color: #ffc107; }
.order-account-item.is-sent { border-left-color: #17a2b8; }
.order-account-item.is-ready { border-left-color: #28a745; }
.order-account-name { font-weight: 700; }
.order-account-status { font-size: .75rem; }
.merge-card { border: 1px solid #e1e7ee; border-radius: .65rem; }
.menu-category-sidebar {
    position: sticky;
    top: 12px;
}
.menu-category-button {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 6px;
    text-align: left;
    white-space: normal;
}
.menu-category-button .badge {
    flex: 0 0 auto;
}
@media (max-width: 768px) {
    .restaurant-mobile-action {
        position: sticky;
        bottom: 0;
        z-index: 20;
        background: #fff;
        padding: 10px;
        box-shadow: 0 -4px 12px rgba(0,0,0,.08);
    }
    .order-hero .card-body { padding: 1rem; }
    .order-hero h1 { font-size: 1.4rem; }
    .order-hero .order-total { font-size: 1.25rem; }
    .order-hero .order-actions { width: 100%; margin-top: .75rem; }
    .restaurant-orders-page .card-body .col-md-6 { width: 50%; }
    .restaurant-orders-page .card-body .border { min-height: 150px; }
    .menu-category-sidebar { position: static; }
    .menu-category-button { padding: .5rem; font-size: .85rem; }
}
</style>
@stop

@section('content')
<div class="container-fluid restaurant-orders-page">
    <div class="card order-hero shadow-sm mb-3">
        <div class="card-body d-flex flex-wrap justify-content-between align-items-center">
            <div class="mb-2 mb-md-0">
            <a href="{{ route('restaurant.orders.index') }}" class="text-muted">
                <i class="fas fa-arrow-left mr-1"></i> <span class="text-white-50">Pedidos y mesas</span>
            </a>
                <div class="order-eyebrow mt-2">Cuenta {{ $order->number }}</div>
                <h1 class="mb-1">{{ $order->label }}</h1>
                <div class="order-meta">
                    <i class="fas fa-user-tie mr-1"></i>{{ $order->waiter->name }}
                    @if ($order->diningTable?->area) · {{ $order->diningTable->area->name }} @endif
                    @if ($order->guests) · <i class="fas fa-users ml-1 mr-1"></i>{{ $order->guests }} personas @endif
                </div>
            </div>
            <div class="text-right order-actions ml-auto">
                <div class="mb-2">
                    <span class="badge badge-light">{{ \App\Models\Order::TYPES[$order->type] ?? $order->type }}</span>
                    <span class="badge badge-success">Abierta</span>
                </div>
                <div class="order-total-label">Total pendiente</div>
                <div class="order-total mb-2">RD$ {{ number_format($order->pending_total, 2) }}</div>
                <div class="d-flex flex-wrap justify-content-end">
                    @if ($order->status === 'open' && $order->items->where('status', '!=', 'cancelled')->isEmpty())
                        <button type="button" class="btn btn-outline-danger"
                            data-toggle="modal" data-target="#cancelOrderModal">
                            <i class="fas fa-times-circle mr-1"></i> Cerrar sin cobrar
                        </button>
                    @elseif ($order->status === 'open')
                        <button type="button" class="btn btn-outline-secondary" disabled
                            title="Retira o anula los artículos antes de cerrar sin cobrar.">
                            <i class="fas fa-times-circle mr-1"></i> Cerrar sin cobrar
                        </button>
                    @endif
                    <form method="POST" action="{{ route('restaurant.orders.send', $order) }}" class="restaurant-mobile-action mr-2">
                        @csrf
                        <button class="btn btn-light" {{ $order->items->where('status', 'pending')->isEmpty() ? 'disabled' : '' }}>
                            <i class="fas fa-paper-plane mr-1"></i> Enviar comanda
                        </button>
                    </form>
                    @can('orders.bill')
                        <a href="{{ route('restaurant.cashier.show', $order) }}" class="btn btn-warning">
                            <i class="fas fa-cash-register mr-1"></i> Cobrar
                        </a>
                    @endcan
                </div>
            </div>
        </div>
    </div>

    @include('partials.flash')

    <div id="kitchen-alert-banner" class="alert alert-warning shadow-sm d-none" role="alert" aria-live="assertive">
        <strong><i class="fas fa-bell mr-1"></i> Aviso pendiente de cocina</strong>
        <ul id="kitchen-alert-list" class="mb-1 mt-2 pl-4"></ul>
        <div id="kitchen-alert-poll-error" class="small text-danger d-none">
            No se pudieron consultar los avisos de cocina. Verifica tu conexión.
        </div>
    </div>

    @if (auth()->user()->hasRole('Administrador') && $order->status === 'open')
        <div class="card shadow-sm mb-3">
            <div class="card-header"><strong><i class="fas fa-user-edit mr-1"></i> Cambiar mesero responsable</strong></div>
            <form method="POST" action="{{ route('restaurant.orders.waiter.update', $order) }}" class="card-body">
                @csrf
                @method('PATCH')
                <div class="form-row align-items-end">
                    <div class="form-group col-md-4">
                        <label for="order-waiter">Nuevo mesero</label>
                        <select name="waiter_id" id="order-waiter" class="form-control" required>
                            <option value="">Seleccione un usuario</option>
                            @foreach ($availableWaiters->where('id', '!=', $order->waiter_id) as $waiter)
                                <option value="{{ $waiter->id }}" @selected(old('waiter_id') == $waiter->id)>
                                    {{ $waiter->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group col-md-6">
                        <label for="waiter-change-reason">Motivo del cambio</label>
                        <input type="text" name="reason" id="waiter-change-reason" class="form-control"
                            value="{{ old('reason') }}" maxlength="255" required>
                    </div>
                    <div class="form-group col-md-2">
                        <button class="btn btn-primary btn-block">
                            <i class="fas fa-exchange-alt mr-1"></i> Reasignar
                        </button>
                    </div>
                </div>
            </form>
        </div>
    @endif

    @if ($order->type === 'dine_in' && $order->orderGuests->isNotEmpty())
        <div class="dropdown mb-3">
            <button type="button" id="active-order-guest-toggle"
                class="btn btn-light border w-100 d-flex justify-content-between align-items-center text-left"
                data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                <span><i class="fas fa-user-tag text-primary mr-2"></i>Agregar productos a:
                    <strong id="active-order-guest-label">{{ $order->orderGuests->first()->name }}</strong>
                </span>
                <span class="text-primary">Cambiar <i class="fas fa-chevron-down ml-1"></i></span>
            </button>
            <div class="dropdown-menu w-100" aria-labelledby="active-order-guest-toggle">
                @foreach ($order->orderGuests as $guest)
                    <button type="button" class="dropdown-item order-guest-option"
                        data-order-guest-id="{{ $guest->id }}" data-order-guest-name="{{ $guest->name }}">
                        <i class="fas fa-user mr-2 text-muted"></i>{{ $guest->name }}
                    </button>
                @endforeach
                <div class="dropdown-divider"></div>
                <button type="button" class="dropdown-item order-guest-option"
                    data-order-guest-id="shared" data-order-guest-name="Consumo compartido">
                    <i class="fas fa-users mr-2 text-muted"></i>Consumo compartido / dividir en caja
                </button>
            </div>
            <small id="active-order-guest-help" class="form-text text-muted">
                Los productos que agregues se asignarán automáticamente a este cliente.
            </small>
        </div>
    @endif

    @if ($waiterChanges->isNotEmpty())
        <div class="card shadow-sm mb-3">
            <div class="card-header"><strong><i class="fas fa-history mr-1"></i> Historial de cambio de mesero</strong></div>
            <div class="table-responsive">
                <table class="table table-sm table-striped mb-0">
                    <thead>
                        <tr>
                            <th>Fecha y hora</th>
                            <th>Cambiado por</th>
                            <th>Movimiento y motivo</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($waiterChanges as $change)
                            <tr>
                                <td>{{ $change->created_at->format('d/m/Y h:i A') }}</td>
                                <td>{{ $change->user?->name ?? 'Usuario eliminado' }}</td>
                                <td>{{ $change->description }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    @if ($order->type === 'delivery')
        <div class="card shadow-sm mb-3">
            <div class="card-header"><strong>Entrega a domicilio</strong></div>
            <form method="POST" action="{{ route('restaurant.orders.delivery.update', $order) }}" class="card-body form-row">
                @csrf
                @method('PATCH')
                <div class="col-md-4 mb-2">
                    <select name="delivery_status" class="form-control" required>
                        @foreach (\App\Models\Order::DELIVERY_STATUSES as $status => $label)
                            <option value="{{ $status }}" {{ $order->delivery_status === $status ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3 mb-2">
                    <input name="courier_name" class="form-control" maxlength="100" value="{{ $order->courier_name }}" placeholder="Repartidor">
                </div>
                <div class="col-md-3 mb-2">
                    <input type="datetime-local" name="estimated_delivery_at" class="form-control"
                        value="{{ optional($order->estimated_delivery_at)->format('Y-m-d\\TH:i') }}">
                </div>
                <div class="col-md-2 mb-2">
                    <button class="btn btn-outline-primary btn-block">Actualizar</button>
                </div>
            </form>
        </div>
    @endif

    <div class="row">
        <div class="col-lg-7">
            @if ($products->isNotEmpty())
                <div class="row">
                    <div class="col-4 col-md-3">
                        <div class="card shadow-sm menu-category-sidebar">
                            <div class="card-header py-2"><strong>Menú</strong></div>
                            <div class="list-group list-group-flush" role="tablist" aria-label="Categorías de productos">
                                @foreach ($products as $category => $categoryProducts)
                                    <button type="button"
                                        class="list-group-item list-group-item-action menu-category-button {{ $loop->first ? 'active' : '' }}"
                                        data-menu-category="menu-category-{{ $loop->index }}"
                                        aria-controls="menu-category-{{ $loop->index }}"
                                        aria-selected="{{ $loop->first ? 'true' : 'false' }}">
                                        <span>{{ $category }}</span>
                                        <span class="badge badge-light">{{ $categoryProducts->count() }}</span>
                                    </button>
                                @endforeach
                            </div>
                        </div>
                    </div>
                    <div class="col-8 col-md-9">
                        @foreach ($products as $category => $categoryProducts)
                            <section id="menu-category-{{ $loop->index }}"
                                class="menu-category-panel {{ $loop->first ? '' : 'd-none' }}"
                                aria-label="{{ $category }}">
                                <div class="card shadow-sm">
                                    <div class="card-header"><strong>{{ $category }}</strong></div>
                                    <div class="card-body">
                                        <div class="row">
                                            @foreach ($categoryProducts as $product)
                                                <div class="col-md-6 mb-3">
                                                    <form method="POST" action="{{ route('restaurant.orders.items.store', $order) }}"
                                                        class="border rounded p-3 h-100">
                                                        @csrf
                                                        <input type="hidden" name="product_id" value="{{ $product->id }}">
                                                        @if ($order->type === 'dine_in' && $order->orderGuests->isNotEmpty())
                                                            <input type="hidden" name="guest_id" class="active-order-guest"
                                                                value="{{ $order->orderGuests->first()->id }}">
                                                        @endif
                                                        <div class="d-flex justify-content-between">
                                                            <strong>{{ $product->name }}</strong>
                                                            <span>${{ number_format((float) $product->sale_price, 2) }}</span>
                                                        </div>
                                                        @foreach ($product->modifierGroups as $group)
                                                            <fieldset class="mt-2">
                                                                <legend class="small mb-1">
                                                                    {{ $group->name }}
                                                                    @if ($group->min_select > 0)<span class="text-danger">*</span>@endif
                                                                </legend>
                                                                @foreach ($group->modifiers as $modifier)
                                                                    <label class="d-block small">
                                                                        <input type="{{ $group->max_select === 1 ? 'radio' : 'checkbox' }}"
                                                                            name="modifier_ids[{{ $group->id }}][]" value="{{ $modifier->id }}"
                                                                            {{ $group->min_select > 0 && $group->max_select === 1 ? 'required' : '' }}>
                                                                        {{ $modifier->name }}
                                                                        @if ((float) $modifier->price > 0)
                                                                            (+${{ number_format((float) $modifier->price, 2) }})
                                                                        @endif
                                                                    </label>
                                                                @endforeach
                                                            </fieldset>
                                                        @endforeach
                                                        <div class="form-group mt-2 mb-2">
                                                            <label class="small mb-1" for="order-quantity-{{ $product->id }}">Cantidad</label>
                                                            <input type="number" id="order-quantity-{{ $product->id }}"
                                                                name="quantity" value="1"
                                                                min="{{ $product->is_weighted ? '0.001' : '1' }}" max="999"
                                                                step="{{ $product->is_weighted ? '0.001' : '1' }}" class="form-control">
                                                        </div>
                                                        <div class="form-group mb-0">
                                                            <label class="small mb-1" for="order-notes-{{ $product->id }}">Nota (opcional)</label>
                                                            <input type="text" id="order-notes-{{ $product->id }}"
                                                                name="notes" maxlength="255" class="form-control"
                                                                placeholder="Ej.: sin sal">
                                                        </div>
                                                        <button class="btn btn-outline-primary btn-sm btn-block mt-2">
                                                            <i class="fas fa-plus mr-1"></i> Agregar
                                                        </button>
                                                    </form>
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>
                                </div>
                            </section>
                        @endforeach
                    </div>
                </div>
            @else
                <div class="alert alert-warning">No hay productos activos en el menú.</div>
            @endif
        </div>

        <div class="col-lg-5">
            <div class="card order-content-card shadow-sm mb-3">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <strong><i class="fas fa-receipt text-primary mr-1"></i> Cuenta</strong>
                    <span class="badge badge-light">{{ $order->items->where('status', '!=', 'cancelled')->count() }} artículos</span>
                </div>
                <div class="card-body p-0">
                    <ul class="list-group list-group-flush">
                        @forelse ($order->items as $item)
                            @if ($item->status !== 'cancelled')
                                <li class="list-group-item order-account-item {{ $item->status === 'pending' ? 'is-pending' : (in_array($item->status, ['ready', 'served'], true) ? 'is-ready' : 'is-sent') }}">
                                    <div class="d-flex justify-content-between align-items-start">
                                        <div class="mr-2">
                                            <div class="order-account-name">
                                                <span class="text-muted">{{ rtrim(rtrim(number_format((float) $item->quantity, 3, '.', ''), '0'), '.') }} ×</span>
                                                {{ $item->description }}
                                            </div>
                                            @if (collect($item->modifiers ?? [])->isNotEmpty())
                                                <div class="small text-muted">
                                                    @foreach ($item->modifiers as $modifier)
                                                        {{ $modifier['name'] }}@if (!$loop->last), @endif
                                                    @endforeach
                                                </div>
                                            @endif
                                            @if ($item->notes)
                                                <div class="small text-warning"><i class="fas fa-comment-alt mr-1"></i>{{ $item->notes }}</div>
                                            @endif
                                            @if ($order->type === 'dine_in')
                                                <div class="small text-muted">
                                                    <i class="fas fa-user mr-1"></i>{{ $item->guest?->name ?? 'Consumo compartido' }}
                                                </div>
                                            @endif
                                            @if ($item->kitchen_alert_type)
                                                <div class="alert {{ $item->kitchen_alert_acknowledged_at ? 'alert-secondary' : 'alert-warning' }} p-2 mt-2 mb-0">
                                                    <strong>
                                                        <i class="fas fa-bell mr-1"></i>
                                                        Cocina: {{ \App\Models\OrderItem::KITCHEN_ALERT_TYPES[$item->kitchen_alert_type] ?? 'Aviso de cocina' }}
                                                    </strong>
                                                    @if ($item->kitchen_alert_note)
                                                        <div>{{ $item->kitchen_alert_note }}</div>
                                                    @endif
                                                    @if ($item->kitchen_alert_acknowledged_at)
                                                        <small class="d-block mt-1">
                                                            Atendido por {{ $item->kitchenAlertAcknowledgedBy?->name ?? 'un usuario' }}
                                                            · {{ $item->kitchen_alert_acknowledged_at->format('d/m/Y h:i A') }}
                                                        </small>
                                                    @elseif ($order->status === 'open')
                                                        <form method="POST" action="{{ route('restaurant.orders.items.kitchen-alert.acknowledge', [$order, $item]) }}" class="mt-2">
                                                            @csrf
                                                            @method('PATCH')
                                                            <button class="btn btn-sm btn-outline-dark">
                                                                <i class="fas fa-check mr-1"></i> Marcar aviso como atendido
                                                            </button>
                                                        </form>
                                                    @endif
                                                </div>
                                            @endif
                                        </div>
                                        <strong>RD$ {{ number_format((float) $item->quantity * (float) $item->unit_price, 2) }}</strong>
                                    </div>
                                    <div class="d-flex justify-content-between align-items-center mt-2">
                                        <span class="badge badge-light order-account-status">
                                            {{ \App\Models\OrderItem::STATUSES[$item->status] ?? $item->status }}
                                        </span>
                                        @if ($item->status === 'pending')
                                            <form method="POST" action="{{ route('restaurant.orders.items.destroy', [$order, $item]) }}"
                                                class="d-inline" onsubmit="return confirm('¿Quitar este producto de la cuenta?')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-sm btn-outline-danger">
                                                    <i class="fas fa-times mr-1"></i> Quitar
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                    @if ($item->status === 'sent' && (float) $item->paid_quantity === 0.0)
                                        <form method="POST" action="{{ route('restaurant.orders.items.destroy', [$order, $item]) }}"
                                            class="form-row align-items-center mt-2"
                                            onsubmit="return confirm('¿Retirar este artículo que sigue en espera de cocina?')">
                                            @csrf
                                            @method('DELETE')
                                            <div class="col">
                                                <input type="text" name="reason" class="form-control form-control-sm"
                                                    maxlength="255" placeholder="Motivo: no disponible o cambio de producto" required>
                                            </div>
                                            <div class="col-auto mt-2 mt-sm-0">
                                                <button type="submit" class="btn btn-sm btn-outline-danger">
                                                    <i class="fas fa-times mr-1"></i> Quitar de cuenta
                                                </button>
                                            </div>
                                        </form>
                                        <small class="form-text text-muted">
                                            En espera: se retirará de la cuenta y de la comanda de cocina.
                                        </small>
                                    @elseif ($item->status === 'sent')
                                        <small class="form-text text-muted">
                                            No se puede retirar: este artículo ya tiene unidades cobradas.
                                        </small>
                                    @endif
                                </li>
                            @endif
                        @empty
                            <li class="list-group-item text-muted">Todavía no hay productos.</li>
                        @endforelse
                    </ul>
                </div>
                <div class="card-footer d-flex justify-content-between">
                    <strong>Total pendiente</strong>
                    <strong>${{ number_format($order->pending_total, 2) }}</strong>
                </div>
            </div>

            @if ($order->type === 'dine_in' && $mergeableOrders->isNotEmpty())
                <div class="card merge-card shadow-sm">
                    <div class="card-body">
                        <h5 class="mb-1"><i class="fas fa-object-group text-primary mr-1"></i> Unir otra mesa</h5>
                        <p class="small text-muted mb-3">Los artículos de la otra cuenta pasarán a esta cuenta y ambas mesas compartirán los pedidos.</p>
                        <form method="POST" action="{{ route('restaurant.orders.merge', $order) }}"
                            onsubmit="return confirm('¿Unir esta cuenta con la mesa seleccionada? La cuenta de origen se cerrará.')">
                            @csrf
                            <div class="input-group">
                                <select name="other_order_id" class="form-control" required>
                                    <option value="">Selecciona una mesa abierta</option>
                                    @foreach ($mergeableOrders as $otherOrder)
                                        <option value="{{ $otherOrder->id }}">
                                            {{ $otherOrder->label }} · {{ $otherOrder->number }}
                                        </option>
                                    @endforeach
                                </select>
                                <div class="input-group-append">
                                    <button class="btn btn-outline-primary">Unir</button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            @endif
        </div>
    </div>

    @if ($order->status === 'open' && $order->items->where('status', '!=', 'cancelled')->isEmpty())
        <div class="modal fade" id="cancelOrderModal" tabindex="-1" aria-labelledby="cancelOrderModalLabel" aria-hidden="true">
            <div class="modal-dialog">
                <form method="POST" action="{{ route('restaurant.orders.cancel', $order) }}" class="modal-content">
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title" id="cancelOrderModalLabel">Cerrar cuenta sin cobrar</h5>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body">
                        <p>La cuenta se cancelará sin generar factura y la mesa quedará disponible para abrir otra.</p>
                        <div class="form-group mb-0">
                            <label for="cancel-order-reason">Motivo</label>
                            <input type="text" name="reason" id="cancel-order-reason" class="form-control"
                                maxlength="255" value="{{ old('reason', 'Cliente cambió de mesa o la cuenta se abrió por error') }}" required>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-dismiss="modal">Volver</button>
                        <button class="btn btn-danger">Cerrar cuenta</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
@stop

@section('js')
<script>
    $(function () {
        @if ($order->type === 'dine_in' && $order->orderGuests->isNotEmpty())
            const guestStorageKey = 'restaurant-order-active-guest-{{ $order->id }}';
            const $guestOptions = $('.order-guest-option');
            const savedGuestId = sessionStorage.getItem(guestStorageKey);
            const defaultGuestId = String($guestOptions.first().data('order-guest-id'));
            const savedGuestExists = $guestOptions.filter(function () {
                return String($(this).data('order-guest-id')) === savedGuestId;
            }).length > 0;

            const setActiveGuest = function (guestId) {
                const $option = $guestOptions.filter(function () {
                    return String($(this).data('order-guest-id')) === String(guestId);
                }).first();

                if (!$option.length) {
                    return;
                }

                const guestName = $option.data('order-guest-name');
                const isShared = String(guestId) === 'shared';
                $('.active-order-guest').val(guestId);
                $('#active-order-guest-label').text(guestName);
                $('#active-order-guest-help').text(isShared
                    ? 'Los productos que agregues quedarán compartidos y podrás dividirlos manualmente en caja.'
                    : 'Los productos que agregues se asignarán automáticamente a ' + guestName + '.');
                sessionStorage.setItem(guestStorageKey, guestId);
            };

            $guestOptions.on('click', function () {
                setActiveGuest($(this).data('order-guest-id'));
            });
            setActiveGuest(savedGuestExists ? savedGuestId : defaultGuestId);
        @endif

        $('.menu-category-button').on('click', function () {
            const target = $(this).data('menu-category');
            $('.menu-category-button')
                .removeClass('active')
                .attr('aria-selected', 'false');
            $(this).addClass('active').attr('aria-selected', 'true');
            $('.menu-category-panel').addClass('d-none');
            $('#' + target).removeClass('d-none');
        });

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
</script>
@stop
