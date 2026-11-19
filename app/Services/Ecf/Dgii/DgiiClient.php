<?php

namespace App\Services\Ecf\Dgii;

use App\Services\Ecf\EcfConnectionException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Servicios web de la DGII para emisores electrónicos (sin PSFE).
 *
 *   1. Autenticación: GET semilla -> se firma -> POST validarsemilla -> token (1 hora)
 *   2. Recepción e-CF: POST el XML firmado -> trackId (asíncrono)
 *   3. Consulta resultado: GET estado?trackid= -> Aceptado / Rechazado / En Proceso / Aceptado Condicional
 *   4. Recepción RFCE (consumo < RD$250,000): POST al servidor "fc" -> resultado inmediato
 *
 * Ambientes: testecf (pruebas), certecf (certificación), ecf (producción).
 */
class DgiiClient
{
    public const ENVIRONMENTS = ['test' => 'testecf', 'cert' => 'certecf', 'prod' => 'ecf'];

    private const HOST = 'https://ecf.dgii.gov.do';

    private const HOST_FC = 'https://fc.dgii.gov.do';

    private string $env;

    public function __construct(
        private XmlSigner $signer,
        string $environment,
        private int $timeout = 20,
    ) {
        $this->env = self::ENVIRONMENTS[$environment] ?? $environment;

        if (!in_array($this->env, self::ENVIRONMENTS, true)) {
            throw new \InvalidArgumentException("Ambiente de la DGII desconocido: {$environment}");
        }
    }

    public function environment(): string
    {
        return $this->env;
    }

    /**
     * Envía un e-CF firmado. Devuelve la respuesta de la DGII (trackId, error, mensaje).
     */
    public function sendEcf(string $signedXml, string $fileName): array
    {
        return $this->upload(self::HOST . "/{$this->env}/recepcion/api/facturaselectronicas", $signedXml, $fileName, self::HOST);
    }

    /**
     * Envía un Resumen de Factura de Consumo (RFCE) firmado. La DGII responde de inmediato.
     */
    public function sendRfce(string $signedXml, string $fileName): array
    {
        return $this->upload(self::HOST_FC . "/{$this->env}/recepcionfc/api/recepcion/ecf", $signedXml, $fileName, self::HOST);
    }

    /**
     * Aprobación comercial (ACECF) firmada: el comprador acepta o rechaza un e-CF recibido.
     */
    public function sendApproval(string $signedXml, string $fileName): array
    {
        return $this->upload(self::HOST . "/{$this->env}/aprobacioncomercial/api/aprobacioncomercial", $signedXml, $fileName, self::HOST);
    }

    /**
     * Estado de un e-CF enviado.
     */
    public function status(string $trackId): array
    {
        $response = $this->call(fn () => $this->http(self::HOST)
            ->get(self::HOST . "/{$this->env}/consultaresultado/api/consultas/estado", ['trackid' => $trackId]));

        return $this->json($response);
    }

    /**
     * Token de acceso (se guarda en caché hasta poco antes de vencer).
     */
    public function token(string $host = self::HOST, bool $fresh = false): string
    {
        $key = 'dgii-token:' . $this->env . ':' . md5($host . $this->signer->fingerprint());

        if ($fresh) {
            Cache::forget($key);
        }

        if ($token = Cache::get($key)) {
            return $token;
        }

        $base = $host . "/{$this->env}/autenticacion/api/autenticacion";

        $seed = $this->call(fn () => Http::timeout($this->timeout)->accept('application/xml')->get("{$base}/semilla"));
        if (!$seed->successful() || !str_contains($seed->body(), 'SemillaModel')) {
            throw new EcfConnectionException('La DGII no entregó la semilla de autenticación (HTTP ' . $seed->status() . ').');
        }

        $signedSeed = $this->signer->sign($seed->body());

        $validated = $this->call(fn () => Http::timeout($this->timeout)->acceptJson()
            ->attach('xml', $signedSeed, 'semilla.xml', ['Content-Type' => 'text/xml'])
            ->post("{$base}/validarsemilla"));

        $data = $validated->json() ?? [];
        if (!$validated->successful() || empty($data['token'])) {
            throw new \DomainException('La DGII no aceptó la firma de la semilla: '
                . ($data['mensaje'] ?? $data['message'] ?? $validated->body() ?: 'HTTP ' . $validated->status())
                . '. Revise que el certificado sea del contribuyente o de su representante autorizado.');
        }

        // El token dura 1 hora; se renueva 5 minutos antes
        $expires = !empty($data['expira']) ? \Carbon\Carbon::parse($data['expira'])->subMinutes(5) : now()->addMinutes(55);
        Cache::put($key, $data['token'], $expires->isFuture() ? $expires : now()->addMinutes(10));

        return $data['token'];
    }

    // ------------------------------------------------------------------

    private function upload(string $url, string $xml, string $fileName, string $authHost): array
    {
        $send = fn (bool $fresh) => $this->call(fn () => $this->http($authHost, $fresh)
            ->attach('xml', $xml, $fileName, ['Content-Type' => 'text/xml'])
            ->post($url));

        $response = $send(false);

        // Token vencido o revocado: se pide uno nuevo una sola vez
        if ($response->status() === 401) {
            $response = $send(true);
        }

        return $this->json($response);
    }

    private function http(string $authHost, bool $freshToken = false): PendingRequest
    {
        return Http::timeout($this->timeout)->acceptJson()->withToken($this->token($authHost, $freshToken));
    }

    private function call(callable $request): Response
    {
        try {
            return $request();
        } catch (ConnectionException $e) {
            throw new EcfConnectionException('No se pudo conectar con la DGII: ' . $e->getMessage(), 0, $e);
        }
    }

    private function json(Response $response): array
    {
        if ($response->serverError() || in_array($response->status(), [401, 403, 404, 408, 429], true)) {
            throw new EcfConnectionException('La DGII respondió HTTP ' . $response->status() . ': ' . mb_substr($response->body(), 0, 300));
        }

        $data = $response->json();

        if (!is_array($data)) {
            throw new EcfConnectionException('Respuesta inesperada de la DGII (HTTP ' . $response->status() . '): ' . mb_substr($response->body(), 0, 300));
        }

        return $data + ['_http' => $response->status()];
    }
}
