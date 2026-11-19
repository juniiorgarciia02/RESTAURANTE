<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\CashSession;
use App\Models\CompanySetting;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\InventorySnapshot;
use App\Models\NcfSequence;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Lo que necesita el contador: B11/B13, retenciones en el 606, inventario al
 * cierre, antigüedad de saldos, estado de cuenta y libros en Excel.
 */
class AccountingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private CashSession $session;
    private Product $soda;
    private Supplier $farmer;
    private Supplier $company;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        CompanySetting::create(['name' => 'Super', 'rnc' => '131123456', 'ncf_enabled' => true]);

        foreach (['B01', 'B02', 'B04', 'B11', 'B13'] as $type) {
            NcfSequence::create(['ncf_type' => $type, 'range_from' => 1, 'range_to' => 500, 'next_number' => 1, 'expiration_date' => now()->addYear(), 'active' => true]);
        }

        $this->admin = User::factory()->create();
        $this->admin->assignRole('Administrador');

        $this->session = CashSession::create([
            'cash_register_id' => CashRegister::create(['name' => 'Caja 1', 'code' => 'C01'])->id,
            'opened_by' => $this->admin->id, 'opening_balance' => 10000, 'status' => 'open', 'opened_at' => now(),
        ]);

        $this->soda = Product::create([
            'category_id' => ProductCategory::create(['name' => 'Bebidas'])->id,
            'name' => 'Refresco', 'unit' => 'unit', 'sale_price' => 118, 'tax_rate' => 18, 'stock' => 0, 'cost_price' => 0,
        ]);

        $this->farmer = Supplier::create(['name' => 'Juan Agricultor', 'document_type' => 'cedula', 'document_number' => '00112345678']);
        $this->company = Supplier::create(['name' => 'Servicios SRL', 'document_type' => 'rnc', 'document_number' => '101000001']);
    }

    private function purchase(array $data)
    {
        return $this->actingAs($this->admin)->post(route('purchases.store'), $data + [
            'purchase_date' => now()->toDateString(), 'payment_status' => 'pending',
            'items' => [['product_id' => $this->soda->id, 'quantity' => 10, 'cost' => 100, 'tax_rate' => 18]],
        ]);
    }

    private function txt(string $type): string
    {
        return $this->actingAs($this->admin)->get(route('reports.dgii.export', [$type, 'txt', 'period' => now()->format('Ym')]))->getContent();
    }

    public function test_b11_purchase_from_informal_supplier(): void
    {
        $this->purchase(['supplier_id' => $this->farmer->id, 'issue_b11' => 1])->assertSessionHasNoErrors();

        $purchase = Purchase::firstOrFail();
        $this->assertSame('B1100000001', $purchase->supplier_ncf);
        $this->assertTrue($purchase->ncf_issued_by_us);
        $this->assertStringContainsString('00112345678|2|09|B1100000001', $this->txt('606'));

        // Suplidor sin cédula: no se puede emitir B11
        $noDoc = Supplier::create(['name' => 'Sin documento']);
        $this->purchase(['supplier_id' => $noDoc->id, 'issue_b11' => 1])->assertSessionHasErrors('issue_b11');

        // B11 y NCF del suplidor a la vez: no
        $this->purchase(['supplier_id' => $this->farmer->id, 'issue_b11' => 1, 'supplier_ncf' => 'B0100000077'])->assertSessionHasErrors('supplier_ncf');
        $this->assertSame(1, Purchase::count());
    }

    public function test_withholdings_reduce_payable_and_appear_in_606(): void
    {
        // 1,000 + 180 ITBIS; retiene 30% del ITBIS (54) y 2% de ISR (20)
        $this->purchase([
            'supplier_id' => $this->company->id, 'supplier_ncf' => 'B0100000099',
            'itbis_withheld' => 54, 'isr_withheld' => 20, 'isr_withholding_type' => '02',
        ])->assertSessionHasNoErrors();

        $purchase = Purchase::firstOrFail();
        $this->assertEquals(1180, (float) $purchase->total);
        $this->assertEquals(1106, $purchase->net_payable);
        $this->assertEquals(1106, $this->company->balance());

        // Pagar lo neto la deja saldada
        $this->actingAs($this->admin)->post(route('payables.store', $this->company), [
            'amount' => 1106, 'method' => 'transfer', 'payment_date' => now()->toDateString(),
        ])->assertSessionMissing('error');
        $this->assertSame('paid', $purchase->fresh()->payment_status);

        $line = collect(explode("\n", $this->txt('606')))->first(fn ($l) => str_contains($l, 'B0100000099'));
        $f = explode('|', trim($line));
        $this->assertCount(23, $f);
        $this->assertSame('54.00', $f[11]); // ITBIS retenido
        $this->assertSame('02', $f[16]);    // tipo retención ISR
        $this->assertSame('20.00', $f[17]); // monto retención renta

        // Validaciones
        $this->purchase(['supplier_id' => $this->company->id, 'itbis_withheld' => 500])->assertSessionHasErrors('itbis_withheld');
        $this->purchase(['supplier_id' => $this->company->id, 'isr_withheld' => 20])->assertSessionHasErrors('isr_withholding_type');

        // Compra pagada en efectivo de caja con retención: sale de la gaveta solo lo neto
        $this->purchase([
            'supplier_id' => $this->company->id, 'payment_status' => 'paid', 'payment_method' => 'cash',
            'itbis_withheld' => 54,
        ])->assertSessionHasNoErrors();
        $this->assertEquals(10000 - 1126, $this->session->fresh()->summary()['expected_cash']);
    }

    public function test_b13_minor_expense_with_withholding(): void
    {
        $category = ExpenseCategory::create(['name' => 'Transporte']);

        $this->actingAs($this->admin)->post(route('expenses.store'), [
            'expense_category_id' => $category->id, 'amount' => 500, 'description' => 'Pasajes mensajero',
            'issue_b13' => 1, 'expense_type' => '02', 'paid_from_cash' => 1,
        ])->assertSessionHasNoErrors();

        $expense = Expense::firstOrFail();
        $this->assertSame('B1300000001', $expense->ncf);
        $this->assertSame('GASTOS MENORES', $expense->supplier_name);
        $this->assertStringContainsString('B1300000001', $this->txt('606'));
        $this->assertEquals(9500, $this->session->fresh()->summary()['expected_cash']);

        // Servicio con retención pagado de caja: sale solo lo neto
        $this->actingAs($this->admin)->post(route('expenses.store'), [
            'expense_category_id' => $category->id, 'amount' => 1180, 'tax' => 180, 'description' => 'Fumigación',
            'supplier_name' => 'Fumigadora', 'supplier_document_number' => '101000002', 'ncf' => 'B0100000500', 'expense_type' => '02',
            'itbis_withheld' => 54, 'isr_withheld' => 20, 'isr_withholding_type' => '02', 'paid_from_cash' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertEquals(9500 - 1106, $this->session->fresh()->summary()['expected_cash']);
    }

    public function test_inventory_close_snapshot_and_reconstruction(): void
    {
        // Compra de 10 a 100 → valor 1,000
        $this->purchase(['supplier_id' => $this->company->id])->assertSessionHasNoErrors();
        $period = now()->format('Ym');

        // Sin foto: se reconstruye desde el kardex (estimado)
        $page = $this->actingAs($this->admin)->get(route('reports.inventory-close', ['period' => $period]))->assertOk();
        $this->assertTrue($page->viewData('estimated'));
        $this->assertEquals(1000, $page->viewData('total'));

        // Foto con el comando programado
        $this->artisan('inventory:snapshot', ['period' => $period])->assertSuccessful();
        $this->assertSame(1, InventorySnapshot::where('period', $period)->count());

        // Después de la foto entra más mercancía: el cierre guardado no cambia
        $this->purchase(['supplier_id' => $this->company->id])->assertSessionHasNoErrors();
        $page = $this->actingAs($this->admin)->get(route('reports.inventory-close', ['period' => $period]))->assertOk();
        $this->assertFalse($page->viewData('estimated'));
        $this->assertEquals(1000, $page->viewData('total'));

        $csv = $this->actingAs($this->admin)->get(route('reports.inventory-close', ['period' => $period, 'export' => 'csv']))->getContent();
        $this->assertStringContainsString('REFRESCO', $csv);
        $this->assertStringContainsString('1000.00', $csv);
    }

    public function test_aging_and_customer_statement(): void
    {
        $customer = Customer::create(['full_name' => 'Colmado Ana', 'document_type' => 'rnc', 'document_number' => '130000001', 'credit_limit' => 50000, 'credit_days' => 30]);
        $this->soda->update(['stock' => 100]);

        $sell = function (int $qty) use ($customer) {
            $this->actingAs($this->admin)->postJson(route('pos.store'), [
                'items' => [['product_id' => $this->soda->id, 'quantity' => $qty]],
                'payments' => [['method' => 'credit', 'amount' => $qty * 118]],
                'customer_id' => $customer->id, 'ncf_type' => 'B01',
            ])->assertOk();

            return Sale::latest('id')->first();
        };

        $old = $sell(10);   // 1,180 → vencida hace 45 días
        $old->forceFill(['created_at' => now()->subDays(75), 'due_date' => now()->subDays(45)])->save();
        $new = $sell(5);    // 590 → por vencer

        $rows = $this->actingAs($this->admin)->get(route('reports.aging'))->assertOk()->viewData('rows');
        $this->assertEquals(1180, $rows[0]['d60']);
        $this->assertEquals(590, $rows[0]['current']);
        $this->assertEquals(1770, $rows[0]['total']);

        $this->assertStringContainsString('COLMADO ANA', $this->actingAs($this->admin)->get(route('reports.aging', ['export' => 'csv']))->getContent());
        $this->actingAs($this->admin)->get(route('reports.aging', ['type' => 'payables']))->assertOk();

        // Abono 300 y devolución de 1 refresco a la cuenta
        $this->actingAs($this->admin)->post(route('receivables.store', $customer), ['amount' => 300, 'method' => 'cash']);
        $this->actingAs($this->admin)->post(route('credit-notes.store', $new), [
            'reason' => 'Devolución', 'refund_method' => 'account',
            'items' => [['sale_item_id' => $new->items->first()->id, 'quantity' => 1, 'restock' => 1]],
        ]);

        // Estado de cuenta desde hace 30 días: saldo anterior = la factura vieja
        $page = $this->actingAs($this->admin)->get(route('receivables.statement', [$customer, 'from' => now()->subDays(30)->toDateString()]))->assertOk();
        $this->assertEquals(1180, $page->viewData('opening'));
        $this->assertEquals(1180 + 590 - 300 - 118, $page->viewData('closing'));
        $this->assertEquals($customer->balance(), $page->viewData('closing'));
        $page->assertSee('ESTADO DE CUENTA')->assertSee($new->invoice_number);
    }

    public function test_monthly_books_export(): void
    {
        $this->soda->update(['stock' => 100]);
        $customer = Customer::create(['full_name' => 'Cliente', 'credit_limit' => 0]);

        foreach ([2, 1] as $qty) {
            $this->actingAs($this->admin)->postJson(route('pos.store'), [
                'items' => [['product_id' => $this->soda->id, 'quantity' => $qty]],
                'payments' => [['method' => 'cash', 'amount' => $qty * 118]], 'ncf_type' => 'B02',
            ])->assertOk();
        }
        [$first, $second] = Sale::orderBy('id')->get();
        $this->actingAs($this->admin)->post(route('sales.void', $second), ['reason' => 'Error de cajero']);
        $this->actingAs($this->admin)->post(route('credit-notes.store', $first), [
            'reason' => 'Devolución', 'refund_method' => 'cash',
            'items' => [['sale_item_id' => $first->items->first()->id, 'quantity' => 1, 'restock' => 1]],
        ]);
        $this->purchase(['supplier_id' => $this->company->id, 'supplier_ncf' => 'B0100000123'])->assertSessionHasNoErrors();

        $period = now()->format('Ym');
        $page = $this->actingAs($this->admin)->get(route('reports.books', ['period' => $period]))->assertOk();
        $summary = $page->viewData('summary');
        $this->assertEquals(100, $summary['Ventas netas (sin ITBIS, menos devoluciones)']); // 200 - 100 (anulada = 0)
        $this->assertEquals(18, $summary['ITBIS cobrado (neto)']);
        $this->assertEquals(1000, $summary['Compras y gastos (sin ITBIS)']);

        $sales = $this->actingAs($this->admin)->get(route('reports.books', ['period' => $period, 'book' => 'sales']))->assertOk()->getContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $sales);
        $this->assertStringContainsString('ANULADA', $sales);
        $this->assertStringContainsString('-118.00', $sales);
        $this->assertStringContainsString($first->ncf_number, $sales);

        $purchases = $this->actingAs($this->admin)->get(route('reports.books', ['period' => $period, 'book' => 'purchases']))->getContent();
        $this->assertStringContainsString('B0100000123', $purchases);

        // Solo con permiso fiscal
        $supervisor = User::factory()->create();
        $supervisor->assignRole('Supervisor');
        $this->actingAs($supervisor)->get(route('reports.books'))->assertForbidden();
    }
}
