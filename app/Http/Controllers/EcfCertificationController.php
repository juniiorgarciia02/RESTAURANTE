<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\CompanySetting;
use App\Services\Ecf\Dgii\DgiiClient;
use App\Services\Ecf\Dgii\SetDatosCertification;
use App\Services\Ecf\Dgii\XmlSigner;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/**
 * Certificación e-CF desde el sistema (sin línea de comandos), paso "Pruebas de Datos e-CF":
 *
 *   1. Se sube el Set de Datos (.xlsx) del portal: se generan, firman y validan los XML.
 *   2. "Enviar a la DGII": se envían por tandas cortas (la página continúa sola).
 *   3. Las facturas de consumo < 250 mil íntegras quedan para descargarlas y subirlas en el portal.
 *
 * Usa el certificado y la contraseña guardados en Empresa > Facturación electrónica.
 */
class EcfCertificationController extends Controller
{
    /** Segundos de trabajo por tanda (la página continúa sola con la siguiente) */
    private const BATCH_SECONDS = 20;

    public function index()
    {
        $settings = CompanySetting::current();
        [$signer, $certError] = $this->signer($settings);

        $dir = $this->workDir($settings);
        $cases = $this->cases($dir);
        $state = (new SetDatosCertification($dir))->state();

        $rows = array_map(function ($c) use ($state) {
            $s = $state[$c['tipo'] . ':' . $c['encf']] ?? null;

            return $c + ['estado' => $s['estado'] ?? null, 'mensajes' => $s['mensajes'] ?? [], 'fecha' => $s['fecha'] ?? null];
        }, $cases);

        $ok = fn ($r) => in_array($r['estado'], ['Aceptado', 'Aceptado Condicional'], true);
        $ecfRows = array_filter($rows, fn ($r) => $r['envio'] === 'ecf');
        $rfceRows = array_filter($rows, fn ($r) => $r['envio'] === 'rfce');
        $approvalRows = array_filter($rows, fn ($r) => $r['envio'] === 'acecf');
        $portalRows = array_filter($rows, fn ($r) => $r['envio'] === 'firmar');

        return view('ecf.certification', [
            'settings' => $settings,
            'certInfo' => $signer?->info(),
            'certError' => $certError,
            'rows' => $rows,
            'invalid' => count(array_filter($rows, fn ($r) => $r['errores'])),
            'ecfOk' => count(array_filter($ecfRows, $ok)),
            'ecfTotal' => count($ecfRows),
            'rfceOk' => count(array_filter($rfceRows, $ok)),
            'rfceTotal' => count($rfceRows),
            'approvalOk' => count(array_filter($approvalRows, $ok)),
            'approvalTotal' => count($approvalRows),
            'portalRows' => $portalRows,
            'excelName' => is_file($dir . '/origen.txt') ? trim((string) file_get_contents($dir . '/origen.txt')) : null,
            'riSlots' => $this->riSlots($rows),
            'received' => \App\Models\EcfReceivedDocument::latest('id')->limit(50)->get(),
        ]);
    }

    /**
     * Para cada espacio del paso 5, el primer e-CF de ese tipo ya aceptado (para consumo < 250 mil:
     * el que tiene su resumen RFCE aceptado).
     */
    private function riSlots(array $rows): array
    {
        $ok = fn ($estado) => in_array($estado, ['Aceptado', 'Aceptado Condicional'], true);
        $rfceOk = collect($rows)->filter(fn ($r) => $r['envio'] === 'rfce' && $ok($r['estado']))->pluck('encf')->all();

        if (!collect($rows)->contains(fn ($r) => $r['envio'] === 'ecf')) {
            return [];
        }

        $slots = [];
        foreach (self::RI_SLOTS as $key => [$label, $mode]) {
            $type = substr($key, 0, 3);
            $slots[$key] = ['label' => $label, 'row' => collect($rows)->first(fn ($r) => $r['tipo'] === $type && $r['envio'] === $mode
                && ($mode === 'firmar' ? in_array($r['encf'], $rfceOk, true) : $ok($r['estado'])))];
        }

        return $slots;
    }

    /**
     * Sube el Set de Datos y prepara los XML (no envía nada).
     */
    public function upload(Request $request)
    {
        $request->validate(['set' => 'required|file|max:20480'], ['set.required' => 'Seleccione el archivo Excel que descargó del portal.']);

        $file = $request->file('set');
        if (strtolower($file->getClientOriginalExtension()) !== 'xlsx') {
            return back()->with('error', 'El archivo debe ser el Excel (.xlsx) que descarga el portal con "DESCARGAR COMPROBANTES".');
        }

        $settings = CompanySetting::current();
        [$signer, $certError] = $this->signer($settings);
        if (!$signer) {
            return back()->with('error', $certError);
        }

        $rnc = preg_replace('/\D/', '', (string) $settings->rnc);
        if (preg_match('/^(\d{9,11})-/', $file->getClientOriginalName(), $m) && $m[1] !== $rnc) {
            return back()->with('error', "Ese Set de Datos es del RNC/cédula {$m[1]}, pero la empresa tiene {$rnc}. Revise Empresa o el archivo.");
        }

        $dir = $this->workDir($settings);
        $sameFile = is_file($dir . '/origen.txt') && trim((string) file_get_contents($dir . '/origen.txt')) === $file->getClientOriginalName();

        // Otro Set de Datos (p. ej. el paso siguiente del portal): la prueba anterior se archiva.
        // El mismo archivo: se conserva lo ya firmado y enviado.
        if (!$sameFile && is_dir($dir)) {
            File::moveDirectory($dir, $dir . '-anterior-' . now()->format('YmdHis'));
        }
        File::ensureDirectoryExists($dir);
        File::copy($file->getRealPath(), $dir . '/set-datos.xlsx');
        file_put_contents($dir . '/origen.txt', $file->getClientOriginalName());

        try {
            $cases = (new SetDatosCertification($dir, $signer))->prepare($dir . '/set-datos.xlsx');
        } catch (\Throwable $e) {
            return back()->with('error', 'No se pudo leer el Set de Datos: ' . $e->getMessage());
        }

        file_put_contents($dir . '/casos.json', json_encode($cases, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        // Copia de las facturas de consumo íntegras para subirlas en el portal
        File::ensureDirectoryExists($dir . '/subir-en-el-portal');
        foreach ($cases as $c) {
            if ($c['envio'] === 'firmar' && $c['archivo']) {
                File::copy($c['archivo'], $dir . '/subir-en-el-portal/' . basename($c['archivo']));
            }
        }

        ActivityLog::record('ecf.certification', 'Cargó el Set de Datos de certificación ' . $file->getClientOriginalName());

        $invalid = count(array_filter($cases, fn ($c) => $c['errores']));

        return redirect()->route('ecf.certification.index')->with($invalid ? 'error' : 'success', $invalid
            ? "{$invalid} caso(s) tienen errores (en rojo abajo). No se puede enviar hasta corregirlos."
            : count($cases) . ' casos generados, firmados y validados. Revise el certificado y pulse "Enviar a la DGII".');
    }

    /**
     * Paso 4 (Pruebas Simulación e-CF): genera los e-CF propios con secuencias nuevas,
     * tomando como modelo el Set de Datos del paso 2. No envía nada todavía.
     */
    public function simulate(Request $request)
    {
        $request->validate(['set' => 'required|file|max:20480'], ['set.required' => 'Seleccione el Excel del paso "Pruebas de Datos e-CF".']);

        $settings = CompanySetting::current();
        [$signer, $certError] = $this->signer($settings);
        if (!$signer) {
            return back()->with('error', $certError);
        }

        $dir = $this->workDir($settings);
        $origin = 'SIMULACION ' . $request->file('set')->getClientOriginalName();

        // Ya hay una simulación generada: no se generan otras secuencias (la DGII no permite
        // reutilizarlas). Para volver a generar, "Empezar de cero".
        if (is_file($dir . '/origen.txt') && str_starts_with(trim((string) file_get_contents($dir . '/origen.txt')), 'SIMULACION') && $this->cases($dir)) {
            return redirect()->route('ecf.certification.index')->with('error', 'La simulación ya está generada (abajo). Pulse "Enviar a la DGII". Para generar otra con secuencias nuevas, use "Empezar de cero".');
        }

        if (is_dir($dir)) {
            File::moveDirectory($dir, $dir . '-anterior-' . now()->format('YmdHis'));
        }
        File::ensureDirectoryExists($dir);
        File::copy($request->file('set')->getRealPath(), $dir . '/set-datos.xlsx');
        file_put_contents($dir . '/origen.txt', $origin);

        // Secuencias usadas en simulaciones: fuera de la carpeta de trabajo, para no repetirlas nunca
        $counterFile = $dir . '-secuencias-simulacion.json';
        $counters = is_file($counterFile) ? (json_decode((string) file_get_contents($counterFile), true) ?: []) : [];
        $next = function (string $type) use (&$counters) {
            // Se empieza en 101 para no cruzarse con los números del paso 2
            return $counters[$type] = max(100, (int) ($counters[$type] ?? 100)) + 1;
        };

        try {
            $cases = (new SetDatosCertification($dir, $signer))->simulate($dir . '/set-datos.xlsx', [
                'name' => (string) $settings->name,
                'commercial_name' => $settings->commercial_name,
                'address' => $settings->address,
            ], $next);
        } catch (\Throwable $e) {
            return back()->with('error', 'No se pudo generar la simulación: ' . $e->getMessage());
        } finally {
            file_put_contents($counterFile, json_encode($counters, JSON_PRETTY_PRINT));
        }

        file_put_contents($dir . '/casos.json', json_encode($cases, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        File::ensureDirectoryExists($dir . '/subir-en-el-portal');
        foreach ($cases as $c) {
            if ($c['envio'] === 'firmar' && $c['archivo']) {
                File::copy($c['archivo'], $dir . '/subir-en-el-portal/' . basename($c['archivo']));
            }
        }

        ActivityLog::record('ecf.certification', 'Generó la simulación de e-CF (' . count($cases) . ' documentos)');

        $invalid = count(array_filter($cases, fn ($c) => $c['errores']));

        return redirect()->route('ecf.certification.index')->with($invalid ? 'error' : 'success', $invalid
            ? "{$invalid} documento(s) de la simulación tienen errores (en rojo abajo)."
            : count($cases) . ' documentos de simulación generados con secuencias nuevas y fecha de hoy. Pulse "Enviar a la DGII".');
    }

    /**
     * Envía una tanda a la DGII. La pantalla llama de nuevo mientras "continuar" sea true.
     */
    public function send()
    {
        @set_time_limit(self::BATCH_SECONDS + 60);

        $settings = CompanySetting::current();
        [$signer, $certError] = $this->signer($settings);
        if (!$signer) {
            return response()->json(['ok' => false, 'message' => $certError], 422);
        }

        $dir = $this->workDir($settings);
        $cases = $this->cases($dir);

        if (!$cases) {
            return response()->json(['ok' => false, 'message' => 'Primero suba el Set de Datos.'], 422);
        }
        if (array_filter($cases, fn ($c) => $c['errores'])) {
            return response()->json(['ok' => false, 'message' => 'Hay casos con errores: no se envió nada.'], 422);
        }

        $certification = new SetDatosCertification($dir, $signer);
        $before = count($certification->remaining($cases));

        $sentNow = [];
        $certification->send(
            $cases,
            new DgiiClient($signer, 'cert'),
            function ($case, $result) use (&$sentNow) {
                if (empty($result['omitido'])) {
                    $sentNow[] = ['tipo' => $case['tipo'], 'encf' => $case['encf'], 'estado' => $result['estado'], 'mensajes' => $result['mensajes'] ?? []];
                }
            },
            pollSeconds: 2,
            pollTries: 4,
            until: microtime(true) + self::BATCH_SECONDS,
        );

        $after = count($certification->remaining($cases));
        $errors = array_filter($sentNow, fn ($r) => $r['estado'] === 'Error');

        if ($sentNow) {
            ActivityLog::record('ecf.certification', 'Envió ' . count($sentNow) . ' caso(s) de certificación a la DGII');
        }

        return response()->json([
            'ok' => true,
            'enviados' => $sentNow,
            'faltan' => $after,
            // Seguir mientras falte algo y se haya avanzado (si la DGII no responde, se detiene)
            'continuar' => $after > 0 && !$errors && ($after < $before || $sentNow),
            'message' => $errors ? 'No se pudo comunicar con la DGII: ' . implode(' ', reset($errors)['mensajes']) : null,
        ]);
    }

    /** Espacios del paso 5 del portal: un PDF por tipo, en el mismo orden que el portal */
    public const RI_SLOTS = [
        'E31' => ['Tipo 31', 'ecf'], 'E32' => ['Tipo 32 >= RD$250 mil', 'ecf'], 'E33' => ['Tipo 33', 'ecf'],
        'E34' => ['Tipo 34', 'ecf'], 'E41' => ['Tipo 41', 'ecf'], 'E43' => ['Tipo 43', 'ecf'],
        'E44' => ['Tipo 44', 'ecf'], 'E45' => ['Tipo 45', 'ecf'], 'E46' => ['Tipo 46', 'ecf'],
        'E47' => ['Tipo 47', 'ecf'], 'E32C' => ['Tipo 32 < RD$250 mil', 'firmar'],
    ];

    /** Paso 5: representación impresa (PDF) de un e-CF de la simulación, tal como se envió */
    public function representation(string $encf)
    {
        $settings = CompanySetting::current();
        $case = collect($this->cases($this->workDir($settings)))->first(fn ($c) => $c['encf'] === $encf && in_array($c['envio'], ['ecf', 'firmar'], true));
        abort_unless($case && is_file((string) $case['archivo']), 404);

        $ri = \App\Services\Ecf\Dgii\RepresentacionImpresa::fromXml((string) file_get_contents($case['archivo']), 'cert', consumo: $case['envio'] === 'firmar');

        return \Barryvdh\DomPDF\Facade\Pdf::loadView('ecf.representacion', ['ri' => $ri])
            ->setPaper('letter')
            ->download(preg_replace('/\D/', '', (string) $settings->rnc) . $encf . '.pdf');
    }

    /** Descarga una factura de consumo íntegra para subirla en el portal */
    public function download(string $file)
    {
        $path = $this->workDir(CompanySetting::current()) . '/subir-en-el-portal/' . basename($file);
        abort_unless(is_file($path) && str_ends_with($path, '.xml'), 404);

        return response()->download($path, basename($path), ['Content-Type' => 'text/xml']);
    }

    /** Empezar de cero (otro Set de Datos o la DGII reinició la prueba) */
    public function reset()
    {
        File::deleteDirectory($this->workDir(CompanySetting::current()));
        ActivityLog::record('ecf.certification', 'Reinició la certificación de e-CF (borró los XML de prueba)');

        return redirect()->route('ecf.certification.index')->with('success', 'Se borraron los datos de la prueba. Suba el Set de Datos de nuevo.');
    }

    // ------------------------------------------------------------------

    /** @return array{0: ?XmlSigner, 1: ?string} */
    private function signer(CompanySetting $settings): array
    {
        if (!$settings->ecf_certificate_path || !Storage::disk('local')->exists($settings->ecf_certificate_path)) {
            return [null, 'Primero suba el certificado digital (.p12) y su contraseña en Empresa > Facturación electrónica.'];
        }

        try {
            $signer = XmlSigner::fromPkcs12(Storage::disk('local')->path($settings->ecf_certificate_path), (string) $settings->ecf_certificate_password);
        } catch (\InvalidArgumentException $e) {
            return [null, $e->getMessage()];
        }

        if ($signer->info()['vencido']) {
            return [null, 'El certificado está vencido. Suba uno vigente en Empresa.'];
        }

        return [$signer, null];
    }

    private function workDir(CompanySetting $settings): string
    {
        return storage_path('app/private/ecf-certificacion/' . (preg_replace('/\D/', '', (string) $settings->rnc) ?: 'empresa'));
    }

    private function cases(string $dir): array
    {
        return is_file($dir . '/casos.json') ? (json_decode((string) file_get_contents($dir . '/casos.json'), true) ?: []) : [];
    }
}
