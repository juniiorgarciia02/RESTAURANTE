<?php

namespace Tests\Feature;

use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\CashSession;
use App\Models\CompanySetting;
use App\Models\NcfSequence;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Sale;
use App\Models\User;
use App\Services\SaleService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PosSaleTest extends TestCase
{
    use RefreshDatabase;

    private User $cashier;
    private CashSession $session;
    private Product $soda;      // 118.00 con ITBIS 18%
    private Product $rice;      // 50.00 exento
    private Product $cheese;    // 45.00 / lb exento, por peso

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        CompanySetting::create(['inventory_mode' => 'recipes', 'name' => 'Super Prueba', 'rnc' => '131000001']);

        $this->cashier = User::factory()->create();
        $this->cashier->assignRole('Supervisor'); // vende, aplica descuentos y anula

        $register = CashRegister::create(['name' => 'Caja 1', 'code' => 'C01']);

        $this->session = CashSession::create([
            'cash_register_id' => $register->id,
            'opened_by' => $this->cashier->id,
            'opening_balance' => 1000,
            'status' => 'open',
            'opened_at' => now(),
        ]);

        $category = ProductCategory::create(['name' => 'General']);

        $this->soda = Product::create([
            'category_id' => $category->id, 'name' => 'Refresco 2L', 'barcode' => '7501234567890',
            'unit' => 'unit', 'sale_price' => 118, 'cost_price' => 80, 'tax_rate' => 18, 'stock' => 10,
        ]);

        $this->rice = Product::create([
            'category_id' => $category->id, 'name' => 'Arroz 1lb', 'barcode' => '7460000000011',
            'unit' => 'unit', 'sale_price' => 50, 'cost_price' => 40, 'tax_rate' => 0, 'stock' => 20,
        ]);

        $this->cheese = Product::create([
            'category_id' => $category->id, 'name' => 'Queso de freír', 'internal_code' => '00123',
            'unit' => 'lb', 'sale_price' => 45, 'cost_price' => 30, 'tax_rate' => 0, 'stock' => 10,
        ]);
    }

    public function test_line_calculation_extracts_itbis_from_price(): void
    {
        $line = SaleService::calculateLine(2, 118, 18);

        $this->assertSame(236.0, (float) $line['total']);
        $this->assertSame(36.0, (float) $line['tax']);
        $this->assertSame(200.0, (float) $line['subtotal']);
    }

    public function test_weighted_line_rounds_half_up_without_float_errors(): void
    {
        $line = SaleService::calculateLine(1.255, 45, 0);

        $this->assertSame(56.48, (float) $line['total']);
    }

    public function test_sale_with_mixed_payments_updates_stock_cash_and_totals(): void
    {
        $response = $this->actingAs($this->cashier)->postJson(route('pos.store'), [
            'items' => [
                ['product_id' => $this->soda->id, 'quantity' => 2],
                ['product_id' => $this->rice->id, 'quantity' => 1],
                // El navegador NO puede cambiar el precio de un producto que no lo permite
                ['product_id' => $this->cheese->id, 'quantity' => 1.5, 'unit_price' => 1],
            ],
            'payments' => [
                ['method' => 'card', 'amount' => 100, 'reference' => '4521'],
                ['method' => 'cash', 'amount' => 500],
            ],
        ]);

        $response->assertOk()->assertJson(['success' => true]);

        $sale = Sale::with('items', 'payments')->first();

        // 236 + 50 + 67.50 = 353.50 ; ITBIS solo del refresco = 36
        $this->assertEquals(353.50, (float) $sale->total);
        $this->assertEquals(36.00, (float) $sale->tax);
        $this->assertEquals(317.50, (float) $sale->subtotal);
        $this->assertEquals(600.00, (float) $sale->amount_received);
        $this->assertEquals(246.50, (float) $sale->change_amount);
        $this->assertSame('CONSUMIDOR FINAL', $sale->customer_name);

        // Pagos: tarjeta 100 y efectivo aplicado 253.50 (500 - 246.50 de cambio)
        $this->assertEquals(100.00, (float) $sale->payments->firstWhere('method', 'card')->amount);
        $this->assertEquals(253.50, (float) $sale->payments->firstWhere('method', 'cash')->amount);

        $this->assertEquals(8, (float) $this->soda->fresh()->stock);
        $this->assertEquals(19, (float) $this->rice->fresh()->stock);
        $this->assertEquals(8.5, (float) $this->cheese->fresh()->stock);

        $summary = $this->session->fresh()->summary();
        $this->assertEquals(1253.50, $summary['expected_cash']);
        $this->assertEquals(100.00, $summary['by_method']['card']);

        // Las pantallas de la venta cargan
        $admin = User::factory()->create();
        $admin->assignRole('Administrador');

        $this->actingAs($admin)->get(route('sales.show', $sale))->assertOk()->assertSee('REFRESCO 2L');
        $this->actingAs($admin)->get(route('sales.receipt', $sale))->assertOk()->assertSee('ITBIS 18%');
        $this->actingAs($admin)->get(route('sales.receipt.pdf', $sale))->assertOk();
        $this->actingAs($admin)->get(route('sales.index'))->assertOk()->assertSee($sale->invoice_number);
    }

    public function test_payment_must_cover_total(): void
    {
        $this->actingAs($this->cashier)->postJson(route('pos.store'), [
            'items' => [['product_id' => $this->soda->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 100]],
        ])->assertStatus(422);

        $this->assertSame(0, Sale::count());
        $this->assertEquals(10, (float) $this->soda->fresh()->stock);
    }

    public function test_card_cannot_exceed_total(): void
    {
        $this->actingAs($this->cashier)->postJson(route('pos.store'), [
            'items' => [['product_id' => $this->soda->id, 'quantity' => 1]],
            'payments' => [['method' => 'card', 'amount' => 200]],
        ])->assertStatus(422);
    }

    public function test_unit_products_reject_fractional_quantities(): void
    {
        $this->actingAs($this->cashier)->postJson(route('pos.store'), [
            'items' => [['product_id' => $this->soda->id, 'quantity' => 1.5]],
            'payments' => [['method' => 'cash', 'amount' => 500]],
        ])->assertStatus(422);
    }

    public function test_cannot_sell_without_open_session(): void
    {
        $other = User::factory()->create();
        $other->assignRole('Cajero');

        $this->actingAs($other)->postJson(route('pos.store'), [
            'items' => [['product_id' => $this->soda->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 118]],
        ])->assertStatus(422)->assertJson(['success' => false]);
    }

    public function test_ncf_is_assigned_and_credito_fiscal_requires_rnc(): void
    {
        CompanySetting::first()->update(['ncf_enabled' => true]);

        foreach (['B01', 'B02'] as $type) {
            NcfSequence::create([
                'ncf_type' => $type, 'range_from' => 1, 'range_to' => 100, 'next_number' => 1,
                'expiration_date' => now()->addYear(), 'active' => true,
            ]);
        }

        $base = [
            'items' => [['product_id' => $this->soda->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 118]],
        ];

        // B01 sin RNC: rechazado
        $this->actingAs($this->cashier)->postJson(route('pos.store'), $base + ['ncf_type' => 'B01'])
            ->assertStatus(422);

        // B01 con RNC
        $this->actingAs($this->cashier)->postJson(route('pos.store'), $base + [
            'ncf_type' => 'B01',
            'customer_document_type' => 'rnc',
            'customer_document_number' => '1-31-00000-2',
            'customer_name' => 'Empresa XYZ SRL',
        ])->assertOk()->assertJson(['ncf_number' => 'B0100000001']);

        // B02 consumidor final
        $this->actingAs($this->cashier)->postJson(route('pos.store'), $base + ['ncf_type' => 'B02'])
            ->assertOk()->assertJson(['ncf_number' => 'B0200000001']);

        $b01 = Sale::where('ncf_type', 'B01')->first();
        $this->assertSame('131000002', $b01->customer_document_number);
        $this->assertSame('Empresa XYZ SRL', $b01->customer_name);
    }

    public function test_electronic_mode_uses_e_series_and_is_sent_after_response(): void
    {
        CompanySetting::first()->update(['ncf_enabled' => true, 'ecf_enabled' => true]);

        NcfSequence::create([
            'ncf_type' => 'E32', 'range_from' => 1, 'range_to' => 1000, 'next_number' => 1,
            'expiration_date' => now()->addYear(), 'active' => true,
        ]);

        $this->actingAs($this->cashier)->postJson(route('pos.store'), [
            'items' => [['product_id' => $this->rice->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 50]],
            'ncf_type' => 'E32',
        ])->assertOk()->assertJson(['ncf_number' => 'E320000000001']);

        // El envío ocurre después de responder al cajero; el sandbox lo acepta
        $sale = Sale::first();
        $this->assertSame('accepted', $sale->ecf_status);
        $this->assertMatchesRegularExpression('/^[0-9A-F]{6}$/', $sale->ecf_security_code);
        $this->assertStringContainsString('ConsultaTimbreFC', $sale->ecf_qr_url); // consumo < 250k
    }

    public function test_void_restores_stock_and_registers_cash_out(): void
    {
        $this->actingAs($this->cashier)->postJson(route('pos.store'), [
            'items' => [['product_id' => $this->soda->id, 'quantity' => 3]],
            'payments' => [['method' => 'cash', 'amount' => 354]],
        ])->assertOk();

        $sale = Sale::first();
        $this->assertEquals(7, (float) $this->soda->fresh()->stock);

        $this->actingAs($this->cashier)
            ->post(route('sales.void', $sale), ['reason' => 'Cliente desistió de la compra'])
            ->assertRedirect();

        $this->assertSame('voided', $sale->fresh()->status);
        $this->assertEquals(10, (float) $this->soda->fresh()->stock);
        $this->assertEquals(1000, $this->session->fresh()->summary()['expected_cash']);
        $this->assertSame(1, CashMovement::where('reference_type', 'sale_void')->count());

        // No se puede anular dos veces
        $this->actingAs($this->cashier)
            ->post(route('sales.void', $sale), ['reason' => 'Segundo intento'])
            ->assertSessionHas('error');
        $this->assertEquals(10, (float) $this->soda->fresh()->stock);
    }

    public function test_cashier_role_cannot_void(): void
    {
        $this->actingAs($this->cashier)->postJson(route('pos.store'), [
            'items' => [['product_id' => $this->rice->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 50]],
        ])->assertOk();

        $plain = User::factory()->create();
        $plain->assignRole('Cajero');

        $this->actingAs($plain)
            ->post(route('sales.void', Sale::first()), ['reason' => 'Intento sin permiso'])
            ->assertForbidden();
    }

    public function test_discount_requires_permission(): void
    {
        $plain = User::factory()->create();
        $plain->assignRole('Cajero');

        CashSession::create([
            'cash_register_id' => CashRegister::create(['name' => 'Caja 2', 'code' => 'C02'])->id,
            'opened_by' => $plain->id, 'opening_balance' => 0, 'status' => 'open', 'opened_at' => now(),
        ]);

        $this->actingAs($plain)->postJson(route('pos.store'), [
            'items' => [['product_id' => $this->soda->id, 'quantity' => 1, 'discount' => 10]],
            'payments' => [['method' => 'cash', 'amount' => 118]],
        ])->assertStatus(422);
    }

    public function test_scale_label_barcode_is_parsed(): void
    {
        CompanySetting::first()->update([
            'scale_barcode_enabled' => true,
            'scale_barcode_prefix' => '2',
            'scale_item_code_length' => 5,
            'scale_value_type' => 'weight',
            'scale_value_decimals' => 3,
        ]);

        // Prefijo de 1 dígito => el valor ocupa 6 dígitos:
        // 2 00123 001250 2  => PLU 00123, 1.250 lb (2 = dígito verificador EAN-13)
        $this->actingAs($this->cashier)
            ->getJson(route('pos.lookup', ['code' => '2001230012502']))
            ->assertOk()
            ->assertJsonPath('product.id', $this->cheese->id)
            ->assertJsonPath('product.quantity', 1.25);

        // Dígito verificador incorrecto: no se acepta
        $this->actingAs($this->cashier)
            ->getJson(route('pos.lookup', ['code' => '2001230012507']))
            ->assertNotFound();
    }

    public function test_scale_label_tester_explains_result(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Administrador');

        $params = ['prefix' => '2', 'item_length' => 5, 'value_type' => 'weight', 'decimals' => 3];

        $this->actingAs($admin)
            ->getJson(route('company-settings.scale-test', $params + ['code' => '2001230012502']))
            ->assertOk()
            ->assertJson(['ok' => true, 'item_code' => '00123', 'weight' => 1.25, 'product' => 'QUESO DE FREÍR']);

        $this->actingAs($admin)
            ->getJson(route('company-settings.scale-test', $params + ['code' => '2009990012503']))
            ->assertOk()
            ->assertJson(['ok' => false, 'item_code' => '00999']);
    }

    public function test_close_session_calculates_difference(): void
    {
        $this->actingAs($this->cashier)->postJson(route('pos.store'), [
            'items' => [['product_id' => $this->soda->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 200]],
        ])->assertOk();

        // Esperado: 1000 + 118 = 1118 ; contado 1100 => faltante 18
        $this->actingAs($this->cashier)
            ->post(route('cash-sessions.close', $this->session), ['counted_cash' => 1100])
            ->assertRedirect(route('cash-sessions.show', $this->session));

        $session = $this->session->fresh();
        $this->assertSame('closed', $session->status);
        $this->assertEquals(1118, (float) $session->expected_cash);
        $this->assertEquals(-18, (float) $session->difference);
    }

    public function test_only_one_open_session_per_register(): void
    {
        $other = User::factory()->create();
        $other->assignRole('Cajero');

        $this->actingAs($other)
            ->post(route('cash-sessions.open'), ['cash_register_id' => $this->session->cash_register_id, 'opening_balance' => 500])
            ->assertSessionHas('error');

        $this->assertSame(1, CashSession::where('status', 'open')->count());
    }
}
