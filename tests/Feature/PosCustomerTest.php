<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\CashRegister;
use App\Models\CashSession;
use App\Models\CompanySetting;
use App\Models\Customer;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Alta rápida de clientes desde la caja (ventana emergente). */
class PosCustomerTest extends TestCase
{
    use RefreshDatabase;

    private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        CompanySetting::create(['name' => 'Super', 'rnc' => '131123456', 'ncf_enabled' => true]);

        $this->cashier = User::factory()->create();
        $this->cashier->assignRole('Cajero');
        CashSession::create([
            'cash_register_id' => CashRegister::create(['name' => 'Caja 1', 'code' => 'C01'])->id,
            'opened_by' => $this->cashier->id, 'opening_balance' => 0, 'status' => 'open', 'opened_at' => now(),
        ]);
    }

    public function test_cashier_creates_customer_from_register_and_it_is_returned_ready_to_use(): void
    {
        $this->actingAs($this->cashier)->get(route('pos.index'))->assertOk()
            ->assertSee('id="newCustomerModal"', false)->assertSee('id="btnNewCustomer"', false);

        $res = $this->actingAs($this->cashier)->postJson(route('pos.customers.store'), [
            'full_name' => 'Colmado La Esquina',
            'document_type' => 'rnc',
            'document_number' => '1-31-12345-6',
            'phone' => '809-555-1234',
            'address' => 'Calle 1',
            // Intentos de darse crédito o precio por mayor: se ignoran
            'credit_limit' => 50000,
            'wholesale' => true,
        ])->assertOk()->assertJson(['success' => true]);

        $customer = Customer::firstOrFail();
        $this->assertSame('131123456', $customer->document_number);
        $this->assertSame('809-555-1234', $customer->phone);
        $this->assertEquals(0, (float) $customer->credit_limit);
        $this->assertFalse((bool) $customer->wholesale);
        $this->assertTrue((bool) $customer->active);
        $res->assertJson(['customer' => ['id' => $customer->id, 'full_name' => 'COLMADO LA ESQUINA', 'document_type' => 'rnc', 'credit_limit' => 0, 'wholesale' => false]]);

        $this->assertTrue(ActivityLog::where('action', 'customer.create')->exists());

        // Aparece en la búsqueda de la caja
        $this->actingAs($this->cashier)->getJson(route('pos.customers', ['q' => 'Esquina']))
            ->assertOk()->assertJsonFragment(['id' => $customer->id]);
    }

    public function test_only_name_is_required(): void
    {
        $this->actingAs($this->cashier)->postJson(route('pos.customers.store'), ['full_name' => 'Juan Pérez'])
            ->assertOk()->assertJson(['success' => true, 'customer' => ['document_number' => null]]);
    }

    public function test_validation_messages(): void
    {
        $this->actingAs($this->cashier)->postJson(route('pos.customers.store'), ['full_name' => ''])
            ->assertStatus(422)->assertJsonValidationErrors(['full_name']);

        $this->actingAs($this->cashier)->postJson(route('pos.customers.store'), ['full_name' => 'X', 'document_type' => 'cedula', 'document_number' => '123'])
            ->assertStatus(422)->assertJsonFragment(['La cédula debe tener 11 dígitos.']);

        $this->actingAs($this->cashier)->postJson(route('pos.customers.store'), ['full_name' => 'X', 'document_type' => 'rnc', 'document_number' => '12345'])
            ->assertStatus(422)->assertJsonFragment(['El RNC debe tener 9 dígitos.']);

        $this->actingAs($this->cashier)->postJson(route('pos.customers.store'), ['full_name' => 'X', 'document_number' => '00100000001'])
            ->assertStatus(422)->assertJsonValidationErrors(['document_type']);

        $this->actingAs($this->cashier)->postJson(route('pos.customers.store'), ['full_name' => 'X', 'email' => 'no-es-correo'])
            ->assertStatus(422)->assertJsonValidationErrors(['email']);

        $this->assertSame(0, Customer::count());
    }

    public function test_duplicate_document_offers_the_existing_customer(): void
    {
        $existing = Customer::create(['full_name' => 'Ana Gómez', 'document_type' => 'cedula', 'document_number' => '00100000001', 'credit_limit' => 1000]);

        $this->actingAs($this->cashier)->postJson(route('pos.customers.store'), [
            'full_name' => 'Ana G.', 'document_type' => 'cedula', 'document_number' => '001-0000000-1',
        ])->assertStatus(409)->assertJson([
            'success' => false, 'duplicate' => true,
            'customer' => ['id' => $existing->id, 'full_name' => 'ANA GÓMEZ', 'available_credit' => 1000],
        ]);

        $this->assertSame(1, Customer::count());
    }

    public function test_without_customer_permission_there_is_no_button_and_no_access(): void
    {
        Role::findByName('Cajero')->revokePermissionTo('customers.manage');
        $this->cashier->refresh();
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $this->actingAs($this->cashier)->get(route('pos.index'))->assertOk()
            ->assertDontSee('id="btnNewCustomer"', false)->assertDontSee('id="newCustomerModal"', false);

        $this->actingAs($this->cashier)->postJson(route('pos.customers.store'), ['full_name' => 'X'])->assertForbidden();
        $this->assertSame(0, Customer::count());
    }
}
