<?php

namespace App\Services;

use App\Models\CashSession;
use App\Models\CompanySetting;
use App\Models\DiningTable;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cobro de una cuenta en caja. Se puede cobrar todo o dividir: cada cobro es una factura
 * (con su NCF / e-CF) con las líneas y cantidades elegidas. La cuenta se cierra sola
 * cuando ya no le queda nada por cobrar.
 */
class OrderBillingService
{
    public function __construct(private SaleService $sales)
    {
    }

    /**
     * Totales de lo que se va a cobrar (pre-cuenta y pantalla de caja), con el mismo
     * cálculo que la factura.
     *
     * @param  array<int, array{order_item_id:int, quantity:float}>|null  $lines  null = todo lo pendiente
     * @return array{lines: array, subtotal: float, tax: float, service_charge: float, service_rate: float, total: float}
     */
    public function preview(Order $order, ?array $lines = null, bool $withServiceCharge = true, ?int $guestId = null): array
    {
        $selected = $this->selection($order, $lines, $guestId);
        $rate = $withServiceCharge ? (float) CompanySetting::current()->service_charge_rate : 0.0;

        $rows = [];
        foreach ($selected as [$item, $quantity]) {
            $taxRate = (float) ($item->tax_rate ?? $item->product->tax_rate);
            $calc = SaleService::calculateLine($quantity, (float) $item->unit_price, $taxRate);
            $rows[] = ['item' => $item, 'quantity' => $quantity] + $calc;
        }

        $subtotal = round(collect($rows)->sum('subtotal'), 2);
        $service = SaleService::serviceCharge($subtotal, $rate);

        return [
            'lines' => $rows,
            'subtotal' => $subtotal,
            'tax' => round(collect($rows)->sum('tax'), 2),
            'service_charge' => $service,
            'service_rate' => $rate,
            'total' => round(collect($rows)->sum('total') + $service, 2),
        ];
    }

    /**
     * @param  array{lines?: array|null, service_charge?: bool, ncf_type?: string, customer_id?: int,
     *               customer_name?: string, customer_document_type?: string, customer_document_number?: string,
     *               payments: array}  $data
     */
    public function bill(Order $order, array $data, CashSession $session, User $user): Sale
    {
        $withService = (bool) ($data['service_charge'] ?? true);

        if (!$withService && !$user->can('orders.waive_service')) {
            throw ValidationException::withMessages(['service_charge' => 'No tiene permiso para quitar la propina legal.']);
        }

        return DB::transaction(function () use ($order, $data, $session, $user, $withService) {
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($order->status !== 'open') {
                throw ValidationException::withMessages(['order' => 'La cuenta ya está cerrada.']);
            }

            // Bloquear las líneas: dos cajas no pueden cobrar el mismo plato
            OrderItem::where('order_id', $order->id)->lockForUpdate()->get();
            $guestId = isset($data['guest_id']) && $data['guest_id'] !== '' ? (int) $data['guest_id'] : null;
            $order->load(['items.product', 'orderGuests']);
            $selected = $this->selection($order, $data['lines'] ?? null, $guestId);
            $guest = $guestId ? $order->orderGuests->firstWhere('id', $guestId) : null;

            $sale = $this->sales->createForOrder([
                'items' => array_map(fn ($s) => [
                    'product_id' => $s[0]->product_id,
                    'quantity' => $s[1],
                    'order_price' => (float) $s[0]->unit_price,
                    'tax_rate' => (float) ($s[0]->tax_rate ?? $s[0]->product->tax_rate),
                    'description' => $s[0]->full_description,
                    'order_item_id' => $s[0]->id,
                    'modifier_ids' => collect($s[0]->modifiers ?? [])->pluck('id')->all(),
                ], $selected),
                'payments' => $data['payments'] ?? [],
                'ncf_type' => $data['ncf_type'] ?? null,
                'customer_id' => $data['customer_id'] ?? null,
                'customer_name' => filled($data['customer_name'] ?? null) ? $data['customer_name'] : ($guest?->name ?? $order->customer_name),
                'customer_document_type' => $data['customer_document_type'] ?? null,
                'customer_document_number' => $data['customer_document_number'] ?? null,
                'order_id' => $order->id,
                'waiter_id' => $order->waiter_id,
                'service_charge_rate' => $withService ? (float) CompanySetting::current()->service_charge_rate : 0,
            ], $session, $user);

            foreach ($selected as [$item, $quantity]) {
                $item->increment('paid_quantity', $quantity);
            }

            // Sin nada pendiente, la cuenta se cierra y la mesa queda libre
            $remaining = OrderItem::where('order_id', $order->id)->where('status', '!=', 'cancelled')
                ->whereColumn('paid_quantity', '<', 'quantity')->exists();

            if (!$remaining) {
                $order->update(['status' => 'closed', 'closed_at' => now()]);
                DiningTable::where('active_order_id', $order->id)->update(['active_order_id' => null]);
            }

            return $sale;
        });
    }

    /**
     * Valida lo elegido para cobrar.
     *
     * @return array<int, array{0: OrderItem, 1: float}>
     */
    private function selection(Order $order, ?array $lines, ?int $guestId = null): array
    {
        $items = $order->items->where('status', '!=', 'cancelled')->keyBy('id');

        if ($guestId !== null) {
            if (!$order->orderGuests()->whereKey($guestId)->exists()) {
                throw ValidationException::withMessages(['guest_id' => 'Seleccione un cliente de esta cuenta.']);
            }

            $items = $items->where('guest_id', $guestId);
        }

        if ($lines === null) {
            $selected = $items->filter(fn (OrderItem $i) => $i->pending_quantity > 0)
                ->map(fn (OrderItem $i) => [$i, $i->pending_quantity])->values()->all();
        } else {
            $selected = [];
            foreach ($lines as $n => $line) {
                $item = $items->get($line['order_item_id'] ?? 0);
                $quantity = round((float) ($line['quantity'] ?? 0), 3);

                if ($quantity <= 0) {
                    continue;
                }
                if (!$item) {
                    throw ValidationException::withMessages(["lines.$n" => 'Ese plato no está en la cuenta.']);
                }
                if ($quantity > $item->pending_quantity + 0.0005) {
                    throw ValidationException::withMessages(["lines.$n" => "{$item->description}: solo quedan {$item->pending_quantity} por cobrar."]);
                }

                $selected[] = [$item, $quantity];
            }
        }

        if ($selected === []) {
            throw ValidationException::withMessages(['lines' => 'No hay nada por cobrar.']);
        }

        return $selected;
    }
}
