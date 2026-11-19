<?php

namespace App\Services\Ecf\Dgii;

use RobRichards\XMLSecLibs\XMLSecEnc;
use RobRichards\XMLSecLibs\XMLSecurityDSig;
use RobRichards\XMLSecLibs\XMLSecurityKey;

/**
 * Firma XML como lo pide la DGII para e-CF, postulación, semilla y
 * aprobación comercial:
 *
 *   - Firma "enveloped" (la firma va dentro del mismo XML, al final de la raíz)
 *   - Canonicalización C14N, RSA-SHA256, digest SHA-256, Reference URI=""
 *   - <Signature xmlns="http://www.w3.org/2000/09/xmldsig#"> sin prefijo ds:
 *   - KeyInfo con el certificado X509 del firmante
 *
 * El certificado es el del contribuyente o su representante (.p12 / .pfx).
 */
class XmlSigner
{
    private const ENVELOPED = 'http://www.w3.org/2000/09/xmldsig#enveloped-signature';

    public function __construct(
        private string $privateKeyPem,
        private string $certificatePem,
    ) {
    }

    /**
     * Abre un certificado .p12 / .pfx con su contraseña.
     */
    public static function fromPkcs12(string $path, string $password): self
    {
        if (!is_file($path) || ($content = file_get_contents($path)) === false) {
            throw new \InvalidArgumentException("No se encontró el certificado: {$path}");
        }

        $certs = [];
        if (!openssl_pkcs12_read($content, $certs, $password)) {
            $detail = self::opensslErrors();

            // OpenSSL 3 (el de PHP 8.2) no abre .p12 antiguos (cifrado RC2/3DES), que es como los
            // entregan varias entidades certificadoras. Se abren con el programa openssl del equipo.
            $legacy = stripos($detail, 'unsupported') !== false || str_contains($detail, 'RC2');

            if ($legacy) {
                return self::fromLegacyPkcs12($path, $password, $detail);
            }

            throw new \InvalidArgumentException("No se pudo abrir el certificado: la contraseña es incorrecta o el archivo no es .p12/.pfx. ({$detail})");
        }

        if (empty($certs['pkey']) || empty($certs['cert'])) {
            throw new \InvalidArgumentException('El archivo no contiene la llave privada y el certificado juntos.');
        }

        return new self($certs['pkey'], $certs['cert']);
    }

    /**
     * Abre un .p12 con cifrado antiguo usando el programa openssl del equipo
     * (XAMPP y Git lo traen). La contraseña va por variable de entorno, no en
     * la línea de comandos, y nada se escribe en disco.
     */
    private static function fromLegacyPkcs12(string $path, string $password, string $phpError): self
    {
        $wrongPassword = false;

        foreach (self::opensslBinaries() as $binary) {
            // OpenSSL 3 necesita -legacy; OpenSSL 1.1 no conoce esa opción y no la necesita
            foreach ([['-legacy'], []] as $extra) {
                $result = \Illuminate\Support\Facades\Process::env(['P12PASS' => $password])
                    ->timeout(20)
                    ->run([$binary, 'pkcs12', '-in', $path, '-nodes', '-passin', 'env:P12PASS', ...$extra]);

                if (!$result->successful()) {
                    $wrongPassword = $wrongPassword || stripos($result->errorOutput(), 'mac verify') !== false
                        || stripos($result->errorOutput(), 'invalid password') !== false;
                    continue;
                }

                $pem = $result->output();
                preg_match('/-----BEGIN (?:RSA |ENCRYPTED )?PRIVATE KEY-----.+?-----END (?:RSA |ENCRYPTED )?PRIVATE KEY-----/s', $pem, $key);
                preg_match_all('/-----BEGIN CERTIFICATE-----.+?-----END CERTIFICATE-----/s', $pem, $certs);

                foreach ($certs[0] ?? [] as $cert) {
                    // El certificado del firmante es el que corresponde a la llave (los demás son de la entidad)
                    if (!empty($key[0]) && openssl_x509_check_private_key($cert, $key[0])) {
                        return new self($key[0], $cert);
                    }
                }
            }
        }

        throw new \InvalidArgumentException($wrongPassword
            ? 'No se pudo abrir el certificado: la contraseña es incorrecta.'
            : 'El certificado usa un cifrado antiguo y no se encontró el programa openssl para abrirlo '
                . '(se busca en XAMPP, Git y Laragon; o indique OPENSSL_PATH en el .env). (' . $phpError . ')');
    }

    /** @return string[] */
    private static function opensslBinaries(): array
    {
        $candidates = array_filter([
            config('pos.openssl_path'),
            'C:\\xampp\\apache\\bin\\openssl.exe',
            'C:\\laragon\\bin\\git\\mingw64\\bin\\openssl.exe',
            'C:\\laragon\\bin\\git\\usr\\bin\\openssl.exe',
            'C:\\Program Files\\Git\\mingw64\\bin\\openssl.exe',
            'C:\\Program Files\\Git\\usr\\bin\\openssl.exe',
            '/usr/bin/openssl',
        ]);

        $found = array_values(array_filter($candidates, 'is_file'));

        return $found ?: ['openssl']; // en el PATH
    }

    /**
     * Firma el XML y devuelve el XML firmado.
     */
    public function sign(string $xml): string
    {
        $doc = self::load($xml);

        if ($doc->getElementsByTagNameNS(XMLSecurityDSig::XMLDSIGNS, 'Signature')->length > 0) {
            throw new \DomainException('El XML ya está firmado. Use el archivo original, sin firmar.');
        }

        // Sin espacios ni saltos de línea entre elementos (ni en el documento ni en la firma).
        // La DGII abre el XML descartando esos espacios (lo normal en .NET); si se firmaran,
        // la firma no cuadraría allá: "Firma del certificado invalida". La semilla de la DGII
        // viene con saltos de línea, por eso hay que quitarlos antes de firmar.
        self::stripWhitespace($doc->documentElement);

        $dsig = new XMLSecurityDSig(''); // sin prefijo "ds:", como los ejemplos de la DGII
        self::stripWhitespace($dsig->sigNode); // la plantilla de la librería trae saltos de línea
        $dsig->setCanonicalMethod(XMLSecurityDSig::C14N);
        $dsig->addReference($doc, XMLSecurityDSig::SHA256, [self::ENVELOPED], ['force_uri' => true]);

        $key = new XMLSecurityKey(XMLSecurityKey::RSA_SHA256, ['type' => 'private']);
        $key->loadKey($this->privateKeyPem);

        // La firma se inserta en el documento ANTES de firmar: así SignedInfo se canonicaliza
        // con los namespaces heredados de la raíz (xmlns:xsi, xmlns:xsd de la semilla de la DGII),
        // igual que lo verifica .NET. Firmado "suelto" la DGII lo rechazaría.
        $dsig->sign($key, $doc->documentElement);
        $dsig->add509Cert($this->certificatePem, true, false);
        self::stripWhitespace($doc->documentElement); // KeyInfo (fuera de lo firmado)

        return $doc->saveXML();
    }

    /** Quita los nodos de texto que son solo espacios/saltos de línea entre elementos */
    private static function stripWhitespace(?\DOMNode $node): void
    {
        if (!$node) {
            return;
        }

        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child instanceof \DOMText && trim($child->nodeValue, " \t\r\n") === '' && $node->childNodes->length > 1) {
                $node->removeChild($child);
            } elseif ($child instanceof \DOMElement) {
                self::stripWhitespace($child);
            }
        }
    }

    /**
     * Firma un e-CF: primero agrega <FechaHoraFirma> (último elemento antes de la firma,
     * obligatorio en los e-CF; el RFCE no lo lleva).
     */
    public function signEcf(string $xml, ?\DateTimeInterface $at = null): string
    {
        $doc = self::load($xml);
        $root = $doc->documentElement;

        if ($root->localName === 'ECF' && $doc->getElementsByTagName('FechaHoraFirma')->length === 0) {
            $at ??= now('America/Santo_Domingo');
            $root->appendChild($doc->createElement('FechaHoraFirma', $at->format('d-m-Y H:i:s')));
        }

        return $this->sign($doc->saveXML());
    }

    /** Identifica el certificado (para no mezclar tokens de dos certificados). */
    public function fingerprint(): string
    {
        return (string) openssl_x509_fingerprint($this->certificatePem, 'sha256');
    }

    /**
     * Comprueba que un XML firmado no fue alterado y que la firma es válida.
     */
    public static function verify(string $signedXml): bool
    {
        $doc = self::load($signedXml);
        $dsig = new XMLSecurityDSig();

        $signature = $dsig->locateSignature($doc);
        if (!$signature) {
            return false;
        }

        $dsig->canonicalizeSignedInfo();

        try {
            if (!$dsig->validateReference()) {
                return false;
            }
        } catch (\Exception) {
            return false;
        }

        $key = $dsig->locateKey();
        if (!$key) {
            return false;
        }
        XMLSecEnc::staticLocateKeyInfo($key, $signature); // usa el certificado que viene en KeyInfo

        return $dsig->verify($key) === 1;
    }

    /**
     * Código de seguridad del e-CF: los primeros 6 caracteres del SignatureValue.
     */
    public static function securityCode(string $signedXml): ?string
    {
        $doc = self::load($signedXml);
        $node = $doc->getElementsByTagNameNS(XMLSecurityDSig::XMLDSIGNS, 'SignatureValue')->item(0);

        return $node ? substr(preg_replace('/\s+/', '', $node->textContent), 0, 6) : null;
    }

    /**
     * Datos del certificado para mostrarlos antes de firmar.
     *
     * @return array{nombre: string, cedula_rnc: ?string, emisor: string, desde: \Carbon\Carbon, hasta: \Carbon\Carbon, vencido: bool}
     */
    public function info(): array
    {
        $c = openssl_x509_parse($this->certificatePem);
        $subject = $c['subject'] ?? [];
        $from = \Carbon\Carbon::createFromTimestamp($c['validFrom_time_t'] ?? 0);
        $to = \Carbon\Carbon::createFromTimestamp($c['validTo_time_t'] ?? 0);

        return [
            'nombre' => (string) ($subject['CN'] ?? '(sin nombre)'),
            'cedula_rnc' => isset($subject['serialNumber']) ? (string) $subject['serialNumber'] : null,
            'emisor' => (string) ($c['issuer']['O'] ?? $c['issuer']['CN'] ?? ''),
            'desde' => $from,
            'hasta' => $to,
            'vencido' => $to->isPast() || $from->isFuture(),
        ];
    }

    private static function load(string $xml): \DOMDocument
    {
        $doc = new \DOMDocument();
        $doc->preserveWhiteSpace = true;

        $previous = libxml_use_internal_errors(true);
        $ok = $doc->loadXML($xml, LIBXML_NONET);
        $errors = libxml_get_errors();
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (!$ok) {
            $first = $errors[0] ?? null;
            throw new \InvalidArgumentException('El archivo no es un XML válido' . ($first ? ': ' . trim($first->message) . " (línea {$first->line})" : '.'));
        }

        return $doc;
    }

    private static function opensslErrors(): string
    {
        $messages = [];
        while ($m = openssl_error_string()) {
            $messages[] = $m;
        }

        return implode(' | ', $messages) ?: 'sin detalle';
    }
}
