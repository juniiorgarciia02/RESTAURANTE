<?php

namespace App\Services\Ecf;

use Carbon\Carbon;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Conector HTTP genérico para un PSFE con API REST + JSON.
 *
 * Contrato asumido (ADAPTAR a la documentación del PSFE elegido):
 *   POST {api_url}/documents          body: payload e-CF   -> 200/201/202
 *   GET  {api_url}/documents/{trackId}                      -> 200
 *   Autenticación: Authorization: Bearer {api_key}
 *   Respuesta: { status, track_id, security_code, signed_at, qr_url, message }
 *
 * Normalmente solo hay que ajustar las rutas y el método mapStatus().
 */
class HttpProvider implements EcfProvider
{
    public function __construct(
        private string $baseUrl,
        private ?string $apiKey,
        private int $timeout = 8, // corto: el ticket espera esta respuesta
    ) {
        if (trim($this->baseUrl) === '') {
            throw new \InvalidArgumentException('Falta la URL de la API del PSFE en Empresa > Facturación electrónica.');
        }
    }

    public function send(array $payload): EcfResponse
    {
        // Clave de idempotencia = e-NCF: si el PSFE ya recibió este documento
        // (p. ej. se cortó la respuesta por tiempo), no lo procesa dos veces.
        $encf = $payload['ECF']['Encabezado']['IdDoc']['eNCF'] ?? null;

        return $this->request('post', '/documents', $payload, $encf ? ['Idempotency-Key' => $encf] : []);
    }

    public function status(string $trackId, array $payload): EcfResponse
    {
        return $this->request('get', '/documents/' . rawurlencode($trackId));
    }

    private function request(string $method, string $path, array $body = [], array $headers = []): EcfResponse
    {
        try {
            $response = Http::baseUrl(rtrim($this->baseUrl, '/'))
                ->withToken((string) $this->apiKey)
                ->withHeaders($headers)
                ->acceptJson()
                ->timeout($this->timeout)
                ->{$method}($path, $body);
        } catch (ConnectionException $e) {
            throw new EcfConnectionException('No se pudo conectar con el PSFE: ' . $e->getMessage(), 0, $e);
        }

        if ($response->serverError()) {
            throw new EcfConnectionException('El PSFE respondió con error ' . $response->status() . '.');
        }

        // Credenciales, URL o límite de peticiones: es un problema de conexión o
        // configuración, no un rechazo del documento. Queda en contingencia y se reintenta.
        if (in_array($response->status(), [401, 403, 404, 405, 408, 409, 429], true)) {
            throw new EcfConnectionException('El PSFE respondió HTTP ' . $response->status() . ' (revise URL y clave de la API).');
        }

        $data = $response->json() ?? [];

        if ($response->clientError()) {
            // Error de validación del documento (400/422): se trata como rechazo
            return new EcfResponse('rejected', $data['track_id'] ?? null, message: $data['message'] ?? ('HTTP ' . $response->status()), raw: $data);
        }

        return new EcfResponse(
            status: $this->mapStatus((string) ($data['status'] ?? 'sent')),
            trackId: $data['track_id'] ?? $data['trackId'] ?? null,
            securityCode: $data['security_code'] ?? $data['codigoSeguridad'] ?? null,
            signedAt: !empty($data['signed_at']) ? Carbon::parse($data['signed_at']) : null,
            qrUrl: $data['qr_url'] ?? null,
            message: $data['message'] ?? null,
            raw: $data,
        );
    }

    private function mapStatus(string $status): string
    {
        return match (mb_strtolower($status)) {
            'accepted', 'aceptado', 'aprobado', '1' => 'accepted',
            'conditional', 'aceptado condicional', 'aceptadocondicional', '4' => 'conditional',
            'rejected', 'rechazado', '2' => 'rejected',
            default => 'sent', // en proceso
        };
    }
}
