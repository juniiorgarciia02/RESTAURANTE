@extends('adminlte::page')

@section('title', $station === 'bar' ? 'Pantalla del bar' : 'Pantalla de cocina')

@section('css')
<style>
.kitchen-ticket {
    border: 0;
    border-top: 5px solid #343a40;
    border-radius: .5rem;
    overflow: hidden;
}
.kitchen-ticket[data-station="bar"] { border-top-color: #17a2b8; }
.kitchen-ticket[data-station="kitchen"] { border-top-color: #fd7e14; }
.kitchen-ticket .ticket-heading {
    background: #fff;
    border-bottom: 1px solid #e9ecef;
}
.ticket-number {
    color: #6c757d;
    font-size: .75rem;
    font-weight: 700;
    letter-spacing: .08em;
    text-transform: uppercase;
}
.ticket-table {
    font-size: 1.65rem;
    font-weight: 800;
    line-height: 1.15;
}
.ticket-meta {
    display: flex;
    flex-wrap: wrap;
    gap: .35rem;
    margin-top: .5rem;
}
.ticket-meta span {
    background: #f1f3f5;
    border-radius: 999px;
    color: #495057;
    font-size: .75rem;
    padding: .2rem .55rem;
}
.ticket-item {
    border-bottom: 1px dashed #dee2e6;
    padding: .9rem 1rem;
}
.ticket-item:last-child { border-bottom: 0; }
.ticket-item-row {
    align-items: flex-start;
    display: flex;
    gap: .75rem;
}
.ticket-quantity {
    align-items: center;
    background: #343a40;
    border-radius: .4rem;
    color: #fff;
    display: flex;
    flex: 0 0 2.8rem;
    font-size: 1.15rem;
    font-weight: 800;
    justify-content: center;
    min-height: 2.5rem;
}
.ticket-product { font-size: 1.05rem; font-weight: 700; }
.ticket-modifiers { color: #495057; font-size: .9rem; margin-top: .2rem; }
.ticket-note {
    background: #fff3cd;
    border-left: 3px solid #ffc107;
    border-radius: .2rem;
    color: #664d03;
    font-size: .9rem;
    margin: .55rem 0 0 3.55rem;
    padding: .4rem .55rem;
}
.ticket-alert {
    font-size: .85rem;
    margin: .55rem 0 0 3.55rem;
    padding: .5rem .65rem;
}
.ticket-alert-form {
    margin: .5rem 0 0 3.55rem;
}
.ticket-order-note {
    background: #e9f2ff;
    border-left: 3px solid #007bff;
    border-radius: .2rem;
    color: #084298;
    font-size: .9rem;
    padding: .6rem .75rem;
}
.ticket-elapsed { font-size: .8rem; }
@media (max-width: 768px) {
    .kitchen-ticket { font-size: 1.08rem; }
    .ticket-table { font-size: 1.4rem; }
}
@media print {
    @page { margin: 4mm; }
    body.printing * { visibility: hidden !important; }
    body.printing .kitchen-ticket.print-target,
    body.printing .kitchen-ticket.print-target * { visibility: visible !important; }
    body.printing .kitchen-ticket:not(.print-target) { display: none !important; }
    body.printing .kitchen-ticket.print-target {
        border: 0;
        border-radius: 0;
        box-shadow: none !important;
        left: 0;
        margin: 0;
        max-width: 100%;
        position: absolute;
        top: 0;
        width: 100%;
    }
    body.printing .kitchen-ticket.print-target .no-print { display: none !important; }
    body.printing .ticket-heading { border-bottom: 2px solid #222; }
    body.printing .ticket-table { font-size: 22pt; }
    body.printing .ticket-item { padding: 10px 0; }
    body.printing .ticket-product { font-size: 14pt; }
    body.printing .ticket-modifiers, body.printing .ticket-note { font-size: 11pt; }
    body.printing .ticket-quantity { background: transparent; border: 2px solid #222; color: #111; }
    body.printing .ticket-note { background: transparent; border-left: 2px solid #222; color: #111; }
}
</style>
@stop

@section('content')
<div class="container-fluid">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
        <div>
            <h1 class="mb-0">{{ $station === 'bar' ? 'Bar' : 'Cocina' }}</h1>
            <div class="text-muted">Comandas pendientes · actualización automática</div>
        </div>
        <div class="btn-group">
            <a href="{{ route('restaurant.kitchen.index', ['station' => 'kitchen']) }}"
                class="btn {{ $station === 'kitchen' ? 'btn-primary' : 'btn-outline-primary' }}">Cocina</a>
            <a href="{{ route('restaurant.kitchen.index', ['station' => 'bar']) }}"
                class="btn {{ $station === 'bar' ? 'btn-primary' : 'btn-outline-primary' }}">Bar</a>
        </div>
    </div>

    @include('partials.flash')

    <div class="row">
        @forelse ($tickets as $ticket)
            <div class="col-md-6 col-xl-4">
                <article class="card shadow-sm kitchen-ticket" data-ticket-id="{{ $ticket->id }}" data-station="{{ $ticket->station }}">
                    @php($activeItems = $ticket->items->where('status', '!=', 'cancelled'))
                    <header class="card-header ticket-heading">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <div class="ticket-number">Comanda #{{ str_pad((string) $ticket->id, 5, '0', STR_PAD_LEFT) }}</div>
                                <div class="ticket-table">{{ $ticket->order->label }}</div>
                            </div>
                            <div class="text-right">
                                <div class="font-weight-bold">{{ $ticket->created_at->format('h:i A') }}</div>
                                <span class="ticket-elapsed badge badge-light"
                                    data-created="{{ $ticket->created_at->toIso8601String() }}">0 min</span>
                            </div>
                        </div>
                        <div class="ticket-meta">
                            <span>{{ \App\Models\Order::TYPES[$ticket->order->type] ?? $ticket->order->type }}</span>
                            <span>{{ $ticket->station === 'bar' ? 'Bar' : 'Cocina' }}</span>
                            <span>{{ $activeItems->count() }} {{ $activeItems->count() === 1 ? 'artículo' : 'artículos' }}</span>
                            @if ($ticket->order->guests)
                                <span>{{ $ticket->order->guests }} comensales</span>
                            @endif
                        </div>
                        <div class="small text-muted mt-2">
                            Mesero: {{ $ticket->order->waiter->name }}
                            @if ($ticket->order->customer_name) · Cliente: {{ $ticket->order->customer_name }} @endif
                        </div>
                        @if ($ticket->order->type === 'delivery')
                            <div class="small text-muted mt-1">
                                @if ($ticket->order->customer_phone) Tel. {{ $ticket->order->customer_phone }} @endif
                                @if ($ticket->order->delivery_address) · {{ $ticket->order->delivery_address }} @endif
                            </div>
                        @endif
                    </header>
                    <div class="card-body p-0">
                        @foreach ($activeItems as $item)
                            <div class="ticket-item">
                                <div class="ticket-item-row">
                                    <div class="ticket-quantity">{{ rtrim(rtrim(number_format((float) $item->quantity, 3, '.', ''), '0'), '.') }}</div>
                                    <div class="flex-grow-1">
                                        <div class="d-flex justify-content-between">
                                            <div>
                                                <div class="ticket-product">{{ $item->description }}</div>
                                                @if (collect($item->modifiers ?? [])->isNotEmpty())
                                                    <div class="ticket-modifiers">
                                                        @foreach ($item->modifiers as $modifier)
                                                            <span>{{ $modifier['name'] }}</span>@if (!$loop->last), @endif
                                                        @endforeach
                                                    </div>
                                                @endif
                                            </div>
                                            <span class="badge badge-{{ $item->status === 'preparing' ? 'warning' : ($item->status === 'ready' ? 'success' : 'secondary') }} no-print">
                                                {{ \App\Models\OrderItem::STATUSES[$item->status] }}
                                            </span>
                                        </div>
                                    </div>
                                </div>
                                @if ($item->notes)
                                    <div class="ticket-note"><strong>Nota:</strong> {{ $item->notes }}</div>
                                @endif
                                @if ($item->kitchen_alert_type)
                                    <div class="ticket-alert alert {{ $item->kitchen_alert_acknowledged_at ? 'alert-secondary' : 'alert-warning' }}">
                                        <strong>Aviso al mesero: {{ \App\Models\OrderItem::KITCHEN_ALERT_TYPES[$item->kitchen_alert_type] ?? 'Aviso de cocina' }}</strong>
                                        @if ($item->kitchen_alert_note)
                                            <div>{{ $item->kitchen_alert_note }}</div>
                                        @endif
                                        @if ($item->kitchen_alert_acknowledged_at)
                                            <small class="d-block mt-1">
                                                Atendido por {{ $item->kitchenAlertAcknowledgedBy?->name ?? 'un usuario' }}
                                                · {{ $item->kitchen_alert_acknowledged_at->format('h:i A') }}
                                            </small>
                                        @else
                                            <small class="d-block mt-1">Esperando respuesta del mesero</small>
                                        @endif
                                    </div>
                                @endif
                                @if ($item->status === 'sent')
                                    <form method="POST" action="{{ route('restaurant.kitchen.items.status', $item) }}" class="no-print mt-2 ml-5">
                                        @csrf
                                        <input type="hidden" name="status" value="preparing">
                                        <button class="btn btn-warning btn-sm"><i class="fas fa-fire mr-1"></i> Preparar</button>
                                    </form>
                                @elseif ($item->status === 'preparing')
                                    <form method="POST" action="{{ route('restaurant.kitchen.items.status', $item) }}" class="no-print mt-2 ml-5">
                                        @csrf
                                        <input type="hidden" name="status" value="ready">
                                        <button class="btn btn-success btn-sm"><i class="fas fa-check mr-1"></i> Listo</button>
                                    </form>
                                @endif
                                @if (in_array($item->status, ['sent', 'preparing'], true))
                                    <details class="ticket-alert-form no-print">
                                        <summary class="btn btn-outline-warning btn-sm">
                                            <i class="fas fa-bell mr-1"></i>
                                            {{ $item->kitchen_alert_type ? 'Actualizar aviso al mesero' : 'Avisar al mesero' }}
                                        </summary>
                                        <form method="POST" action="{{ route('restaurant.kitchen.items.alert-waiter', $item) }}" class="card card-body mt-2 p-2">
                                            @csrf
                                            <div class="form-group mb-2">
                                                <label class="small mb-1">Situación</label>
                                                <select name="alert_type" class="form-control form-control-sm" required>
                                                    <option value="">Seleccione un aviso</option>
                                                    @foreach (\App\Models\OrderItem::KITCHEN_ALERT_TYPES as $type => $label)
                                                        <option value="{{ $type }}" {{ old('alert_type', $item->kitchen_alert_type) === $type ? 'selected' : '' }}>
                                                            {{ $label }}
                                                        </option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="form-group mb-2">
                                                <label class="small mb-1">Detalle (opcional)</label>
                                                <input type="text" name="alert_note" class="form-control form-control-sm"
                                                    maxlength="255" value="{{ old('alert_note', $item->kitchen_alert_note) }}"
                                                    placeholder="Ej.: se terminó el queso">
                                            </div>
                                            <button class="btn btn-warning btn-sm">
                                                <i class="fas fa-paper-plane mr-1"></i> Enviar aviso al mesero
                                            </button>
                                        </form>
                                    </details>
                                @endif
                            </div>
                        @endforeach
                        @if ($ticket->order->notes)
                            <div class="ticket-order-note m-3"><strong>Nota del pedido:</strong> {{ $ticket->order->notes }}</div>
                        @endif
                    </div>
                    <footer class="card-footer no-print">
                        <button type="button" class="btn btn-outline-secondary btn-block mb-2 print-ticket">
                            <i class="fas fa-print mr-1"></i> Imprimir esta comanda
                        </button>
                        <form method="POST" action="{{ route('restaurant.kitchen.tickets.complete', $ticket) }}">
                            @csrf
                            <button class="btn btn-success btn-block"><i class="fas fa-check-double mr-1"></i> Marcar comanda lista</button>
                        </form>
                    </footer>
                </article>
            </div>
        @empty
            <div class="col">
                <div class="alert alert-success">No hay comandas pendientes.</div>
            </div>
        @endforelse
    </div>
</div>
@stop

@section('js')
<script>
    $(function () {
        const clearPrintState = function () {
            document.body.classList.remove('printing');
            $('.kitchen-ticket').removeClass('print-target');
        };
        $('.print-ticket').on('click', function () {
            clearPrintState();
            $(this).closest('.kitchen-ticket').addClass('print-target');
            document.body.classList.add('printing');
            window.print();
        });
        window.addEventListener('afterprint', clearPrintState);

        const updateElapsed = function () {
            $('.ticket-elapsed').each(function () {
                const created = new Date($(this).data('created'));
                const minutes = Math.max(0, Math.floor((Date.now() - created.getTime()) / 60000));
                $(this).text(minutes + ' min');
                $(this).toggleClass('badge-danger', minutes >= 20).toggleClass('badge-light', minutes < 20);
            });
        };
        updateElapsed();
        setInterval(updateElapsed, 30000);
        const refresh = function () {
            const count = $('.kitchen-ticket').length;
            const previous = Number(sessionStorage.getItem('kitchen-ticket-count') || 0);
            if (previous && count > previous) {
                const context = new (window.AudioContext || window.webkitAudioContext)();
                const oscillator = context.createOscillator();
                oscillator.frequency.value = 880;
                oscillator.connect(context.destination);
                oscillator.start();
                setTimeout(() => { oscillator.stop(); context.close(); }, 250);
            }
            sessionStorage.setItem('kitchen-ticket-count', String(count));
        };
        refresh();
        setInterval(function () { window.location.reload(); }, 5000);
    });
</script>
@stop
