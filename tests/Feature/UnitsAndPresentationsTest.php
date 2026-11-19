<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\CashSession;
use App\Models\CompanySetting;
use App\Models\CreditNote;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductPresentation;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Unidad base + presentaciones: caja/paquete para empacados y venta por
 * peso en lb/oz/kg para carnes, quesos, etc.
 */
class UnitsAndPresentationsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private CashSession $session;
    private Supplier $supplier;
    private int $categoryId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        CompanySetting::create(['inventory_mode' => 'recipes', 'name' => 'Super', 'ncf_enabled' => false]);

        $this->admin = User::factory()->create();
        $this->admin->assignRole('Administrador');

        $this->session = CashSession::create([
            'cash_register_id' => CashRegister::create(['name' => 'Caja 1', 'code' => 'C01'])->id,
            'opened_by' => $this->admin->id, 'opening_balance' => 5000, 'status' => 'open', 'opened_at' => now(),
        ]);

        $this->categoryId = ProductCategory::create(['name' => 'General'])->id;
        $this->supplier = Supplier::create(['name' => 'Distribuidora', 'document_number' => '101000001']);
    }

    /** Refresco: unidad a 118; Caja x24 a 2,600 (precio propio); Paquete x6 sin precio (6 x 118). */
    private function createSoda(): Product
    {
        $this->actingAs($this->admin)->post(route('products.store'), [
            'category_id' => $this->categoryId, 'name' => 'Refresco 2L', 'unit' => 'unit', 'barcode' => '7460001000011',
            'sale_price' => 118, 'cost_price' => 0, 'tax_rate' => 18, 'active' => 1,
            'presentations' => [
                ['name' => 'Caja', 'factor' => 24, 'barcode' => '7460001000035', 'sale_price' => 2600, 'sellable' => 1, 'purchasable' => 1],
                ['name' => 'Paquete', 'factor' => 6, 'barcode' => '7460001000028', 'sale_price' => '', 'sellable' => 1, 'purchasable' => 0],
                ['name' => '', 'factor' => '', 'barcode' => ''], // fila vacía: se ignora
            ],
        ])->assertSessionHasNoErrors();

        return Product::where('name', 'REFRESCO 2L')->firstOrFail();
    }

    private function sell(array $items, float $cash = 100000): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->admin)->postJson(route('pos.store'), [
            'items' => $items,
            'payments' => [['method' => 'cash', 'amount' => $cash]],
        ]);
    }

    public function test_presentations_are_saved_from_product_form(): void
    {
        $soda = $this->createSoda();

        $this->assertSame(2, $soda->presentations()->count());
        $box = $soda->presentations()->where('name', 'CAJA')->first();
        $this->assertEquals(24, (float) $box->factor);
        $this->assertSame('CAJA x24', $box->label);

        $this->actingAs($this->admin)->get(route('products.edit', $soda))->assertOk()->assertSee('7460001000035');

        // Editar: quitar el paquete y cambiar el precio de la caja
        $this->actingAs($this->admin)->put(route('products.update', $soda), [
            'category_id' => $this->categoryId, 'name' => 'Refresco 2L', 'unit' => 'unit', 'barcode' => '7460001000011',
            'sale_price' => 118, 'tax_rate' => 18, 'active' => 1,
            'presentations' => [
                ['id' => $box->id, 'name' => 'Caja', 'factor' => 24, 'barcode' => '7460001000035', 'sale_price' => 2550, 'sellable' => 1, 'purchasable' => 1],
            ],
        ])->assertSessionHasNoErrors();

        $this->assertSame(1, $soda->presentations()->count());
        $this->assertEquals(2550, (float) $box->fresh()->sale_price);

        // El código de una presentación no se puede repetir en otro producto
        $this->actingAs($this->admin)->post(route('products.store'), [
            'category_id' => $this->categoryId, 'name' => 'Otro', 'unit' => 'unit', 'barcode' => '7460001000035',
            'sale_price' => 10, 'tax_rate' => 18, 'active' => 1,
        ])->assertSessionHasErrors('barcode');
    }

    public function test_buying_boxes_adds_base_units_and_unit_cost(): void
    {
        $soda = $this->createSoda();
        $box = $soda->presentations()->where('name', 'CAJA')->first();

        // El buscador de compras reconoce el código de la caja
        $this->actingAs($this->admin)->getJson(route('products.search', ['q' => '7460001000035']))
            ->assertOk()->assertJsonPath('0.scanned_unit', 'p:' . $box->id);

        // 3 cajas a 1,440 c/u = 72 unidades a 60
        $this->actingAs($this->admin)->post(route('purchases.store'), [
            'supplier_id' => $this->supplier->id, 'purchase_date' => now()->toDateString(), 'payment_status' => 'pending',
            'items' => [['product_id' => $soda->id, 'unit' => 'p:' . $box->id, 'quantity' => 3, 'cost' => 1440, 'tax_rate' => 0]],
        ])->assertSessionHasNoErrors();

        $soda->refresh();
        $this->assertEquals(72, (float) $soda->stock);
        $this->assertEquals(60, (float) $soda->cost_price);

        $purchase = Purchase::firstOrFail();
        $this->assertEquals(4320, (float) $purchase->total);
        $item = $purchase->items->first();
        $this->assertEquals(3, (float) $item->quantity);
        $this->assertEquals(72, (float) $item->base_quantity);
        $this->assertSame('CAJA x24', $item->unit_name);

        $this->actingAs($this->admin)->get(route('purchases.show', $purchase))->assertOk()->assertSee('CAJA x24');

        // El paquete no está marcado para compra; media caja tampoco es válida
        $pack = $soda->presentations()->where('name', 'PAQUETE')->first();
        $this->actingAs($this->admin)->post(route('purchases.store'), [
            'supplier_id' => $this->supplier->id, 'purchase_date' => now()->toDateString(), 'payment_status' => 'pending',
            'items' => [['product_id' => $soda->id, 'unit' => 'p:' . $pack->id, 'quantity' => 1, 'cost' => 360, 'tax_rate' => 0]],
        ])->assertSessionHasErrors();
        $this->actingAs($this->admin)->post(route('purchases.store'), [
            'supplier_id' => $this->supplier->id, 'purchase_date' => now()->toDateString(), 'payment_status' => 'pending',
            'items' => [['product_id' => $soda->id, 'unit' => 'p:' . $box->id, 'quantity' => 1.5, 'cost' => 1440, 'tax_rate' => 0]],
        ])->assertSessionHasErrors();
        $this->assertEquals(72, (float) $soda->fresh()->stock);
    }

    public function test_selling_box_pack_and_units(): void
    {
        $soda = $this->createSoda();
        $soda->update(['stock' => 100, 'cost_price' => 60]);
        $box = $soda->presentations()->where('name', 'CAJA')->first();
        $pack = $soda->presentations()->where('name', 'PAQUETE')->first();

        // Al escanear la caja, la caja registradora la agrega como caja
        $this->actingAs($this->admin)->getJson(route('pos.lookup', ['code' => '7460001000035']))
            ->assertOk()
            ->assertJsonPath('product.id', $soda->id)
            ->assertJsonPath('product.selected_unit', 'p:' . $box->id)
            ->assertJsonCount(3, 'product.units'); // Unidad, Paquete x6, Caja x24

        // 1 caja (2,600) + 1 paquete (6 x 118 = 708) + 2 unidades (236)
        $this->sell([
            ['product_id' => $soda->id, 'unit' => 'p:' . $box->id, 'quantity' => 1],
            ['product_id' => $soda->id, 'unit' => 'p:' . $pack->id, 'quantity' => 1],
            ['product_id' => $soda->id, 'quantity' => 2],
        ])->assertOk();

        $sale = Sale::firstOrFail();
        $this->assertEquals(2600 + 708 + 236, (float) $sale->total);
        $this->assertEquals(100 - 24 - 6 - 2, (float) $soda->fresh()->stock);

        $boxLine = $sale->items->firstWhere('presentation_id', $box->id);
        $this->assertEquals(1, (float) $boxLine->quantity);
        $this->assertEquals(24, (float) $boxLine->base_quantity);
        $this->assertSame('1 CAJA x24', $boxLine->formatted_quantity);

        $this->actingAs($this->admin)->get(route('sales.receipt', $sale))->assertOk()->assertSee('CAJA x24');

        // Ganancia: costo de 32 unidades a 60
        $profit = $this->actingAs($this->admin)->get(route('reports.profit'))->assertOk();
        $this->assertEquals(32 * 60, round((float) $profit->viewData('costoVentas'), 2));

        // Media caja no; y si no se permite vender sin existencia, tampoco más
        // cajas de las que hay (68 unidades = 2 cajas y pico)
        $this->sell([['product_id' => $soda->id, 'unit' => 'p:' . $box->id, 'quantity' => 0.5]])->assertStatus(422);
        CompanySetting::first()->update(['allow_negative_stock' => false]);
        $this->sell([['product_id' => $soda->id, 'unit' => 'p:' . $box->id, 'quantity' => 3]])->assertStatus(422);
        CompanySetting::first()->update(['allow_negative_stock' => true]);

        // Devolver la caja completa: vuelven 24 unidades
        $this->actingAs($this->admin)->post(route('credit-notes.store', $sale), [
            'reason' => 'Caja equivocada', 'refund_method' => 'cash',
            'items' => [['sale_item_id' => $boxLine->id, 'quantity' => 1, 'restock' => 1]],
        ])->assertSessionMissing('error');

        $note = CreditNote::firstOrFail();
        $this->assertEquals(2600, (float) $note->total);
        $this->assertEquals(24, (float) $note->items->first()->base_quantity);
        $this->assertEquals(68 + 24, (float) $soda->fresh()->stock);
    }

    public function test_void_restores_base_units(): void
    {
        $soda = $this->createSoda();
        $soda->update(['stock' => 50]);
        $box = $soda->presentations()->where('name', 'CAJA')->first();

        $this->sell([['product_id' => $soda->id, 'unit' => 'p:' . $box->id, 'quantity' => 2]])->assertOk();
        $this->assertEquals(2, (float) $soda->fresh()->stock);

        $this->actingAs($this->admin)->post(route('sales.void', Sale::first()), ['reason' => 'Error de cajero'])->assertSessionMissing('error');
        $this->assertEquals(50, (float) $soda->fresh()->stock);
    }

    public function test_chicken_sold_by_pound_half_pound_and_ounce(): void
    {
        // Pollo por libra a RD$85, exento
        $this->actingAs($this->admin)->post(route('products.store'), [
            'category_id' => $this->categoryId, 'name' => 'Pollo', 'unit' => 'lb', 'internal_code' => '00500',
            'sale_price' => 85, 'cost_price' => 0, 'tax_rate' => 0, 'active' => 1,
        ])->assertSessionHasNoErrors();
        $chicken = Product::where('name', 'POLLO')->firstOrFail();

        // Compra: 10 pollos = 50 lb a RD$60/lb
        $this->actingAs($this->admin)->post(route('purchases.store'), [
            'supplier_id' => $this->supplier->id, 'purchase_date' => now()->toDateString(), 'payment_status' => 'pending',
            'items' => [['product_id' => $chicken->id, 'quantity' => 50, 'cost' => 60, 'tax_rate' => 0]],
        ])->assertSessionHasNoErrors();
        $this->assertEquals(50, (float) $chicken->fresh()->stock);

        // En la caja se ofrecen lb, oz y kg
        $units = $this->actingAs($this->admin)->getJson(route('pos.lookup', ['code' => '00500']))->assertOk()->json('product.units');
        $this->assertSame(['base', 'w:oz', 'w:kg'], array_column($units, 'key'));

        // Media libra, una libra, 4 onzas, 1 onza y un pollo entero de 5.2 lb
        $this->sell([
            ['product_id' => $chicken->id, 'quantity' => 0.5],
            ['product_id' => $chicken->id, 'quantity' => 1],
            ['product_id' => $chicken->id, 'unit' => 'w:oz', 'quantity' => 4],
            ['product_id' => $chicken->id, 'unit' => 'oz', 'quantity' => 1],
            ['product_id' => $chicken->id, 'quantity' => 5.2],
        ])->assertOk();

        $sale = Sale::firstOrFail();
        $totals = $sale->items->pluck('total')->map(fn ($t) => (float) $t)->all();
        $this->assertSame([42.50, 85.00, 21.25, 5.31, 442.00], $totals);
        $this->assertEquals(42.50 + 85 + 21.25 + 5.31 + 442, (float) $sale->total);

        $ozLine = $sale->items->firstWhere('unit', 'oz');
        $this->assertEquals(4, (float) $ozLine->quantity);
        $this->assertEquals(0.25, (float) $ozLine->base_quantity);
        $this->assertSame('4 oz', $ozLine->formatted_quantity);

        // Inventario: 50 - 0.5 - 1 - 0.25 - 0.0625 - 5.2 = 42.9875 lb
        $this->assertEquals(42.9875, (float) $chicken->fresh()->stock);

        // Costo vendido: 7.0125 lb a 60
        $profit = $this->actingAs($this->admin)->get(route('reports.profit'))->assertOk();
        $this->assertEquals(round(7.0125 * 60, 2), round((float) $profit->viewData('costoVentas'), 2));

        // Devolución de 2 de las 4 onzas: vuelven 0.125 lb
        $this->actingAs($this->admin)->post(route('credit-notes.store', $sale), [
            'reason' => 'Cliente devolvió parte', 'refund_method' => 'cash',
            'items' => [['sale_item_id' => $ozLine->id, 'quantity' => 2, 'restock' => 1]],
        ])->assertSessionMissing('error');
        $this->assertEquals(42.9875 + 0.125, (float) $chicken->fresh()->stock);
        $this->assertEquals(10.63, (float) CreditNote::first()->total); // mitad de 21.25, redondeado
    }

    public function test_cannot_change_base_unit_with_stock(): void
    {
        $soda = $this->createSoda();
        $soda->update(['stock' => 10]);

        $this->actingAs($this->admin)->put(route('products.update', $soda), [
            'category_id' => $this->categoryId, 'name' => 'Refresco 2L', 'unit' => 'lb', 'barcode' => '7460001000011',
            'sale_price' => 118, 'tax_rate' => 18, 'active' => 1,
        ])->assertSessionHas('error');

        $this->assertSame('unit', $soda->fresh()->unit);
    }

    public function test_presentation_deleted_keeps_sale_history(): void
    {
        $soda = $this->createSoda();
        $soda->update(['stock' => 100]);
        $box = $soda->presentations()->where('name', 'CAJA')->first();

        $this->sell([['product_id' => $soda->id, 'unit' => 'p:' . $box->id, 'quantity' => 1]])->assertOk();

        // Se quita la presentación del producto
        $this->actingAs($this->admin)->put(route('products.update', $soda), [
            'category_id' => $this->categoryId, 'name' => 'Refresco 2L', 'unit' => 'unit', 'barcode' => '7460001000011',
            'sale_price' => 118, 'tax_rate' => 18, 'active' => 1, 'presentations' => [],
        ])->assertSessionHasNoErrors();

        $this->assertSame(0, ProductPresentation::count());
        $line = Sale::first()->items->first();
        $this->assertSame('1 CAJA x24', $line->formatted_quantity);
        $this->actingAs($this->admin)->get(route('sales.show', Sale::first()))->assertOk()->assertSee('CAJA x24');
    }
}
