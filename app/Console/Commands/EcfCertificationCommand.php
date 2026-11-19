<?php

namespace App\Console\Commands;

use App\Services\Ecf\Dgii\DgiiClient;
use App\Services\Ecf\Dgii\SetDatosCertification;
use App\Services\Ecf\Dgii\XmlSigner;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Certificación e-CF, paso "Pruebas de datos": procesa el Set de Datos (.xlsx)
 * que descarga el portal de certificación de la DGII.
 *
 *   1) Revisar sin enviar nada (genera, firma y valida):
 *      php artisan ecf:certificacion C:\Users\...\Downloads\09600062633-....xlsx --cert=C:\ruta\certificado.p12 --solo-generar
 *
 *   2) Enviar al ambiente de certificación de la DGII:
 *      php artisan ecf:certificacion C:\Users\...\Downloads\09600062633-....xlsx --cert=C:\ruta\certificado.p12
 *
 * Si se corta, se vuelve a ejecutar igual: sigue donde quedó.
 */
class EcfCertificationCommand extends Command
{
    protected $signature = 'ecf:certificacion
        {archivo : Set de Datos (.xlsx) descargado del portal de certificación}
        {--cert= : Certificado digital .p12 / .pfx del contribuyente}
        {--password= : Contraseña del certificado (mejor no usarla: se pide por teclado)}
        {--solo-generar : Genera, firma y valida, pero NO envía nada a la DGII}
        {--sin-firma : Solo genera y valida los XML (no pide certificado)}
        {--ambiente=cert : cert (certificación) o test (pruebas)}
        {--carpeta= : Carpeta de trabajo (por defecto storage/app/private/ecf-certificacion/<RNC>)}
        {--reiniciar : Borra la carpeta de trabajo y empieza de cero}';

    protected $description = 'Certificación e-CF: genera, firma y envía a la DGII los casos del Set de Datos';

    public function handle(): int
    {
        $excel = (string) $this->argument('archivo');
        if (!is_file($excel)) {
            $this->error("No se encontró el archivo: {$excel}");

            return self::FAILURE;
        }

        $environment = (string) $this->option('ambiente');
        if (!in_array($environment, ['cert', 'test'], true)) {
            $this->error('El ambiente debe ser "cert" o "test". Producción no se usa para la certificación.');

            return self::FAILURE;
        }

        $send = !$this->option('solo-generar') && !$this->option('sin-firma');

        // Certificado
        $signer = null;
        if (!$this->option('sin-firma')) {
            if (!$this->option('cert')) {
                $this->error('Indique el certificado: --cert=C:\ruta\certificado.p12  (o use --sin-firma para solo revisar los XML)');

                return self::FAILURE;
            }

            $password = $this->option('password') ?? (string) $this->secret('Contraseña del certificado');

            try {
                $signer = XmlSigner::fromPkcs12((string) $this->option('cert'), $password);
            } catch (\InvalidArgumentException $e) {
                $this->error($e->getMessage());

                return self::FAILURE;
            }

            $info = $signer->info();
            $this->line('Certificado de: <info>' . $info['nombre'] . '</info>' . ($info['cedula_rnc'] ? '  (' . $info['cedula_rnc'] . ')' : ''));
            $this->line('Válido:         ' . $info['desde']->format('d/m/Y') . ' al ' . $info['hasta']->format('d/m/Y'));

            if ($info['vencido']) {
                $this->error('El certificado está vencido o todavía no es válido. La DGII lo rechazará.');

                return self::FAILURE;
            }
        }

        // Carpeta de trabajo (por RNC del archivo: "09600062633-16112026103013.xlsx")
        $rnc = preg_match('/^(\d{9,11})/', basename($excel), $m) ? $m[1] : 'set';
        $workDir = (string) ($this->option('carpeta') ?: storage_path('app/private/ecf-certificacion/' . $rnc));

        if ($this->option('reiniciar') && is_dir($workDir)) {
            File::deleteDirectory($workDir);
        }

        $certification = new SetDatosCertification($workDir, $signer);

        // 1. Generar, firmar y validar
        $this->newLine();
        $this->info('1. Generando ' . ($signer ? 'y firmando ' : '') . 'los XML...');

        try {
            $cases = $certification->prepare($excel);
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $invalid = array_filter($cases, fn ($c) => $c['errores']);

        $this->table(['Caso', 'Tipo', 'e-NCF', 'Se envía como', 'Cód. seguridad', 'Resultado'], array_map(fn ($c) => [
            $c['caso'],
            $c['tipo'],
            $c['encf'],
            match ($c['envio']) { 'ecf' => 'e-CF', 'rfce' => 'Resumen (RFCE)', 'acecf' => 'Aprobación comercial', default => 'no (solo su código)' },
            $c['codigo'] ?? '-',
            $c['errores'] ? '<error>' . mb_substr(implode(' | ', $c['errores']), 0, 120) . '</error>' : '<info>OK</info>',
        ], $cases));

        $this->line('XML guardados en: ' . $workDir);

        if ($invalid) {
            $this->error(count($invalid) . ' caso(s) con errores. Corríjalos antes de enviar (no se envió nada).');

            return self::FAILURE;
        }

        if (!$send) {
            $this->info('Todo válido. No se envió nada a la DGII (' . ($signer ? '--solo-generar' : '--sin-firma') . ').');

            return self::SUCCESS;
        }

        // 2. Enviar
        $client = new DgiiClient($signer, $environment);
        $this->newLine();
        $this->info('2. Enviando a la DGII (' . $client->environment() . ')...');

        if (!$this->option('no-interaction') && !$this->confirm('Se enviarán ' . count(array_filter($cases, fn ($c) => $c['envio'] !== 'firmar')) . ' documentos a la DGII. ¿Continuar?', true)) {
            return self::FAILURE;
        }

        $results = $certification->send($cases, $client, function ($case, $result) {
            $state = $result['estado'];
            $color = match ($state) { 'Aceptado', 'Aceptado Condicional' => 'info', 'En Proceso' => 'comment', default => 'error' };
            $this->line(sprintf('  %-6s %-14s <%s>%s</%s>%s%s',
                $case['tipo'], $case['encf'], $color, $state, $color,
                !empty($result['omitido']) ? ' (ya estaba)' : '',
                $result['mensajes'] ?? [] ? '  ' . mb_substr(implode(' | ', $result['mensajes']), 0, 200) : ''));
        });

        $count = fn ($states) => count(array_filter($results, fn ($r) => in_array($r['estado'], $states, true)));
        $ok = $count(['Aceptado', 'Aceptado Condicional']);

        $this->newLine();
        $this->line("Aceptados: <info>{$ok}</info> de " . count($results)
            . ' | En proceso: ' . $count(['En Proceso'])
            . ' | Rechazados o con error: ' . (count($results) - $ok - $count(['En Proceso'])));
        $this->line('Detalle completo: ' . $workDir . DIRECTORY_SEPARATOR . 'estado.json');

        // Facturas de consumo < RD$250,000 íntegras: la DGII pide subirlas en el portal
        // DESPUÉS de que sus resúmenes (RFCE) estén aceptados
        $consumo = array_filter($cases, fn ($c) => $c['envio'] === 'firmar');
        if ($consumo) {
            $portalDir = $workDir . DIRECTORY_SEPARATOR . 'subir-en-el-portal';
            File::ensureDirectoryExists($portalDir);
            foreach ($consumo as $c) {
                File::copy($c['archivo'], $portalDir . DIRECTORY_SEPARATOR . basename($c['archivo']));
            }

            $rfceOk = count(array_filter($results, fn ($r, $k) => str_starts_with($k, 'RFCE:') && in_array($r['estado'], ['Aceptado', 'Aceptado Condicional'], true), ARRAY_FILTER_USE_BOTH));
            $this->newLine();
            $this->line('<comment>Facturas de consumo < 250 mil (' . count($consumo) . "):</comment> súbalas una a una en el portal, recuadro \"Facturas de consumo < 250Mil\",");
            $this->line('desde: ' . $portalDir);
            $this->line($rfceOk === count($consumo)
                ? '<info>Sus resúmenes ya están aceptados: puede subirlas ahora.</info>'
                : "<error>Todavía no: solo {$rfceOk} de " . count($consumo) . ' resúmenes están aceptados. Súbalas cuando estén todos.</error>');
        }

        if ($ok === count($results)) {
            $this->info('Listo. Revise en el portal de certificación que el paso aparezca completado.');

            return self::SUCCESS;
        }

        $this->comment('Corrija lo rechazado y vuelva a ejecutar el mismo comando: lo aceptado no se reenvía.');

        return self::FAILURE;
    }
}
