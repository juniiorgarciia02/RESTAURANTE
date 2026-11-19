<?php

namespace App\Services\Ecf\Dgii;

use App\Models\CompanySetting;
use App\Models\EcfReceivedDocument;
use App\Services\Ecf\DgiiDirectProvider;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Servicios que todo emisor electrónico debe publicar en internet (HTTPS), para que
 * otros contribuyentes y la DGII le envíen documentos. La DGII llama a:
 *
 *   GET  /fe/autenticacion/api/semilla                 -> semilla (XML)
 *   POST /fe/autenticacion/api/validacioncertificado   -> semilla firmada -> token (JSON)
 *   POST /fe/recepcion/api/ecf                         -> e-CF firmado -> acuse de recibo ARECF firmado
 *   POST /fe/aprobacioncomercial/api/ecf               -> aprobación comercial ACECF firmada
 *
 * Es el mismo esquema que usa la DGII con nosotros, pero al revés.
 */
class EcfReceptor
{
    /** Motivos de "e-CF No Recibido" (ARECF, CodigoMotivoNoRecibido) */
    public const REASONS = [
        1 => 'Error de especificación',
        2 => 'Error de firma digital',
        3 => 'Envío duplicado',
        4 => 'RNC comprador no corresponde',
    ];

    private const SEED_MINUTES = 5;
    private const TOKEN_MINUTES = 60;

    private ?XmlSigner $signer = null;

    public function __construct(private ?CompanySetting $settings = null)
    {
        $this->settings ??= CompanySetting::current();
    }

    /* ------------------------------------------------------------------ autenticación */

    public function seed(): string
    {
        $value = base64_encode(random_bytes(48));
        Cache::put('fe:seed:' . hash('sha256', $value), true, now()->addMinutes(self::SEED_MINUTES));

        return '<?xml version="1.0" encoding="utf-8"?>'
            . '<SemillaModel xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xmlns:xsd="http://www.w3.org/2001/XMLSchema">'
            . '<valor>' . $value . '</valor><fecha>' . now('America/Santo_Domingo')->format('Y-m-d\TH:i:s.vP') . '</fecha>'
            . '</SemillaModel>';
    }

    /**
     * @return array{token: string, expira: string, expedido: string}
     */
    public function validateSeed(string $signedXml): array
    {
        $doc = $this->load($signedXml);

        if ($doc->documentElement->localName !== 'SemillaModel') {
            throw new ReceptorException('El documento no es una semilla.');
        }
        if (!XmlSigner::verify($signedXml)) {
            throw new ReceptorException('La firma de la semilla no es válida.', 401);
        }

        $value = trim((string) $doc->getElementsByTagName('valor')->item(0)?->textContent);
        if ($value === '' || !Cache::pull('fe:seed:' . hash('sha256', $value))) {
            throw new ReceptorException('La semilla no existe o venció. Pida una nueva.', 401);
        }

        $token = Str::random(64);
        $issued = now('America/Santo_Domingo');
        $expires = $issued->copy()->addMinutes(self::TOKEN_MINUTES);
        Cache::put('fe:token:' . hash('sha256', $token), true, $expires);

        return ['token' => $token, 'expira' => $expires->toIso8601String(), 'expedido' => $issued->toIso8601String()];
    }

    public static function tokenIsValid(?string $token): bool
    {
        return $token !== null && $token !== '' && Cache::has('fe:token:' . hash('sha256', $token));
    }

    /* ------------------------------------------------------------------ recepción de e-CF */

    /**
     * Recibe un e-CF y devuelve el acuse de recibo (ARECF) firmado.
     * Un e-CF con errores también lleva acuse, con Estado 1 y el motivo.
     */
    public function receiveEcf(string $xml, ?string $ip = null): string
    {
        $doc = $this->load($xml);
        if ($doc->documentElement->localName !== 'ECF') {
            throw new ReceptorException('Se esperaba un e-CF (elemento raíz ECF).');
        }

        $xp = new \DOMXPath($doc);
        $v = fn (string $path) => ($n = $xp->query($path)->item(0)) ? trim($n->textContent) : null;

        $rncEmisor = $v('/ECF/Encabezado/Emisor/RNCEmisor');
        $encf = $v('/ECF/Encabezado/IdDoc/eNCF');
        $type = $v('/ECF/Encabezado/IdDoc/TipoeCF');
        $rncComprador = $v('/ECF/Encabezado/Comprador/RNCComprador');

        if (!$rncEmisor || !$encf) {
            throw new ReceptorException('El e-CF no tiene RNCEmisor o eNCF.');
        }

        $reason = $this->rejectionReason($xml, $type, $rncEmisor, $encf, $rncComprador);
        $file = 'ecf/recibidos/' . $rncEmisor . $encf . ($reason ? '-' . now()->format('YmdHis') . '-no-recibido' : '') . '.xml';
        if ($reason !== 3) { // del duplicado ya se guardó el original
            Storage::disk('local')->put($file, $xml);
        }

        $arecf = $this->signer()->sign($this->arecf($rncEmisor, $rncComprador, $encf, $reason));
        $response = 'ecf/recibidos/ARECF-' . $rncEmisor . $encf . ($reason ? '-' . now()->format('YmdHis') : '') . '.xml';
        Storage::disk('local')->put($response, $arecf);

        EcfReceivedDocument::create([
            'kind' => 'ecf',
            'rnc_emisor' => $rncEmisor,
            'rnc_comprador' => $rncComprador,
            'encf' => $encf,
            'ecf_type' => $type,
            'total' => is_numeric($total = $v('/ECF/Encabezado/Totales/MontoTotal')) ? $total : null,
            'fecha_emision' => $v('/ECF/Encabezado/Emisor/FechaEmision'),
            'status' => $reason ? 'not_received' : 'received',
            'reason' => $reason ? self::REASONS[$reason] : null,
            'file_path' => $reason === 3 ? null : $file,
            'response_path' => $response,
            'ip' => $ip,
        ]);

        return $arecf;
    }

    private function rejectionReason(string $xml, ?string $type, string $rncEmisor, string $encf, ?string $rncComprador): ?int
    {
        try {
            if (!$type || XsdDocument::for($type)->validate($xml) !== []) {
                return 1;
            }
        } catch (\InvalidArgumentException) {
            return 1; // tipo de e-CF que no existe
        }

        if (!XmlSigner::verify($xml)) {
            return 2;
        }

        if (EcfReceivedDocument::where('kind', 'ecf')->where('rnc_emisor', $rncEmisor)
            ->where('encf', $encf)->where('status', 'received')->exists()) {
            return 3;
        }

        if ($rncComprador !== $this->ownRnc()) {
            return 4;
        }

        return null;
    }

    private function arecf(string $rncEmisor, ?string $rncComprador, string $encf, ?int $reason): string
    {
        $doc = new \DOMDocument('1.0', 'utf-8');
        $root = $doc->appendChild($doc->createElement('ARECF'));
        $detail = $root->appendChild($doc->createElement('DetalleAcusedeRecibo'));

        $fields = [
            'Version' => '1.0',
            'RNCEmisor' => $rncEmisor,
            // Obligatorio en el ARECF: si el e-CF no lo trae (o es inválido), va el nuestro
            'RNCComprador' => $rncComprador && preg_match('/^(\d{9}|\d{11})$/', $rncComprador) ? $rncComprador : $this->ownRnc(),
            'eNCF' => $encf,
            'Estado' => $reason ? '1' : '0',
            'CodigoMotivoNoRecibido' => $reason ? (string) $reason : null,
            'FechaHoraAcuseRecibo' => now('America/Santo_Domingo')->format('d-m-Y H:i:s'),
        ];

        foreach (array_filter($fields, fn ($value) => $value !== null) as $name => $value) {
            $detail->appendChild($doc->createElement($name))->appendChild($doc->createTextNode($value));
        }

        return $doc->saveXML();
    }

    /* ------------------------------------------------------------------ aprobación comercial */

    /**
     * Recibe la aprobación (o rechazo) comercial que un cliente hace de un e-CF nuestro.
     */
    public function receiveApproval(string $xml, ?string $ip = null): EcfReceivedDocument
    {
        $doc = $this->load($xml);
        if ($doc->documentElement->localName !== 'ACECF') {
            throw new ReceptorException('Se esperaba una aprobación comercial (elemento raíz ACECF).');
        }

        if ($errors = XsdDocument::for('ACECF')->validate($xml)) {
            throw new ReceptorException('La aprobación comercial no cumple el formato de la DGII: ' . $errors[0]);
        }
        if (!XmlSigner::verify($xml)) {
            throw new ReceptorException('La firma digital de la aprobación comercial no es válida.');
        }

        $xp = new \DOMXPath($doc);
        $v = fn (string $name) => ($n = $xp->query('/ACECF/DetalleAprobacionComercial/' . $name)->item(0)) ? trim($n->textContent) : null;

        $file = 'ecf/aprobaciones-recibidas/' . $v('RNCComprador') . $v('eNCF') . '-' . now()->format('YmdHis') . '.xml';
        Storage::disk('local')->put($file, $xml);

        return EcfReceivedDocument::create([
            'kind' => 'approval',
            'rnc_emisor' => $v('RNCEmisor'),
            'rnc_comprador' => $v('RNCComprador'),
            'encf' => $v('eNCF'),
            'ecf_type' => substr((string) $v('eNCF'), 1, 2),
            'total' => $v('MontoTotal'),
            'fecha_emision' => $v('FechaEmision'),
            'status' => $v('Estado') === '1' ? 'approved' : 'rejected',
            'reason' => $v('DetalleMotivoRechazo'),
            'file_path' => $file,
            'ip' => $ip,
        ]);
    }

    /* ------------------------------------------------------------------ */

    private function ownRnc(): string
    {
        return preg_replace('/\D/', '', (string) $this->settings->rnc);
    }

    private function signer(): XmlSigner
    {
        return $this->signer ??= DgiiDirectProvider::signerFromSettings($this->settings);
    }

    private function load(string $xml): \DOMDocument
    {
        $doc = new \DOMDocument();
        if (trim($xml) === '' || !@$doc->loadXML($xml, LIBXML_NONET) || !$doc->documentElement) {
            throw new ReceptorException('No se recibió un XML válido.');
        }

        return $doc;
    }
}
