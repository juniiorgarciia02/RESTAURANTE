<?php

namespace Database\Seeders;

use App\Models\CompanySetting;
use Illuminate\Database\Seeder;

class CompanySettingSeeder extends Seeder
{
    public function run(): void
    {
        CompanySetting::firstOrCreate([], [
            'name' => 'MI SUPERMERCADO',
            'currency' => 'DOP',
            'receipt_footer' => 'Revise su factura antes de salir. No se aceptan devoluciones sin factura.',
        ]);
    }
}
