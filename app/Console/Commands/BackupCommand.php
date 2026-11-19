<?php

namespace App\Console\Commands;

use App\Models\ActivityLog;
use App\Services\BackupService;
use Illuminate\Console\Command;

class BackupCommand extends Command
{
    protected $signature = 'backup:run';

    protected $description = 'Crea un respaldo de la base de datos (y lo copia a BACKUP_COPY_PATH si está configurado)';

    public function handle(BackupService $backups): int
    {
        try {
            $result = $backups->run();
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        ActivityLog::record('backup.create', 'Respaldo automático ' . $result['filename']
            . ($result['copied'] === false ? ' (FALLÓ la copia al disco externo)' : ''));

        $this->info('Respaldo creado: ' . $result['filename']);

        if ($result['copied'] === false) {
            $this->warn('No se pudo copiar a BACKUP_COPY_PATH (¿USB desconectado?).');
        }

        return self::SUCCESS;
    }
}
