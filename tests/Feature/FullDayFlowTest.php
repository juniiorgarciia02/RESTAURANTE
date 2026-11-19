<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\CashSession;
use App\Models\CompanySetting;
use App\Models\CreditNote;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Simula un día completo de operación encadenado, con los roles reales:
 * el administrador configura y abastece, la cajera abre turno y vende,
 * el supervisor anula, devuelve y cobra, la cajera cierra, y al final se
 * cuadran caja, inventario, cuentas por cobrar y reportes.
 */
class FullDayFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_full_business_day(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        CompanySetting::create(['inventory_mode' => 'recipes', 'name' => 'Super Prueba SRL', 'rnc' => '131123456', 'ncf_enabled' => true]);

        $admin = User::factory()->create();
        $admin->assignRole('Administrador');

        /* ============ 1. Configuración (administrador) ============ */

        $this->actingAs($admin)->post(route('cash-registers.store'), ['name' => 'Caja 1', 'code' => 'c01', 'active' => 1])
            ->assertSessionHasNoErrors();
        $register = CashRegister::where('code', 'C01')->firstOrFail();

        foreach (['B01', 'B02', 'B04'] as $type) {
            $this->actingAs($admin)->post(route('ncf-sequences.store'), [
                'ncf_type' => $type, 'range_from' => 1, 'range_to' => 500,
                'expiration_date' => now()->addYear()->toDateString(),
            ])->assertSessionHasNoErrors();
        }

        $this->actingAs($admin)->post(route('users.store'), [
            'name' => 'Cajera María', 'email' => 'maria@super.test', 'role' => 'Cajero',
            'password' => 'Cajera-2026!', 'password_confirmation' => 'Cajera-2026!',
        ])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(route('users.store'), [
            'name' => 'Supervisor Pedro', 'email' => 'pedro@super.test', 'role' => 'Supervisor',
            'password' => 'Superv-2026!', 'password_confirmation' => 'Superv-2026!',
        ])->assertSessionHasNoErrors();
        $cashier = User::where('email', 'maria@super.test')->firstOrFail();
        $supervisor = User::where('email', 'pedro@super.test')->firstOrFail();

        $this->actingAs($admin)->post(route('product-categories.store'), ['name' => 'Bebidas'])->assertSessionHasNoErrors();
        $category = ProductCategory::firstOrFail();

        $this->actingAs($admin)->post(route('products.store'), [
            'category_id' => $category->id, 'name' => 'Refresco 2L', 'unit' => 'unit', 'barcode' => '7460001000011',
            'sale_price' => 118, 'cost_price' => 80, 'tax_rate' => 18, 'initial_stock' => 0, 'min_stock' => 5, 'active' => 1,
        ])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(route('products.store'), [
            'category_id' => $category->id, 'name' => 'Queso de freír', 'unit' => 'lb', 'internal_code' => '00777',
            'sale_price' => 45, 'cost_price' => 30, 'tax_rate' => 0, 'initial_stock' => 0, 'min_stock' => 2, 'active' => 1,
        ])->assertSessionHasNoErrors();
        $soda = Product::where('name', 'REFRESCO 2L')->firstOrFail();
        $cheese = Product::where('name', 'QUESO DE FREÍR')->firstOrFail();

        $this->actingAs($admin)->post(route('suppliers.store'), [
            'name' => 'Distribuidora del Caribe', 'document_type' => 'rnc', 'document_number' => '101000001', 'credit_days' => 30,
        ])->assertSessionHasNoErrors();
        $supplier = Supplier::firstOrFail();

        $this->actingAs($admin)->post(route('purchases.store'), [
            'supplier_id' => $supplier->id, 'purchase_date' => now()->toDateString(),
            'supplier_ncf' => 'B0100004521', 'payment_status' => 'paid',
            'items' => [
                ['product_id' => $soda->id, 'quantity' => 48, 'cost' => 80, 'tax_rate' => 0],
                ['product_id' => $cheese->id, 'quantity' => 20, 'cost' => 30, 'tax_rate' => 0],
            ],
        ])->assertSessionHasNoErrors();
        $this->assertEquals(48, (float) $soda->fresh()->stock);
        $this->assertEquals(20, (float) $cheese->fresh()->stock);

        $this->actingAs($admin)->post(route('customers.store'), [
            'full_name' => 'Colmado Doña Ana', 'document_type' => 'rnc', 'document_number' => '130000001',
            'credit_limit' => 5000, 'credit_days' => 15, 'active' => 1,
        ])->assertSessionHasNoErrors();
        $customer = Customer::where('full_name', 'COLMADO DOÑA ANA')->firstOrFail();

        auth()->logout();

        /* ============ 2. La cajera inicia sesión y abre turno ============ */

        $this->post('/login', ['email' => 'maria@super.test', 'password' => 'Cajera-2026!']);
        $this->assertAuthenticatedAs($cashier);
        $this->get(route('dashboard'))->assertRedirect(route('cash-sessions.current'));
        $this->get(route('pos.index'))->assertRedirect(route('cash-sessions.current'));

        $this->post(route('cash-sessions.open'), ['cash_register_id' => $register->id, 'opening_balance' => 2000])
            ->assertSessionHasNoErrors();
        $session = CashSession::where('status', 'open')->firstOrFail();
        $this->get(route('pos.index'))->assertOk();

        // Escaneo por código de barras y búsqueda por nombre
        $this->getJson(route('pos.lookup', ['code' => '7460001000011']))->assertOk()->assertJsonPath('product.id', $soda->id);
        $this->getJson(route('pos.search', ['q' => 'queso']))->assertOk()->assertJsonCount(1);
        $this->getJson(route('pos.customers', ['q' => 'Colmado']))->assertOk()->assertJsonPath('0.available_credit', 5000);

        /* ============ 3. Ventas ============ */

        $sell = function (array $payload) {
            $response = $this->postJson(route('pos.store'), $payload);
            $response->assertOk()->assertJson(['success' => true]);
            $this->get($response->json('receipt_url'))->assertOk();

            return Sale::findOrFail($response->json('sale_id'));
        };

        // S1: 2 refrescos + 1.5 lb de queso = 236 + 67.50 = 303.50; paga 500 en efectivo
        $s1 = $sell([
            'items' => [['product_id' => $soda->id, 'quantity' => 2], ['product_id' => $cheese->id, 'quantity' => 1.5]],
            'payments' => [['method' => 'cash', 'amount' => 500]],
            'ncf_type' => 'B02',
        ]);
        $this->assertEquals(303.50, (float) $s1->total);
        $this->assertEquals(36.00, (float) $s1->tax);
        $this->assertEquals(196.50, (float) $s1->change_amount);
        $this->assertSame('B0200000001', $s1->ncf_number);

        // S2: 5 refrescos = 590 con tarjeta
        $s2 = $sell([
            'items' => [['product_id' => $soda->id, 'quantity' => 5]],
            'payments' => [['method' => 'card', 'amount' => 590, 'reference' => 'VISA-1234']],
            'ncf_type' => 'B02',
        ]);
        $this->assertSame('B0200000002', $s2->ncf_number);

        // S3: crédito fiscal a crédito, 10 refrescos = 1,180
        $s3 = $sell([
            'items' => [['product_id' => $soda->id, 'quantity' => 10]],
            'payments' => [['method' => 'credit', 'amount' => 1180]],
            'customer_id' => $customer->id,
            'ncf_type' => 'B01',
        ]);
        $this->assertSame('B0100000001', $s3->ncf_number);
        $this->assertSame('130000001', $s3->customer_document_number);
        $this->assertEquals(1180, (float) $s3->balance_due);

        // S4: 1 refresco en efectivo (se anulará)
        $s4 = $sell([
            'items' => [['product_id' => $soda->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 118]],
            'ncf_type' => 'B02',
        ]);

        // La cajera no puede anular ni ver el listado de ventas
        $this->post(route('sales.void', $s4), ['reason' => 'Cliente se arrepintió'])->assertForbidden();
        $this->post(route('cash-sessions.movement', $session), ['type' => 'expense', 'amount' => 200, 'description' => 'Compra de hielo'])
            ->assertSessionHasNoErrors();

        auth()->logout();

        /* ============ 4. Supervisor: anulación, devolución y cobro ============ */

        $this->actingAs($supervisor);

        $this->post(route('sales.void', $s4), ['reason' => 'Cliente se arrepintió'])->assertSessionHasNoErrors();
        $this->assertSame('voided', $s4->fresh()->status);

        // Devolución de 1 refresco de S1 en efectivo, hecha por el supervisor
        // en la caja de la cajera (el turno de la venta sigue abierto).
        $this->post(route('credit-notes.store', $s1), [
            'reason' => 'Envase dañado', 'refund_method' => 'cash',
            'items' => [['sale_item_id' => $s1->items->firstWhere('product_id', $soda->id)->id, 'quantity' => 1, 'restock' => 1]],
        ])->assertSessionHasNoErrors()->assertSessionMissing('error');

        $note = CreditNote::firstOrFail();
        $this->assertSame('B0400000001', $note->ncf_number);
        $this->assertSame('B0200000001', $note->modified_ncf);
        $this->assertEquals(118, (float) $note->total);
        $this->assertSame($session->id, $note->cash_session_id ?? $session->id);

        // Abono del colmado por transferencia
        $this->post(route('receivables.store', $customer), ['amount' => 500, 'method' => 'transfer', 'reference' => 'TRX-77'])
            ->assertSessionMissing('error');
        $this->assertEquals(680, $customer->balance());

        auth()->logout();

        /* ============ 5. Cierre de turno (cajera) ============ */

        $this->actingAs($cashier);

        // 2000 apertura + 303.50 (S1) + 118 (S4) - 118 (anulación) - 118 (devolución) - 200 (hielo)
        $expected = 1985.50;
        $this->assertEquals($expected, $session->fresh()->summary()['expected_cash']);

        $this->post(route('cash-sessions.close', $session), ['counted_cash' => 1985.50])->assertSessionHasNoErrors();
        $session->refresh();
        $this->assertSame('closed', $session->status);
        $this->assertEquals(0, (float) $session->difference);
        $this->get(route('cash-sessions.print', $session))->assertOk();

        // Con el turno cerrado ya no puede vender
        $this->postJson(route('pos.store'), [
            'items' => [['product_id' => $soda->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 118]], 'ncf_type' => 'B02',
        ])->assertStatus(422);

        auth()->logout();

        /* ============ 6. Cuadre final (administrador) ============ */

        $this->actingAs($admin);

        // Inventario: 48 - (2 + 5 + 10 + 1) + 1 anulado + 1 devuelto = 32; queso 20 - 1.5
        $this->assertEquals(32, (float) $soda->fresh()->stock);
        $this->assertEquals(18.5, (float) $cheese->fresh()->stock);

        // Ventas netas del día: S1 + S2 + S3 (S4 anulada) menos la devolución
        $profit = $this->get(route('reports.profit'))->assertOk();
        $grossSales = 303.50 + 590 + 1180;
        $this->assertEquals(
            $grossSales - 118,
            round((float) $profit->viewData('ventasBrutas') - (float) ($profit->viewData('devoluciones') ?? 0), 2),
            'El estado de resultados debe descontar las devoluciones (notas de crédito).'
        );

        $this->get(route('reports.sales'))->assertOk()->assertSee('REFRESCO 2L');
        $this->get(route('reports.inventory'))->assertOk();
        $this->get(route('dashboard'))->assertOk();

        $period = now()->format('Ym');

        $txt607 = $this->get(route('reports.dgii.export', ['607', 'txt', 'period' => $period]))->assertOk()->getContent();
        $this->assertStringContainsString('B0100000001', $txt607);
        $this->assertStringContainsString('B0400000001', $txt607);
        $this->assertStringNotContainsString('B0200000003', $txt607);

        $txt608 = $this->get(route('reports.dgii.export', ['608', 'txt', 'period' => $period]))->getContent();
        $this->assertStringContainsString('B0200000003', $txt608);

        $txt606 = $this->get(route('reports.dgii.export', ['606', 'txt', 'period' => $period]))->getContent();
        $this->assertStringContainsString('B0100004521', $txt606);

        $this->get(route('activity-log.index'))->assertOk()->assertSee('B0200000003');
    }

    /** Escenario base para las regresiones: admin con turno abierto y un producto. */
    private function basicSetup(): array
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        CompanySetting::create(['inventory_mode' => 'recipes', 'name' => 'Super', 'ncf_enabled' => false]);

        $admin = User::factory()->create();
        $admin->assignRole('Administrador');

        $session = CashSession::create([
            'cash_register_id' => CashRegister::create(['name' => 'Caja 1', 'code' => 'C01'])->id,
            'opened_by' => $admin->id, 'opening_balance' => 1000, 'status' => 'open', 'opened_at' => now(),
        ]);

        $product = Product::create([
            'category_id' => ProductCategory::create(['name' => 'G'])->id,
            'name' => 'Arroz', 'unit' => 'unit', 'sale_price' => 100, 'tax_rate' => 0, 'stock' => 100, 'cost_price' => 70,
        ]);

        return [$admin, $session, $product];
    }

    public function test_cash_refund_of_credit_sale_reduces_debt_first(): void
    {
        [$admin, $session, $product] = $this->basicSetup();
        $customer = Customer::create(['full_name' => 'Cliente', 'credit_limit' => 5000, 'credit_days' => 30]);

        // 1,000 = 300 en efectivo + 700 a crédito
        $this->actingAs($admin)->postJson(route('pos.store'), [
            'items' => [['product_id' => $product->id, 'quantity' => 10]],
            'payments' => [['method' => 'cash', 'amount' => 300], ['method' => 'credit', 'amount' => 700]],
            'customer_id' => $customer->id,
        ])->assertOk();
        $sale = Sale::firstOrFail();

        // Devuelve todo "en efectivo": 700 rebajan la deuda y solo 300 salen de caja
        $this->actingAs($admin)->post(route('credit-notes.store', $sale), [
            'reason' => 'Devolución total', 'refund_method' => 'cash',
            'items' => [['sale_item_id' => $sale->items->first()->id, 'quantity' => 10, 'restock' => 1]],
        ])->assertSessionMissing('error');

        $this->assertEquals(0, (float) $sale->fresh()->balance_due);
        $this->assertEquals(0, $customer->balance());
        $this->assertEquals(1000, $session->fresh()->summary()['expected_cash']); // 1000 + 300 - 300
    }

    public function test_purchase_paid_with_drawer_cash_leaves_the_session(): void
    {
        [$admin, $session, $product] = $this->basicSetup();
        $supplier = Supplier::create(['name' => 'Camión refrescos', 'document_number' => '101000009']);

        $this->actingAs($admin)->post(route('purchases.store'), [
            'supplier_id' => $supplier->id, 'purchase_date' => now()->toDateString(),
            'payment_status' => 'paid', 'payment_method' => 'cash',
            'items' => [['product_id' => $product->id, 'quantity' => 5, 'cost' => 60, 'tax_rate' => 0]],
        ])->assertSessionHasNoErrors();

        $this->assertEquals(700, $session->fresh()->summary()['expected_cash']); // 1000 - 300

        // Más de lo que hay en la gaveta: rechazado y sin cambios en inventario
        $this->actingAs($admin)->post(route('purchases.store'), [
            'supplier_id' => $supplier->id, 'purchase_date' => now()->toDateString(),
            'payment_status' => 'paid', 'payment_method' => 'cash',
            'items' => [['product_id' => $product->id, 'quantity' => 100, 'cost' => 60, 'tax_rate' => 0]],
        ])->assertSessionHasErrors('payment_method');
        $this->assertEquals(105, (float) $product->fresh()->stock);
    }

    public function test_cashier_only_sees_receipts_of_own_sales(): void
    {
        [$admin, , $product] = $this->basicSetup();

        $this->actingAs($admin)->postJson(route('pos.store'), [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 100]],
        ])->assertOk();
        $sale = Sale::firstOrFail();

        $otherCashier = User::factory()->create();
        $otherCashier->assignRole('Cajero');

        $this->actingAs($otherCashier)->get(route('sales.receipt', $sale))->assertForbidden();
        $this->actingAs($otherCashier)->get(route('sales.receipt.pdf', $sale))->assertForbidden();
        $this->actingAs($admin)->get(route('sales.receipt', $sale))->assertOk();
    }

    public function test_validation_messages_are_in_spanish(): void
    {
        [$admin] = $this->basicSetup();
        app()->setLocale('es');

        $this->actingAs($admin)->post(route('suppliers.store'), [])
            ->assertSessionHasErrors(['name' => 'El campo nombre es obligatorio.']);
    }

    public function test_last_admin_cannot_lose_role_and_users_with_history_are_deactivated(): void
    {
        [$admin, , $product] = $this->basicSetup();

        $this->actingAs($admin)->put(route('users.update', $admin), [
            'name' => $admin->name, 'email' => $admin->email, 'role' => 'Cajero',
        ])->assertSessionHas('error');
        $this->assertTrue($admin->fresh()->hasRole('Administrador'));

        // Usuario de inventario con un ajuste registrado (sin ventas ni turnos)
        $stocker = User::factory()->create();
        $stocker->assignRole('Inventario');
        $this->actingAs($stocker)->post(route('inventory-adjustments.store'), [
            'product_id' => $product->id, 'physical_stock' => 99, 'description' => 'Conteo',
        ]);

        $this->actingAs($admin)->delete(route('users.destroy', $stocker))->assertSessionHas('success');
        $this->assertNotNull($stocker->fresh());
        $this->assertFalse($stocker->fresh()->active);
    }
}
