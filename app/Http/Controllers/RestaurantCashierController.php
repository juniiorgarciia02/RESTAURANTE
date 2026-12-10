<?php

namespace App\Http\Controllers;

use App\Models\CashSession;
use App\Models\CompanySetting;
use App\Models\NcfSequence;
use App\Models\Order;
use App\Models\Sale;
use App\Services\OrderBillingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RestaurantCashierController extends Controller
{
    public function index()
    {
        $session = CashSession::openFor(Auth::id());
        if (! $session) {
            return redirect()->route('cash-sessions.current')
                ->with('error', 'Debe abrir un turno de caja antes de cobrar pedidos.');
        }

        $orders = Order::open()->with(['diningTable', 'diningTables', 'waiter', 'items.product'])->latest('id')->get();

        return view('restaurant.cashier.index', compact('orders', 'session'));
    }

    public function show(Order $order, OrderBillingService $billing)
    {
        abort_unless($order->status === 'open', 404);
        $session = CashSession::openFor(Auth::id());
        if (! $session) {
            return redirect()->route('cash-sessions.current')
                ->with('error', 'Debe abrir un turno de caja antes de cobrar pedidos.');
        }

        $order->load(['diningTable', 'diningTables', 'orderGuests', 'waiter', 'items.product', 'items.guest']);
        $preview = $billing->preview($order);
        $settings = CompanySetting::current();
        $allowedTypes = $settings->ncf_enabled
            ? NcfSequence::SALE_TYPES[$settings->ecf_enabled ? 'electronic' : 'traditional']
            : [];
        $ncfTypes = NcfSequence::assignable()->whereIn('ncf_type', $allowedTypes)->pluck('ncf_type')->unique();

        return view('restaurant.cashier.show', [
            'order' => $order,
            'session' => $session,
            'preview' => $preview,
            'ncfTypes' => $ncfTypes,
            'paymentMethods' => Sale::PAYMENT_METHODS,
            'canWaiveService' => Auth::user()->can('orders.waive_service'),
        ]);
    }

    public function bill(Request $request, Order $order, OrderBillingService $billing)
    {
        $session = CashSession::openFor(Auth::id());
        abort_unless($session, 403, 'No hay un turno de caja abierto.');

        $data = $request->validate([
            'ncf_type' => ['nullable', 'string', 'max:3'],
            'customer_name' => ['nullable', 'string', 'max:255'],
            'guest_id' => ['nullable', 'integer', Rule::exists('order_guests', 'id')->where('order_id', $order->id)],
            'payment_method' => ['nullable', Rule::in(array_keys(Sale::PAYMENT_METHODS))],
            'reference' => [
                'nullable',
                'string',
                'max:100',
                function ($attribute, $value, $fail) use ($request) {
                    if (! $request->has('payments')
                        && in_array($request->input('payment_method'), ['card', 'transfer'], true)
                        && blank($value)) {
                        $fail('Indique el número de transacción o referencia del pago.');
                    }
                },
            ],
            'amount' => ['nullable', 'numeric', 'gt:0'],
            'payments' => [
                'nullable',
                'array',
                function ($attribute, $payments, $fail) {
                    foreach ((array) $payments as $payment) {
                        if (is_array($payment)
                            && in_array($payment['method'] ?? null, ['card', 'transfer'], true)
                            && blank($payment['reference'] ?? null)) {
                            $fail('Indique el número de transacción o referencia para cada pago con tarjeta o transferencia.');
                        }
                    }
                },
            ],
            'payments.*.method' => ['required_with:payments', Rule::in(array_keys(Sale::PAYMENT_METHODS))],
            'payments.*.amount' => ['required_with:payments', 'numeric', 'gt:0'],
            'payments.*.reference' => ['nullable', 'string', 'max:100'],
            'service_charge' => ['nullable', 'boolean'],
            'lines' => ['nullable', 'array'],
            'lines.*' => ['nullable', 'numeric', 'gte:0'],
        ]);
        $hasLineSelection = $request->exists('lines');
        $lines = collect($data['lines'] ?? [])
            ->map(fn ($quantity, $itemId) => ['order_item_id' => (int) $itemId, 'quantity' => (float) $quantity])
            ->filter(fn ($line) => $line['quantity'] > 0)
            ->values()
            ->all();

        if ($hasLineSelection && $lines === []) {
            throw ValidationException::withMessages(['lines' => 'Seleccione al menos una cantidad para cobrar.']);
        }

        $payments = $request->has('payments')
            ? collect($data['payments'])->values()->all()
            : [[
                'method' => $data['payment_method'] ?? '',
                'amount' => (float) ($data['amount'] ?? 0),
                'reference' => $data['reference'] ?? null,
            ]];

        $sale = $billing->bill($order, [
            'lines' => $hasLineSelection ? $lines : null,
            'ncf_type' => $data['ncf_type'] ?? null,
            'customer_name' => $data['customer_name'] ?? null,
            'guest_id' => $data['guest_id'] ?? null,
            'service_charge' => $request->boolean('service_charge'),
            'payments' => $payments,
        ], $session, Auth::user());

        return redirect()->route('sales.show', $sale)->with('success', 'Cuenta cobrada correctamente.');
    }

    public function preview(Request $request, Order $order, OrderBillingService $billing)
    {
        abort_unless($order->status === 'open', 404);
        $data = $request->validate([
            'lines' => ['required', 'array'],
            'lines.*' => ['nullable', 'numeric', 'gte:0'],
            'guest_id' => ['nullable', 'integer', Rule::exists('order_guests', 'id')->where('order_id', $order->id)],
            'service_charge' => ['nullable', 'boolean'],
        ]);
        $lines = collect($data['lines'])
            ->map(fn ($quantity, $itemId) => ['order_item_id' => (int) $itemId, 'quantity' => (float) $quantity])
            ->filter(fn ($line) => $line['quantity'] > 0)
            ->values()
            ->all();

        if ($lines === []) {
            return response()->json([
                'subtotal' => 0,
                'tax' => 0,
                'service_charge' => 0,
                'total' => 0,
            ]);
        }

        $preview = $billing->preview($order, $lines, $request->boolean('service_charge'), isset($data['guest_id']) ? (int) $data['guest_id'] : null);

        return response()->json([
            'subtotal' => $preview['subtotal'],
            'tax' => $preview['tax'],
            'service_charge' => $preview['service_charge'],
            'total' => $preview['total'],
        ]);
    }

    public function printPrebill(Order $order, OrderBillingService $billing)
    {
        abort_unless($order->status === 'open', 404);
        $order->load(['diningTable', 'waiter', 'items.product']);

        return view('restaurant.cashier.prebill', [
            'order' => $order,
            'preview' => $billing->preview($order),
            'settings' => CompanySetting::current(),
        ]);
    }
}
