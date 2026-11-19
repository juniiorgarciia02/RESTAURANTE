<?php

namespace App\Console\Commands;

use App\Services\Ecf\EcfService;
use Illuminate\Console\Command;

/**
 * Reintenta los e-CF pendientes o en contingencia y consulta el estado de
 * los enviados. Programado cada minuto (routes/console.php).
 */
class ProcessEcfCommand extends Command
{
    protected $signature = 'ecf:process {--limit=50 : Máximo de documentos por tipo}';

    protected $description = 'Envía e-CF pendientes/contingencia y consulta los que están en proceso';

    public function handle(EcfService $service): int
    {
        $documents = $service->pendingDocuments((int) $this->option('limit'));

        if ($documents->isEmpty()) {
            $this->info('No hay e-CF pendientes.');

            return self::SUCCESS;
        }

        foreach ($documents as $document) {
            $before = $document->ecf_status;
            $service->process($document);
            $this->line("{$document->ncf_number}: {$before} -> {$document->ecf_status}");
        }

        return self::SUCCESS;
    }
}
