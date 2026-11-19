<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\CashSession;
use App\Models\CompanySetting;
use App\Models\NcfSequence;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Sale;
use App\Models\User;
use App\Services\Ecf\EcfService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Colmado sin internet (en la montaña): se vende igual, las facturas quedan en
 * contingencia y se avisa en la caja, en la campana y en el reporte de la contable.
 */
class EcfOfflineTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $cashier;
    private Product $soda;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        CompanySetting::create(['name' => 'Colmado', 'rnc' => '131000001', 'ncf_enabled' => true, 'ecf_enabled' => true]);
        NcfSequence::create(['ncf_type' => 'E32', 'range_from' => 1, 'range_to' => 100, 'next_number' => 1, 'expiration_date' => now()->addYear(), 'active' => true]);

        $this->admin = User::factory()->create();
        $this->admin->assignRole('Administrador');
        $this->cashier = User::factory()->create();
        $this->cashier->assignRole('Cajero');

        foreach ([$this->admin, $this->cashier] as $i => $user) {
            $register = CashRegister::create(['name' => 'Caja ' . ($i + 1), 'code' => 'C0' . ($i + 1)]);
            CashSession::create(['cash_register_id' => $register->id, 'opened_by' => $user->id, 'opening_balance' => 0, 'status' => 'open', 'opened_at' => now()]);
        }

        $cat = ProductCategory::create(['name' => 'G']);
        $this->soda = Product::create(['category_id' => $cat->id, 'name' => 'Refresco', 'barcode' => '111', 'sale_price' => 118, 'tax_rate' => 18, 'stock' => 100]);

        config(['pos.ecf_sandbox_offline' => true]); // sin internet
    }

    private function sell(User $user): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($user)->postJson(route('pos.store'), [
            'items' => [['product_id' => $this->soda->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 118]],
            'ncf_type' => 'E32',
        ])->assertOk();
    }

    public function test_cashier_keeps_selling_and_sees_the_pending_notice(): void
    {
        $this->sell($this->cashier)->assertJson(['ecf_unsent' => 0]); // la recién hecha no alarma
        $first = Sale::first();
        $this->assertSame('contingency', $first->ecf_status);

        $this->travel(5)->minutes();

        // La siguiente venta ya avisa de la anterior
        $this->sell($this->cashier)->assertJson(['ecf_unsent' => 1]);

        $this->actingAs($this->cashier)->get(route('pos.index'))
            ->assertOk()
            ->assertSee('pendiente(s) de envío a la DGII')
            ->assertSee('se envían solas cuando vuelva el internet');

        // La cajera no ve el reporte de la contable
        $this->actingAs($this->cashier)->get(route('reports.ecf'))->assertForbidden();
    }

    public function test_no_notice_when_everything_was_sent(): void
    {
        config(['pos.ecf_sandbox_offline' => false]);
        $this->sell($this->cashier);
        $this->travel(5)->minutes();

        $this->sell($this->cashier)->assertJson(['ecf_unsent' => 0]);
        $html = $this->actingAs($this->cashier)->get(route('pos.index'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/id="ecfBanner" class="[^"]*d-none/', $html);
    }

    public function test_bell_and_report_show_unsent_invoices(): void
    {
        $this->sell($this->admin);
        $sale = Sale::first();
        $this->travel(3)->hours();

        $bell = $this->actingAs($this->admin)->getJson(route('notifications.data'))->assertOk()->json('dropdown');
        $this->assertStringContainsString('1 factura electrónica sin enviar a la DGII', $bell);
        $this->assertStringContainsString('hace 3 h', $bell);

        $this->actingAs($this->admin)->get(route('reports.ecf', ['status' => 'unsent']))
            ->assertOk()
            ->assertSee($sale->ncf_number)
            ->assertSee('Contingencia')
            ->assertSee('no se puede retener ni escoger');

        $csv = $this->actingAs($this->admin)->get(route('reports.ecf', ['status' => 'unsent', 'export' => 'csv']))->assertOk()->getContent();
        $this->assertStringContainsString($sale->ncf_number, $csv);
        $this->assertStringContainsString('Contingencia', $csv);
    }

    public function test_after_days_offline_the_owner_sends_everything_with_one_button(): void
    {
        $this->sell($this->admin);
        $sale = Sale::first();

        // 4 días sin internet: el reintento automático ya no la toma
        $this->travel(96)->hours();
        $this->assertFalse(app(EcfService::class)->pendingDocuments()->contains('id', $sale->id));

        $bell = $this->actingAs($this->admin)->getJson(route('notifications.data'))->json('dropdown');
        $this->assertStringContainsString('pasaron 72 h sin enviarse', $bell);

        // Todavía sin internet: avisa y no se queda probando factura por factura
        $this->actingAs($this->admin)->from(route('ecf.index'))->post(route('ecf.process'))
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'verifique el internet'));
        $this->assertSame('contingency', $sale->fresh()->ecf_status);

        // Llega a un lugar con señal y pulsa el botón
        config(['pos.ecf_sandbox_offline' => false]);
        $this->actingAs($this->admin)->from(route('ecf.index'))->post(route('ecf.process'))
            ->assertSessionHas('success', fn ($m) => str_contains($m, '1 aceptado'));

        $this->assertSame('accepted', $sale->fresh()->ecf_status);
        $this->assertSame(0, app(EcfService::class)->unsentSummary()['unsent']);
    }
}
