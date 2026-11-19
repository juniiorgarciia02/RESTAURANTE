<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\CashSession;
use App\Models\CompanySetting;
use App\Models\DiningArea;
use App\Models\DiningTable;
use App\Models\InventoryMovement;
use App\Models\KitchenTicket;
use App\Models\ModifierGroup;
use App\Models\NcfSequence;
use App\Models\Order;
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
        $order = $this->orders()->open(['type' => 'dine_in', 'dining_table_id' => $this->table->id, 'guests' => 2], $this->waiter);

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
        $this->orders()->send($order, $this->waiter);
        $item = $order->items()->first();

        // Enviada: el mesero no puede; el supervisor sí, con motivo
        $this->expectValidation(fn () => $this->orders()->cancelItem($item, 'no la quiso', $this->waiter), 'supervisor');
        $this->expectValidation(fn () => $this->orders()->cancelItem($item, '', $this->supervisor), 'motivo');
        $this->orders()->cancelItem($item, 'Se equivocó de cerveza', $this->supervisor);
        $this->assertSame('cancelled', $item->fresh()->status);
        $this->assertNotNull($item->fresh()->ticket->completed_at);
        $this->expectValidation(fn () => $this->billing()->preview($order->fresh()), 'No hay nada');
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

    public function test_move_and_merge_tables(): void
    {
        $other = DiningTable::create(['dining_area_id' => $this->table->dining_area_id, 'name' => '5']);
        $a = $this->openTableWithFood();
        $b = $this->orders()->open(['type' => 'dine_in', 'dining_table_id' => $other->id, 'guests' => 1], $this->waiter);
        $this->orders()->addItems($b, [['product_id' => $this->beer->id, 'quantity' => 1]], $this->waiter);

        $this->expectValidation(fn () => $this->orders()->moveToTable($a, $other->id), 'ocupada');

        $merged = $this->orders()->merge($b, $a, $this->waiter);
        $this->assertSame(4, $merged->items->count());
        $this->assertSame(3, $merged->guests);
        $this->assertSame('cancelled', $b->fresh()->status);

        $this->orders()->moveToTable($a, $other->id);
        $this->assertSame($other->id, $a->fresh()->dining_table_id);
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
