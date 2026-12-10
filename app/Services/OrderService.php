<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\DiningTable;
use App\Models\KitchenTicket;
use App\Models\Modifier;
use App\Models\Order;
use App\Models\OrderGuest;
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
                if ($table->openOrder()->exists() || Order::open()->where('dining_table_id', $table->id)->exists()) {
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
                'guests' => $type === 'dine_in' ? max(1, (int) ($data['guests'] ?? 1)) : (isset($data['guests']) ? max(1, (int) $data['guests']) : null),
                'customer_name' => $this->clean($data['customer_name'] ?? null),
                'customer_phone' => $this->clean($data['customer_phone'] ?? null),
                'delivery_address' => $this->clean($data['delivery_address'] ?? null),
                'notes' => $this->clean($data['notes'] ?? null),
            ]);
            $order->update(['number' => 'P-' . str_pad((string) $order->id, 6, '0', STR_PAD_LEFT)]);

            if ($table) {
                DiningTable::whereKey($table->id)->update(['active_order_id' => $order->id]);
                $order->diningTables()->attach($table->id);

                if (($data['billing_mode'] ?? 'complete') === 'split') {
                    $guestNames = array_values((array) ($data['guest_names'] ?? []));
                    for ($position = 1; $position <= (int) $order->guests; $position++) {
                        OrderGuest::create([
                            'order_id' => $order->id,
                            'position' => $position,
                            'name' => $this->clean($guestNames[$position - 1] ?? null) ?? 'Cliente ' . $position,
                        ]);
                    }
                }
            }

            return $order;
        });
    }

    /**
     * Agrega platos al pedido (quedan sin enviar hasta send()).
     *
     * @param  array<int, array{product_id:int, quantity:float, modifier_ids?:int[], notes?:string, guest_id?:int|null}>  $items
     */
    public function addItems(Order $order, array $items, User $user): Order
    {
        if ($items === []) {
            throw ValidationException::withMessages(['items' => 'No hay productos para agregar.']);
        }

        DB::transaction(function () use ($order, $items, $user) {
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $this->assertOpen($order);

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
                $guestValue = $row['guest_id'] ?? null;
                $guestId = $guestValue !== null && $guestValue !== '' && $guestValue !== 'shared' ? (int) $guestValue : null;

                if ($guestId !== null && !$order->orderGuests()->whereKey($guestId)->exists()) {
                    throw ValidationException::withMessages(["items.$i.guest_id" => 'Seleccione un cliente de esta cuenta.']);
                }

                OrderItem::create([
                    'order_id' => $order->id,
                    'guest_id' => $guestId,
                    'product_id' => $product->id,
                    'description' => $product->name,
                    'modifiers' => $modifiers ?: null,
                    'notes' => $this->clean($row['notes'] ?? null),
                    'quantity' => $quantity,
                    'unit_price' => round((float) $product->sale_price + collect($modifiers)->sum('price'), 2),
                    'tax_rate' => $product->tax_rate,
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

    public function alertWaiter(OrderItem $item, string $type, ?string $note, User $user): OrderItem
    {
        return DB::transaction(function () use ($item, $type, $note, $user) {
            $item = OrderItem::whereKey($item->id)->lockForUpdate()->firstOrFail();
            $this->assertOpen($item->order);

            if (! array_key_exists($type, OrderItem::KITCHEN_ALERT_TYPES)) {
                throw ValidationException::withMessages(['alert_type' => 'Seleccione un tipo de aviso válido.']);
            }
            if (! in_array($item->status, ['sent', 'preparing'], true) || $item->station === 'none') {
                throw ValidationException::withMessages(['item' => 'Solo se puede avisar sobre un artículo que cocina esté preparando.']);
            }

            $item->update([
                'kitchen_alert_type' => $type,
                'kitchen_alert_note' => $this->clean($note ?? ''),
                'kitchen_alerted_at' => now(),
                'kitchen_alerted_by' => $user->id,
                'kitchen_alert_acknowledged_at' => null,
                'kitchen_alert_acknowledged_by' => null,
            ]);

            return $item->fresh();
        });
    }

    public function acknowledgeKitchenAlert(OrderItem $item, User $user): OrderItem
    {
        return DB::transaction(function () use ($item, $user) {
            $item = OrderItem::whereKey($item->id)->lockForUpdate()->firstOrFail();
            $this->assertOpen($item->order);

            if (blank($item->kitchen_alert_type) || $item->status === 'cancelled') {
                throw ValidationException::withMessages(['item' => 'Este artículo no tiene un aviso de cocina.']);
            }

            if (! $item->kitchen_alert_acknowledged_at) {
                $item->update([
                    'kitchen_alert_acknowledged_at' => now(),
                    'kitchen_alert_acknowledged_by' => $user->id,
                ]);
            }

            return $item->fresh();
        });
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

    /** Retira un plato pendiente o anula uno enviado que cocina todavía no empieza. */
    public function cancelItem(OrderItem $item, ?string $reason, User $user): void
    {
        DB::transaction(function () use ($item, $reason, $user) {
            $item = OrderItem::whereKey($item->id)->lockForUpdate()->firstOrFail();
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

            $waiterCanCancelWhileWaiting = $item->status === 'sent' && $user->can('orders.take');
            if (! $user->can('orders.cancel') && ! $waiterCanCancelWhileWaiting) {
                throw ValidationException::withMessages(['item' => 'Cocina ya comenzó a preparar el plato. Pida a un supervisor que lo anule.']);
            }
            if (blank($reason)) {
                throw ValidationException::withMessages(['reason' => 'Escriba el motivo de la anulación.']);
            }

            $item->update(['status' => 'cancelled', 'cancelled_at' => now(), 'cancelled_by' => $user->id, 'cancel_reason' => $this->clean($reason)]);
            $this->refreshTicket($item->kitchen_ticket_id);

            ActivityLog::record('order.item_cancelled', "Anuló {$item->quantity} x {$item->full_description} de {$item->order->label}. Motivo: {$reason}", $item->order);
        });
    }

    /** Pasar la cuenta a otra mesa libre */
    public function moveToTable(Order $order, int $tableId): Order
    {
        return DB::transaction(function () use ($order, $tableId) {
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $this->assertOpen($order);
            $table = DiningTable::whereKey($tableId)->where('active', true)->lockForUpdate()->first();

            if (!$table) {
                throw ValidationException::withMessages(['dining_table_id' => 'Mesa no válida.']);
            }
            if (($table->openOrder()->exists() && $table->active_order_id !== $order->id)
                || Order::open()->where('dining_table_id', $table->id)->whereKeyNot($order->id)->exists()) {
                throw ValidationException::withMessages(['dining_table_id' => "La mesa {$table->name} está ocupada. Use \"Juntar cuentas\"."]);
            }

            DiningTable::where('active_order_id', $order->id)->update(['active_order_id' => null]);
            $order->diningTables()->sync([$table->id]);
            $order->update(['type' => 'dine_in', 'dining_table_id' => $table->id]);
            DiningTable::whereKey($table->id)->update(['active_order_id' => $order->id]);

            return $order;
        });
    }

    /** Juntar dos cuentas: los platos de $from pasan a $into y $from se cierra */
    public function merge(Order $from, Order $into, User $user): Order
    {
        if ($from->id === $into->id) {
            throw ValidationException::withMessages(['order' => 'Seleccione otra cuenta.']);
        }

        DB::transaction(function () use ($from, $into, $user) {
            $lockedOrders = Order::whereIn('id', [$from->id, $into->id])
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            $source = $lockedOrders->get($from->id);
            $destination = $lockedOrders->get($into->id);

            if (!$source || !$destination) {
                throw ValidationException::withMessages(['order' => 'No se encontró una de las cuentas.']);
            }
            $this->assertOpen($source);
            $this->assertOpen($destination);

            if ($source->type !== 'dine_in' || $destination->type !== 'dine_in') {
                throw ValidationException::withMessages(['order' => 'Solo se pueden unir cuentas de mesas.']);
            }
            if ($source->sales()->exists()) {
                throw ValidationException::withMessages(['order' => 'Esa cuenta ya tiene pagos; cóbrela por separado.']);
            }

            $sourceTableIds = $source->diningTables()->pluck('dining_tables.id');

            if ($sourceTableIds->isEmpty() && $source->dining_table_id) {
                $sourceTableIds->push($source->dining_table_id);
            }

            $nextGuestPosition = ((int) $destination->orderGuests()->max('position')) + 1;
            foreach ($source->orderGuests()->orderBy('position')->lockForUpdate()->get() as $guest) {
                $guest->update([
                    'order_id' => $destination->id,
                    'position' => $nextGuestPosition++,
                ]);
            }

            $destination->diningTables()->syncWithoutDetaching($sourceTableIds->all());
            DiningTable::whereIn('id', $sourceTableIds)->update(['active_order_id' => $destination->id]);

            OrderItem::where('order_id', $source->id)->update(['order_id' => $destination->id]);
            KitchenTicket::where('order_id', $source->id)->update(['order_id' => $destination->id]);
            $destination->update(['guests' => ($destination->guests || $source->guests) ? (int) $destination->guests + (int) $source->guests : null]);
            $source->update(['status' => 'cancelled', 'cancelled_by' => $user->id, 'cancel_reason' => 'Unida a ' . $destination->number, 'closed_at' => now()]);
        });

        return $into->fresh(['items', 'diningTables']);
    }

    public function reassignWaiter(Order $order, User $waiter, User $actor, string $reason): Order
    {
        if (!$actor->hasRole('Administrador')) {
            throw new \Illuminate\Auth\Access\AuthorizationException();
        }

        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Indique el motivo del cambio de mesero.']);
        }

        return DB::transaction(function () use ($order, $waiter, $reason) {
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($order->status !== 'open') {
                throw ValidationException::withMessages(['order' => 'Solo se puede cambiar el mesero de una cuenta abierta.']);
            }

            $nextWaiter = User::permission('orders.take')
                ->where('active', true)
                ->whereKey($waiter->id)
                ->lockForUpdate()
                ->first();

            if (!$nextWaiter) {
                throw ValidationException::withMessages(['waiter_id' => 'Seleccione un usuario activo que pueda tomar pedidos.']);
            }
            if ((int) $order->waiter_id === (int) $nextWaiter->id) {
                throw ValidationException::withMessages(['waiter_id' => 'Ese usuario ya está atendiendo esta cuenta.']);
            }

            $previousWaiter = $order->waiter;
            $order->update(['waiter_id' => $nextWaiter->id]);
            ActivityLog::record(
                'order.waiter_reassigned',
                "Reasignó la cuenta {$order->number} de " . ($previousWaiter?->name ?? 'Sin asignar')
                    . " a {$nextWaiter->name}. Motivo: {$reason}",
                $order
            );

            return $order->fresh('waiter');
        });
    }

    /** Cierra una cuenta sin cobrar únicamente cuando ya no tiene artículos activos. */
    public function cancel(Order $order, string $reason, User $user): void
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Indique el motivo del cierre de la cuenta.']);
        }

        DB::transaction(function () use ($order, $reason, $user) {
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $this->assertOpen($order);

            if ($order->items()->where('status', '!=', 'cancelled')->exists()) {
                throw ValidationException::withMessages(['order' => 'No se puede cerrar una cuenta con artículos. Retire o anule los productos antes de continuar.']);
            }
            if ($order->sales()->exists()) {
                throw ValidationException::withMessages(['order' => 'La cuenta ya tiene pagos: cobre lo que falta.']);
            }

            $order->tickets()->whereNull('completed_at')->update(['completed_at' => now()]);
            DiningTable::where('active_order_id', $order->id)->update(['active_order_id' => null]);
            $order->update(['status' => 'cancelled', 'cancelled_by' => $user->id, 'cancel_reason' => $reason, 'closed_at' => now()]);
            ActivityLog::record('order.cancelled', "Anuló la cuenta {$order->label}. Motivo: {$reason}", $order);
        });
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
