<?php

namespace Database\Seeders;

use App\Models\CashRegister;
use App\Models\ExpenseCategory;
use App\Models\ProductCategory;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        ExpenseCategory::firstOrCreate(
            ['name' => 'GASTOS GENERALES'],
            ['description' => 'Categoría por defecto del sistema', 'active' => true]
        );

        ProductCategory::firstOrCreate(
            ['name' => 'GENERAL'],
            ['description' => 'Categoría por defecto', 'active' => true]
        );

        CashRegister::firstOrCreate(
            ['code' => 'C01'],
            ['name' => 'Caja 1', 'active' => true]
        );

        $this->call([
            CompanySettingSeeder::class,
            RolesAndPermissionsSeeder::class,
            AdminUserSeeder::class,
        ]);
    }
}
