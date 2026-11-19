<?php

namespace App\Services\Ecf;

use App\Models\CompanySetting;
use App\Services\Ecf\Dgii\DgiiClient;
use App\Services\Ecf\Dgii\SetDatosCertification;
use App\Services\Ecf\Dgii\XmlSigner;
use App\Services\Ecf\Dgii\XsdDocument;
use Carbon\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Envío directo a la DGII, sin PSFE (la empresa es su propio emisor electrónico).
 *
 *   e-CF normal:        XML según XSD -> FechaHoraFirma -> firma -> recepción -> trackId -> consulta
 *   Consumo < 250,000:  se firma el e-CF completo (se guarda) y se envía el RFCE con su código de seguridad
 *
 * Los XML firmados se guardan en storage/app/private/ecf/xml (la ley pide conservarlos).
 * En un reintento se reenvía el mismo XML firmado, no uno nuevo: así el código de
 * seguridad impreso en el ticket sigue siendo el correcto.
 */
class DgiiDirectProvider implements EcfProvider
{
    public function __construct(
        private XmlSigner $signer,
        private DgiiClient $client,
    ) {
    }

    public static function fromSettings(CompanySetting $settings): self
    {
        $signer = self::signerFromSettings($settings);

        return new self($signer, new DgiiClient($signer, $settings->ecf_environment ?: 'test', timeout: 8));
    }

    public static function signerFromSettings(CompanySetting $settings): XmlSigner
    {
        $path = $settings->ecf_certificate_path;

        if (!$path || !Storage::disk('local')->exists($path)) {
            throw new \DomainException('Falta el certificado digital (.p12) en Empresa > Facturación electrónica.');
        }

        return XmlSigner::fromPkcs12(Storage::disk('local')->path($path), (string) $settings->ecf_certificate_password);
    }

    public function send(array $payload): EcfResponse
    {
        $encabezado = $payload['ECF']['Encabezado'] ?? [];
        $type = (string) ($encabezado['IdDoc']['TipoeCF'] ?? '');
        $encf = (string) ($encabezado['IdDoc']['eNCF'] ?? '');
        $rnc = (string) ($encabezado['Emisor']['RNCEmisor'] ?? '');

        $signed = $this->signedEcf($type, $encf, $rnc, $payload['ECF']);
        $code = XmlSigner::securityCode($signed);
        $signedAt = $this->signedAt($signed);

        if (!empty($payload['_meta']['resumen_consumo'])) {
            return $this->sendRfce($encabezado, $encf, $rnc, $code, $signedAt);
        }

        $r = $this->client->sendEcf($signed, $rnc . $encf . '.xml');

        if (empty($r['trackId'])) {
            return new EcfResponse('rejected', securityCode: $code, signedAt: $signedAt,
                message: implode(' | ', SetDatosCertification::messages($r)) ?: 'La DGII no devolvió trackId.', raw: $r);
        }

        return new EcfResponse('sent', $r['trackId'], $code, $signedAt, message: 'Recibido por la DGII, en validación.', raw: $r);
    }

    public function status(string $trackId, array $payload): EcfResponse
    {
        $r = $this->client->status($trackId);

        return new EcfResponse(
            status: $this->map(SetDatosCertification::estado($r)),
            trackId: $trackId,
            message: implode(' | ', SetDatosCertification::messages($r)) ?: ($r['estado'] ?? null),
            raw: $r,
        );
    }

    private function sendRfce(array $encabezado, string $encf, string $rnc, string $code, ?Carbon $signedAt): EcfResponse
    {
        $xsd = XsdDocument::for('RFCE');
        $xml = $xsd->fromArray(['Encabezado' => array_merge($encabezado, ['CodigoSeguridadeCF' => $code])])->saveXML();
        $signed = $this->signer->sign($xml);

        if ($errors = $xsd->validate($signed)) {
            throw new \DomainException('El resumen (RFCE) no cumple el formato de la DGII: ' . implode(' | ', array_slice($errors, 0, 3)));
        }

        Storage::disk('local')->put("ecf/xml/{$rnc}{$encf}_RFCE.xml", $signed);

        $r = $this->client->sendRfce($signed, $rnc . $encf . '.xml');

        return new EcfResponse(
            status: $this->map(SetDatosCertification::estado($r)),
            securityCode: $code,
            signedAt: $signedAt,
            message: implode(' | ', SetDatosCertification::messages($r)) ?: ($r['estado'] ?? null),
            raw: $r,
        );
    }

    /** XML del e-CF firmado (lo reutiliza si ya se firmó antes). */
    private function signedEcf(string $type, string $encf, string $rnc, array $ecf): string
    {
        $file = "ecf/xml/{$rnc}{$encf}.xml";
        $disk = Storage::disk('local');

        if ($disk->exists($file)) {
            return (string) $disk->get($file);
        }

        $xsd = XsdDocument::for($type);
        $xml = $xsd->fromArray($ecf)->saveXML();
        $signed = $this->signer->signEcf($xml);

        if ($errors = $xsd->validate($signed)) {
            throw new \DomainException("El e-CF {$encf} no cumple el formato de la DGII: " . implode(' | ', array_slice($errors, 0, 3)));
        }

        $disk->put($file, $signed);

        return $signed;
    }

    private function signedAt(string $signed): ?Carbon
    {
        if (preg_match('#<FechaHoraFirma>([^<]+)</FechaHoraFirma>#', $signed, $m)) {
            return Carbon::createFromFormat('d-m-Y H:i:s', $m[1], 'America/Santo_Domingo');
        }

        return now();
    }

    private function map(string $estado): string
    {
        return match ($estado) {
            'Aceptado' => 'accepted',
            'Aceptado Condicional' => 'conditional',
            'Rechazado' => 'rejected',
            default => 'sent', // En Proceso / No encontrado todavía: se vuelve a consultar
        };
    }
}
