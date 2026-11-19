<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Services\BackupService;
use Illuminate\Support\Facades\File;

/**
 * Respaldos de la base de datos. La lógica está en BackupService, que
 * también usa el respaldo automático diario (comando backup:run).
 */
class BackupController extends Controller
{
    public function __construct(private BackupService $backups)
    {
    }

    public function index()
    {
        $path = $this->backups->path();

        $backups = collect(File::exists($path) ? File::files($path) : [])
            ->filter(fn ($f) => $f->getExtension() === 'sql')
            ->sortByDesc(fn ($f) => $f->getMTime())
            ->map(fn ($f) => [
                'name' => $f->getFilename(),
                'size' => $f->getSize(),
                'date' => \Carbon\Carbon::createFromTimestamp($f->getMTime()),
            ])
            ->values();

        return view('backups.index', [
            'backups' => $backups,
            'copyPath' => config('pos.backup_copy_path'),
            'backupTime' => config('pos.backup_time'),
        ]);
    }

    public function backup()
    {
        // En Windows max_execution_time cuenta tiempo real; una base grande tarda
        @set_time_limit(0);

        try {
            $result = $this->backups->run();
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        ActivityLog::record('backup.create', 'Creó el respaldo ' . $result['filename']);

        $message = 'Respaldo creado: ' . $result['filename'];

        if ($result['copied'] === false) {
            return redirect()->route('backups.index')
                ->with('error', $message . ', pero NO se pudo copiar al disco externo (' . config('pos.backup_copy_path') . '). ¿Está conectado?');
        }

        return redirect()->route('backups.index')->with('success', $message . ($result['copied'] ? ' (copiado al disco externo).' : '.'));
    }

    public function download(string $file)
    {
        $path = $this->backups->path() . DIRECTORY_SEPARATOR . basename($file);

        abort_unless(preg_match('/^backup_[\d_-]+\.sql$/', basename($file)) && file_exists($path), 404);

        ActivityLog::record('backup.download', 'Descargó el respaldo ' . basename($file));

        return response()->download($path);
    }
}
