<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\CashSession;
use App\Models\CompanySetting;
use App\Models\Customer;
use App\Models\ExpenseCategory;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Verifica que cada pantalla cargue sin errores y que los flujos básicos
 * de administración (crear producto, compra, ajuste, gasto) funcionen.
 */
class PagesSmokeTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        CompanySetting::create(['name' => 'Super Prueba', 'ncf_enabled' => true]);
        ProductCategory::create(['name' => 'General']);
        ExpenseCategory::create(['name' => 'Generales']);

        $this->admin = User::factory()->create();
        $this->admin->assignRole('Administrador');
    }

    public function test_admin_pages_load(): void
    {
        $register = CashRegister::create(['name' => 'Caja 1', 'code' => 'C01']);
        $session = CashSession::create([
            'cash_register_id' => $register->id, 'opened_by' => $this->admin->id,
            'opening_balance' => 0, 'status' => 'open', 'opened_at' => now(),
        ]);
        $product = Product::create(['category_id' => \App\Models\ProductCategory::value('id'), 'name' => 'Leche', 'sale_price' => 75, 'tax_rate' => 0, 'stock' => 5, 'min_stock' => 10]);
        $supplier = Supplier::create(['name' => 'Distribuidora', 'document_number' => '101000001']);
        $customer = Customer::create(['full_name' => 'Juan Pérez', 'document_type' => 'cedula', 'document_number' => '00100000001']);

        $routes = [
            route('dashboard'),
            route('pos.index'),
            route('cash-sessions.current'),
            route('cash-sessions.history'),
            route('cash-sessions.show', $session),
            route('cash-registers.index'),
            route('cash-registers.create'),
            route('cash-registers.edit', $register),
            route('sales.index'),
            route('customers.index'),
            route('customers.create'),
            route('customers.edit', $customer),
            route('products.index'),
            route('products.index', ['filter' => 'low']),
            route('products.create'),
            route('products.edit', $product),
            route('product-categories.index'),
            route('suppliers.index'),
            route('suppliers.create'),
            route('suppliers.edit', $supplier),
            route('purchases.index'),
            route('purchases.create'),
            route('inventory-movements.index'),
            route('inventory-movements.index', ['product_id' => $product->id]),
            route('inventory-adjustments.index'),
            route('inventory-adjustments.create', ['product_id' => $product->id]),
            route('expenses.index'),
            route('expenses.create'),
            route('expense-categories.index'),
            route('reports.profit'),
            route('ncf-sequences.index'),
            route('ncf-sequences.create'),
            route('company-settings.index'),
            route('company-settings.edit', CompanySetting::first()),
            route('product-categories.create'),
            route('expense-categories.create'),
            route('users.create'),
            route('reports.dgii'),
            route('reports.sales'),
            route('reports.inventory'),
            route('ecf.index'),
            route('ecf.index', ['kind' => 'credit-notes', 'status' => 'rejected']),
            route('backups.index'),
            route('products.import'),
            route('credit-notes.index'),
            route('receivables.index'),
            route('payables.index'),
            route('cash-sessions.print', $session),
            route('users.index'),
            route('roles.index'),
            route('roles.create'),
            route('activity-log.index'),
            route('notifications.data'),
        ];

        foreach ($routes as $url) {
            $response = $this->actingAs($this->admin)->get($url);
            $this->assertSame(200, $response->status(), "Falló {$url}: " . substr(strip_tags((string) $response->getContent()), 0, 300));
        }
    }

    public function test_cashier_is_sent_to_cash_session_after_login(): void
    {
        $cashier = User::factory()->create();
        $cashier->assignRole('Cajero');

        $this->actingAs($cashier)->get(route('dashboard'))->assertRedirect(route('cash-sessions.current'));
        $this->actingAs($cashier)->get(route('pos.index'))->assertRedirect(route('cash-sessions.current'));
        $this->actingAs($cashier)->get(route('products.index'))->assertForbidden();
    }

    public function test_product_purchase_adjustment_and_expense_flow(): void
    {
        $this->actingAs($this->admin)->post(route('products.store'), [
            'category_id' => \App\Models\ProductCategory::value('id'), 'name' => 'Pollo entero', 'unit' => 'lb', 'internal_code' => '00500',
            'sale_price' => 85, 'cost_price' => 60, 'tax_rate' => 0, 'initial_stock' => 20.5, 'min_stock' => 5, 'active' => 1,
        ])->assertRedirect(route('products.index'));

        $product = Product::where('name', 'POLLO ENTERO')->firstOrFail();
        $this->assertEquals(20.5, (float) $product->stock);

        $supplier = Supplier::create(['name' => 'Pollos del Cibao', 'document_number' => '101000002', 'credit_days' => 15]);

        $this->actingAs($this->admin)->post(route('purchases.store'), [
            'supplier_id' => $supplier->id,
            'purchase_date' => now()->toDateString(),
            'supplier_ncf' => 'B0100000099',
            'payment_status' => 'pending',
            'items' => [['product_id' => $product->id, 'quantity' => 100, 'cost' => 66, 'tax_rate' => 0]],
        ])->assertRedirect();

        $purchase = \App\Models\Purchase::first();
        $this->actingAs($this->admin)->get(route('purchases.show', $purchase))->assertOk()->assertSee('POLLOS DEL CIBAO');
        $this->assertSame('pending', $purchase->payment_status);
        $this->assertSame(now()->addDays(15)->toDateString(), $purchase->due_date->toDateString());

        $product->refresh();
        $this->assertEquals(120.5, (float) $product->stock);
        // Costo promedio: (20.5*60 + 100*66) / 120.5 = 64.979...
        $this->assertEqualsWithDelta(64.9793, (float) $product->cost_price, 0.001);

        // NCF del suplidor repetido: rechazado
        $this->actingAs($this->admin)->post(route('purchases.store'), [
            'supplier_id' => $supplier->id,
            'purchase_date' => now()->toDateString(),
            'supplier_ncf' => 'B0100000099',
            'payment_status' => 'paid',
            'items' => [['product_id' => $product->id, 'quantity' => 1, 'cost' => 66, 'tax_rate' => 0]],
        ])->assertSessionHasErrors('supplier_ncf');

        // Tras el error, el formulario reconstruye las líneas que se habían cargado
        $this->actingAs($this->admin)
            ->withSession(['_old_input' => ['items' => [['product_id' => $product->id, 'quantity' => 7, 'cost' => 66, 'tax_rate' => 0]]]])
            ->get(route('purchases.create'))
            ->assertOk()
            ->assertSee('"quantity":7', false)
            ->assertSee('POLLO ENTERO');

        $this->actingAs($this->admin)->post(route('inventory-adjustments.store'), [
            'product_id' => $product->id, 'physical_stock' => 118.25, 'description' => 'Conteo físico',
        ])->assertRedirect();

        $this->assertEquals(118.25, (float) $product->fresh()->stock);

        // Gasto sin turno abierto, pagado fuera de caja
        $this->actingAs($this->admin)->post(route('expenses.store'), [
            'expense_category_id' => \App\Models\ExpenseCategory::value('id'), 'amount' => 1500, 'description' => 'Fumigación',
        ])->assertRedirect(route('expenses.index'));
    }

    public function test_user_with_history_is_deactivated_and_cannot_log_in(): void
    {
        $cashier = User::factory()->create(['email' => 'cajera@super.test', 'password' => 'clave-segura-1']);
        $cashier->assignRole('Cajero');

        CashSession::create([
            'cash_register_id' => CashRegister::create(['name' => 'Caja 9', 'code' => 'C09'])->id,
            'opened_by' => $cashier->id, 'opening_balance' => 0, 'status' => 'closed', 'opened_at' => now(),
        ]);

        // Tiene historial: se desactiva en vez de borrarse
        $this->actingAs($this->admin)->delete(route('users.destroy', $cashier))->assertSessionHas('success');
        $this->assertFalse($cashier->fresh()->active);

        // No puede iniciar sesión
        auth()->logout();
        $this->post('/login', ['email' => 'cajera@super.test', 'password' => 'clave-segura-1']);
        $this->assertGuest();

        // Si tenía la sesión abierta, se le expulsa
        $this->actingAs($cashier->fresh())->get(route('cash-sessions.current'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_company_settings_update_with_new_fields(): void
    {
        $setting = CompanySetting::first();

        $this->actingAs($this->admin)->put(route('company-settings.update', $setting), [
            'name' => 'Supermercado La Esquina SRL',
            'rnc' => '1-31-12345-6',
            'ecf_enabled' => 1,
            'scale_barcode_enabled' => 1,
            'scale_barcode_prefix' => '2',
            'scale_item_code_length' => 5,
            'scale_value_type' => 'weight',
            'scale_value_decimals' => 3,
        ])->assertRedirect();

        $setting->refresh();
        $this->assertSame('131123456', $setting->rnc);
        $this->assertTrue($setting->ecf_enabled);
        $this->assertTrue($setting->ncf_enabled); // e-CF implica NCF
    }
}
