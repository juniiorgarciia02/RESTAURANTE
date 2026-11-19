<?php

namespace Tests\Feature;

use App\Models\CompanySetting;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Supplier;
use App\Models\User;
use App\Support\DominicanFormat;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** MAYÚSCULA en clientes, suplidores y productos; cédula/RNC/teléfono con formato dominicano. */
class TextNormalizationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        CompanySetting::create(['name' => 'Super', 'rnc' => '131123456']);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('Administrador');
    }

    public function test_formats(): void
    {
        $this->assertSame('JOSÉ PEÑA', DominicanFormat::upper('  josé   peña '));
        $this->assertNull(DominicanFormat::upper('   '));
        $this->assertSame('809-555-1234', DominicanFormat::phone('8095551234'));
        $this->assertSame('829-555-1234', DominicanFormat::phone('(829) 555 1234'));
        $this->assertSame('849-555-1234', DominicanFormat::phone('+1 849-555-1234'));
        $this->assertSame('001-0000000-1', DominicanFormat::document('cedula', '00100000001'));
        $this->assertSame('1-31-12345-6', DominicanFormat::document('rnc', '131123456'));
    }

    public function test_customer_form_saves_uppercase_digits_and_formatted_phone(): void
    {
        $this->actingAs($this->admin)->post(route('customers.store'), [
            'full_name' => 'colmado doña ana', 'document_type' => 'cedula', 'document_number' => '001-0000000-1',
            'phone' => '8095551234', 'address' => 'calle duarte #5', 'notes' => 'paga los viernes', 'active' => 1,
        ])->assertSessionHasNoErrors();

        $c = Customer::firstOrFail();
        $this->assertSame('COLMADO DOÑA ANA', $c->full_name);
        $this->assertSame('00100000001', $c->document_number);   // la DGII lo quiere sin guiones
        $this->assertSame('809-555-1234', $c->phone);
        $this->assertSame('CALLE DUARTE #5', $c->address);
        $this->assertSame('PAGA LOS VIERNES', $c->notes);
        $this->assertSame('cedula', $c->document_type);
    }

    public function test_phone_must_have_ten_digits(): void
    {
        $this->actingAs($this->admin)->post(route('customers.store'), ['full_name' => 'X', 'document_type' => 'cedula', 'phone' => '555-1234'])
            ->assertSessionHasErrors(['phone' => 'El teléfono debe tener 10 dígitos, por ejemplo 809-555-1234.']);

        $this->actingAs($this->admin)->post(route('suppliers.store'), ['name' => 'X', 'document_type' => 'rnc', 'phone' => '809-555-12345'])
            ->assertSessionHasErrors(['phone']);

        $this->assertSame(0, Customer::count() + Supplier::count());
    }

    public function test_supplier_and_product_are_uppercase(): void
    {
        $this->actingAs($this->admin)->post(route('suppliers.store'), [
            'name' => 'pollos del cibao', 'document_type' => 'rnc', 'document_number' => '1-01-00000-1',
            'contact_name' => 'pedro', 'phone' => '829 555 0000', 'address' => 'santiago', 'active' => 1,
        ])->assertSessionHasNoErrors();
        $s = Supplier::firstOrFail();
        $this->assertSame(['POLLOS DEL CIBAO', 'PEDRO', '829-555-0000', 'SANTIAGO', '101000001'],
            [$s->name, $s->contact_name, $s->phone, $s->address, $s->document_number]);

        $this->actingAs($this->admin)->post(route('product-categories.store'), ['name' => 'carnes', 'active' => 1])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('products.store'), [
            'category_id' => ProductCategory::firstOrFail()->id, 'name' => 'pechuga de pollo', 'unit' => 'lb',
            'sale_price' => 150, 'tax_rate' => 0, 'active' => 1,
            'presentations' => [['name' => 'bandeja', 'factor' => 3, 'sellable' => 1, 'purchasable' => 0]],
        ])->assertSessionHasNoErrors();

        $p = Product::firstOrFail();
        $this->assertSame('PECHUGA DE POLLO', $p->name);
        $this->assertSame('CARNES', $p->category->name);
        $this->assertSame('BANDEJA', $p->presentations->first()->name);
    }

    public function test_category_requires_a_unique_name(): void
    {
        $this->actingAs($this->admin)->post(route('product-categories.store'), ['name' => ''])
            ->assertSessionHasErrors(['name' => 'Escriba el nombre de la categoría.']);

        ProductCategory::create(['name' => 'Bebidas']);
        $this->actingAs($this->admin)->post(route('product-categories.store'), ['name' => 'bebidas'])
            ->assertSessionHasErrors(['name' => 'Ya existe una categoría con ese nombre.']);

        $this->assertSame(1, ProductCategory::count());
    }

    public function test_forms_have_masks_uppercase_and_maxlength(): void
    {
        $html = $this->actingAs($this->admin)->get(route('customers.create'))->assertOk()->getContent();
        $this->assertStringContainsString('data-mask="phone"', $html);
        $this->assertStringContainsString('data-mask="doc"', $html);
        $this->assertStringContainsString('text-upper', $html);
        $this->assertStringContainsString('js/form-masks.js', $html);

        $html = $this->actingAs($this->admin)->get(route('suppliers.create'))->assertOk()->getContent();
        $this->assertStringContainsString('data-mask="phone"', $html);
        $this->assertMatchesRegularExpression('/name="name"[^>]*maxlength="150"/', $html);
    }

    public function test_migration_converts_existing_data(): void
    {
        // Datos guardados "a la antigua" (sin pasar por el modelo)
        DB::table('customers')->insert(['full_name' => 'juan pérez', 'phone' => '8095550000', 'address' => 'la vega', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('product_categories')->insert(['name' => 'víveres', 'created_at' => now(), 'updated_at' => now()]);

        $migration = require database_path('migrations/2026_11_12_000030_uppercase_names_and_format_phones.php');
        $migration->up();

        $c = DB::table('customers')->first();
        $this->assertSame(['JUAN PÉREZ', '809-555-0000', 'LA VEGA'], [$c->full_name, $c->phone, $c->address]);
        $this->assertSame('VÍVERES', DB::table('product_categories')->value('name'));
    }
}
