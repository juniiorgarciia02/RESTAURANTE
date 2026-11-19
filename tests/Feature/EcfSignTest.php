<?php

namespace Tests\Feature;

use App\Services\Ecf\Dgii\XmlSigner;
use Tests\TestCase;

/** Firma de XML con el certificado digital (postulación DGII y e-CF). */
class EcfSignTest extends TestCase
{
    private string $dir;
    private string $p12;

    private const XML = '<?xml version="1.0" encoding="utf-8"?>'
        . '<Postulacion><RNC>09600062633</RNC><NombreSoftware>SUPERMERCADO POS</NombreSoftware>'
        . '<VersionSoftware>1.0</VersionSoftware><Nota>Peña &amp; Hijos</Nota></Postulacion>';

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'ecf-sign-' . uniqid();
        mkdir($this->dir);

        // Certificado de prueba (en la vida real lo emite Avansi, Viafirma, Cámara de Comercio...)
        // En Windows PHP no trae openssl.cnf: se usa uno mínimo
        $cnf = $this->dir . DIRECTORY_SEPARATOR . 'openssl.cnf';
        file_put_contents($cnf, "[req]\ndistinguished_name = dn\n[dn]\n");
        $config = ['config' => $cnf, 'private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA, 'digest_alg' => 'sha256'];
        $key = openssl_pkey_new($config);
        $csr = openssl_csr_new(['commonName' => 'CONTRIBUYENTE DE PRUEBA', 'serialNumber' => 'IDCDO-00100000001'], $key, $config);
        $cert = openssl_csr_sign($csr, null, $key, 365, $config);
        openssl_pkcs12_export($cert, $p12, $key, 'clave123');

        $this->p12 = $this->dir . DIRECTORY_SEPARATOR . 'cert.p12';
        file_put_contents($this->p12, $p12);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . DIRECTORY_SEPARATOR . '*') as $f) {
            unlink($f);
        }
        rmdir($this->dir);
        parent::tearDown();
    }

    public function test_signs_like_dgii_and_detects_tampering(): void
    {
        $signed = XmlSigner::fromPkcs12($this->p12, 'clave123')->sign(self::XML);

        // Formato que pide la DGII
        $this->assertStringContainsString('<Signature xmlns="http://www.w3.org/2000/09/xmldsig#">', $signed);
        $this->assertStringContainsString('Algorithm="http://www.w3.org/TR/2001/REC-xml-c14n-20010315"', $signed);
        $this->assertStringContainsString('Algorithm="http://www.w3.org/2001/04/xmldsig-more#rsa-sha256"', $signed);
        $this->assertStringContainsString('Algorithm="http://www.w3.org/2001/04/xmlenc#sha256"', $signed);
        $this->assertStringContainsString('<Reference URI="">', $signed);
        $this->assertStringContainsString('<X509Certificate>', $signed);
        $this->assertMatchesRegularExpression('#</Signature></Postulacion>\s*$#', $signed); // al final de la raíz
        $this->assertStringContainsString('Peña &amp; Hijos', $signed);                     // el contenido no cambia

        $this->assertTrue(XmlSigner::verify($signed));
        $this->assertSame(6, strlen(XmlSigner::securityCode($signed)));

        // Cualquier cambio después de firmar invalida la firma
        $this->assertFalse(XmlSigner::verify(str_replace('1.0</VersionSoftware>', '2.0</VersionSoftware>', $signed)));
        $this->assertFalse(XmlSigner::verify(self::XML));
    }

    public function test_command_signs_the_file(): void
    {
        $file = $this->dir . DIRECTORY_SEPARATOR . 'postulacion.xml';
        file_put_contents($file, self::XML);

        $this->artisan('ecf:firmar', ['archivo' => $file, '--cert' => $this->p12])
            ->expectsQuestion('Contraseña del certificado', 'clave123')
            ->expectsOutputToContain('CONTRIBUYENTE DE PRUEBA')
            ->expectsOutputToContain('XML firmado y verificado')
            ->assertSuccessful();

        $this->assertTrue(XmlSigner::verify(file_get_contents($this->dir . DIRECTORY_SEPARATOR . 'postulacion_firmado.xml')));

        // Firmar otra vez el ya firmado: se avisa
        $this->artisan('ecf:firmar', ['archivo' => $this->dir . DIRECTORY_SEPARATOR . 'postulacion_firmado.xml', '--cert' => $this->p12, '--password' => 'clave123'])
            ->expectsOutputToContain('ya está firmado')
            ->assertFailed();
    }

    public function test_wrong_password_and_missing_files(): void
    {
        $file = $this->dir . DIRECTORY_SEPARATOR . 'p.xml';
        file_put_contents($file, self::XML);

        $this->artisan('ecf:firmar', ['archivo' => $file, '--cert' => $this->p12, '--password' => 'mala'])
            ->expectsOutputToContain('contraseña es incorrecta')
            ->assertFailed();

        $this->artisan('ecf:firmar', ['archivo' => $file, '--cert' => $this->dir . '\no-existe.p12', '--password' => 'x'])
            ->expectsOutputToContain('No se encontró el certificado')
            ->assertFailed();

        $this->artisan('ecf:firmar', ['archivo' => $file])
            ->expectsOutputToContain('Indique el certificado')
            ->assertFailed();

        file_put_contents($file, '<a><b></a>');
        $this->artisan('ecf:firmar', ['archivo' => $file, '--cert' => $this->p12, '--password' => 'clave123'])
            ->expectsOutputToContain('no es un XML válido')
            ->assertFailed();
    }
}
