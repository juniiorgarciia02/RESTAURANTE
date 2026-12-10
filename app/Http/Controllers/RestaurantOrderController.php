<?php

namespace App\Http\Controllers;

use App\Models\DiningArea;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class RestaurantOrderController extends Controller
{
    public function index()
    {
        $areas = DiningArea::query()
            ->where('active', true)
            ->with(['tables' => fn ($query) => $query
                ->where('active', true)
                ->with('openOrder.items', 'openOrder.diningTables', 'openOrder.waiter')])
            ->orderBy('sort')
            ->orderBy('id')
            ->get();

        $orders = Order::open()
            ->with(['diningTable.area', 'diningTables', 'waiter'])
            ->withCount(['items as pending_kitchen_alerts_count' => fn ($query) => $query
                ->whereNotNull('kitchen_alert_type')
                ->whereNull('kitchen_alert_acknowledged_at')
                ->where('status', '!=', 'cancelled')])
            ->when(!Auth::user()->hasRole('Administrador'), fn ($query) => $query->where('waiter_id', Auth::id()))
            ->latest('id')
            ->get();

        return view('restaurant.orders.index', compact('areas', 'orders'));
    }

    public function createOrder(Request $request, OrderService $orders)
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(Order::TYPES))],
            'dining_table_id' => ['nullable', 'integer', 'exists:dining_tables,id'],
            'guests' => ['nullable', 'required_if:type,dine_in', 'integer', 'min:1', 'max:255'],
            'billing_mode' => ['nullable', 'required_if:type,dine_in', Rule::in(['complete', 'split'])],
            'guest_names' => [
                'nullable',
                'string',
                'max:65535',
                function ($attribute, $value, $fail) use ($request) {
                    if ($request->input('type') !== 'dine_in'
                        || $request->input('billing_mode') !== 'split'
                        || blank($value)) {
                        return;
                    }

                    $names = array_map('trim', preg_split('/\R/u', $value) ?: []);
                    while ($names !== [] && end($names) === '') {
                        array_pop($names);
                    }

                    if (count($names) > (int) $request->input('guests', 1)) {
                        $fail('Escriba como máximo un nombre por persona.');
                    }
                    if (collect($names)->contains(fn ($name) => mb_strlen($name) > 255)) {
                        $fail('Cada nombre puede tener como máximo 255 caracteres.');
                    }
                },
            ],
            'customer_name' => ['nullable', 'string', 'max:255'],
            'customer_phone' => ['nullable', 'string', 'max:20'],
            'delivery_address' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);
        if (($data['billing_mode'] ?? null) === 'split') {
            $data['guest_names'] = array_map('trim', preg_split('/\R/u', $data['guest_names'] ?? '') ?: []);
            while ($data['guest_names'] !== [] && end($data['guest_names']) === '') {
                array_pop($data['guest_names']);
            }
        }

        $order = $orders->open($data, Auth::user());

        return redirect()->route('restaurant.orders.show', $order)
            ->with('success', "Cuenta {$order->number} abierta.");
    }

    public function show(Order $order)
    {
        $this->authorizeOrder($order);

        $order->load([
            'diningTable.area',
            'diningTables',
            'orderGuests',
            'waiter',
            'items.guest',
            'items.kitchenAlertedBy',
            'items.kitchenAlertAcknowledgedBy',
            'tickets',
        ]);
        $waiterChanges = $order->activityLogs()
            ->where('action', 'order.waiter_reassigned')
            ->with('user')
            ->latest()
            ->get();
        $availableWaiters = Auth::user()->hasRole('Administrador')
            ? User::permission('orders.take')->where('active', true)->orderBy('name')->get()
            : collect();
        $products = Product::onMenu()
            ->with([
                'category',
                'modifierGroups' => fn ($query) => $query->where('active', true),
                'modifierGroups.modifiers' => fn ($query) => $query->where('active', true),
            ])
            ->whereHas('category', fn ($query) => $query->where('active', true))
            ->orderBy('sort')
            ->orderBy('name')
            ->get()
            ->groupBy(fn (Product $product) => $product->category->name);

        $mergeableOrders = collect();
        if ($order->type === 'dine_in') {
            $mergeableOrders = Order::open()
                ->whereKeyNot($order->id)
                ->whereNotNull('dining_table_id')
                ->when(!Auth::user()->hasRole('Administrador'), fn ($query) => $query->where('waiter_id', Auth::id()))
                ->with('diningTable', 'diningTables')
                ->orderBy('id')
                ->get();
        }

        return view('restaurant.orders.show', compact('order', 'products', 'mergeableOrders', 'availableWaiters', 'waiterChanges'));
    }

    public function kitchenAlerts()
    {
        $alerts = OrderItem::query()
            ->with(['order.diningTable', 'order.diningTables'])
            ->whereNotNull('kitchen_alert_type')
            ->whereNull('kitchen_alert_acknowledged_at')
            ->where('status', '!=', 'cancelled')
            ->whereHas('order', fn ($query) => $query
                ->where('status', 'open')
                ->when(! Auth::user()->hasRole('Administrador'), fn ($query) => $query->where('waiter_id', Auth::id())))
            ->orderBy('kitchen_alerted_at')
            ->get()
            ->map(fn (OrderItem $item) => [
                'order_label' => $item->order->label,
                'item_name' => $item->description,
                'alert_type' => $item->kitchen_alert_type,
                'alert_label' => OrderItem::KITCHEN_ALERT_TYPES[$item->kitchen_alert_type] ?? 'Aviso de cocina',
                'note' => $item->kitchen_alert_note,
                'url' => route('restaurant.orders.show', $item->order),
            ])
            ->values();

        return response()->json(['alerts' => $alerts]);
    }

    public function reassignWaiter(Request $request, Order $order, OrderService $orders)
    {
        abort_unless(Auth::user()->hasRole('Administrador'), 403);

        $data = $request->validate([
            'waiter_id' => ['required', 'integer', 'exists:users,id'],
            'reason' => ['required', 'string', 'max:255'],
        ]);
        $waiter = User::findOrFail($data['waiter_id']);
        $orders->reassignWaiter($order, $waiter, Auth::user(), trim($data['reason']));

        return redirect()->route('restaurant.orders.show', $order)
            ->with('success', 'El mesero responsable de la cuenta fue actualizado.');
    }

    public function cancel(Request $request, Order $order, OrderService $orders)
    {
        $this->authorizeOrder($order);
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $orders->cancel($order, $data['reason'], Auth::user());

        return redirect()->route('restaurant.orders.index')
            ->with('success', 'La cuenta se cerró sin cobrar y la mesa quedó disponible.');
    }

    public function addItem(Request $request, Order $order, OrderService $orders)
    {
        $this->authorizeOrder($order);

        $hasOrderGuests = $order->orderGuests()->exists();
        $data = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'quantity' => ['required', 'numeric', 'gt:0', 'max:999'],
            'modifier_ids' => ['array'],
            'modifier_ids.*' => ['array'],
            'modifier_ids.*.*' => ['integer', 'exists:modifiers,id'],
            'notes' => ['nullable', 'string', 'max:255'],
            'guest_id' => [
                $order->type === 'dine_in' && $hasOrderGuests ? 'required' : 'nullable',
                function ($attribute, $value, $fail) use ($order, $hasOrderGuests) {
                    if (blank($value) && ($order->type !== 'dine_in' || !$hasOrderGuests)) {
                        return;
                    }
                    if ($order->type === 'dine_in' && $value === 'shared') {
                        return;
                    }
                    if (!is_numeric($value) || !$order->orderGuests()->whereKey((int) $value)->exists()) {
                        $fail('Seleccione un cliente de esta cuenta o marque el consumo como compartido.');
                    }
                },
            ],
        ]);
        $data['modifier_ids'] = collect($data['modifier_ids'] ?? [])->flatten()->map(fn ($id) => (int) $id)->all();

        $orders->addItems($order, [$data], Auth::user());

        return redirect()->route('restaurant.orders.show', $order)
            ->with('success', 'Producto agregado a la cuenta.');
    }

    public function removeItem(Request $request, Order $order, OrderItem $item, OrderService $orders)
    {
        $this->authorizeOrder($order);
        abort_unless($item->order_id === $order->id && in_array($item->status, ['pending', 'sent'], true), 404);
        $reason = $item->status === 'sent'
            ? $request->validate(['reason' => ['required', 'string', 'max:255']])['reason']
            : null;

        $wasSent = $item->status === 'sent';
        $orders->cancelItem($item, $reason, Auth::user());

        return redirect()->route('restaurant.orders.show', $order)
            ->with('success', $wasSent
                ? 'Artículo retirado de la cuenta y anulado en cocina.'
                : 'Producto quitado de la cuenta.');
    }

    public function acknowledgeKitchenAlert(Order $order, OrderItem $item, OrderService $orders)
    {
        $this->authorizeOrder($order);
        abort_unless($item->order_id === $order->id, 404);

        $orders->acknowledgeKitchenAlert($item, Auth::user());

        return redirect()->route('restaurant.orders.show', $order)
            ->with('success', 'Aviso de cocina marcado como atendido.');
    }

    public function merge(Request $request, Order $order, OrderService $orders)
    {
        $this->authorizeOrder($order);
        abort_unless($order->type === 'dine_in', 404);

        $data = $request->validate([
            'other_order_id' => ['required', 'integer', Rule::notIn([$order->id]), 'exists:orders,id'],
        ]);
        $source = Order::findOrFail($data['other_order_id']);
        $this->authorizeOrder($source);
        abort_unless($source->type === 'dine_in' && $source->status === 'open', 404);

        $orders->merge($source, $order, Auth::user());

        return redirect()->route('restaurant.orders.show', $order)
            ->with('success', "{$source->label} se unió a {$order->label}.");
    }

    public function send(Order $order, OrderService $orders)
    {
        $this->authorizeOrder($order);
        $orders->send($order, Auth::user());

        return redirect()->route('restaurant.orders.show', $order)
            ->with('success', 'Comanda enviada a cocina/bar.');
    }

    public function updateDelivery(Request $request, Order $order)
    {
        $this->authorizeOrder($order);
        abort_unless($order->type === 'delivery', 404);

        $data = $request->validate([
            'delivery_status' => ['required', Rule::in(array_keys(Order::DELIVERY_STATUSES))],
            'courier_name' => ['nullable', 'string', 'max:100'],
            'estimated_delivery_at' => ['nullable', 'date'],
        ]);
        $order->update($data);

        return back()->with('success', 'Estado de delivery actualizado.');
    }

    private function authorizeOrder(Order $order): void
    {
        abort_unless(Auth::user()->hasRole('Administrador') || $order->waiter_id === Auth::id(), 403);
    }
}
