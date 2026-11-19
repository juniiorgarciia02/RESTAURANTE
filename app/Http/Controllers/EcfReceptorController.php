<?php

namespace App\Http\Controllers;

use App\Services\Ecf\Dgii\EcfReceptor;
use App\Services\Ecf\Dgii\ReceptorException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Servicios públicos /fe/... que llaman la DGII y otros contribuyentes (sin sesión ni usuario).
 * Ver App\Services\Ecf\Dgii\EcfReceptor.
 */
class EcfReceptorController extends Controller
{
    public function semilla(EcfReceptor $receptor): Response
    {
        return response($receptor->seed(), 200, ['Content-Type' => 'application/xml; charset=utf-8']);
    }

    public function validarCertificado(Request $request, EcfReceptor $receptor): Response
    {
        return $this->handle($request, 'validacioncertificado', fn (string $xml) => response()->json($receptor->validateSeed($xml)), false);
    }

    public function recepcion(Request $request, EcfReceptor $receptor): Response
    {
        return $this->handle($request, 'recepcion', fn (string $xml) => response(
            $receptor->receiveEcf($xml, $request->ip()), 200, ['Content-Type' => 'application/xml; charset=utf-8']
        ));
    }

    public function aprobacion(Request $request, EcfReceptor $receptor): Response
    {
        return $this->handle($request, 'aprobacioncomercial', function (string $xml) use ($receptor, $request) {
            $receptor->receiveApproval($xml, $request->ip());

            return response()->json(['mensaje' => 'Aprobación comercial recibida.']);
        });
    }

    private function handle(Request $request, string $service, \Closure $action, bool $needsToken = true): Response
    {
        if ($needsToken && config('pos.ecf_receptor_token') && !EcfReceptor::tokenIsValid($request->bearerToken())) {
            return response()->json(['mensaje' => 'Token inválido o vencido. Autentíquese en /fe/autenticacion.'], 401);
        }

        try {
            return $action($this->xml($request));
        } catch (ReceptorException $e) {
            Log::warning("e-CF recepción ({$service}): {$e->getMessage()}", ['ip' => $request->ip()]);

            return response()->json(['mensaje' => $e->getMessage()], $e->status);
        } catch (\DomainException $e) {
            // Falta el certificado u otra configuración nuestra
            Log::error("e-CF recepción ({$service}): {$e->getMessage()}");

            return response()->json(['mensaje' => 'Servicio no disponible: ' . $e->getMessage()], 503);
        }
    }

    /** El XML viene como archivo (multipart, normalmente en el campo "xml") o en el cuerpo */
    private function xml(Request $request): string
    {
        $files = collect($request->allFiles())->flatten();
        $file = $request->file('xml') ?? $files->first();

        if ($file && $file->isValid()) {
            return (string) file_get_contents($file->getRealPath());
        }

        return (string) $request->getContent();
    }
}
