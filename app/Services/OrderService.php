<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\DiningTable;
use App\Models\KitchenTicket;
use App\Models\Modifier;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pedidos del restaurante (mesa, para llevar, delivery):
 *
 *   abrir -> agregar platos (quedan "sin enviar") -> enviar: una comanda por estación
 *   (cocina / bar) -> la estación los marca preparando / listos -> el mesero los entrega
 *   -> se cobra en caja (OrderBillingService), completo o dividido.
 */
class OrderService
{
    public function open(array $data, User $waiter): Order
    {
        $type = $data['type'] ?? 'dine_in';

        if (!array_key_exists($type, Order::TYPES)) {
            throw ValidationException::withMessages(['type' => 'Tipo de pedido no válido.']);
        }

        return DB::transaction(function () use ($data, $type, $waiter) {
            $table = null;

            if ($type === 'dine_in') {
                // Bloquear la mesa: dos meseros no pueden abrirla a la vez
                $table = DiningTable::whereKey($data['dining_table_id'] ?? 0)->where('active', true)->lockForUpdate()->first();

                if (!$table) {
                    throw ValidationException::withMessages(['dining_table_id' => 'Seleccione una mesa.']);
                }
                if (Order::open()->where('dining_table_id', $table->id)->exists()) {
                    throw ValidationException::withMessages(['dining_table_id' => "La mesa {$table->name} ya tiene una cuenta abierta."]);
                }
            } elseif ($type === 'delivery' && blank($data['customer_phone'] ?? null)) {
                throw ValidationException::withMessages(['customer_phone' => 'Para delivery escriba el teléfono del cliente.']);
            }

            $order = Order::create([
                'number' => 'TMP-' . uniqid(),
                'status' => 'open',
                'type' => $type,
                'dining_table_id' => $table?->id,
                'waiter_id' => $waiter->id,
                'guests' => isset($data['guests']) ? max(1, (int) $data['guests']) : null,
                'customer_name' => $this->clean($data['customer_name'] ?? null),
                'customer_phone' => $this->clean($data['customer_phone'] ?? null),
                'delivery_address' => $this->clean($data['delivery_address'] ?? null),
                'notes' => $this->clean($data['notes'] ?? null),
            ]);
            $order->update(['number' => 'P-' . str_pad((string) $order->id, 6, '0', STR_PAD_LEFT)]);

            return $order;
        });
    }

    /**
     * Agrega platos al pedido (quedan sin enviar hasta send()).
     *
     * @param  array<int, array{product_id:int, quantity:float, modifier_ids?:int[], notes?:string}>  $items
     */
    public function addItems(Order $order, array $items, User $user): Order
    {
        $this->assertOpen($order);

        if ($items === []) {
            throw ValidationException::withMessages(['items' => 'No hay productos para agregar.']);
        }

        DB::transaction(function () use ($order, $items, $user) {
            $products = Product::with(['category', 'modifierGroups.modifiers'])
                ->whereIn('id', collect($items)->pluck('product_id'))
                ->get()->keyBy('id');

            foreach (array_values($items) as $i => $row) {
                $product = $products->get($row['product_id'] ?? 0);
                $quantity = round((float) ($row['quantity'] ?? 1), 3);

                if (!$product || !$product->active || $product->kind === 'ingredient') {
                    throw ValidationException::withMessages(["items.$i" => 'Producto no disponible en el menú.']);
                }
                if ($quantity <= 0 || $quantity > 999) {
                    throw ValidationException::withMessages(["items.$i" => "{$product->name}: cantidad no válida."]);
                }

                $modifiers = $this->modifiers($product, array_map('intval', (array) ($row['modifier_ids'] ?? [])), $i);

                OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $product->id,
                    'description' => $product->name,
                    'modifiers' => $modifiers ?: null,
                    'notes' => $this->clean($row['notes'] ?? null),
                    'quantity' => $quantity,
                    'unit_price' => round((float) $product->sale_price + collect($modifiers)->sum('price'), 2),
                    'station' => $product->prep_station,
                    'status' => 'pending',
                    'created_by' => $user->id,
                ]);
            }
        });

        return $order->fresh('items');
    }

    /**
     * Valida los modificadores elegidos contra los grupos del plato (obligatorios, máximo).
     *
     * @return array<int, array{id:int, name:string, price:float}>
     */
    private function modifiers(Product $product, array $ids, int $index): array
    {
        $chosen = [];

        foreach ($product->modifierGroups->where('active', true) as $group) {
            $picked = $group->modifiers->where('active', true)->whereIn('id', $ids);

            if ($picked->count() < $group->min_select) {
                throw ValidationException::withMessages(["items.$index" => "{$product->name}: elija {$group->name}."]);
            }
            if ($group->max_select > 0 && $picked->count() > $group->max_select) {
                throw ValidationException::withMessages(["items.$index" => "{$product->name}: en {$group->name} puede elegir hasta {$group->max_select}."]);
            }

            foreach ($picked as $m) {
                $chosen[] = ['id' => $m->id, 'name' => $m->name, 'price' => (float) $m->price];
            }
        }

        if (count($chosen) !== count(array_unique($ids))) {
            throw ValidationException::withMessages(["items.$index" => "{$product->name}: hay una opción que no corresponde a este plato."]);
        }

        return $chosen;
    }

    /**
     * Envía lo que falta a cocina y bar: una comanda por estación.
     * Lo que no se prepara (agua, refresco que sirve el mesero) queda listo para entregar.
     *
     * @return \Illuminate\Support\Collection<int, KitchenTicket>
     */
    public function send(Order $order, User $user)
    {
        $this->assertOpen($order);

        return DB::transaction(function () use ($order, $user) {
            $pending = OrderItem::where('order_id', $order->id)->where('status', 'pending')->lockForUpdate()->get();

            if ($pending->isEmpty()) {
                throw ValidationException::withMessages(['items' => 'No hay nada nuevo para enviar.']);
            }

            $tickets = collect();

            foreach ($pending->groupBy('station') as $station => $items) {
                if ($station === 'none') {
                    OrderItem::whereIn('id', $items->pluck('id'))->update(['status' => 'ready', 'sent_at' => now(), 'ready_at' => now()]);
                    continue;
                }

                $ticket = KitchenTicket::create(['order_id' => $order->id, 'station' => $station, 'sent_by' => $user->id]);
                OrderItem::whereIn('id', $items->pluck('id'))->update(['status' => 'sent', 'sent_at' => now(), 'kitchen_ticket_id' => $ticket->id]);
                $tickets->push($ticket);
            }

            return $tickets;
        });
    }

    /** La estación avanza un plato: preparing -> ready. El mesero lo entrega: served. */
    public function setItemStatus(OrderItem $item, string $status): OrderItem
    {
        $allowed = ['sent' => ['preparing', 'ready'], 'preparing' => ['ready', 'sent'], 'ready' => ['served', 'preparing']];

        if (!in_array($status, $allowed[$item->status] ?? [], true)) {
            throw ValidationException::withMessages(['status' => 'Ese cambio de estado no es posible (' . (OrderItem::STATUSES[$item->status] ?? $item->status) . ').']);
        }

        $item->update(['status' => $status, 'ready_at' => $status === 'ready' ? now() : $item->ready_at]);
        $this->refreshTicket($item->kitchen_ticket_id);

        return $item;
    }

    /** Toda la comanda lista (botón "Listo" de la pantalla de cocina) */
    public function completeTicket(KitchenTicket $ticket): KitchenTicket
    {
        $ticket->items()->whereIn('status', ['sent', 'preparing'])->update(['status' => 'ready', 'ready_at' => now()]);
        $this->refreshTicket($ticket->id);

        return $ticket->fresh();
    }

    private function refreshTicket(?int $ticketId): void
    {
        if (!$ticketId) {
            return;
        }

        $open = OrderItem::where('kitchen_ticket_id', $ticketId)->whereIn('status', ['sent', 'preparing'])->exists();
        KitchenTicket::whereKey($ticketId)->update(['completed_at' => $open ? null : now()]);
    }

    /**
     * Quitar un plato. Si no se ha enviado, se borra. Si ya fue a cocina, queda anulado con
     * motivo (necesita permiso: evita que se "pierdan" platos servidos sin cobrar).
     */
    public function cancelItem(OrderItem $item, ?string $reason, User $user): void
    {
        $this->assertOpen($item->order);

        if ((float) $item->paid_quantity > 0) {
            throw ValidationException::withMessages(['item' => 'Ese plato ya se cobró en parte; no se puede quitar.']);
        }

        if ($item->status === 'pending') {
            $item->delete();

            return;
        }
        if ($item->status === 'cancelled') {
            return;
        }

        if (!$user->can('orders.cancel')) {
            throw ValidationException::withMessages(['item' => 'El plato ya fue enviado. Pida a un supervisor que lo anule.']);
        }
        if (blank($reason)) {
            throw ValidationException::withMessages(['reason' => 'Escriba el motivo de la anulación.']);
        }

        $item->update(['status' => 'cancelled', 'cancelled_at' => now(), 'cancelled_by' => $user->id, 'cancel_reason' => $this->clean($reason)]);
        $this->refreshTicket($item->kitchen_ticket_id);

        ActivityLog::record('order.item_cancelled', "Anuló {$item->quantity} x {$item->full_description} de {$item->order->label}. Motivo: {$reason}", $item->order);
    }

    /** Pasar la cuenta a otra mesa libre */
    public function moveToTable(Order $order, int $tableId): Order
    {
        $this->assertOpen($order);

        return DB::transaction(function () use ($order, $tableId) {
            $table = DiningTable::whereKey($tableId)->where('active', true)->lockForUpdate()->first();

            if (!$table) {
                throw ValidationException::withMessages(['dining_table_id' => 'Mesa no válida.']);
            }
            if (Order::open()->where('dining_table_id', $table->id)->whereKeyNot($order->id)->exists()) {
                throw ValidationException::withMessages(['dining_table_id' => "La mesa {$table->name} está ocupada. Use \"Juntar cuentas\"."]);
            }

            $order->update(['type' => 'dine_in', 'dining_table_id' => $table->id]);

            return $order;
        });
    }

    /** Juntar dos cuentas: los platos de $from pasan a $into y $from se cierra */
    public function merge(Order $from, Order $into, User $user): Order
    {
        $this->assertOpen($from);
        $this->assertOpen($into);

        if ($from->is($into)) {
            throw ValidationException::withMessages(['order' => 'Seleccione otra cuenta.']);
        }
        if ($from->sales()->exists()) {
            throw ValidationException::withMessages(['order' => 'Esa cuenta ya tiene pagos; cóbrela por separado.']);
        }

        DB::transaction(function () use ($from, $into, $user) {
            OrderItem::where('order_id', $from->id)->update(['order_id' => $into->id]);
            KitchenTicket::where('order_id', $from->id)->update(['order_id' => $into->id]);
            $into->update(['guests' => ($into->guests || $from->guests) ? (int) $into->guests + (int) $from->guests : null]);
            $from->update(['status' => 'cancelled', 'cancelled_by' => $user->id, 'cancel_reason' => 'Unida a ' . $into->number, 'closed_at' => now()]);
        });

        return $into->fresh('items');
    }

    /** Cerrar una cuenta sin cobrar (el cliente se fue sin consumir). Solo si no hay nada servido por cobrar. */
    public function cancel(Order $order, string $reason, User $user): void
    {
        $this->assertOpen($order);

        $sent = $order->items()->whereNotIn('status', ['pending', 'cancelled'])->exists();
        if ($sent && !$user->can('orders.cancel')) {
            throw ValidationException::withMessages(['order' => 'La cuenta tiene platos enviados. Pida a un supervisor que la anule.']);
        }
        if ($order->sales()->exists()) {
            throw ValidationException::withMessages(['order' => 'La cuenta ya tiene pagos: cobre lo que falta.']);
        }

        DB::transaction(function () use ($order, $reason, $user) {
            $order->items()->where('status', 'pending')->delete();
            $order->items()->where('status', '!=', 'cancelled')->update(['status' => 'cancelled', 'cancelled_at' => now(), 'cancelled_by' => $user->id, 'cancel_reason' => $reason]);
            $order->tickets()->whereNull('completed_at')->update(['completed_at' => now()]);
            $order->update(['status' => 'cancelled', 'cancelled_by' => $user->id, 'cancel_reason' => $reason, 'closed_at' => now()]);
        });

        ActivityLog::record('order.cancelled', "Anuló la cuenta {$order->label}. Motivo: {$reason}", $order);
    }

    private function assertOpen(Order $order): void
    {
        if ($order->status !== 'open') {
            throw ValidationException::withMessages(['order' => 'La cuenta ya está cerrada.']);
        }
    }

    private function clean(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : mb_substr($value, 0, 255);
    }
}
