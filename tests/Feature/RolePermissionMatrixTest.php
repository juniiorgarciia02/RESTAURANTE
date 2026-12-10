<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\CashSession;
use App\Models\CompanySetting;
use App\Models\CreditNote;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\DiningArea;
use App\Models\DiningTable;
use App\Models\ExpenseCategory;
use App\Models\NcfSequence;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Abre TODAS las pantallas (rutas GET) con cada rol y verifica que:
 *  - ninguna da error 500;
 *  - cada rol solo entra donde su permiso lo indica (403 en lo demás).
 */
class RolePermissionMatrixTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_screen_for_every_role(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        CompanySetting::create(['name' => 'Super', 'rnc' => '131123456', 'ncf_enabled' => true]);
        foreach (['B01', 'B02', 'B04'] as $type) {
            NcfSequence::create(['ncf_type' => $type, 'range_from' => 1, 'range_to' => 100, 'next_number' => 1, 'expiration_date' => now()->addYear(), 'active' => true]);
        }

        $admin = User::factory()->create();
        $admin->assignRole('Administrador');

        // Datos para que cada pantalla tenga algo que mostrar
        $register = CashRegister::create(['name' => 'Caja 1', 'code' => 'C01']);
        $session = CashSession::create(['cash_register_id' => $register->id, 'opened_by' => $admin->id, 'opening_balance' => 5000, 'status' => 'open', 'opened_at' => now()]);
        $category = ProductCategory::create(['name' => 'General']);
        $product = Product::create(['category_id' => $category->id, 'name' => 'Refresco', 'barcode' => '746000001', 'sale_price' => 118, 'tax_rate' => 18, 'stock' => 100, 'cost_price' => 80]);
        $product->presentations()->create(['name' => 'Caja', 'factor' => 24]);
        $table = DiningTable::create(['dining_area_id' => DiningArea::create(['name' => 'Salón'])->id, 'name' => '1']);
        $order = app(\App\Services\OrderService::class)->open([
            'type' => 'dine_in', 'dining_table_id' => $table->id,
        ], $admin);
        app(\App\Services\OrderService::class)->addItems($order, [
            ['product_id' => $product->id, 'quantity' => 1],
        ], $admin);
        $customer = Customer::create(['full_name' => 'Colmado', 'document_type' => 'rnc', 'document_number' => '130000001', 'credit_limit' => 5000, 'credit_days' => 30]);
        $supplier = Supplier::create(['name' => 'Distribuidora', 'document_number' => '101000001']);
        $expenseCategory = ExpenseCategory::create(['name' => 'Generales']);

        $this->actingAs($admin)->postJson(route('pos.store'), [
            'items' => [['product_id' => $product->id, 'quantity' => 3]],
            'payments' => [['method' => 'cash', 'amount' => 118], ['method' => 'credit', 'amount' => 236]],
            'customer_id' => $customer->id, 'ncf_type' => 'B01',
        ])->assertOk();
        $sale = Sale::firstOrFail();
        $this->actingAs($admin)->post(route('credit-notes.store', $sale), [
            'reason' => 'Devolución parcial', 'refund_method' => 'account',
            'items' => [['sale_item_id' => $sale->items->first()->id, 'quantity' => 1, 'restock' => 1]],
        ]);
        $this->actingAs($admin)->post(route('receivables.store', $customer), ['amount' => 50, 'method' => 'cash']);
        $this->actingAs($admin)->post(route('purchases.store'), [
            'supplier_id' => $supplier->id, 'purchase_date' => now()->toDateString(), 'payment_status' => 'pending',
            'items' => [['product_id' => $product->id, 'quantity' => 1, 'cost' => 80, 'tax_rate' => 0]],
        ]);

        $params = [
            'cashSession' => $session->id,
            'cash_register' => $register->id,
            'sale' => $sale->id,
            'creditNote' => CreditNote::firstOrFail()->id,
            'customer' => $customer->id,
            'supplier' => $supplier->id,
            'payment' => CustomerPayment::firstOrFail()->id,
            'product' => $product->id,
            'product_category' => $category->id,
            'purchase' => Purchase::firstOrFail()->id,
            'expense_category' => $expenseCategory->id,
            'ncfSequence' => NcfSequence::first()->id,
            'companySetting' => CompanySetting::first()->id,
            'role' => Role::where('name', 'Cajero')->first()->id,
            'user' => $admin->id,
            'kind' => 'sales',
            'id' => $sale->id,
            'type' => '607',
            'format' => 'txt',
            'quote' => app(\App\Services\QuoteService::class)->create([
                'items' => [['product_id' => $product->id, 'quantity' => 2]],
            ], $admin)->id,
            'promotion' => \App\Models\Promotion::create([
                'name' => 'Oferta', 'product_id' => $product->id, 'type' => 'price', 'price' => 99,
                'starts_at' => today(), 'ends_at' => today()->addWeek(),
            ])->id,
            'order' => $order->id,
        ];

        // Rutas GET autenticadas de la aplicación (sin las de auth/perfil de Breeze)
        $routes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($r) => in_array('GET', $r->methods(), true)
                && in_array('auth', $r->gatherMiddleware(), true)
                && $r->getName()
                && !str_starts_with($r->getName(), 'verification.')
                && !in_array($r->getName(), ['password.confirm', 'backups.download', 'company-settings.scale-test', 'ecf.certification.download', 'ecf.certification.representation'], true));

        $skipped = [];
        $results = [];

        foreach (['Administrador', 'Supervisor', 'Cajero', 'Inventario'] as $roleName) {
            $user = User::factory()->create();
            $user->assignRole($roleName);

            // Turno propio para que el cajero/supervisor puedan entrar al POS
            if ($user->can('cash.operate')) {
                CashSession::create([
                    'cash_register_id' => CashRegister::create(['name' => 'Caja ' . $roleName, 'code' => substr(md5($roleName), 0, 6)])->id,
                    'opened_by' => $user->id, 'opening_balance' => 0, 'status' => 'open', 'opened_at' => now(),
                ]);
            }

            foreach ($routes as $route) {
                $needed = $route->parameterNames();
                $missing = array_diff($needed, array_keys($params));

                if ($missing) {
                    $skipped[$route->getName()] = implode(',', $missing);
                    continue;
                }

                $url = route($route->getName(), array_intersect_key($params, array_flip($needed)));
                $status = $this->actingAs($user)->get($url)->status();

                $this->assertNotSame(500, $status, "{$roleName} → {$route->getName()} ({$url}) dio error 500");

                $results[$roleName][$route->getName()] = $status;
            }
        }

        $this->assertSame([], $skipped, 'Rutas sin datos de prueba: ' . json_encode($skipped));

        // El administrador entra a todo
        foreach ($results['Administrador'] as $name => $status) {
            if (in_array($name, ['pos.lookup', 'pos.quotes.lookup'], true)) {
                continue; // sin ?code= responde 404 "no encontrado", es lo esperado
            }
            $this->assertContains($status, [200, 302], "Administrador no pudo abrir {$name} ({$status})");
        }

        // El cajero solo vende: nada de reportes, productos, usuarios, ventas ajenas, etc.
        foreach (['reports.profit', 'reports.dgii', 'products.index', 'users.index', 'roles.index', 'backups.index',
                  'sales.index', 'purchases.index', 'expenses.index', 'activity-log.index', 'company-settings.edit',
                  'ncf-sequences.create', 'receivables.index', 'payables.index', 'ecf.index', 'inventory-adjustments.index'] as $name) {
            $this->assertSame(403, $results['Cajero'][$name], "El cajero NO debería poder abrir {$name}");
        }
        $this->assertSame(403, $results['Cajero']['sales.receipt'], 'El cajero no debe ver recibos de ventas ajenas');
        $this->assertSame(200, $results['Cajero']['pos.index']);
        $this->assertSame(403, $results['Cajero']['restaurant.orders.show']);
        $this->assertSame(403, $results['Supervisor']['restaurant.orders.show']);

        // Inventario: productos y compras sí; caja, ventas y administración no
        foreach (['products.index', 'purchases.index', 'inventory-movements.index'] as $name) {
            $this->assertSame(200, $results['Inventario'][$name], "Inventario debería poder abrir {$name}");
        }
        foreach (['pos.index', 'sales.index', 'users.index', 'reports.dgii', 'receivables.index'] as $name) {
            $this->assertSame(403, $results['Inventario'][$name], "Inventario NO debería poder abrir {$name}");
        }

        // Supervisor: ventas, devoluciones, cobros y reportes sí; usuarios y DGII no
        foreach (['sales.index', 'credit-notes.index', 'receivables.index', 'reports.profit', 'cash-sessions.history'] as $name) {
            $this->assertSame(200, $results['Supervisor'][$name], "Supervisor debería poder abrir {$name}");
        }
        foreach (['users.index', 'roles.index', 'backups.index', 'reports.dgii', 'company-settings.edit'] as $name) {
            $this->assertSame(403, $results['Supervisor'][$name], "Supervisor NO debería poder abrir {$name}");
        }
    }
}
