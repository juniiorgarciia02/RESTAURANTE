<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\CashSession;
use App\Models\CompanySetting;
use App\Models\ActivityLog;
use App\Models\DiningArea;
use App\Models\DiningTable;
use App\Models\InventoryMovement;
use App\Models\KitchenTicket;
use App\Models\ModifierGroup;
use App\Models\NcfSequence;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Sale;
use App\Models\User;
use App\Services\Ecf\Dgii\XmlSigner;
use App\Services\Ecf\Dgii\XsdDocument;
use App\Services\Ecf\EcfPayloadBuilder;
use App\Services\OrderBillingService;
use App\Services\OrderService;
use App\Services\SaleService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Flujo del restaurante: mesa -> pedido con modificadores -> comandas a cocina y bar ->
 * cobro dividido con propina legal -> inventario por recetas.
 */
class RestaurantOrderTest extends TestCase
{
    use RefreshDatabase;

    private User $waiter;
    private User $cashier;
    private User $supervisor;
    private CashSession $session;
    private DiningTable $table;
    private Product $churrasco;
    private Product $beer;
    private Product $water;
    private Product $beef;
    private Product $cheese;
    private ModifierGroup $doneness;
    private ModifierGroup $extras;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        CompanySetting::create(['name' => 'Restaurante Prueba', 'rnc' => '131000001', 'ncf_enabled' => true, 'address' => 'Calle 1 #2, Santo Domingo',
            'inventory_mode' => 'recipes', 'service_charge_rate' => 10, 'allow_negative_stock' => true]);
        foreach (['B01', 'B02', 'E31', 'E32'] as $type) {
            NcfSequence::create(['ncf_type' => $type, 'range_from' => 1, 'range_to' => 100, 'next_number' => 1, 'expiration_date' => now()->addYear(), 'active' => true]);
        }

        foreach (['waiter' => 'Mesero', 'cashier' => 'Cajero', 'supervisor' => 'Supervisor'] as $prop => $role) {
            $this->{$prop} = User::factory()->create();
            $this->{$prop}->assignRole($role);
        }

        $this->session = CashSession::create(['cash_register_id' => CashRegister::create(['name' => 'Caja 1', 'code' => 'C01'])->id,
            'opened_by' => $this->cashier->id, 'opening_balance' => 1000, 'status' => 'open', 'opened_at' => now()]);

        $this->table = DiningTable::create(['dining_area_id' => DiningArea::create(['name' => 'Salón'])->id, 'name' => '4']);

        $food = ProductCategory::create(['name' => 'Carnes', 'station' => 'kitchen']);
        $drinks = ProductCategory::create(['name' => 'Cervezas', 'station' => 'bar']);
        $supplies = ProductCategory::create(['name' => 'Insumos', 'station' => 'none']);

        $this->beef = Product::create(['category_id' => $supplies->id, 'name' => 'Carne de res', 'kind' => 'ingredient', 'unit' => 'lb', 'sale_price' => 0, 'stock' => 20]);
        $this->cheese = Product::create(['category_id' => $supplies->id, 'name' => 'Queso', 'kind' => 'ingredient', 'unit' => 'lb', 'sale_price' => 0, 'stock' => 5]);
        $this->churrasco = Product::create(['category_id' => $food->id, 'name' => 'Churrasco', 'kind' => 'dish', 'sale_price' => 590, 'tax_rate' => 18]);
        $this->churrasco->recipeItems()->create(['ingredient_id' => $this->beef->id, 'quantity' => 0.5]);
        $this->beer = Product::create(['category_id' => $drinks->id, 'name' => 'Cerveza', 'kind' => 'direct', 'sale_price' => 150, 'tax_rate' => 18, 'stock' => 24]);
        $this->water = Product::create(['category_id' => $drinks->id, 'name' => 'Agua', 'kind' => 'direct', 'station' => 'none', 'sale_price' => 50, 'tax_rate' => 18, 'stock' => 24]);

        $this->doneness = ModifierGroup::create(['name' => 'Término', 'min_select' => 1, 'max_select' => 1]);
        $this->doneness->modifiers()->createMany([['name' => 'Medio'], ['name' => 'Bien cocido']]);
        $this->extras = ModifierGroup::create(['name' => 'Extras', 'min_select' => 0, 'max_select' => 0]);
        $this->extras->modifiers()->create(['name' => 'Queso extra', 'price' => 50, 'ingredient_id' => $this->cheese->id, 'ingredient_quantity' => 0.1]);
        $this->churrasco->modifierGroups()->attach([$this->doneness->id => ['sort' => 1], $this->extras->id => ['sort' => 2]]);
    }

    private function orders(): OrderService
    {
        return app(OrderService::class);
    }

    private function billing(): OrderBillingService
    {
        return app(OrderBillingService::class);
    }

    private function openTableWithFood(): Order
    {
        $order = $this->orders()->open([
            'type' => 'dine_in',
            'dining_table_id' => $this->table->id,
            'guests' => 2,
            'billing_mode' => 'split',
        ], $this->waiter);

        return $this->orders()->addItems($order, [
            ['product_id' => $this->churrasco->id, 'quantity' => 2, 'notes' => 'sin sal',
                'modifier_ids' => [$this->doneness->modifiers[0]->id, $this->extras->modifiers[0]->id]],
            ['product_id' => $this->beer->id, 'quantity' => 3],
            ['product_id' => $this->water->id, 'quantity' => 1],
        ], $this->waiter);
    }

    public function test_full_flow_with_split_bill_tip_and_recipe_inventory(): void
    {
        $order = $this->openTableWithFood();

        // La mesa ya está ocupada
        $this->expectValidation(fn () => $this->orders()->open(['type' => 'dine_in', 'dining_table_id' => $this->table->id], $this->waiter), 'ya tiene una cuenta abierta');

        // El churrasco lleva el queso extra en el precio
        $churrasco = $order->items->firstWhere('product_id', $this->churrasco->id);
        $this->assertSame('640.00', $churrasco->unit_price);
        $this->assertSame('CHURRASCO · Medio, Queso extra', $churrasco->full_description);
        $this->assertSame(3.0 * 150 + 2 * 640 + 50, $order->fresh()->pending_total);

        // Enviar: una comanda a cocina y otra al bar; el agua no pasa por estación
        $tickets = $this->orders()->send($order, $this->waiter);
        $this->assertEqualsCanonicalizing(['kitchen', 'bar'], $tickets->pluck('station')->all());
        $this->assertSame('ready', $order->items()->where('product_id', $this->water->id)->value('status'));
        $this->expectValidation(fn () => $this->orders()->send($order, $this->waiter), 'No hay nada nuevo');

        // Cocina marca la comanda lista
        $kitchen = KitchenTicket::where('station', 'kitchen')->first();
        $this->orders()->completeTicket($kitchen);
        $this->assertNotNull($kitchen->fresh()->completed_at);
        $this->assertSame('ready', $churrasco->fresh()->status);

        // Cuenta dividida: primero una cerveza. Propina = 10% del subtotal sin ITBIS
        $beerItem = $order->items->firstWhere('product_id', $this->beer->id);
        $preview = $this->billing()->preview($order->fresh(), [['order_item_id' => $beerItem->id, 'quantity' => 1]]);
        $this->assertSame(127.12, $preview['subtotal']);
        $this->assertSame(12.71, $preview['service_charge']);
        $this->assertSame(162.71, $preview['total']);

        $first = $this->billing()->bill($order, [
            'lines' => [['order_item_id' => $beerItem->id, 'quantity' => 1]],
            'ncf_type' => 'B02',
            'payments' => [['method' => 'cash', 'amount' => 200]],
        ], $this->session, $this->cashier);

        $this->assertSame('12.71', $first->service_charge);
        $this->assertSame('162.71', $first->total);
        $this->assertSame('37.29', $first->change_amount);
        $this->assertSame($order->id, $first->order_id);
        $this->assertSame($this->waiter->id, $first->waiter_id);
        $this->assertSame('open', $order->fresh()->status);

        // No se puede cobrar más de lo que queda
        $this->expectValidation(fn () => $this->billing()->bill($order, [
            'lines' => [['order_item_id' => $beerItem->id, 'quantity' => 3]], 'ncf_type' => 'B02', 'payments' => [['method' => 'cash', 'amount' => 999]],
        ], $this->session, $this->cashier), 'solo quedan 2');

        // El resto: la cuenta se cierra y la mesa queda libre
        $rest = $this->billing()->preview($order->fresh());
        $second = $this->billing()->bill($order, ['ncf_type' => 'B02', 'payments' => [['method' => 'card', 'amount' => $rest['total']]]], $this->session, $this->cashier);
        $this->assertSame(number_format($rest['total'], 2, '.', ''), $second->total);
        $this->assertSame('closed', $order->fresh()->status);
        $this->assertSame('CHURRASCO · Medio, Queso extra', $second->items->firstWhere('product_id', $this->churrasco->id)->description);

        // Inventario por recetas: carne 2 x 0.5 lb, queso 2 x 0.1 lb, cervezas y agua por unidad
        $this->assertSame('19.0000', $this->beef->fresh()->stock);
        $this->assertSame('4.8000', $this->cheese->fresh()->stock);
        $this->assertSame('21.0000', $this->beer->fresh()->stock);
        $this->assertSame('23.0000', $this->water->fresh()->stock);
        $this->assertSame('0.0000', $this->churrasco->fresh()->stock); // el plato no lleva existencia propia

        // Anular la primera factura: la cerveza vuelve al inventario y a la cuenta (que se reabre)
        app(SaleService::class)->void($first->fresh(), 'Error de caja', $this->supervisor);
        $this->assertSame('22.0000', $this->beer->fresh()->stock);
        $this->assertSame('open', $order->fresh()->status);
        $this->assertSame(1.0, $beerItem->fresh()->pending_quantity);
    }

    public function test_required_modifiers_and_cancelling_sent_items(): void
    {
        $order = $this->orders()->open(['type' => 'dine_in', 'dining_table_id' => $this->table->id], $this->waiter);

        $this->expectValidation(fn () => $this->orders()->addItems($order, [['product_id' => $this->churrasco->id, 'quantity' => 1]], $this->waiter), 'elija Término');
        $this->expectValidation(fn () => $this->orders()->addItems($order, [['product_id' => $this->churrasco->id, 'quantity' => 1,
            'modifier_ids' => $this->doneness->modifiers->pluck('id')->all()]], $this->waiter), 'hasta 1');
        $this->expectValidation(fn () => $this->orders()->addItems($order, [['product_id' => $this->beef->id, 'quantity' => 1]], $this->waiter), 'no disponible');

        $order = $this->orders()->addItems($order, [['product_id' => $this->beer->id, 'quantity' => 2]], $this->waiter);
        $item = $order->items->first();

        // Sin enviar se borra sin preguntar
        $this->orders()->cancelItem($item, null, $this->waiter);
        $this->assertSame(0, $order->items()->count());

        $order = $this->orders()->addItems($order, [['product_id' => $this->beer->id, 'quantity' => 2]], $this->waiter);
        $order = $this->orders()->addItems($order, [['product_id' => $this->beer->id, 'quantity' => 1]], $this->waiter);
        $this->orders()->send($order, $this->waiter);
        [$waitingItem, $preparingItem] = $order->fresh('items')->items->all();

        // El mesero puede retirar un artículo aún en espera si explica el motivo.
        $this->expectValidation(fn () => $this->orders()->cancelItem($waitingItem, '', $this->waiter), 'motivo');
        $this->orders()->cancelItem($waitingItem, 'No hay cerveza disponible', $this->waiter);
        $this->assertSame('cancelled', $waitingItem->fresh()->status);
        $this->assertSame('No hay cerveza disponible', $waitingItem->fresh()->cancel_reason);
        $this->assertNull($waitingItem->fresh()->ticket->completed_at);

        // Si cocina ya empezó a prepararlo, se mantiene el control del supervisor.
        $this->orders()->setItemStatus($preparingItem, 'preparing');
        $this->expectValidation(fn () => $this->orders()->cancelItem($preparingItem, 'no la quiso', $this->waiter), 'supervisor');
        $this->expectValidation(fn () => $this->orders()->cancelItem($preparingItem, '', $this->supervisor), 'motivo');
        $this->orders()->cancelItem($preparingItem, 'Se equivocó de cerveza', $this->supervisor);
        $this->assertSame('cancelled', $preparingItem->fresh()->status);
        $this->assertNotNull($preparingItem->fresh()->ticket->completed_at);
        $this->assertSame(2, ActivityLog::where('action', 'order.item_cancelled')->count());
        $this->expectValidation(fn () => $this->billing()->preview($order->fresh()), 'No hay nada');
    }

    public function test_waiter_can_use_the_restaurant_order_screen(): void
    {
        $this->actingAs($this->waiter)
            ->get(route('restaurant.orders.index'))
            ->assertOk()
            ->assertSee('Pedidos')
            ->assertSee('id="add-order-guest"', false)
            ->assertSee('Forma de Pago')
            ->assertSee('Cuenta completa')
            ->assertSee('Cuenta dividida')
            ->assertDontSee('order-guest-name')
            ->assertSee('name="guest_names"', false);

        $response = $this->post(route('restaurant.orders.store'), [
            'type' => 'dine_in',
            'dining_table_id' => $this->table->id,
            'guests' => 2,
            'billing_mode' => 'split',
        ]);

        $order = Order::latest('id')->first();
        $response->assertRedirect(route('restaurant.orders.show', $order));

        $show = $this->get(route('restaurant.orders.show', $order))
            ->assertOk()
            ->assertSee('data-menu-category="menu-category-0"', false)
            ->assertSee('CARNES')
            ->assertSee('menu-category-panel', false)
            ->assertSee('Agregar productos a:')
            ->assertDontSee('Cliente que consume')
            ->assertSee('class="active-order-guest"', false)
            ->assertSee('data-order-guest-id="shared"', false)
            ->assertSee('class="text-right order-actions ml-auto"', false)
            ->assertSee('d-flex flex-wrap justify-content-end', false)
            ->assertSee('min="1" max="999"', false)
            ->assertSee('step="1"', false);
        $closePosition = strpos($show->getContent(), 'Cerrar sin cobrar');
        $sendPosition = strpos($show->getContent(), 'Enviar comanda');
        $this->assertNotFalse($closePosition);
        $this->assertNotFalse($sendPosition);
        $this->assertLessThan($sendPosition, $closePosition);
        $quantityPosition = strpos($show->getContent(), 'id="order-quantity-' . $this->churrasco->id . '"');
        $notesPosition = strpos($show->getContent(), 'id="order-notes-' . $this->churrasco->id . '"');
        $this->assertNotFalse($quantityPosition);
        $this->assertNotFalse($notesPosition);
        $this->assertLessThan($notesPosition, $quantityPosition);

        $response = $this->post(route('restaurant.orders.items.store', $order), [
            'product_id' => $this->churrasco->id,
            'quantity' => 1,
            'guest_id' => $order->orderGuests->first()->id,
            'modifier_ids' => [$this->doneness->id => [$this->doneness->modifiers[0]->id]],
        ]);
        $response->assertRedirect(route('restaurant.orders.show', $order));
        $this->assertSame(1, $order->fresh()->items()->count());
        $this->assertSame('Medio', $order->fresh()->items->first()->modifiers[0]['name']);

        $item = $order->fresh('items')->items->first();
        $this->get(route('restaurant.orders.show', $order))
            ->assertOk()
            ->assertSee('Quitar');
        $this->delete(route('restaurant.orders.items.destroy', [$order, $item]))
            ->assertRedirect(route('restaurant.orders.show', $order));
        $this->assertDatabaseMissing('order_items', ['id' => $item->id]);

        $this->post(route('restaurant.orders.items.store', $order), [
            'product_id' => $this->churrasco->id,
            'quantity' => 1,
            'guest_id' => $order->orderGuests->first()->id,
            'modifier_ids' => [$this->doneness->id => [$this->doneness->modifiers[0]->id]],
        ])->assertRedirect(route('restaurant.orders.show', $order));

        $this->post(route('restaurant.orders.send', $order))
            ->assertRedirect(route('restaurant.orders.show', $order));
        $sentItem = $order->fresh('items')->items->first();
        $this->assertSame('sent', $sentItem->status);
        $this->get(route('restaurant.orders.show', $order))
            ->assertOk()
            ->assertSee('Motivo: no disponible o cambio de producto');

        $this->from(route('restaurant.orders.show', $order))
            ->delete(route('restaurant.orders.items.destroy', [$order, $sentItem]))
            ->assertRedirect(route('restaurant.orders.show', $order))
            ->assertSessionHasErrors('reason');
        $this->assertSame('sent', $sentItem->fresh()->status);

        $this->from(route('restaurant.orders.show', $order))
            ->delete(route('restaurant.orders.items.destroy', [$order, $sentItem]), [
            'reason' => 'No está disponible, ofrecer otra opción',
            ])->assertRedirect(route('restaurant.orders.show', $order));
        $this->assertDatabaseHas('order_items', [
            'id' => $sentItem->id,
            'status' => 'cancelled',
            'cancelled_by' => $this->waiter->id,
            'cancel_reason' => 'No está disponible, ofrecer otra opción',
        ]);
    }

    public function test_full_or_split_billing_mode_controls_automatic_guest_creation(): void
    {
        $this->actingAs($this->waiter)
            ->get(route('restaurant.orders.index'))
            ->assertOk()
            ->assertSee('Forma de Pago')
            ->assertSee('Cuenta completa')
            ->assertSee('Cuenta dividida')
            ->assertDontSee('order-guest-name');

        $this->post(route('restaurant.orders.store'), [
            'type' => 'dine_in',
            'dining_table_id' => $this->table->id,
            'guests' => 3,
            'billing_mode' => 'complete',
        ])->assertRedirect();

        $completeOrder = Order::latest('id')->firstOrFail();
        $this->assertSame(3, $completeOrder->guests);
        $this->assertSame(0, $completeOrder->orderGuests()->count());

        $this->post(route('restaurant.orders.items.store', $completeOrder), [
            'product_id' => $this->water->id,
            'quantity' => 1,
        ])->assertRedirect(route('restaurant.orders.show', $completeOrder))
            ->assertSessionDoesntHaveErrors();
        $this->assertNull($completeOrder->items()->firstOrFail()->guest_id);

        $this->get(route('restaurant.orders.show', $completeOrder))
            ->assertOk()
            ->assertDontSee('Agregar productos a:')
            ->assertDontSee('class="active-order-guest"', false);
        $this->actingAs($this->cashier)
            ->get(route('restaurant.cashier.show', $completeOrder))
            ->assertOk()
            ->assertDontSee('Cobrar a un cliente');

        $otherTable = DiningTable::create(['dining_area_id' => $this->table->dining_area_id, 'name' => '7']);
        $this->actingAs($this->waiter)->post(route('restaurant.orders.store'), [
            'type' => 'dine_in',
            'dining_table_id' => $otherTable->id,
            'guests' => 3,
            'billing_mode' => 'split',
        ])->assertRedirect();

        $splitOrder = Order::latest('id')->firstOrFail();
        $this->assertSame(['Cliente 1', 'Cliente 2', 'Cliente 3'], $splitOrder->orderGuests()->pluck('name')->all());
    }

    public function test_waiter_can_close_an_accidentally_opened_order_and_release_its_table(): void
    {
        $order = $this->orders()->open([
            'type' => 'dine_in',
            'dining_table_id' => $this->table->id,
        ], $this->waiter);
        $reason = 'Cliente cambió de mesa';

        $this->actingAs($this->waiter)
            ->get(route('restaurant.orders.show', $order))
            ->assertOk()
            ->assertSee('Cerrar sin cobrar')
            ->assertSee('cancelOrderModal')
            ->assertSee('la mesa quedará disponible para abrir otra');

        $this->post(route('restaurant.orders.cancel', $order), ['reason' => $reason])
            ->assertRedirect(route('restaurant.orders.index'));

        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame($this->waiter->id, $order->fresh()->cancelled_by);
        $this->assertSame($reason, $order->fresh()->cancel_reason);
        $this->assertNull($this->table->fresh()->active_order_id);
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $this->waiter->id,
            'action' => 'order.cancelled',
            'subject_type' => Order::class,
            'subject_id' => $order->id,
        ]);

        $replacement = $this->orders()->open([
            'type' => 'dine_in',
            'dining_table_id' => $this->table->id,
        ], $this->waiter);
        $this->assertSame('open', $replacement->status);
    }

    public function test_waiter_cannot_close_an_order_while_it_has_items(): void
    {
        $order = $this->orders()->open([
            'type' => 'dine_in',
            'dining_table_id' => $this->table->id,
        ], $this->waiter);
        $this->orders()->addItems($order, [
            ['product_id' => $this->churrasco->id, 'quantity' => 1, 'modifier_ids' => [$this->doneness->modifiers[0]->id]],
        ], $this->waiter);

        $this->actingAs($this->waiter)
            ->get(route('restaurant.orders.show', $order))
            ->assertOk()
            ->assertSee('Cerrar sin cobrar')
            ->assertDontSee('cancelOrderModal');
        $this->from(route('restaurant.orders.show', $order))
            ->post(route('restaurant.orders.cancel', $order), ['reason' => 'Cliente cambió de mesa'])
            ->assertRedirect(route('restaurant.orders.show', $order))
            ->assertSessionHasErrors('order');
        $this->assertSame('open', $order->fresh()->status);
        $this->assertSame('pending', $order->items()->first()->status);
        $this->assertSame($order->id, $this->table->fresh()->active_order_id);

        $this->orders()->send($order, $this->waiter);

        $this->actingAs($this->waiter)
            ->from(route('restaurant.orders.show', $order))
            ->post(route('restaurant.orders.cancel', $order), ['reason' => 'Cliente cambió de mesa'])
            ->assertRedirect(route('restaurant.orders.show', $order))
            ->assertSessionHasErrors('order');

        $this->assertSame('open', $order->fresh()->status);
        $this->assertSame('sent', $order->items()->first()->status);
        $this->assertSame($order->id, $this->table->fresh()->active_order_id);
    }

    public function test_orders_are_private_to_the_assigned_waiter_and_admin_can_reassign_with_audit(): void
    {
        $order = $this->orders()->open([
            'type' => 'dine_in',
            'dining_table_id' => $this->table->id,
        ], $this->waiter);
        $this->orders()->addItems($order, [['product_id' => $this->water->id, 'quantity' => 1]], $this->waiter);

        $nextWaiter = User::factory()->create();
        $nextWaiter->assignRole('Mesero');
        $admin = User::factory()->create();
        $admin->assignRole('Administrador');

        $this->actingAs($nextWaiter)
            ->get(route('restaurant.orders.show', $order))
            ->assertForbidden();
        $this->post(route('restaurant.orders.items.store', $order), [
            'product_id' => $this->beer->id,
            'quantity' => 1,
        ])->assertForbidden();
        $this->get(route('restaurant.orders.index'))
            ->assertOk()
            ->assertSee('Atiende: ' . $this->waiter->name)
            ->assertDontSee('AGUA');

        $this->actingAs($this->supervisor)
            ->get(route('restaurant.orders.show', $order))
            ->assertForbidden();
        $this->actingAs($admin)
            ->get(route('restaurant.orders.show', $order))
            ->assertOk()
            ->assertSee('Cambiar mesero responsable');

        $reason = 'El mesero tuvo que retirarse por una emergencia';
        $this->actingAs($nextWaiter)
            ->patch(route('restaurant.orders.waiter.update', $order), [
                'waiter_id' => $nextWaiter->id,
                'reason' => $reason,
            ])
            ->assertForbidden();
        $this->actingAs($admin)
            ->patch(route('restaurant.orders.waiter.update', $order), [
                'waiter_id' => $nextWaiter->id,
                'reason' => $reason,
            ])
            ->assertRedirect(route('restaurant.orders.show', $order));

        $this->assertSame($nextWaiter->id, $order->fresh()->waiter_id);
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $admin->id,
            'action' => 'order.waiter_reassigned',
            'subject_type' => Order::class,
            'subject_id' => $order->id,
            'description' => "Reasignó la cuenta {$order->number} de {$this->waiter->name} a {$nextWaiter->name}. Motivo: {$reason}",
        ]);

        $this->actingAs($admin)
            ->get(route('restaurant.orders.show', $order))
            ->assertOk()
            ->assertSee('Historial de cambio de mesero')
            ->assertSee($admin->name)
            ->assertSee($this->waiter->name)
            ->assertSee($nextWaiter->name)
            ->assertSee($reason);
        $this->actingAs($this->waiter)
            ->get(route('restaurant.orders.show', $order))
            ->assertForbidden();
        $this->actingAs($nextWaiter)
            ->get(route('restaurant.orders.show', $order))
            ->assertOk()
            ->assertSee('AGUA');
    }

    public function test_kitchen_and_cashier_screens_use_the_restaurant_permissions(): void
    {
        $order = $this->orders()->open(['type' => 'dine_in', 'dining_table_id' => $this->table->id], $this->waiter);
        $this->orders()->addItems($order, [['product_id' => $this->beer->id, 'quantity' => 1]], $this->waiter);
        $this->orders()->send($order, $this->waiter);

        $this->actingAs($this->supervisor)
            ->get(route('restaurant.kitchen.index', ['station' => 'bar']))
            ->assertOk()
            ->assertSee('Bar')
            ->assertSee('Comanda #')
            ->assertSee('Mesa 4')
            ->assertSee('Imprimir esta comanda');

        $this->actingAs($this->cashier)
            ->get(route('restaurant.cashier.index'))
            ->assertOk()
            ->assertSee($order->number);
        $this->get(route('restaurant.cashier.show', $order))
            ->assertOk()
            ->assertSee(route('restaurant.cashier.index'), false)
            ->assertDontSee(route('restaurant.orders.show', $order), false);
    }

    public function test_kitchen_can_alert_the_assigned_waiter_and_waiter_can_acknowledge_it(): void
    {
        $order = $this->openTableWithFood();
        $this->orders()->send($order, $this->waiter);
        $item = $order->fresh('items')->items->firstWhere('product_id', $this->churrasco->id);

        $kitchenUser = User::factory()->create();
        $kitchenUser->assignRole('Cocina');
        $otherWaiter = User::factory()->create();
        $otherWaiter->assignRole('Mesero');

        $this->actingAs($kitchenUser)
            ->get(route('restaurant.kitchen.index', ['station' => 'kitchen']))
            ->assertOk()
            ->assertSee('Avisar al mesero');

        $this->post(route('restaurant.kitchen.items.alert-waiter', $item), [
            'alert_type' => 'unavailable',
            'alert_note' => 'Se terminó el queso extra',
        ])->assertRedirect();
        $this->assertDatabaseHas('order_items', [
            'id' => $item->id,
            'kitchen_alert_type' => 'unavailable',
            'kitchen_alert_note' => 'Se terminó el queso extra',
            'kitchen_alerted_by' => $kitchenUser->id,
            'kitchen_alert_acknowledged_at' => null,
        ]);

        $this->actingAs($this->waiter)
            ->get(route('restaurant.orders.show', $order))
            ->assertOk()
            ->assertSee('No hay este producto o ingrediente')
            ->assertSee('Se terminó el queso extra')
            ->assertSee('Marcar aviso como atendido');
        $this->get(route('restaurant.orders.index'))
            ->assertOk()
            ->assertSee('1 aviso(s) de cocina');
        $this->getJson(route('restaurant.orders.kitchen-alerts'))
            ->assertOk()
            ->assertJsonCount(1, 'alerts')
            ->assertJsonPath('alerts.0.order_label', 'Mesa 4')
            ->assertJsonPath('alerts.0.alert_type', 'unavailable');

        $this->actingAs($otherWaiter)
            ->getJson(route('restaurant.orders.kitchen-alerts'))
            ->assertOk()
            ->assertJsonCount(0, 'alerts');
        $this->patch(route('restaurant.orders.items.kitchen-alert.acknowledge', [$order, $item]))
            ->assertForbidden();

        $this->actingAs($this->waiter)
            ->patch(route('restaurant.orders.items.kitchen-alert.acknowledge', [$order, $item]))
            ->assertRedirect(route('restaurant.orders.show', $order));
        $this->assertDatabaseHas('order_items', [
            'id' => $item->id,
            'kitchen_alert_acknowledged_by' => $this->waiter->id,
        ]);
        $this->getJson(route('restaurant.orders.kitchen-alerts'))
            ->assertOk()
            ->assertJsonCount(0, 'alerts');
    }

    public function test_cashier_rejects_empty_split_and_bills_only_selected_quantities(): void
    {
        $order = $this->openTableWithFood();
        $items = $order->fresh('items')->items;

        $this->actingAs($this->cashier)
            ->from(route('restaurant.cashier.show', $order))
            ->post(route('restaurant.cashier.bill', $order), [
                'payment_method' => 'card',
                'reference' => 'AUTH-001',
                'amount' => 9999,
                'service_charge' => 1,
                'lines' => $items->mapWithKeys(fn (OrderItem $item) => [$item->id => 0])->all(),
            ])
            ->assertRedirect(route('restaurant.cashier.show', $order))
            ->assertSessionHasErrors('lines');
        $this->assertSame(0, Sale::count());

        $beer = $items->firstWhere('product_id', $this->beer->id);
        $selected = [['order_item_id' => $beer->id, 'quantity' => 1]];
        $preview = $this->billing()->preview($order, $selected);
        $this->postJson(route('restaurant.cashier.preview', $order), [
            'service_charge' => 1,
            'lines' => $items->mapWithKeys(fn (OrderItem $item) => [
                $item->id => $item->id === $beer->id ? 1 : 0,
            ])->all(),
        ])->assertOk()->assertJsonPath('total', $preview['total']);

        $this->post(route('restaurant.cashier.bill', $order), [
            'payment_method' => 'card',
            'reference' => 'AUTH-002',
            'amount' => number_format($preview['total'], 2, '.', ''),
            'customer_name' => 'María Pérez',
            'service_charge' => 1,
            'ncf_type' => 'B02',
            'lines' => $items->mapWithKeys(fn (OrderItem $item) => [
                $item->id => $item->id === $beer->id ? 1 : 0,
            ])->all(),
        ])->assertRedirect();

        $sale = Sale::firstOrFail();
        $this->assertSame('María Pérez', $sale->customer_name);
        $this->assertSame(number_format($preview['total'], 2, '.', ''), $sale->total);
        $this->assertSame('1.000', $beer->fresh()->paid_quantity);
        $this->assertSame('open', $order->fresh()->status);
        $this->actingAs($this->cashier)
            ->get(route('sales.receipt', $sale))
            ->assertOk()
            ->assertSee('Propina legal');
    }

    public function test_cashier_records_cash_change_and_transfer_reference(): void
    {
        $order = $this->orders()->open([
            'type' => 'dine_in',
            'dining_table_id' => $this->table->id,
            'billing_mode' => 'complete',
        ], $this->waiter);
        $this->orders()->addItems($order, [
            ['product_id' => $this->water->id, 'quantity' => 1],
        ], $this->waiter);

        $this->actingAs($this->cashier)
            ->get(route('restaurant.cashier.show', $order))
            ->assertOk()
            ->assertSee('Efectivo entregado')
            ->assertSee('Devuelta')
            ->assertSee('Monto transferido')
            ->assertSee('Número de transacción / autorización')
            ->assertSee('Número de referencia de transferencia')
            ->assertSee('payment-change-total', false);

        $preview = $this->billing()->preview($order->fresh());
        $this->from(route('restaurant.cashier.show', $order))
            ->post(route('restaurant.cashier.bill', $order), [
                'ncf_type' => 'B02',
                'service_charge' => 1,
                'payments' => [
                    ['method' => 'cash', 'amount' => 100],
                    ['method' => 'transfer', 'amount' => 10],
                ],
            ])
            ->assertRedirect(route('restaurant.cashier.show', $order))
            ->assertSessionHasErrors('payments');
        $this->assertSame(0, Sale::count());

        $this->post(route('restaurant.cashier.bill', $order), [
            'ncf_type' => 'B02',
            'service_charge' => 1,
            'payments' => [
                ['method' => 'card', 'amount' => 100],
            ],
        ])->assertSessionHasErrors('payments');
        $this->assertSame(0, Sale::count());

        $reference = 'TRF-2026-00017';
        $response = $this->post(route('restaurant.cashier.bill', $order), [
            'ncf_type' => 'B02',
            'service_charge' => 1,
            'payments' => [
                ['method' => 'cash', 'amount' => 100],
                ['method' => 'transfer', 'amount' => 10, 'reference' => $reference],
            ],
        ]);
        $sale = Sale::latest('id')->firstOrFail();
        $response->assertRedirect(route('sales.show', $sale));

        $this->assertSame(number_format(110, 2, '.', ''), $sale->amount_received);
        $this->assertSame(number_format(110 - $preview['total'], 2, '.', ''), $sale->change_amount);
        $this->assertSame(number_format(100 - (110 - $preview['total']), 2, '.', ''), $sale->payments->firstWhere('method', 'cash')->amount);
        $this->assertSame('10.00', $sale->payments->firstWhere('method', 'transfer')->amount);
        $this->assertSame($reference, $sale->payments->firstWhere('method', 'transfer')->reference);
    }

    public function test_customers_are_created_per_person_and_their_items_are_billed_separately(): void
    {
        $this->actingAs($this->waiter)->post(route('restaurant.orders.store'), [
            'type' => 'dine_in',
            'dining_table_id' => $this->table->id,
            'guests' => 2,
            'billing_mode' => 'split',
            'guest_names' => "Ana Pérez\nLuis Gómez",
        ])->assertRedirect();

        $order = Order::latest('id')->firstOrFail();
        $guests = $order->orderGuests()->get();
        $this->assertSame(['Ana Pérez', 'Luis Gómez'], $guests->pluck('name')->all());

        $otherTable = DiningTable::create(['dining_area_id' => $this->table->dining_area_id, 'name' => '7']);
        $otherOrder = $this->orders()->open([
            'type' => 'dine_in',
            'dining_table_id' => $otherTable->id,
            'guests' => 1,
            'billing_mode' => 'split',
        ], $this->waiter);
        $foreignGuest = $otherOrder->orderGuests()->firstOrFail();

        $this->from(route('restaurant.orders.show', $order))
            ->post(route('restaurant.orders.items.store', $order), [
                'product_id' => $this->water->id,
                'quantity' => 1,
                'guest_id' => $foreignGuest->id,
            ])
            ->assertSessionHasErrors('guest_id');

        $this->post(route('restaurant.orders.items.store', $order), [
            'product_id' => $this->water->id,
            'quantity' => 1,
            'guest_id' => $guests[0]->id,
        ])->assertRedirect(route('restaurant.orders.show', $order))
            ->assertSessionDoesntHaveErrors();
        $this->post(route('restaurant.orders.items.store', $order), [
            'product_id' => $this->beer->id,
            'quantity' => 1,
            'guest_id' => $guests[1]->id,
        ])->assertRedirect(route('restaurant.orders.show', $order))
            ->assertSessionDoesntHaveErrors();
        $this->post(route('restaurant.orders.items.store', $order), [
            'product_id' => $this->water->id,
            'quantity' => 1,
            'guest_id' => 'shared',
        ])->assertRedirect(route('restaurant.orders.show', $order))
            ->assertSessionDoesntHaveErrors();

        $order->load('items');
        $anaItem = $order->items->firstWhere('guest_id', $guests[0]->id);
        $luisItem = $order->items->firstWhere('guest_id', $guests[1]->id);
        $sharedItem = $order->items->firstWhere('guest_id', null);
        $this->assertNotNull($anaItem);
        $this->assertNotNull($luisItem);
        $this->assertNotNull($sharedItem);

        $this->actingAs($this->cashier)
            ->get(route('restaurant.cashier.show', $order))
            ->assertOk()
            ->assertSee('Cobrar a un cliente')
            ->assertSee('Ana Pérez')
            ->assertSee('Luis Gómez');

        $anaPreview = $this->billing()->preview($order->fresh(), null, true, $guests[0]->id);
        $this->assertSame([$anaItem->id], collect($anaPreview['lines'])->pluck('item.id')->all());
        $this->postJson(route('restaurant.cashier.preview', $order), [
            'guest_id' => $guests[0]->id,
            'service_charge' => 1,
            'lines' => [
                $anaItem->id => 1,
                $luisItem->id => 0,
                $sharedItem->id => 0,
            ],
        ])->assertOk()->assertJsonPath('total', $anaPreview['total']);
        $anaResponse = $this->post(route('restaurant.cashier.bill', $order), [
            'ncf_type' => 'B02',
            'guest_id' => $guests[0]->id,
            'service_charge' => 1,
            'lines' => [
                $anaItem->id => 1,
                $luisItem->id => 0,
                $sharedItem->id => 0,
            ],
            'payments' => [['method' => 'card', 'amount' => $anaPreview['total'], 'reference' => 'AUTH-ANA']],
        ]);
        $anaSale = Sale::latest('id')->firstOrFail();
        $anaResponse->assertRedirect(route('sales.show', $anaSale));
        $this->assertSame('Ana Pérez', $anaSale->customer_name);
        $this->assertSame([$anaItem->id], $anaSale->items->pluck('order_item_id')->all());
        $this->assertSame('open', $order->fresh()->status);

        $luisPreview = $this->billing()->preview($order->fresh(), null, true, $guests[1]->id);
        $this->assertSame([$luisItem->id], collect($luisPreview['lines'])->pluck('item.id')->all());
        $luisResponse = $this->post(route('restaurant.cashier.bill', $order), [
            'ncf_type' => 'B02',
            'guest_id' => $guests[1]->id,
            'service_charge' => 1,
            'lines' => [
                $anaItem->id => 0,
                $luisItem->id => 1,
                $sharedItem->id => 0,
            ],
            'payments' => [['method' => 'card', 'amount' => $luisPreview['total'], 'reference' => 'AUTH-LUIS']],
        ]);
        $luisSale = Sale::latest('id')->firstOrFail();
        $luisResponse->assertRedirect(route('sales.show', $luisSale));
        $this->assertSame('Luis Gómez', $luisSale->customer_name);
        $this->assertSame([$luisItem->id], $luisSale->items->pluck('order_item_id')->all());
        $this->assertSame('open', $order->fresh()->status);

        $sharedPreview = $this->billing()->preview($order->fresh(), [
            ['order_item_id' => $sharedItem->id, 'quantity' => 1],
        ]);
        $sharedResponse = $this->post(route('restaurant.cashier.bill', $order), [
            'ncf_type' => 'B02',
            'service_charge' => 1,
            'lines' => [
                $anaItem->id => 0,
                $luisItem->id => 0,
                $sharedItem->id => 1,
            ],
            'payments' => [['method' => 'card', 'amount' => $sharedPreview['total'], 'reference' => 'AUTH-SHARED']],
        ]);
        $sharedSale = Sale::latest('id')->firstOrFail();
        $sharedResponse->assertRedirect(route('sales.show', $sharedSale));
        $this->assertSame([$sharedItem->id], $sharedSale->items->pluck('order_item_id')->all());
        $this->assertSame('closed', $order->fresh()->status);
    }

    public function test_admin_can_assign_modifier_groups_and_recipes_validate_product_kinds(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Administrador');

        $this->actingAs($admin)
            ->get(route('restaurant.config.index'))
            ->assertOk()
            ->assertSee('Asignar modificadores a platos');

        $this->put(route('restaurant.config.dishes.groups.sync', $this->churrasco), [
            'modifier_group_ids' => [$this->doneness->id],
        ])->assertRedirect();
        $this->assertTrue($this->churrasco->fresh()->modifierGroups->contains('id', $this->doneness->id));

        $this->from(route('restaurant.config.index'))
            ->post(route('restaurant.config.recipes.store'), [
                'product_id' => $this->beer->id,
                'ingredient_id' => $this->beef->id,
                'quantity' => 1,
            ])
            ->assertRedirect(route('restaurant.config.index'))
            ->assertSessionHasErrors('product_id');

        $this->post(route('restaurant.config.recipes.store'), [
            'product_id' => $this->churrasco->id,
            'ingredient_id' => $this->cheese->id,
            'quantity' => 0.1,
        ])->assertRedirect();
        $this->assertDatabaseHas('recipe_items', [
            'product_id' => $this->churrasco->id,
            'ingredient_id' => $this->cheese->id,
            'quantity' => 0.1,
        ]);
    }

    public function test_only_sell_mode_does_not_touch_inventory_and_tip_needs_permission(): void
    {
        CompanySetting::first()->update(['inventory_mode' => 'none']);
        $order = $this->openTableWithFood();

        $this->expectValidation(fn () => $this->billing()->bill($order, ['service_charge' => false, 'ncf_type' => 'B02',
            'payments' => [['method' => 'cash', 'amount' => 5000]]], $this->session, $this->cashier), 'propina');

        $sale = $this->billing()->bill($order, ['service_charge' => false, 'ncf_type' => 'B02',
            'payments' => [['method' => 'cash', 'amount' => 5000]]], $this->session, $this->supervisor);

        $this->assertSame('0.00', $sale->service_charge);
        $this->assertSame('1780.00', $sale->total);
        $this->assertSame(0, InventoryMovement::count());
        $this->assertSame('24.0000', $this->beer->fresh()->stock);
    }

    public function test_recipe_inventory_cannot_become_negative_when_disabled(): void
    {
        CompanySetting::first()->update(['allow_negative_stock' => false]);
        $this->beef->update(['stock' => 0.5]);
        $order = $this->openTableWithFood();
        $total = $this->billing()->preview($order)['total'];

        $this->expectValidation(fn () => $this->billing()->bill($order, [
            'ncf_type' => 'B02',
            'payments' => [['method' => 'card', 'amount' => $total]],
        ], $this->session, $this->cashier), 'Stock insuficiente de CARNE DE RES');

        $this->assertSame(0, Sale::count());
        $this->assertSame(0, InventoryMovement::count());
        $this->assertSame('0.5000', $this->beef->fresh()->stock);
    }

    public function test_recipe_inventory_rejects_dishes_without_a_recipe(): void
    {
        $dish = Product::create([
            'category_id' => $this->churrasco->category_id,
            'name' => 'Sopa del día',
            'kind' => 'dish',
            'sale_price' => 100,
            'tax_rate' => 18,
        ]);
        $order = $this->orders()->open([
            'type' => 'dine_in',
            'dining_table_id' => $this->table->id,
        ], $this->waiter);
        $order = $this->orders()->addItems($order, [
            ['product_id' => $dish->id, 'quantity' => 1],
        ], $this->waiter);
        $total = $this->billing()->preview($order)['total'];

        $this->expectValidation(fn () => $this->billing()->bill($order, [
            'ncf_type' => 'B02',
            'payments' => [['method' => 'card', 'amount' => $total]],
        ], $this->session, $this->cashier), 'configure al menos un ingrediente');

        $this->assertSame(0, Sale::count());
        $this->assertSame(0, InventoryMovement::count());
    }

    public function test_order_tax_rate_is_snapshotted_when_the_item_is_added(): void
    {
        $order = $this->orders()->open([
            'type' => 'dine_in',
            'dining_table_id' => $this->table->id,
        ], $this->waiter);
        $order = $this->orders()->addItems($order, [
            ['product_id' => $this->water->id, 'quantity' => 1],
        ], $this->waiter);
        $item = $order->items->first();

        $this->water->update(['tax_rate' => 0]);

        $preview = $this->billing()->preview($order->fresh());
        $this->assertSame(42.37, $preview['subtotal']);
        $this->assertSame(7.63, $preview['tax']);

        $sale = $this->billing()->bill($order, [
            'ncf_type' => 'B02',
            'payments' => [['method' => 'card', 'amount' => $preview['total']]],
        ], $this->session, $this->cashier);

        $saleItem = $sale->items->first();
        $this->assertSame('18.00', $saleItem->tax_rate);
        $this->assertSame('7.63', $saleItem->tax);
        $this->assertSame('18.00', $item->fresh()->tax_rate);
    }

    public function test_stale_open_order_cannot_receive_items_after_it_is_closed(): void
    {
        $order = $this->orders()->open([
            'type' => 'dine_in',
            'dining_table_id' => $this->table->id,
        ], $this->waiter);
        $staleOrder = Order::findOrFail($order->id);

        Order::whereKey($order->id)->update(['status' => 'closed']);

        $this->expectValidation(fn () => $this->orders()->addItems($staleOrder, [
            ['product_id' => $this->water->id, 'quantity' => 1],
        ], $this->waiter), 'ya está cerrada');

        $this->assertSame(0, $order->items()->count());
    }

    public function test_move_and_merge_tables(): void
    {
        $other = DiningTable::create(['dining_area_id' => $this->table->dining_area_id, 'name' => '5']);
        $a = $this->openTableWithFood();
        $b = $this->orders()->open([
            'type' => 'dine_in',
            'dining_table_id' => $other->id,
            'guests' => 1,
            'billing_mode' => 'split',
        ], $this->waiter);
        $sourceGuest = $b->orderGuests()->firstOrFail();
        $this->orders()->addItems($b, [[
            'product_id' => $this->beer->id,
            'quantity' => 1,
            'guest_id' => $sourceGuest->id,
        ]], $this->waiter);

        $this->expectValidation(fn () => $this->orders()->moveToTable($a, $other->id), 'ocupada');

        $merged = $this->orders()->merge($b, $a, $this->waiter);
        $this->assertSame(4, $merged->items->count());
        $this->assertSame(3, $merged->guests);
        $this->assertSame($a->id, $sourceGuest->fresh()->order_id);
        $this->assertSame($sourceGuest->id, $merged->items->firstWhere('guest_id', $sourceGuest->id)->guest_id);
        $this->assertSame([1, 2, 3], $merged->orderGuests()->orderBy('position')->pluck('position')->all());
        $this->assertSame('cancelled', $b->fresh()->status);
        $this->assertSame($a->id, $this->table->fresh()->openOrder->id);
        $this->assertSame($a->id, $other->fresh()->openOrder->id);
        $this->assertSame('Mesas unidas en 4, 5', $a->fresh()->label);

        $this->orders()->moveToTable($a, $other->id);
        $this->assertSame($other->id, $a->fresh()->dining_table_id);
        $this->assertNull($this->table->fresh()->openOrder);
        $this->assertSame($a->id, $other->fresh()->openOrder->id);
    }

    public function test_waiter_can_merge_open_tables_from_the_order_screen(): void
    {
        $otherTable = DiningTable::create(['dining_area_id' => $this->table->dining_area_id, 'name' => '6']);
        $destination = $this->orders()->open([
            'type' => 'dine_in',
            'dining_table_id' => $this->table->id,
        ], $this->waiter);
        $source = $this->orders()->open([
            'type' => 'dine_in',
            'dining_table_id' => $otherTable->id,
        ], $this->waiter);
        $this->orders()->addItems($destination, [['product_id' => $this->water->id, 'quantity' => 1]], $this->waiter);
        $this->orders()->addItems($source, [['product_id' => $this->beer->id, 'quantity' => 2]], $this->waiter);

        $this->actingAs($this->waiter)
            ->get(route('restaurant.orders.show', $destination))
            ->assertOk()
            ->assertSee('Unir otra mesa')
            ->assertSee('Mesa 6');

        $this->post(route('restaurant.orders.merge', $destination), [
            'other_order_id' => $source->id,
        ])->assertRedirect(route('restaurant.orders.show', $destination));

        $this->assertSame('cancelled', $source->fresh()->status);
        $this->assertSame(2, $destination->fresh()->items()->count());
    }

    public function test_joined_tables_share_yellow_order_and_are_restored_when_invoice_is_voided(): void
    {
        $otherTable = DiningTable::create(['dining_area_id' => $this->table->dining_area_id, 'name' => '6']);
        $destination = $this->orders()->open([
            'type' => 'dine_in',
            'dining_table_id' => $this->table->id,
        ], $this->waiter);
        $source = $this->orders()->open([
            'type' => 'dine_in',
            'dining_table_id' => $otherTable->id,
        ], $this->waiter);
        $this->orders()->addItems($destination, [['product_id' => $this->water->id, 'quantity' => 1]], $this->waiter);
        $this->orders()->addItems($source, [['product_id' => $this->beer->id, 'quantity' => 1]], $this->waiter);
        $this->orders()->merge($source, $destination, $this->waiter);

        $response = $this->actingAs($this->waiter)->get(route('restaurant.orders.index'))->assertOk();
        $this->assertSame(3, substr_count($response->getContent(), 'href="' . route('restaurant.orders.show', $destination) . '"'));
        $this->assertSame(2, substr_count($response->getContent(), 'class="btn btn-warning btn-block py-3"'));
        $response->assertSee('Mesas unidas en 4, 6');
        $this->assertSame($destination->id, $this->table->fresh()->openOrder->id);
        $this->assertSame($destination->id, $otherTable->fresh()->openOrder->id);

        $total = $this->billing()->preview($destination->fresh())['total'];
        $sale = $this->billing()->bill($destination, [
            'ncf_type' => 'B02',
            'payments' => [['method' => 'card', 'amount' => $total]],
        ], $this->session, $this->cashier);

        $this->assertSame('closed', $destination->fresh()->status);
        $this->assertNull($this->table->fresh()->active_order_id);
        $this->assertNull($otherTable->fresh()->active_order_id);

        app(SaleService::class)->void($sale, 'Error de caja', $this->supervisor);

        $this->assertSame('open', $destination->fresh()->status);
        $this->assertSame($destination->id, $this->table->fresh()->openOrder->id);
        $this->assertSame($destination->id, $otherTable->fresh()->openOrder->id);
    }

    /** La propina legal va en el e-CF como impuesto adicional 001 y el XML cumple el XSD de la DGII */
    public function test_ecf_with_tip_matches_the_dgii_format(): void
    {
        CompanySetting::first()->update(['ecf_enabled' => true]);
        $order = $this->openTableWithFood();
        $total = $this->billing()->preview($order)['total'];

        $sale = $this->billing()->bill($order, ['ncf_type' => 'E31', 'customer_document_type' => 'rnc', 'customer_document_number' => '130000002',
            'customer_name' => 'Empresa X', 'payments' => [['method' => 'card', 'amount' => $total]]], $this->session, $this->cashier);

        $payload = app(EcfPayloadBuilder::class)->build($sale);
        $totales = $payload['ECF']['Encabezado']['Totales'];
        $this->assertSame((string) $sale->service_charge, $totales['MontoImpuestoAdicional']);
        $this->assertSame('001', $totales['ImpuestosAdicionales']['ImpuestoAdicional'][0]['TipoImpuesto']);
        $this->assertSame((string) $sale->total, $totales['MontoTotal']);

        $signed = $this->signer()->signEcf(XsdDocument::for('31')->fromArray($payload['ECF'])->saveXML());
        $this->assertSame([], XsdDocument::for('31')->validate($signed));
        $this->assertStringContainsString('<TablaImpuestoAdicional><ImpuestoAdicional><TipoImpuesto>001</TipoImpuesto></ImpuestoAdicional></TablaImpuestoAdicional>', $signed);
    }

    /** 607: la propina va en su columna y los pagos cuadran con el total */
    public function test_607_reports_the_tip(): void
    {
        $order = $this->openTableWithFood();
        $total = $this->billing()->preview($order)['total'];
        $sale = $this->billing()->bill($order, ['ncf_type' => 'B02', 'payments' => [['method' => 'cash', 'amount' => $total]]], $this->session, $this->cashier);

        $report = app(\App\Services\DgiiReportService::class)->build('607', now()->format('Ym'));
        $row = $report['rows'][0];
        $column = fn (string $name) => $row[array_search($name, $report['columns'], true)];

        $this->assertSame(number_format((float) $sale->service_charge, 2, '.', ''), $column('Monto Propina Legal'));
        $this->assertSame(number_format($total, 2, '.', ''), $column('Efectivo'));
    }

    private function signer(): XmlSigner
    {
        $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'rest-' . uniqid();
        mkdir($dir);
        file_put_contents($cnf = $dir . '/openssl.cnf', "[req]\ndistinguished_name = dn\n[dn]\n");
        $config = ['config' => $cnf, 'private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA, 'digest_alg' => 'sha256'];
        $key = openssl_pkey_new($config);
        openssl_pkcs12_export(openssl_csr_sign(openssl_csr_new(['commonName' => 'PRUEBA'], $key, $config), null, $key, 30, $config), $p12, $key, 'x');
        file_put_contents($dir . '/c.p12', $p12);

        return XmlSigner::fromPkcs12($dir . '/c.p12', 'x');
    }

    private function expectValidation(callable $fn, string $message): void
    {
        try {
            $fn();
        } catch (ValidationException $e) {
            $this->assertStringContainsString($message, implode(' | ', $e->validator->errors()->all()));

            return;
        }

        $this->fail("Se esperaba un error de validación: {$message}");
    }
}
