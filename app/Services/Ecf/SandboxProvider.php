<?php

namespace App\Services\Ecf;

/**
 * Proveedor simulado para demostraciones y pruebas. NO envía nada a la DGII.
 * Acepta los documentos válidos y genera un código de seguridad de prueba.
 *
 * Para simular fallas:
 *  - Comprador con RNC "000000000" => rechazado.
 *  - ECF_SANDBOX_OFFLINE=true en el .env => sin conexión (contingencia).
 */
class SandboxProvider implements EcfProvider
{
    public function send(array $payload): EcfResponse
    {
        if (config('pos.ecf_sandbox_offline')) {
            throw new EcfConnectionException('Sandbox: sin conexión simulada.');
        }

        $encf = $payload['ECF']['Encabezado']['IdDoc']['eNCF'] ?? '';
        $buyer = $payload['ECF']['Encabezado']['Comprador']['RNCComprador'] ?? null;
        $trackId = 'SBX-' . strtoupper(substr(sha1($encf . microtime()), 0, 16));

        if ($buyer === '000000000') {
            return new EcfResponse('rejected', $trackId, message: 'Sandbox: RNC del comprador inválido.', raw: ['simulado' => true]);
        }

        return new EcfResponse(
            status: 'accepted',
            trackId: $trackId,
            securityCode: strtoupper(substr(hash('sha256', $encf . ($payload['ECF']['Encabezado']['Totales']['MontoTotal'] ?? '')), 0, 6)),
            signedAt: now(),
            message: 'Sandbox: aceptado (simulado, no enviado a la DGII).',
            raw: ['simulado' => true, 'trackId' => $trackId],
        );
    }

    public function status(string $trackId, array $payload): EcfResponse
    {
        return $this->send($payload);
    }
}
