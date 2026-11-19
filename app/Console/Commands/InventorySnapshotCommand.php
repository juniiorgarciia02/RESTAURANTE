<?php

namespace App\Console\Commands;

use App\Models\ActivityLog;
use App\Services\AccountingService;
use Illuminate\Console\Command;

class InventorySnapshotCommand extends Command
{
    protected $signature = 'inventory:snapshot {period? : AAAAMM; por defecto el mes anterior}';

    protected $description = 'Guarda el inventario valorizado (existencia y costo) como cierre del mes';

    public function handle(AccountingService $accounting): int
    {
        $period = $this->argument('period') ?: now()->subMonth()->format('Ym');

        if (!preg_match('/^\d{6}$/', $period)) {
            $this->error('El período debe tener el formato AAAAMM.');

            return self::FAILURE;
        }

        $count = $accounting->takeSnapshot($period);

        ActivityLog::record('inventory.snapshot', "Guardó el inventario al cierre de {$period} ({$count} productos)");
        $this->info("Inventario al cierre de {$period}: {$count} productos.");

        return self::SUCCESS;
    }
}
