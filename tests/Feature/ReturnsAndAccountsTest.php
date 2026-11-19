<?php

namespace Tests\Feature;

use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\CashSession;
use App\Models\CompanySetting;
use App\Models\CreditNote;
use App\Models\Customer;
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

class ReturnsAndAccountsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private CashSession $session;
    private Product $soda;   // 118 con ITBIS 18%
    private Product $cheese; // 45/lb exento

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        CompanySetting::create(['inventory_mode' => 'recipes', 'name' => 'Super', 'ncf_enabled' => true]);

        foreach (['B01', 'B02', 'B04'] as $type) {
            NcfSequence::create([
                'ncf_type' => $type, 'range_from' => 1, 'range_to' => 100, 'next_number' => 1,
                'expiration_date' => now()->addYear(), 'active' => true,
            ]);
        }

        $this->admin = User::factory()->create();
        $this->admin->assignRole('Administrador');

        $this->session = CashSession::create([
            'cash_register_id' => CashRegister::create(['name' => 'Caja 1', 'code' => 'C01'])->id,
            'opened_by' => $this->admin->id, 'opening_balance' => 1000, 'status' => 'open', 'opened_at' => now(),
        ]);

        $cat = ProductCategory::create(['name' => 'G']);
        $this->soda = Product::create(['category_id' => $cat->id, 'name' => 'Refresco', 'unit' => 'unit', 'sale_price' => 118, 'tax_rate' => 18, 'stock' => 10, 'cost_price' => 80]);
        $this->cheese = Product::create(['category_id' => $cat->id, 'name' => 'Queso', 'unit' => 'lb', 'sale_price' => 45, 'tax_rate' => 0, 'stock' => 10]);
    }

    private function sell(array $items, array $payments, array $extra = []): Sale
    {
        $this->actingAs($this->admin)->postJson(route('pos.store'), [
            'items' => $items,
            'payments' => $payments,
            'ncf_type' => 'B02',
        ] + $extra)->assertOk();

        return Sale::latest('id')->first();
    }

    public function test_partial_then_full_return_with_b04(): void
    {
        $sale = $this->sell(
            [['product_id' => $this->soda->id, 'quantity' => 3], ['product_id' => $this->cheese->id, 'quantity' => 1.5]],
            [['method' => 'cash', 'amount' => 500]]
        ); // 354 + 67.50 = 421.50

        $sodaItem = $sale->items->firstWhere('product_id', $this->soda->id);
        $cheeseItem = $sale->items->firstWhere('product_id', $this->cheese->id);

        // Devuelve 1 refresco (vuelve al inventario) y 0.5 lb de queso dañado (no vuelve)
        $this->actingAs($this->admin)->post(route('credit-notes.store', $sale), [
            'reason' => 'Producto defectuoso',
            'refund_method' => 'cash',
            'items' => [
                ['sale_item_id' => $sodaItem->id, 'quantity' => 1, 'restock' => 1],
                ['sale_item_id' => $cheeseItem->id, 'quantity' => 0.5, 'restock' => 0],
            ],
        ])->assertRedirect();

        $note = CreditNote::first();
        $this->assertSame('B0400000001', $note->ncf_number);
        $this->assertSame($sale->ncf_number, $note->modified_ncf);
        $this->assertEquals(118 + 22.50, (float) $note->total);
        $this->assertEquals(18.00, (float) $note->tax);

        $this->assertEquals(8, (float) $this->soda->fresh()->stock);   // 10 - 3 + 1
        $this->assertEquals(8.5, (float) $this->cheese->fresh()->stock); // dañado: no vuelve

        // Efectivo esperado: 1000 + 421.50 - 140.50
        $this->assertEquals(1281.00, $this->session->fresh()->summary()['expected_cash']);

        // No se puede devolver más de lo vendido
        $this->actingAs($this->admin)->post(route('credit-notes.store', $sale), [
            'reason' => 'Intento excedido', 'refund_method' => 'cash',
            'items' => [['sale_item_id' => $sodaItem->id, 'quantity' => 3, 'restock' => 1]],
        ])->assertSessionHas('error');

        // Ya no se puede anular (tiene devoluciones)
        $this->actingAs($this->admin)->post(route('sales.void', $sale), ['reason' => 'Intento de anular'])
            ->assertSessionHas('error');

        // Devuelve el resto: el total devuelto debe igualar exactamente la factura
        $this->actingAs($this->admin)->post(route('credit-notes.store', $sale), [
            'reason' => 'Devolución total del resto', 'refund_method' => 'cash',
            'items' => [
                ['sale_item_id' => $sodaItem->id, 'quantity' => 2, 'restock' => 1],
                ['sale_item_id' => $cheeseItem->id, 'quantity' => 1, 'restock' => 1],
            ],
        ])->assertRedirect();

        $sale->refresh()->load('creditNotes');
        $this->assertEquals((float) $sale->total, $sale->returned_total);
        $this->assertEquals((float) $sale->tax, (float) $sale->creditNotes->sum('tax'));
        $this->assertFalse($sale->is_returnable);
        $this->assertSame('B0400000002', CreditNote::latest('id')->first()->ncf_number);

        // Pantallas
        $this->actingAs($this->admin)->get(route('credit-notes.index'))->assertOk()->assertSee('B0400000001');
        $this->actingAs($this->admin)->get(route('credit-notes.show', $note))->assertOk();
        $this->actingAs($this->admin)->get(route('credit-notes.receipt', $note))->assertOk()->assertSee('NOTA DE CRÉDITO');
        $this->actingAs($this->admin)->get(route('sales.show', $sale))->assertOk()->assertSee($note->number);
        $this->actingAs($this->admin)->get(route('credit-notes.create', $sale))->assertRedirect(route('sales.show', $sale));
    }

    public function test_return_requires_b04_range(): void
    {
        NcfSequence::where('ncf_type', 'B04')->update(['active' => false]);

        $sale = $this->sell([['product_id' => $this->soda->id, 'quantity' => 1]], [['method' => 'cash', 'amount' => 118]]);

        $this->actingAs($this->admin)->post(route('credit-notes.store', $sale), [
            'reason' => 'Producto defectuoso', 'refund_method' => 'cash',
            'items' => [['sale_item_id' => $sale->items->first()->id, 'quantity' => 1, 'restock' => 1]],
        ])->assertSessionHas('error');

        $this->assertSame(0, CreditNote::count());
        $this->assertEquals(9, (float) $this->soda->fresh()->stock); // nada cambió
    }

    public function test_credit_sale_limit_payment_and_return_to_account(): void
    {
        $customer = Customer::create([
            'full_name' => 'Colmado Doña Ana', 'document_type' => 'rnc', 'document_number' => '130000001',
            'credit_limit' => 500, 'credit_days' => 15,
        ]);

        // Sin crédito autorizado
        $noCredit = Customer::create(['full_name' => 'Sin crédito']);
        $this->actingAs($this->admin)->postJson(route('pos.store'), [
            'items' => [['product_id' => $this->soda->id, 'quantity' => 1]],
            'payments' => [['method' => 'credit', 'amount' => 118]],
            'customer_id' => $noCredit->id, 'ncf_type' => 'B02',
        ])->assertStatus(422);

        // 3 refrescos a crédito = 354
        $sale = $this->sell(
            [['product_id' => $this->soda->id, 'quantity' => 3]],
            [['method' => 'credit', 'amount' => 354]],
            ['customer_id' => $customer->id]
        );

        $this->assertEquals(354, (float) $sale->balance_due);
        $this->assertSame(now()->addDays(15)->toDateString(), $sale->due_date->toDateString());
        $this->assertEquals(146, $customer->availableCredit());

        // Excede el límite (146 disponible)
        $this->actingAs($this->admin)->postJson(route('pos.store'), [
            'items' => [['product_id' => $this->soda->id, 'quantity' => 2]],
            'payments' => [['method' => 'credit', 'amount' => 236]],
            'customer_id' => $customer->id, 'ncf_type' => 'B02',
        ])->assertStatus(422);

        // El crédito no es efectivo: no cambia el efectivo esperado
        $this->assertEquals(1000, $this->session->fresh()->summary()['expected_cash']);

        // Devuelve 1 refresco abonándolo a la cuenta
        $this->actingAs($this->admin)->post(route('credit-notes.store', $sale), [
            'reason' => 'Producto defectuoso', 'refund_method' => 'account',
            'items' => [['sale_item_id' => $sale->items->first()->id, 'quantity' => 1, 'restock' => 1]],
        ])->assertRedirect();

        $this->assertEquals(236, (float) $sale->fresh()->balance_due);

        // Abono mayor a la deuda: rechazado
        $this->actingAs($this->admin)->post(route('receivables.store', $customer), ['amount' => 300, 'method' => 'cash'])
            ->assertSessionHas('error');

        // Abono parcial en efectivo
        $this->actingAs($this->admin)->post(route('receivables.store', $customer), ['amount' => 200, 'method' => 'cash'])
            ->assertRedirect(route('receivables.show', $customer));

        $this->assertEquals(36, (float) $sale->fresh()->balance_due);
        $this->assertEquals(1200, $this->session->fresh()->summary()['expected_cash']);

        // Pantallas
        $this->actingAs($this->admin)->get(route('receivables.index'))->assertOk()->assertSee('COLMADO DOÑA ANA');
        $this->actingAs($this->admin)->get(route('receivables.show', $customer))->assertOk()->assertSee($sale->invoice_number);
        $payment = \App\Models\CustomerPayment::first();
        $this->actingAs($this->admin)->get(route('receivables.receipt', $payment))->assertOk()->assertSee('RECIBO DE ABONO');

        // Paga el resto con transferencia
        $this->actingAs($this->admin)->post(route('receivables.store', $customer), ['amount' => 36, 'method' => 'transfer', 'reference' => 'TRX-99'])
            ->assertRedirect();
        $this->assertEquals(0, (float) $sale->fresh()->balance_due);
        $this->assertEquals(0, $customer->balance());
    }

    public function test_supplier_payments_apply_oldest_first(): void
    {
        $supplier = Supplier::create(['name' => 'Distribuidora', 'document_number' => '101000001', 'credit_days' => 30]);

        foreach ([['2026-10-01', 1000], ['2026-10-15', 500]] as [$date, $cost]) {
            $this->actingAs($this->admin)->post(route('purchases.store'), [
                'supplier_id' => $supplier->id, 'purchase_date' => $date, 'payment_status' => 'pending',
                'items' => [['product_id' => $this->soda->id, 'quantity' => 1, 'cost' => $cost, 'tax_rate' => 0]],
            ])->assertRedirect();
        }

        [$first, $second] = Purchase::orderBy('id')->get();

        $this->actingAs($this->admin)->post(route('payables.store', $supplier), [
            'amount' => 1200, 'method' => 'transfer', 'payment_date' => now()->toDateString(), 'reference' => 'CHK-1',
        ])->assertRedirect(route('payables.show', $supplier));

        $this->assertSame('paid', $first->fresh()->payment_status);
        $this->assertSame('partial', $second->fresh()->payment_status);
        $this->assertEquals(200, (float) $second->fresh()->paid_amount);
        $this->assertEquals(300, $supplier->balance());

        // Más de lo que se debe
        $this->actingAs($this->admin)->post(route('payables.store', $supplier), [
            'amount' => 301, 'method' => 'transfer', 'payment_date' => now()->toDateString(),
        ])->assertSessionHas('error');

        // Efectivo de caja: sale del turno
        $this->actingAs($this->admin)->post(route('payables.store', $supplier), [
            'amount' => 300, 'method' => 'cash', 'payment_date' => now()->toDateString(),
        ])->assertRedirect();

        $this->assertSame('paid', $second->fresh()->payment_status);
        $this->assertEquals(700, $this->session->fresh()->summary()['expected_cash']);
        $this->assertSame(1, CashMovement::where('reference_type', 'supplier_payment')->count());

        $this->actingAs($this->admin)->get(route('payables.index'))->assertOk();
        $this->actingAs($this->admin)->get(route('payables.show', $supplier))->assertOk()->assertSee('CHK-1');
    }

    public function test_customer_form_saves_credit_fields(): void
    {
        $this->actingAs($this->admin)->post(route('customers.store'), [
            'full_name' => 'Empresa ABC', 'document_type' => 'rnc', 'document_number' => '1-30-00000-2',
            'credit_limit' => 25000, 'credit_days' => 30, 'active' => 1,
        ])->assertRedirect(route('customers.index'));

        $customer = Customer::where('full_name', 'EMPRESA ABC')->first();
        $this->assertSame('130000002', $customer->document_number);
        $this->assertEquals(25000, (float) $customer->credit_limit);

        $this->actingAs($this->admin)->get(route('customers.edit', $customer))->assertOk();
        $this->actingAs($this->admin)->get(route('customers.create'))->assertOk();
    }
}
