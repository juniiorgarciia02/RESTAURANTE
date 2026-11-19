<?php

namespace App\Services;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Process;

/**
 * Respaldos de la base de datos MySQL con mysqldump.
 * Funciona en Windows (Laragon) y Linux. La contraseña se pasa por la
 * variable de entorno MYSQL_PWD, no por la línea de comandos.
 * Si BACKUP_COPY_PATH está configurado, cada respaldo se copia también
 * allí (otro disco o USB) para sobrevivir a la falla del disco principal.
 */
class BackupService
{
    public function path(): string
    {
        return storage_path('app/backups');
    }

    /**
     * Crea el respaldo y devuelve el nombre del archivo.
     *
     * @return array{filename: string, copied: bool|null} copied = null si no hay ruta de copia
     * @throws \RuntimeException
     */
    public function run(): array
    {
        File::ensureDirectoryExists($this->path(), 0750);

        $mysqldump = $this->mysqldump();

        if (!$mysqldump) {
            throw new \RuntimeException('No se encontró mysqldump. Configure MYSQLDUMP_PATH en el .env.');
        }

        $db = config('database.connections.' . config('database.default'));

        if (!in_array($db['driver'] ?? null, ['mysql', 'mariadb'], true)) {
            throw new \RuntimeException('El respaldo solo está disponible para MySQL/MariaDB.');
        }

        $filename = 'backup_' . now()->format('Y-m-d_H-i-s') . '.sql';
        $file = $this->path() . DIRECTORY_SEPARATOR . $filename;
        $partial = $file . '.part'; // no aparece en la lista hasta terminar bien

        $process = new Process([
            $mysqldump,
            '--host=' . $db['host'],
            '--port=' . $db['port'],
            '--user=' . $db['username'],
            '--single-transaction',
            '--routines',
            '--triggers',
            '--default-character-set=utf8mb4',
            '--result-file=' . $partial,
            $db['database'],
        ], null, ['MYSQL_PWD' => (string) $db['password']]);

        $process->setTimeout(1800);
        $process->run();

        if (!$process->isSuccessful() || !file_exists($partial) || filesize($partial) === 0) {
            Log::error('Backup de base de datos falló', ['error' => $process->getErrorOutput()]);
            @unlink($partial);

            throw new \RuntimeException('Error al crear el respaldo. Revise el log de la aplicación.');
        }

        rename($partial, $file);

        $copied = $this->copyOffsite($file, $filename);
        $this->prune($this->path());

        return ['filename' => $filename, 'copied' => $copied];
    }

    private function copyOffsite(string $file, string $filename): ?bool
    {
        $target = trim((string) config('pos.backup_copy_path'));

        if ($target === '') {
            return null;
        }

        try {
            File::ensureDirectoryExists($target);
            File::copy($file, rtrim($target, '\\/') . DIRECTORY_SEPARATOR . $filename);
            $this->prune($target);

            return true;
        } catch (\Throwable $e) {
            Log::error('No se pudo copiar el respaldo a ' . $target, ['error' => $e->getMessage()]);

            return false;
        }
    }

    private function mysqldump(): ?string
    {
        if ($configured = config('pos.mysqldump_path')) {
            return file_exists($configured) ? $configured : null;
        }

        // Windows con Laragon: la versión más reciente instalada
        $found = glob('C:\\laragon\\bin\\mysql\\*\\bin\\mysqldump.exe') ?: [];
        natsort($found);

        if ($found) {
            return end($found);
        }

        // Linux / PATH del sistema
        return (new \Symfony\Component\Process\ExecutableFinder())->find('mysqldump');
    }

    private function prune(string $dir): void
    {
        collect(File::files($dir))
            ->filter(fn ($f) => preg_match('/^backup_[\d_-]+\.sql$/', $f->getFilename()))
            ->sortByDesc(fn ($f) => $f->getMTime())
            ->slice(max(1, (int) config('pos.backup_keep')))
            ->each(fn ($f) => File::delete($f->getPathname()));
    }
}
