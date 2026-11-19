<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\CashSession;
use App\Models\CompanySetting;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Promotion;
use App\Models\Sale;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Ofertas (precio especial, N por X, 2x1) y precio al por mayor.
 */
class PricingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Product $soda;     // 118 (ITBIS 18%), por mayor 100 desde 12
    private Product $chicken;  // 85 / lb, exento
    private int $categoryId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        CompanySetting::create(['name' => 'Super', 'ncf_enabled' => false]);

        $this->admin = User::factory()->create();
        $this->admin->assignRole('Administrador');

        CashSession::create([
            'cash_register_id' => CashRegister::create(['name' => 'Caja 1', 'code' => 'C01'])->id,
            'opened_by' => $this->admin->id, 'opening_balance' => 0, 'status' => 'open', 'opened_at' => now(),
        ]);

        $this->categoryId = ProductCategory::create(['name' => 'G'])->id;
        $this->soda = Product::create([
            'category_id' => $this->categoryId, 'name' => 'Refresco', 'unit' => 'unit', 'sale_price' => 118, 'tax_rate' => 18,
            'wholesale_price' => 100, 'wholesale_min_qty' => 12, 'stock' => 1000, 'cost_price' => 80,
        ]);
        $this->soda->presentations()->create(['name' => 'Paquete', 'factor' => 6]);                      // precio derivado
        $this->soda->presentations()->create(['name' => 'Caja', 'factor' => 24, 'sale_price' => 2500]); // precio propio
        $this->chicken = Product::create([
            'category_id' => $this->categoryId, 'name' => 'Pollo', 'unit' => 'lb', 'sale_price' => 85, 'tax_rate' => 0, 'stock' => 100,
        ]);
    }

    private function promo(Product $product, array $attrs): Promotion
    {
        return Promotion::create($attrs + [
            'name' => 'Oferta', 'product_id' => $product->id, 'starts_at' => today(), 'ends_at' => today()->addWeek(), 'active' => true,
        ]);
    }

    private function sell(array $items, array $extra = []): Sale
    {
        $this->actingAs($this->admin)->postJson(route('pos.store'), [
            'items' => $items,
            'payments' => [['method' => 'cash', 'amount' => 100000]],
        ] + $extra)->assertOk();

        return Sale::latest('id')->first();
    }

    private function quote(array $items, array $extra = []): array
    {
        return $this->actingAs($this->admin)->postJson(route('pos.quote'), ['items' => $items] + $extra)->assertOk()->json();
    }

    public function test_special_price_promotion_only_while_current(): void
    {
        $promo = $this->promo($this->soda, ['type' => 'price', 'price' => 99]);
        $this->promo($this->soda, ['type' => 'price', 'price' => 50, 'starts_at' => today()->addDay(), 'ends_at' => today()->addWeek()]); // futura
        $this->promo($this->soda, ['type' => 'price', 'price' => 40, 'starts_at' => today()->subWeek(), 'ends_at' => today()->subDay()]); // vencida

        $sale = $this->sell([['product_id' => $this->soda->id, 'quantity' => 2]]);
        $line = $sale->items->first();

        $this->assertEquals(198, (float) $sale->total);
        $this->assertEquals(99, (float) $line->unit_price);
        $this->assertEquals(118, (float) $line->regular_price);
        $this->assertSame('promo', $line->price_source);
        $this->assertSame($promo->id, $line->promotion_id);
        $this->assertEquals(38, (float) $line->savings);
        $this->assertEquals(38, $sale->total_savings);

        $this->actingAs($this->admin)->get(route('sales.receipt', $sale))->assertOk()->assertSee('OFERTA')->assertSee('USTED AHORRÓ');

        // Terminar la oferta: vuelve el precio normal
        $this->actingAs($this->admin)->delete(route('promotions.destroy', $promo));
        $this->assertEquals(236, (float) $this->sell([['product_id' => $this->soda->id, 'quantity' => 2]])->total);
    }

    public function test_bundle_promotions_2x1_and_3_for_300(): void
    {
        // 2x1: lleve 2 por el precio de 1. Lleva 5 → 2 grupos (paga 2) + 1 normal = 3 x 118
        $twoForOne = $this->promo($this->soda, ['type' => 'bundle', 'bundle_qty' => 2, 'bundle_price' => 118]);
        $sale = $this->sell([['product_id' => $this->soda->id, 'quantity' => 5]]);
        $this->assertEquals(354, (float) $sale->total);
        $this->assertEquals(236, (float) $sale->items->first()->discount);
        $this->assertEquals(236, (float) $sale->items->first()->savings);

        // 3 por 300. Lleva 7 → 2 grupos (600) + 1 normal (118) = 718
        $twoForOne->update(['active' => false]);
        $this->promo($this->soda, ['type' => 'bundle', 'bundle_qty' => 3, 'bundle_price' => 300]);
        $this->assertEquals(718, (float) $this->sell([['product_id' => $this->soda->id, 'quantity' => 7]])->total);

        // Con 2 no alcanza el grupo: precio normal
        $this->assertEquals(236, (float) $this->sell([['product_id' => $this->soda->id, 'quantity' => 2]])->total);
    }

    public function test_wholesale_by_quantity_and_by_customer(): void
    {
        // 11 unidades: precio normal; 12: por mayor (100 c/u)
        $this->assertEquals(11 * 118, (float) $this->sell([['product_id' => $this->soda->id, 'quantity' => 11]])->total);
        $sale = $this->sell([['product_id' => $this->soda->id, 'quantity' => 12]]);
        $this->assertEquals(1200, (float) $sale->total);
        $this->assertSame('wholesale', $sale->items->first()->price_source);

        // El mínimo cuenta todo el producto del carrito: 2 paquetes de 6 = 12 → paquete a 600
        $pack = $this->soda->presentations()->where('name', 'PAQUETE')->first();
        $sale = $this->sell([['product_id' => $this->soda->id, 'unit' => 'p:' . $pack->id, 'quantity' => 2]]);
        $this->assertEquals(1200, (float) $sale->total);

        // La caja tiene precio propio: no cambia
        $box = $this->soda->presentations()->where('name', 'CAJA')->first();
        $this->assertEquals(2500, (float) $this->sell([['product_id' => $this->soda->id, 'unit' => 'p:' . $box->id, 'quantity' => 1]])->total);

        // Cliente mayorista: por mayor desde la primera unidad
        $colmado = Customer::create(['full_name' => 'Colmado', 'wholesale' => true]);
        $this->assertEquals(100, (float) $this->sell([['product_id' => $this->soda->id, 'quantity' => 1]], ['customer_id' => $colmado->id])->total);

        // Oferta más barata que por mayor: gana la oferta
        $this->promo($this->soda, ['type' => 'price', 'price' => 95]);
        $this->assertEquals(95, (float) $this->sell([['product_id' => $this->soda->id, 'quantity' => 1]], ['customer_id' => $colmado->id])->total);
    }

    public function test_weight_product_promotion_applies_to_ounces(): void
    {
        $this->promo($this->chicken, ['type' => 'price', 'price' => 75]);

        // 4 oz = 0.25 lb a 75
        $sale = $this->sell([['product_id' => $this->chicken->id, 'unit' => 'w:oz', 'quantity' => 4]]);
        $this->assertEquals(18.75, (float) $sale->total);
        $this->assertEquals(2.50, (float) $sale->items->first()->savings);
    }

    public function test_quote_matches_sale_and_shows_labels(): void
    {
        $this->promo($this->soda, ['type' => 'bundle', 'bundle_qty' => 3, 'bundle_price' => 300]);
        $items = [
            ['product_id' => $this->soda->id, 'quantity' => 7],
            ['product_id' => $this->chicken->id, 'quantity' => 1.5],
        ];

        $quote = $this->quote($items);
        $this->assertTrue($quote['success']);
        $this->assertEquals(718 + 127.50, $quote['total']);
        $this->assertSame('Oferta: 3 x RD$ 300.00', $quote['lines'][0]['label']);
        $this->assertEquals(108, $quote['lines'][0]['savings']);
        $this->assertNull($quote['lines'][1]['label']);

        $sale = $this->sell($items);
        $this->assertEquals($quote['total'], (float) $sale->total);
        $this->assertEquals($quote['tax'], (float) $sale->tax);

        // Cliente mayorista: la cotización cambia
        $colmado = Customer::create(['full_name' => 'Colmado', 'wholesale' => true]);
        $wholesale = $this->quote([['product_id' => $this->soda->id, 'quantity' => 1]], ['customer_id' => $colmado->id]);
        $this->assertEquals(100, $wholesale['total']);
        $this->assertSame('Precio por mayor', $wholesale['lines'][0]['label']);

        // Un cajero no puede meter descuento manual (ni siquiera cotizando)
        $cashier = User::factory()->create();
        $cashier->assignRole('Cajero');
        $this->actingAs($cashier)->postJson(route('pos.quote'), ['items' => [['product_id' => $this->soda->id, 'quantity' => 1, 'discount' => 10]]])
            ->assertStatus(422);
    }

    public function test_promotion_form_validation(): void
    {
        $this->actingAs($this->admin)->get(route('promotions.create', ['product_id' => $this->soda->id]))->assertOk()->assertSee('REFRESCO');
        $this->actingAs($this->admin)->get(route('promotions.index'))->assertOk();

        // Precio de oferta no menor al normal
        $this->actingAs($this->admin)->post(route('promotions.store'), [
            'name' => 'Mala', 'product_id' => $this->soda->id, 'type' => 'price', 'price' => 120,
            'starts_at' => today()->toDateString(), 'ends_at' => today()->addWeek()->toDateString(), 'active' => 1,
        ])->assertSessionHasErrors('price');

        // N por X en producto por peso
        $this->actingAs($this->admin)->post(route('promotions.store'), [
            'name' => 'Mala', 'product_id' => $this->chicken->id, 'type' => 'bundle', 'bundle_qty' => 2, 'bundle_price' => 100,
            'starts_at' => today()->toDateString(), 'ends_at' => today()->addWeek()->toDateString(), 'active' => 1,
        ])->assertSessionHasErrors('type');

        // Fechas al revés
        $this->actingAs($this->admin)->post(route('promotions.store'), [
            'name' => 'Mala', 'product_id' => $this->soda->id, 'type' => 'price', 'price' => 99,
            'starts_at' => today()->toDateString(), 'ends_at' => today()->subDay()->toDateString(), 'active' => 1,
        ])->assertSessionHasErrors('ends_at');

        // Correcta
        $this->actingAs($this->admin)->post(route('promotions.store'), [
            'name' => '2x1 fin de semana', 'product_id' => $this->soda->id, 'type' => 'bundle', 'bundle_qty' => 2, 'bundle_price' => 118,
            'starts_at' => today()->toDateString(), 'ends_at' => today()->addDays(2)->toDateString(), 'active' => 1,
        ])->assertSessionHasNoErrors();

        $promotion = Promotion::where('name', '2x1 fin de semana')->firstOrFail();
        $this->assertTrue($promotion->is_current);
        $this->actingAs($this->admin)->get(route('promotions.edit', $promotion))->assertOk();
        $this->actingAs($this->admin)->get(route('promotions.index'))->assertSee('2x1 fin de semana');

        // Producto: el precio por mayor debe ser menor al normal
        $this->actingAs($this->admin)->put(route('products.update', $this->soda), [
            'category_id' => $this->categoryId, 'name' => 'Refresco', 'unit' => 'unit', 'sale_price' => 118, 'tax_rate' => 18,
            'wholesale_price' => 130, 'active' => 1,
            'presentations' => $this->soda->presentations->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'factor' => $p->factor, 'sale_price' => $p->sale_price, 'sellable' => 1, 'purchasable' => 1])->all(),
        ])->assertSessionHasErrors('wholesale_price');
    }
}
