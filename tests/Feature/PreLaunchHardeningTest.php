<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\CashSession;
use App\Models\CompanySetting;
use App\Models\CreditNote;
use App\Models\Customer;
use App\Models\ExpenseCategory;
use App\Models\NcfSequence;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Ecf\EcfService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Endurecimiento antes de la entrega: caja, roles, NCF, período fiscal y e-CF.
 */
class PreLaunchHardeningTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private CashSession $session;
    private Product $soda;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        CompanySetting::create(['name' => 'Super', 'rnc' => '131123456', 'ncf_enabled' => true]);

        foreach (['B01', 'B02', 'B04', 'E31', 'E32', 'E34'] as $type) {
            NcfSequence::create([
                'ncf_type' => $type, 'range_from' => 1, 'range_to' => 1000, 'next_number' => 1,
                'expiration_date' => now()->addYear(), 'active' => true,
            ]);
        }

        $this->admin = User::factory()->create();
        $this->admin->assignRole('Administrador');

        $this->session = CashSession::create([
            'cash_register_id' => CashRegister::create(['name' => 'Caja 1', 'code' => 'C01'])->id,
            'opened_by' => $this->admin->id, 'opening_balance' => 1000, 'status' => 'open', 'opened_at' => now(),
        ]);

        $this->soda = Product::create([
            'category_id' => ProductCategory::create(['name' => 'G'])->id,
            'name' => 'Refresco', 'unit' => 'unit', 'sale_price' => 118, 'tax_rate' => 18, 'stock' => 100, 'cost_price' => 80,
        ]);
    }

    private function sell(string $ncf, float $cash = 118, int $qty = 1): Sale
    {
        $this->actingAs($this->admin)->postJson(route('pos.store'), [
            'items' => [['product_id' => $this->soda->id, 'quantity' => $qty]],
            'payments' => [['method' => 'cash', 'amount' => $cash]],
            'ncf_type' => $ncf,
        ])->assertOk();

        return Sale::latest('id')->first();
    }

    /* ---------------- Caja ---------------- */

    public function test_cash_outflows_cannot_exceed_drawer_or_hit_closed_session(): void
    {
        ExpenseCategory::create(['name' => 'Generales']);

        // Gasto de caja mayor al efectivo (1,000)
        $this->actingAs($this->admin)->post(route('expenses.store'), [
            'expense_category_id' => \App\Models\ExpenseCategory::value('id'), 'amount' => 1500, 'description' => 'Hielo', 'paid_from_cash' => 1,
        ])->assertSessionHasErrors('amount');

        // Retiro mayor al efectivo
        $this->actingAs($this->admin)->post(route('cash-sessions.movement', $this->session), [
            'type' => 'expense', 'amount' => 5000, 'description' => 'Retiro a bóveda',
        ])->assertSessionHas('error');

        // Un gasto dentro del efectivo sí
        $this->actingAs($this->admin)->post(route('expenses.store'), [
            'expense_category_id' => \App\Models\ExpenseCategory::value('id'), 'amount' => 300, 'description' => 'Hielo', 'paid_from_cash' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertEquals(700, $this->session->fresh()->summary()['expected_cash']);

        // Anular una venta en efectivo cuando ya no está el dinero en la gaveta
        $sale = $this->sell('B02', 118);
        $this->actingAs($this->admin)->post(route('cash-sessions.movement', $this->session), [
            'type' => 'expense', 'amount' => 818, 'description' => 'Retiro a bóveda',
        ])->assertSessionMissing('error');
        $this->actingAs($this->admin)->post(route('sales.void', $sale), ['reason' => 'Error de cajero'])->assertSessionHas('error');
        $this->assertSame('completed', $sale->fresh()->status);

        // Movimiento sobre un turno cerrado
        $this->session->update(['status' => 'closed']);
        $this->actingAs($this->admin)->post(route('cash-sessions.movement', $this->session), [
            'type' => 'income', 'amount' => 10, 'description' => 'Cambio',
        ])->assertSessionHas('error');
    }

    /* ---------------- Roles ---------------- */

    public function test_admin_role_is_locked_and_seeder_keeps_custom_permissions(): void
    {
        $adminRole = Role::where('name', 'Administrador')->first();

        $this->actingAs($this->admin)->put(route('roles.update', $adminRole), ['name' => 'Jefe', 'permissions' => []])
            ->assertSessionHas('error');
        $this->assertSame('Administrador', $adminRole->fresh()->name);
        $this->assertTrue($this->admin->fresh()->can('admin.view'));

        // Nombre duplicado
        $cashier = Role::where('name', 'Cajero')->first();
        $this->actingAs($this->admin)->put(route('roles.update', $cashier), ['name' => 'Supervisor', 'permissions' => []])
            ->assertSessionHasErrors('name');

        // El cliente le da descuentos al Cajero; una actualización vuelve a correr el seeder
        $cashier->givePermissionTo('sales.discount');
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->assertTrue($cashier->fresh()->hasPermissionTo('sales.discount'));
    }

    public function test_login_page_explains_password_reset_without_mail(): void
    {
        config(['mail.default' => 'log']);
        $this->get('/login')->assertOk()->assertSee('Pídale al administrador');
    }

    /* ---------------- NCF ---------------- */

    public function test_ncf_alerts_reactivation_and_expiration(): void
    {
        $this->assertSame([], NcfSequence::alerts());

        // Sin rango de notas de crédito
        $b04 = NcfSequence::where('ncf_type', 'B04')->first();
        $this->actingAs($this->admin)->put(route('ncf-sequences.deactivate', $b04));
        $alerts = collect(NcfSequence::alerts());
        $this->assertTrue($alerts->contains(fn ($a) => $a['type'] === 'B04' && str_contains($a['message'], 'devoluciones')));

        // Reactivar lo corrige
        $this->actingAs($this->admin)->put(route('ncf-sequences.activate', $b04))->assertSessionHas('success');
        $this->assertTrue($b04->fresh()->active);

        // Pocos B02 según el consumo de la semana: 990 usados de 1000 → quedan 10
        NcfSequence::where('ncf_type', 'B02')->update(['next_number' => 991]);
        $alerts = collect(NcfSequence::alerts());
        $this->assertTrue($alerts->contains(fn ($a) => $a['type'] === 'B02' && $a['level'] === 'danger'));

        // Por vencer en 10 días y prórroga de la DGII
        $b01 = NcfSequence::where('ncf_type', 'B01')->first();
        $b01->update(['expiration_date' => now()->addDays(10)]);
        $this->assertTrue(collect(NcfSequence::alerts())->contains(fn ($a) => $a['type'] === 'B01'));

        $this->actingAs($this->admin)->put(route('ncf-sequences.expiration', $b01), ['expiration_date' => now()->addYear()->toDateString()])
            ->assertSessionHas('success');
        $this->assertFalse(collect(NcfSequence::alerts())->contains(fn ($a) => $a['type'] === 'B01'));

        $this->actingAs($this->admin)->get(route('ncf-sequences.index'))->assertOk()->assertSee('Quedan 10');
        $this->actingAs($this->admin)->getJson(route('notifications.data'))->assertOk()->assertSee('Quedan 10');
    }

    /* ---------------- Período fiscal ---------------- */

    public function test_closed_fiscal_period_blocks_voids_purchases_and_expenses(): void
    {
        ExpenseCategory::create(['name' => 'Generales']);
        $supplier = Supplier::create(['name' => 'Distribuidora', 'document_number' => '101000001']);

        $sale = $this->sell('B02');
        $sale->forceFill(['created_at' => now()->subMonth()->startOfMonth()])->save();

        $closed = now()->subMonth()->endOfMonth()->toDateString();
        $this->actingAs($this->admin)->put(route('company-settings.update', CompanySetting::first()), [
            'name' => 'Super', 'rnc' => '131123456', 'ncf_enabled' => 1, 'closed_until' => $closed,
        ])->assertSessionHasNoErrors();
        $this->assertSame($closed, CompanySetting::first()->closed_until->toDateString());

        $this->actingAs($this->admin)->post(route('sales.void', $sale), ['reason' => 'Error de cajero'])->assertSessionHas('error');
        $this->assertSame('completed', $sale->fresh()->status);

        $this->actingAs($this->admin)->post(route('purchases.store'), [
            'supplier_id' => $supplier->id, 'purchase_date' => $closed, 'payment_status' => 'pending',
            'items' => [['product_id' => $this->soda->id, 'quantity' => 1, 'cost' => 80, 'tax_rate' => 0]],
        ])->assertSessionHasErrors('purchase_date');

        $this->actingAs($this->admin)->post(route('expenses.store'), [
            'expense_category_id' => \App\Models\ExpenseCategory::value('id'), 'amount' => 100, 'expense_date' => $closed,
        ])->assertSessionHasErrors('expense_date');

        // Hoy sí
        $this->actingAs($this->admin)->post(route('expenses.store'), ['expense_category_id' => \App\Models\ExpenseCategory::value('id'), 'amount' => 100])->assertSessionHasNoErrors();

        // No se puede "cerrar" el día de hoy o el futuro
        $this->actingAs($this->admin)->put(route('company-settings.update', CompanySetting::first()), [
            'name' => 'Super', 'rnc' => '131123456', 'ncf_enabled' => 1, 'closed_until' => now()->toDateString(),
        ])->assertSessionHasErrors('closed_until');
    }

    /* ---------------- 607 y e-CF ---------------- */

    public function test_607_splits_credit_note_and_excludes_rejected_ecf(): void
    {
        $customer = Customer::create(['full_name' => 'Colmado', 'document_type' => 'rnc', 'document_number' => '130000001', 'credit_limit' => 5000, 'credit_days' => 30]);

        // 354 = 118 efectivo + 236 crédito; devuelve todo: 236 a la cuenta, 118 en efectivo
        $this->actingAs($this->admin)->postJson(route('pos.store'), [
            'items' => [['product_id' => $this->soda->id, 'quantity' => 3]],
            'payments' => [['method' => 'cash', 'amount' => 118], ['method' => 'credit', 'amount' => 236]],
            'customer_id' => $customer->id, 'ncf_type' => 'B01',
        ])->assertOk();
        $sale = Sale::latest('id')->first();

        $this->actingAs($this->admin)->post(route('credit-notes.store', $sale), [
            'reason' => 'Devolución total', 'refund_method' => 'cash',
            'items' => [['sale_item_id' => $sale->items->first()->id, 'quantity' => 3, 'restock' => 1]],
        ])->assertSessionMissing('error');

        $txt = $this->actingAs($this->admin)->get(route('reports.dgii.export', ['607', 'txt', 'period' => now()->format('Ym')]))->getContent();
        $noteLine = collect(explode("\n", $txt))->first(fn ($l) => str_contains($l, CreditNote::first()->ncf_number));
        $fields = explode('|', trim($noteLine));
        $this->assertSame('118.00', $fields[16]); // efectivo
        $this->assertSame('236.00', $fields[19]); // a crédito (cuenta del cliente)

        // e-CF rechazado: fuera del 607
        $rejected = $this->sell('B02');
        $rejected->update(['ecf_status' => 'rejected']);
        $txt = $this->actingAs($this->admin)->get(route('reports.dgii.export', ['607', 'txt', 'period' => now()->format('Ym')]))->getContent();
        $this->assertStringNotContainsString($rejected->ncf_number, $txt);
    }

    public function test_ecf_retry_window_backoff_and_credit_note_requires_acceptance(): void
    {
        CompanySetting::first()->update(['ecf_enabled' => true]);
        config(['pos.ecf_sandbox_offline' => true]);

        $sale = $this->sell('E32');
        $this->assertSame('contingency', $sale->fresh()->ecf_status);

        // No se puede devolver ni anular un e-CF que no está aceptado ni rechazado
        $this->actingAs($this->admin)->post(route('credit-notes.store', $sale), [
            'reason' => 'Devolución', 'refund_method' => 'cash',
            'items' => [['sale_item_id' => $sale->items->first()->id, 'quantity' => 1, 'restock' => 1]],
        ])->assertSessionHas('error');
        $this->actingAs($this->admin)->post(route('sales.void', $sale), ['reason' => 'Error de cajero'])->assertSessionHas('error');
        $this->assertSame(0, CreditNote::count());

        // Espera creciente
        $this->assertSame(1, EcfService::retryDelayMinutes(1));
        $this->assertSame(1, EcfService::retryDelayMinutes(3));
        $this->assertSame(4, EcfService::retryDelayMinutes(5));
        $this->assertSame(30, EcfService::retryDelayMinutes(50));

        $ecf = app(EcfService::class);

        // Con 6 intentos debe esperar 8 minutos
        $sale->update(['ecf_attempts' => 6, 'ecf_last_attempt_at' => now()->subMinutes(5)]);
        $this->assertFalse($ecf->pendingDocuments()->contains('id', $sale->id));
        $sale->update(['ecf_last_attempt_at' => now()->subMinutes(9)]);
        $this->assertTrue($ecf->pendingDocuments()->contains('id', $sale->id));

        // Pasadas las 72 horas queda para revisión manual
        $sale->forceFill(['created_at' => now()->subHours(73)])->save();
        $this->assertFalse($ecf->pendingDocuments()->contains('id', $sale->id));
    }

    public function test_http_provider_sends_idempotency_key_and_treats_auth_errors_as_contingency(): void
    {
        CompanySetting::first()->update(['ecf_enabled' => true, 'ecf_provider' => 'http', 'ecf_api_url' => 'https://psfe.example.com/api']);
        Http::fake(['*' => Http::response(['message' => 'Unauthorized'], 401)]);

        $sale = $this->sell('E32');

        $this->assertSame('contingency', $sale->fresh()->ecf_status); // no "rechazado"
        Http::assertSent(fn ($request) => $request->hasHeader('Idempotency-Key', $sale->ncf_number));
    }
}
