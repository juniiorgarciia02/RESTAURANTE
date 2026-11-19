<?php

namespace Tests\Feature;

use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\CashSession;
use App\Models\CompanySetting;
use App\Models\Customer;
use App\Models\InventoryMovement;
use App\Models\NcfSequence;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Promotion;
use App\Models\Quote;
use App\Models\Sale;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pre-cuentas: papel "NO ES FACTURA". No mueven inventario, caja ni NCF;
 * al pagar se convierten en una factura normal.
 */
class QuoteTest extends TestCase
{
    use RefreshDatabase;

    private User $cashier;
    private User $supervisor;
    private CashSession $session;
    private Product $soda;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        CompanySetting::create(['inventory_mode' => 'recipes', 'name' => 'Super', 'rnc' => '131123456', 'ncf_enabled' => true]);
        foreach (['B01', 'B02', 'B04'] as $type) {
            NcfSequence::create(['ncf_type' => $type, 'range_from' => 1, 'range_to' => 100, 'next_number' => 1, 'expiration_date' => now()->addYear(), 'active' => true]);
        }

        $this->cashier = User::factory()->create();
        $this->cashier->assignRole('Cajero');
        $this->supervisor = User::factory()->create();
        $this->supervisor->assignRole('Supervisor');

        $this->session = CashSession::create([
            'cash_register_id' => CashRegister::create(['name' => 'Caja 1', 'code' => 'C01'])->id,
            'opened_by' => $this->cashier->id, 'opening_balance' => 1000, 'status' => 'open', 'opened_at' => now(),
        ]);

        $this->soda = Product::create([
            'category_id' => ProductCategory::create(['name' => 'G'])->id,
            'name' => 'Refresco', 'unit' => 'unit', 'sale_price' => 118, 'tax_rate' => 18, 'stock' => 50, 'cost_price' => 80,
        ]);
    }

    private function createQuote(array $extra = []): Quote
    {
        $res = $this->actingAs($this->cashier)->postJson(route('pos.quotes.store'), [
            'items' => [['product_id' => $this->soda->id, 'quantity' => 3]],
        ] + $extra)->assertOk()->assertJson(['success' => true]);

        return Quote::findOrFail($res->json('quote_id'));
    }

    public function test_phone_numbers_are_normalized_for_whatsapp(): void
    {
        $this->assertSame('18095551234', \App\Support\WhatsApp::phone('809-555-1234'));
        $this->assertSame('18295551234', \App\Support\WhatsApp::phone('(829) 555 1234'));
        $this->assertSame('18495551234', \App\Support\WhatsApp::phone('+1 849 555 1234'));
        $this->assertNull(\App\Support\WhatsApp::phone('555-1234'));
        $this->assertNull(\App\Support\WhatsApp::phone(null));
        $this->assertSame('https://wa.me/?text=Hola', \App\Support\WhatsApp::link(null, 'Hola'));
    }

    public function test_quote_is_sent_by_whatsapp_to_the_customer_phone(): void
    {
        $customer = Customer::create(['full_name' => 'Doña Ana', 'document_type' => 'cedula', 'document_number' => '00100000001', 'phone' => '809-555-1234']);

        $res = $this->actingAs($this->cashier)->postJson(route('pos.quotes.store'), [
            'items' => [['product_id' => $this->soda->id, 'quantity' => 3]],
            'customer_id' => $customer->id,
        ])->assertOk()->assertJson(['customer_phone' => '809-555-1234']);
        $quote = Quote::findOrFail($res->json('quote_id'));
        $this->assertSame(route('quotes.whatsapp', $quote), $res->json('whatsapp_url'));

        // Sin teléfono en la URL usa el del cliente
        $location = $this->actingAs($this->cashier)->get(route('quotes.whatsapp', $quote))->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith('https://wa.me/18095551234?text=', $location);
        $text = rawurldecode(substr($location, strpos($location, '?text=') + 6));
        $this->assertStringContainsString($quote->number, $text);
        $this->assertStringContainsString('NO ES FACTURA', $text);
        $this->assertStringContainsString('3 REFRESCO = RD$ 354.00', $text);
        $this->assertStringContainsString('*TOTAL: RD$ 354.00*', $text);
        $this->assertStringContainsString('válidos hasta el ' . $quote->valid_until->format('d/m/Y'), $text);

        // Otro número escrito por el cajero
        $this->assertStringStartsWith('https://wa.me/18297778888?text=',
            $this->actingAs($this->cashier)->get(route('quotes.whatsapp', [$quote, 'phone' => '829 777 8888']))->headers->get('Location'));

        // Nada se movió por enviarla
        $this->assertEquals(50, (float) $this->soda->fresh()->stock);
        $this->assertSame('pending', $quote->fresh()->status);

        // Anulada: no se envía
        app(\App\Services\QuoteService::class)->void($quote, 'Cliente desistió', $this->supervisor);
        $this->actingAs($this->supervisor)->from(route('quotes.index'))->get(route('quotes.whatsapp', $quote))
            ->assertRedirect(route('quotes.index'))->assertSessionHas('error');

        // Inventario no tiene acceso a ventas
        $stock = User::factory()->create();
        $stock->assignRole('Inventario');
        $this->actingAs($stock)->get(route('quotes.whatsapp', $quote))->assertForbidden();
    }

    public function test_quote_does_not_touch_inventory_cash_or_ncf(): void
    {
        $quote = $this->createQuote();

        $this->assertSame('PC-' . str_pad((string) $quote->id, 8, '0', STR_PAD_LEFT), $quote->number);
        $this->assertEquals(354, (float) $quote->total);
        $this->assertSame('pending', $quote->status);
        $this->assertSame(today()->addDays(3)->toDateString(), $quote->valid_until->toDateString());

        // Nada se movió
        $this->assertEquals(50, (float) $this->soda->fresh()->stock);
        $this->assertSame(0, InventoryMovement::count());
        $this->assertSame(0, CashMovement::count());
        $this->assertSame(0, Sale::count());
        $this->assertSame(1, NcfSequence::where('ncf_type', 'B02')->value('next_number'));
        $this->assertEquals(1000, $this->session->fresh()->summary()['expected_cash']);

        // El papel dice que no es factura
        $this->actingAs($this->cashier)->get(route('quotes.print', $quote))->assertOk()
            ->assertSee('PRE-CUENTA')->assertSee('NO ES FACTURA')->assertSee($quote->number);
    }

    public function test_quote_is_converted_into_a_real_invoice(): void
    {
        $quote = $this->createQuote();

        // Se recupera escribiendo "PC45" (sin ceros ni guion)
        $data = $this->actingAs($this->cashier)->getJson(route('pos.quotes.lookup', ['code' => 'pc' . $quote->id]))
            ->assertOk()->json();
        $this->assertSame($quote->id, $data['quote']['id']);
        $this->assertEquals(3, $data['items'][0]['quantity']);
        $this->assertSame([], $data['changes']);

        // Se cobra: factura con NCF, baja inventario, entra dinero
        $this->actingAs($this->cashier)->postJson(route('pos.store'), [
            'quote_id' => $quote->id,
            'items' => [['product_id' => $this->soda->id, 'quantity' => 3, 'unit' => 'base']],
            'payments' => [['method' => 'cash', 'amount' => 354]],
            'ncf_type' => 'B02',
        ])->assertOk();

        $sale = Sale::firstOrFail();
        $this->assertSame('B0200000001', $sale->ncf_number);
        $this->assertEquals(47, (float) $this->soda->fresh()->stock);
        $this->assertEquals(1354, $this->session->fresh()->summary()['expected_cash']);

        $quote->refresh();
        $this->assertSame('invoiced', $quote->status);
        $this->assertSame($sale->id, $quote->sale_id);

        // No se puede volver a cobrar ni a recuperar
        $this->actingAs($this->cashier)->getJson(route('pos.quotes.lookup', ['code' => $quote->number]))->assertStatus(422)
            ->assertJsonFragment(['success' => false]);
        $this->actingAs($this->cashier)->postJson(route('pos.store'), [
            'quote_id' => $quote->id,
            'items' => [['product_id' => $this->soda->id, 'quantity' => 3]],
            'payments' => [['method' => 'cash', 'amount' => 354]], 'ncf_type' => 'B02',
        ])->assertStatus(422);
        $this->assertSame(1, Sale::count());
        $this->assertEquals(47, (float) $this->soda->fresh()->stock);
    }

    public function test_price_changes_are_reported_and_today_price_is_charged(): void
    {
        $quote = $this->createQuote();
        $this->soda->update(['sale_price' => 125]);

        $data = $this->actingAs($this->cashier)->getJson(route('pos.quotes.lookup', ['code' => $quote->number]))->assertOk()->json();
        $this->assertSame(['REFRESCO: 118.00 → 125.00'], $data['changes']);
        $this->assertEquals(125, $data['items'][0]['product']['price']);
    }

    public function test_quote_uses_promotions_and_wholesale_like_the_register(): void
    {
        Promotion::create(['name' => '2x1', 'product_id' => $this->soda->id, 'type' => 'bundle', 'bundle_qty' => 2, 'bundle_price' => 118,
            'starts_at' => today(), 'ends_at' => today()->addWeek(), 'active' => true]);

        $quote = $this->createQuote(); // 3 refrescos: 2x1 + 1 = 236
        $this->assertEquals(236, (float) $quote->total);
        $this->assertEquals(118, (float) $quote->savings);
        $this->assertStringContainsString('Oferta', $quote->items->first()->price_label);

        // Cliente mayorista: el cliente queda guardado y se carga al recuperar
        $this->soda->update(['wholesale_price' => 100]);
        $colmado = Customer::create(['full_name' => 'Colmado', 'wholesale' => true]);
        $quote = $this->createQuote(['customer_id' => $colmado->id]);
        $this->assertSame('COLMADO', $quote->customer_name);

        $data = $this->actingAs($this->cashier)->getJson(route('pos.quotes.lookup', ['code' => $quote->number]))->assertOk()->json();
        $this->assertSame($colmado->id, $data['customer']['id']);
        $this->assertTrue($data['customer']['wholesale']);
    }

    public function test_expired_and_voided_quotes_cannot_be_used(): void
    {
        $expired = $this->createQuote();
        $expired->update(['valid_until' => today()->subDay()]);
        $this->assertSame('expired', $expired->fresh()->effective_status);
        $this->actingAs($this->cashier)->getJson(route('pos.quotes.lookup', ['code' => $expired->number]))->assertStatus(422);

        // El cajero no puede anular; el supervisor sí, con motivo
        $quote = $this->createQuote();
        $this->actingAs($this->cashier)->post(route('quotes.void', $quote), ['reason' => 'Cliente desistió'])->assertForbidden();
        $this->actingAs($this->supervisor)->post(route('quotes.void', $quote), ['reason' => 'Cliente desistió'])->assertSessionHas('success');
        $this->assertSame('voided', $quote->fresh()->status);
        $this->actingAs($this->cashier)->getJson(route('pos.quotes.lookup', ['code' => $quote->number]))->assertStatus(422);

        // No existe
        $this->actingAs($this->cashier)->getJson(route('pos.quotes.lookup', ['code' => 'PC-99999']))->assertNotFound();
    }

    public function test_quote_list_for_supervisor_only(): void
    {
        $this->createQuote();

        $this->actingAs($this->supervisor)->get(route('quotes.index'))->assertOk()->assertSee('PC-');
        $this->actingAs($this->supervisor)->get(route('quotes.index', ['status' => 'pending']))->assertOk();
        $this->actingAs($this->cashier)->get(route('quotes.index'))->assertForbidden();

        // Un cajero no mete descuento en una pre-cuenta (mismo control que en la venta)
        $this->actingAs($this->cashier)->postJson(route('pos.quotes.store'), [
            'items' => [['product_id' => $this->soda->id, 'quantity' => 1, 'discount' => 20]],
        ])->assertStatus(422);
    }
}
