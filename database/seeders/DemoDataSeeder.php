<?php

namespace Database\Seeders;

use App\Models\CashRegister;
use App\Models\CashSession;
use App\Models\CompanySetting;
use App\Models\Customer;
use App\Models\DiningArea;
use App\Models\DiningTable;
use App\Models\NcfSequence;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Supplier;
use App\Models\User;
use App\Services\CreditNoteService;
use App\Services\InventoryService;
use App\Services\SaleService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;

/**
 * Datos de demostración. SOLO para presentar el sistema:
 *   php artisan db:seed --class=DemoDataSeeder
 * No ejecutar en la base de datos real del cliente.
 */
class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->error('DemoDataSeeder no se ejecuta en producción.');

            return;
        }

        $admin = User::where('email', 'admin@admin.com')->firstOrFail();
        Auth::login($admin);

        CompanySetting::first()->update([
            'name' => 'SUPERMERCADO DEMO SRL',
            'commercial_name' => 'Super Demo',
            'rnc' => '131999999',
            'phone' => '809-555-0100',
            'address' => 'Av. Principal #100, Santo Domingo',
            'ncf_enabled' => true,
            'ecf_enabled' => false,
            'scale_barcode_enabled' => true,
            'scale_barcode_prefix' => '2',
            'scale_item_code_length' => 5,
            'scale_value_type' => 'weight',
            'scale_value_decimals' => 3,
        ]);

        foreach (['B01', 'B02', 'B04', 'B14', 'B15', 'E31', 'E32', 'E34'] as $type) {
            NcfSequence::firstOrCreate(['ncf_type' => $type], [
                'range_from' => 1, 'range_to' => NcfSequence::isElectronic($type) ? 5000 : 500, 'next_number' => 1,
                'expiration_date' => now()->addYear()->endOfYear(), 'active' => true, 'created_by' => $admin->id,
            ]);
        }

        $area = DiningArea::firstOrCreate(
            ['name' => 'SALÓN PRINCIPAL'],
            ['sort' => 1, 'active' => true]
        );
        foreach (range(1, 10) as $number) {
            DiningTable::firstOrCreate(
                ['dining_area_id' => $area->id, 'name' => (string) $number],
                ['seats' => 4, 'sort' => $number, 'active' => true]
            );
        }

        CashRegister::firstOrCreate(['code' => 'C02'], ['name' => 'Caja 2', 'active' => true]);
        CashRegister::firstOrCreate(['code' => 'EXP'], ['name' => 'Caja Express', 'location' => 'Hasta 10 artículos', 'active' => true]);

        $products = [
            // [categoria, codigo_barras, plu, nombre, unidad, precio, costo, itbis, existencia, minimo]
            ['BEBIDAS', '7501055300075', null, 'Refresco Cola 2L', 'unit', 125, 92, 18, 48, 12],
            ['BEBIDAS', '7460144500015', null, 'Agua Purificada 1 Galón', 'unit', 65, 42, 18, 60, 15],
            ['BEBIDAS', '7460144500220', null, 'Jugo de Naranja 1L', 'unit', 110, 78, 18, 24, 6],
            ['BEBIDAS', '7460167000017', null, 'Cerveza Nacional 12oz', 'unit', 95, 70, 18, 120, 24],
            ['GRANOS', '7460137000014', null, 'Arroz Selecto 5 lb', 'unit', 210, 172, 0, 40, 10],
            ['GRANOS', '7460137000113', null, 'Habichuelas Rojas 1 lb', 'unit', 95, 68, 0, 35, 10],
            ['GRANOS', '7460137000212', null, 'Azúcar Crema 5 lb', 'unit', 230, 190, 0, 30, 8],
            ['ACEITES', '7460122300010', null, 'Aceite de Soya 1 Galón', 'unit', 590, 480, 18, 18, 5],
            ['ACEITES', '7460122300119', null, 'Salsa de Tomate 8oz', 'unit', 45, 30, 18, 50, 12],
            ['LÁCTEOS', '7460111100013', null, 'Leche Entera 1L', 'unit', 82, 65, 0, 40, 12],
            ['LÁCTEOS', '7460111100112', null, 'Yogurt de Fresa 1L', 'unit', 145, 105, 18, 15, 5],
            ['LÁCTEOS', null, '00101', 'Queso de Freír', 'lb', 185, 140, 0, 25.5, 5],
            ['LÁCTEOS', null, '00102', 'Queso Amarillo', 'lb', 260, 195, 18, 12.25, 3],
            ['CARNES', null, '00201', 'Pollo Entero', 'lb', 85, 66, 0, 80, 20],
            ['CARNES', null, '00202', 'Carne de Res', 'lb', 290, 225, 0, 40, 10],
            ['CARNES', null, '00203', 'Chuleta Ahumada', 'lb', 195, 150, 0, 30, 8],
            ['EMBUTIDOS', '7460155500018', null, 'Salami Especial 1 lb', 'unit', 160, 118, 18, 30, 8],
            ['VÍVERES', null, '00301', 'Plátano Verde', 'unit', 20, 13, 0, 200, 50],
            ['VÍVERES', null, '00302', 'Papa', 'lb', 45, 30, 0, 100, 20],
            ['VÍVERES', null, '00303', 'Cebolla Roja', 'lb', 70, 50, 0, 50, 10],
            ['LIMPIEZA', '7460199900016', null, 'Detergente en Polvo 2kg', 'unit', 345, 265, 18, 20, 5],
            ['LIMPIEZA', '7460199900115', null, 'Cloro 1 Galón', 'unit', 120, 85, 18, 25, 6],
            ['LIMPIEZA', '7460199900214', null, 'Jabón de Cuaba', 'unit', 35, 24, 18, 60, 15],
            ['CUIDADO PERSONAL', '7460188800011', null, 'Papel Higiénico 4 Rollos', 'unit', 155, 115, 18, 36, 10],
            ['CUIDADO PERSONAL', '7460188800110', null, 'Pasta Dental 100ml', 'unit', 125, 88, 18, 3, 6],
            ['PANADERÍA', null, '00401', 'Pan de Agua', 'unit', 8, 5, 0, 150, 40],
            ['PANADERÍA', '7460177700012', null, 'Galletas de Soda', 'unit', 55, 38, 18, 40, 10],
            ['CAFÉ', '7460100100019', null, 'Café Molido 1 lb', 'unit', 320, 255, 0, 25, 8],
        ];

        $inventory = app(InventoryService::class);

        foreach ($products as [$cat, $barcode, $plu, $name, $unit, $price, $cost, $tax, $stock, $min]) {
            $category = ProductCategory::firstOrCreate(['name' => $cat]);

            $product = Product::firstOrCreate(
                ['name' => $name],
                [
                    'category_id' => $category->id, 'barcode' => $barcode, 'internal_code' => $plu, 'unit' => $unit,
                    'sale_price' => $price, 'cost_price' => $cost, 'tax_rate' => $tax, 'min_stock' => $min,
                    'stock' => 0, 'active' => true, 'allow_price_change' => $cat === 'VÍVERES',
                ]
            );

            if ((float) $product->stock == 0) {
                $inventory->move($product, $stock, 'adjustment', 'Inventario inicial (demo)', $product);
            }
        }

        $company = Customer::firstOrCreate(['full_name' => 'Colmado La Esquina SRL'], [
            'document_type' => 'rnc', 'document_number' => '130000002', 'phone' => '809-555-0200',
            'credit_limit' => 50000, 'credit_days' => 15,
        ]);

        Customer::firstOrCreate(['full_name' => 'María Rodríguez'], [
            'document_type' => 'cedula', 'document_number' => '00100000001', 'phone' => '829-555-0300',
        ]);

        Supplier::firstOrCreate(['name' => 'Distribuidora Nacional SRL'], [
            'document_number' => '101000001', 'contact_name' => 'José Pérez', 'phone' => '809-555-0400', 'credit_days' => 30,
        ]);

        // Ventas de ejemplo en un turno cerrado de la Caja 1
        if (CashSession::count() === 0) {
            $register = CashRegister::where('code', 'C01')->first();
            $session = CashSession::create([
                'cash_register_id' => $register->id, 'opened_by' => $admin->id, 'opening_balance' => 2000,
                'status' => 'open', 'opened_at' => now()->subHours(6),
            ]);

            $sales = app(SaleService::class);
            $p = fn ($name) => Product::where('name', $name)->first()->id;

            $examples = [
                [[[$p('Refresco Cola 2L'), 2], [$p('Arroz Selecto 5 lb'), 1], [$p('Pollo Entero'), 4.35]], [['method' => 'cash', 'amount' => 1000]], 'B02', []],
                [[[$p('Leche Entera 1L'), 3], [$p('Pan de Agua'), 10], [$p('Café Molido 1 lb'), 1]], [['method' => 'card', 'amount' => 646, 'reference' => '4521']], 'B02', []],
                [[[$p('Aceite de Soya 1 Galón'), 4], [$p('Detergente en Polvo 2kg'), 6], [$p('Cerveza Nacional 12oz'), 24]], [['method' => 'credit', 'amount' => 6710]], 'B01',
                    ['customer_id' => $company->id, 'customer_document_type' => 'rnc', 'customer_document_number' => '130000002', 'customer_name' => $company->full_name]],
                [[[$p('Queso de Freír'), 1.5], [$p('Salami Especial 1 lb'), 1], [$p('Plátano Verde'), 6]], [['method' => 'cash', 'amount' => 600]], 'B02', []],
            ];

            $created = [];

            foreach ($examples as [$items, $payments, $ncf, $extra]) {
                $created[] = $sales->create([
                    'items' => array_map(fn ($i) => ['product_id' => $i[0], 'quantity' => $i[1]], $items),
                    'payments' => $payments,
                    'ncf_type' => $ncf,
                ] + $extra, $session, $admin);
            }

            // Una devolución parcial
            app(CreditNoteService::class)->create(
                $created[0],
                [['sale_item_id' => $created[0]->items->first()->id, 'quantity' => 1, 'restock' => true]],
                'Cliente devolvió un refresco (demo)',
                'cash',
                $admin
            );
        }

        $this->command?->info('Datos de demostración cargados. Empresa: SUPERMERCADO DEMO SRL.');
    }
}
