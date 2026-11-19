<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\CashSession;
use App\Models\CompanySetting;
use App\Models\CreditNote;
use App\Models\NcfSequence;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Sale;
use App\Models\User;
use App\Services\Ecf\Dgii\XmlSigner;
use App\Services\Ecf\Dgii\XsdDocument;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Envío directo a la DGII (sin PSFE) y certificación con el Set de Datos.
 * La DGII se simula con Http::fake: ninguna prueba sale a internet.
 */
class EcfDgiiDirectTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;
    private string $p12;

    private const SEED = '<?xml version="1.0" encoding="utf-8"?><SemillaModel xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" '
        . 'xmlns:xsd="http://www.w3.org/2001/XMLSchema"><valor>SEMILLA-DE-PRUEBA</valor><fecha>2026-11-16T10:00:00</fecha></SemillaModel>';

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'ecf-dgii-' . uniqid();
        mkdir($this->dir);

        $cnf = $this->dir . DIRECTORY_SEPARATOR . 'openssl.cnf';
        file_put_contents($cnf, "[req]\ndistinguished_name = dn\n[dn]\n");
        $config = ['config' => $cnf, 'private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA, 'digest_alg' => 'sha256'];
        $key = openssl_pkey_new($config);
        $csr = openssl_csr_new(['commonName' => 'CONTRIBUYENTE DE PRUEBA', 'serialNumber' => 'IDCDO-00100000001'], $key, $config);
        openssl_pkcs12_export(openssl_csr_sign($csr, null, $key, 365, $config), $p12, $key, 'clave123');

        $this->p12 = $this->dir . DIRECTORY_SEPARATOR . 'cert.p12';
        file_put_contents($this->p12, $p12);
    }

    protected function tearDown(): void
    {
        \Illuminate\Support\Facades\File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    /** DGII simulada: autenticación, recepción, consulta y recepción de RFCE */
    private function fakeDgii(string $estado = 'Aceptado'): void
    {
        Http::fake([
            '*/autenticacion/api/autenticacion/semilla' => Http::response(self::SEED, 200, ['Content-Type' => 'application/xml']),
            '*/autenticacion/api/autenticacion/validarsemilla' => function (Request $request) {
                // La DGII solo da token si la semilla viene firmada correctamente
                $xml = $request->data()[0]['contents'] ?? '';

                return XmlSigner::verify($xml) && str_contains($xml, 'SEMILLA-DE-PRUEBA')
                    ? Http::response(['token' => 'TOKEN-1', 'expira' => now()->addHour()->toIso8601String(), 'expedido' => now()->toIso8601String()])
                    : Http::response(['mensaje' => 'Firma inválida'], 400);
            },
            '*/recepcion/api/facturaselectronicas' => fn (Request $r) => Http::response(['trackId' => 'TRK-' . md5($r->data()[0]['filename'] ?? '')]),
            '*/consultaresultado/api/consultas/estado*' => Http::response(['codigo' => $estado === 'Aceptado' ? 1 : 2, 'estado' => $estado, 'mensajes' => $estado === 'Aceptado' ? [] : [['valor' => 'Monto incorrecto', 'codigo' => 99]]]),
            'fc.dgii.gov.do/*' => Http::response(['codigo' => 1, 'estado' => 'Aceptado', 'mensajes' => [], 'encf' => 'E320000000012']),
            '*/aprobacioncomercial/api/aprobacioncomercial' => function (Request $request) {
                $xml = $request->data()[0]['contents'] ?? '';

                return XmlSigner::verify($xml) && XsdDocument::for('ACECF')->validate($xml) === []
                    ? Http::response(['mensaje' => ['Recibido'], 'estado' => 'Aceptado'])
                    : Http::response(['mensaje' => ['XML inválido'], 'estado' => 'Rechazado'], 400);
            },
        ]);
    }

    // ------------------------------------------------------------------
    // Certificación: Set de Datos
    // ------------------------------------------------------------------

    public function test_set_de_datos_is_generated_signed_sent_and_resumable(): void
    {
        $this->fakeDgii();
        $excel = $this->setDatos();
        $work = $this->dir . DIRECTORY_SEPARATOR . 'trabajo';

        // 1. Sin enviar
        $this->artisan('ecf:certificacion', ['archivo' => $excel, '--cert' => $this->p12, '--password' => 'clave123', '--solo-generar' => true, '--carpeta' => $work])
            ->expectsOutputToContain('CONTRIBUYENTE DE PRUEBA')
            ->expectsOutputToContain('Todo válido. No se envió nada')
            ->assertSuccessful();
        Http::assertNothingSent();

        // Los XML están firmados, verificados y cumplen el XSD
        $e31 = file_get_contents("{$work}/ecf/131000001E310000000001.xml");
        $this->assertTrue(XmlSigner::verify($e31));
        $this->assertSame([], XsdDocument::for('31')->validate($e31));
        $this->assertMatchesRegularExpression('#<FechaHoraFirma>\d{2}-\d{2}-\d{4} \d{2}:\d{2}:\d{2}</FechaHoraFirma><Signature #', $e31);

        // El RFCE lleva el código de seguridad del e-CF 32 completo
        $e32 = file_get_contents("{$work}/ecf/131000001E320000000012.xml");
        $rfce = file_get_contents("{$work}/rfce/131000001E320000000012.xml");
        $this->assertStringContainsString('<CodigoSeguridadeCF>' . XmlSigner::securityCode($e32) . '</CodigoSeguridadeCF>', $rfce);
        $this->assertSame([], XsdDocument::for('RFCE')->validate($rfce));

        // 2. Envío
        $this->artisan('ecf:certificacion', ['archivo' => $excel, '--cert' => $this->p12, '--password' => 'clave123', '--carpeta' => $work, '--no-interaction' => true])
            ->expectsOutputToContain('Aceptados: 3 de 3')
            ->expectsOutputToContain('puede subirlas ahora')
            ->assertSuccessful();

        // La factura de consumo íntegra queda lista para subirla en el portal
        $this->assertFileEquals("{$work}/ecf/131000001E320000000012.xml", "{$work}/subir-en-el-portal/131000001E320000000012.xml");

        $sent = collect(Http::recorded())->map(fn ($pair) => $pair[0]);
        $uploads = $sent->filter(fn ($r) => str_contains($r->url(), 'recepcion'))->map(fn ($r) => $r->data()[0]['filename'])->values()->all();

        // La factura antes que la nota de crédito; el E32 de consumo NO se envía completo, solo su RFCE
        $this->assertSame(['131000001E310000000001.xml', '131000001E340000000001.xml', '131000001E320000000012.xml'], $uploads);
        $this->assertTrue($sent->contains(fn ($r) => str_contains($r->url(), 'fc.dgii.gov.do/certecf/recepcionfc')));
        $this->assertTrue($sent->filter(fn ($r) => str_contains($r->url(), 'recepcion'))->every(fn ($r) => $r->hasHeader('Authorization', 'Bearer TOKEN-1')));

        // Lo enviado es exactamente lo que se firmó
        $this->assertSame($e31, $sent->first(fn ($r) => str_contains($r->url(), 'facturaselectronicas'))->data()[0]['contents']);

        $state = json_decode(file_get_contents("{$work}/estado.json"), true);
        $this->assertSame('Aceptado', $state['E31:E310000000001']['estado']);

        // 3. Se corre otra vez: no reenvía lo aceptado
        Http::fake();
        $this->artisan('ecf:certificacion', ['archivo' => $excel, '--cert' => $this->p12, '--password' => 'clave123', '--carpeta' => $work, '--no-interaction' => true])
            ->expectsOutputToContain('(ya estaba)')
            ->assertSuccessful();
        Http::assertNothingSent();
    }

    public function test_rejections_are_shown_with_the_dgii_reason(): void
    {
        $this->fakeDgii('Rechazado');

        $this->artisan('ecf:certificacion', ['archivo' => $this->setDatos(), '--cert' => $this->p12, '--password' => 'clave123', '--carpeta' => $this->dir . '/t', '--no-interaction' => true])
            ->expectsOutputToContain('Monto incorrecto')
            ->expectsOutputToContain('Corrija lo rechazado')
            ->assertFailed();
    }

    public function test_invalid_cases_are_not_sent(): void
    {
        $this->fakeDgii();
        $excel = $this->setDatos(['MontoTotal' => 'mil pesos']);

        $this->artisan('ecf:certificacion', ['archivo' => $excel, '--sin-firma' => true, '--carpeta' => $this->dir . '/t'])
            ->expectsOutputToContain('MontoTotal')
            ->expectsOutputToContain('no se envió nada')
            ->assertFailed();

        Http::assertNothingSent();
    }

    public function test_certification_from_the_screen_without_command_line(): void
    {
        $this->app->useStoragePath($this->dir . DIRECTORY_SEPARATOR . 'storage');
        Storage::fake('local');
        $this->fakeDgii();
        [$admin] = $this->store();
        $excel = $this->setDatos();

        $this->actingAs($admin)->get(route('ecf.certification.index'))
            ->assertOk()->assertSee('CONTRIBUYENTE DE PRUEBA')->assertSee('Cargar y revisar');

        // Un Set de Datos de otro RNC se rechaza
        $this->actingAs($admin)->from(route('ecf.certification.index'))
            ->post(route('ecf.certification.upload'), ['set' => new UploadedFile($excel, '101010101-16112026103013.xlsx', null, null, true)])
            ->assertSessionHas('error', fn ($m) => str_contains($m, '101010101'));

        // 1. Cargar: genera, firma y valida (no envía)
        $this->actingAs($admin)->post(route('ecf.certification.upload'), ['set' => new UploadedFile($excel, '131000001-16112026103013.xlsx', null, null, true)])
            ->assertRedirect(route('ecf.certification.index'))
            ->assertSessionHas('success');
        Http::assertNothingSent();

        $this->actingAs($admin)->get(route('ecf.certification.index'))
            ->assertOk()->assertSee('E310000000001')->assertSee('Listo para enviar')->assertSee('Se sube en el portal');

        // 2. Enviar (la pantalla repite mientras "continuar" sea true)
        for ($i = 0, $data = ['continuar' => true]; $data['continuar'] && $i < 10; $i++) {
            $data = $this->actingAs($admin)->postJson(route('ecf.certification.send'))->assertOk()->json();
        }
        $this->assertSame(0, $data['faltan']);

        $this->actingAs($admin)->get(route('ecf.certification.index'))
            ->assertOk()->assertSee('Los resúmenes ya están aceptados');

        // 3. La factura de consumo íntegra se descarga para subirla en el portal
        $download = $this->actingAs($admin)->get(route('ecf.certification.download', '131000001E320000000012.xml'))->assertOk();
        $this->assertTrue(XmlSigner::verify(file_get_contents($download->baseResponse->getFile()->getPathname())));
        $this->actingAs($admin)->get(route('ecf.certification.download', '..%2F..%2F.env'))->assertNotFound();

        // La cajera no entra
        $cashier = User::factory()->create();
        $cashier->assignRole('Cajero');
        $this->actingAs($cashier)->get(route('ecf.certification.index'))->assertForbidden();
    }

    /** Paso 3 del portal: aprobaciones comerciales (hoja "ACEECF_Generadas") */
    public function test_commercial_approvals_step(): void
    {
        $this->app->useStoragePath($this->dir . DIRECTORY_SEPARATOR . 'storage');
        Storage::fake('local');
        $this->fakeDgii();
        [$admin] = $this->store();

        $excel = $this->dir . DIRECTORY_SEPARATOR . 'aprobaciones.xlsx';
        $row = fn ($encf, $monto) => ['Version' => '1.0', 'RNCEmisor' => '131880681', 'eNCF' => $encf, 'FechaEmision' => '01-04-2020',
            'MontoTotal' => $monto, 'RNCComprador' => '131000001', 'Estado' => '1', 'DetalleMotivoRechazo' => '',
            'FechaHoraAprobacionComercial' => '16-11-2026 12:20:46'];
        $this->writeXlsx($excel, ['ACEECF_Generadas' => [$row('E310000000007', '228460.5'), $row('E340000000015', '0')]]);

        $this->actingAs($admin)->post(route('ecf.certification.upload'), ['set' => new UploadedFile($excel, '131000001-16112026122046.xlsx', null, null, true)])
            ->assertSessionHas('success');

        $this->actingAs($admin)->get(route('ecf.certification.index'))
            ->assertOk()->assertSee('0</span>/2 aprobaciones comerciales aceptadas', false)->assertSee('Aprobación comercial');

        $xml = file_get_contents($this->dir . '/storage/app/private/ecf-certificacion/131000001/acecf/131000001E310000000007.xml');
        $this->assertStringContainsString('<MontoTotal>228460.50</MontoTotal>', $xml); // Excel lo guardó como 228460.5
        $this->assertStringNotContainsString('DetalleMotivoRechazo', $xml);

        $data = $this->actingAs($admin)->postJson(route('ecf.certification.send'))->assertOk()->json();
        $this->assertSame(0, $data['faltan']);
        $this->assertSame(['Aceptado', 'Aceptado'], array_column($data['enviados'], 'estado'));

        $this->actingAs($admin)->get(route('ecf.certification.index'))
            ->assertSee('2</span>/2 aprobaciones comerciales aceptadas', false);
    }

    /** Paso 4 del portal: simulación con e-CF propios (secuencias nuevas que nunca se repiten) */
    public function test_simulation_step(): void
    {
        $this->app->useStoragePath($this->dir . DIRECTORY_SEPARATOR . 'storage');
        Storage::fake('local');
        $this->fakeDgii();
        [$admin] = $this->store();
        $excel = new UploadedFile($this->setDatos(), '131000001-16112026103013.xlsx', null, null, true);
        $work = $this->dir . '/storage/app/private/ecf-certificacion/131000001';

        $this->actingAs($admin)->post(route('ecf.certification.simulate'), ['set' => $excel])
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'secuencias nuevas'));

        // Números nuevos, fecha de hoy, datos de la empresa y la nota apunta a la factura nueva
        $note = file_get_contents("{$work}/ecf/131000001E340000000101.xml");
        $this->assertStringContainsString('<NCFModificado>E310000000101</NCFModificado>', $note);
        $this->assertStringContainsString('<FechaEmision>' . now()->format('d-m-Y') . '</FechaEmision>', $note);
        $this->assertStringContainsString('<RazonSocialEmisor>Colmado Prueba</RazonSocialEmisor>', $note);
        $this->assertStringContainsString('<FechaNCFModificado>' . now()->format('d-m-Y') . '</FechaNCFModificado>', $note);
        $this->assertSame([], XsdDocument::for('34')->validate($note));
        $this->assertFileExists("{$work}/rfce/131000001E320000000101.xml");

        // No se genera otra encima (gastaría secuencias)
        $this->actingAs($admin)->post(route('ecf.certification.simulate'), ['set' => $excel])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'ya está generada'));

        for ($i = 0, $data = ['continuar' => true]; $data['continuar'] && $i < 10; $i++) {
            $data = $this->actingAs($admin)->postJson(route('ecf.certification.send'))->assertOk()->json();
        }
        $this->assertSame(0, $data['faltan']);

        // Paso 5: representación impresa (PDF) de cada e-CF aceptado
        $this->actingAs($admin)->get(route('ecf.certification.index'))
            ->assertSee('Representación impresa')->assertSee('Tipo 31 · E310000000101')->assertSee('Tipo 34 · E340000000101')
            ->assertSee('Tipo 32 &lt; RD$250 mil · E3200000001', false)
            ->assertSee('Tipo 41 · todavía no aceptado'); // el set de esta prueba no trae ese tipo
        $pdf = $this->actingAs($admin)->get(route('ecf.certification.representation', 'E340000000101'))->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->assertLessThan(200 * 1024, strlen($pdf->getContent())); // el portal admite 10 MB en total

        $ri = \App\Services\Ecf\Dgii\RepresentacionImpresa::fromXml(file_get_contents("{$work}/ecf/131000001E340000000101.xml"), 'cert');
        $this->assertSame('Nota de Crédito Electrónica', $ri['tipo_nombre']);
        $this->assertSame('E310000000101', $ri['ncf_modificado']);
        $this->assertNull($ri['vencimiento']); // no aplica a notas de crédito
        $this->assertStringStartsWith('https://ecf.dgii.gov.do/certecf/ConsultaTimbre?RncEmisor=131000001&RncComprador=131880681&ENCF=E340000000101&FechaEmision=', $ri['qr_url']);

        // Empezar de cero: la siguiente simulación usa números nuevos, nunca los mismos
        $this->actingAs($admin)->post(route('ecf.certification.reset'));
        $this->actingAs($admin)->post(route('ecf.certification.simulate'), ['set' => $excel])->assertSessionHas('success');
        $this->assertFileExists("{$work}/ecf/131000001E310000000102.xml");
        $this->assertFileDoesNotExist("{$work}/ecf/131000001E310000000101.xml");
    }

    /** QR según el Informe Técnico e-CF (18.2.3) */
    public function test_qr_url_follows_the_dgii_format(): void
    {
        $p = ['RncEmisor' => '131000001', 'RncComprador' => '130000002', 'ENCF' => 'E310000000001', 'FechaEmision' => '16-11-2026',
            'MontoTotal' => '1180.00', 'FechaFirma' => '16-11-2026 12:29:41', 'CodigoSeguridad' => 'Ab+/9z'];

        $this->assertSame('https://ecf.dgii.gov.do/ecf/ConsultaTimbre?RncEmisor=131000001&RncComprador=130000002&ENCF=E310000000001'
            . '&FechaEmision=16-11-2026&MontoTotal=1180.00&FechaFirma=16-11-2026%2012:29:41&CodigoSeguridad=Ab%2B%2F9z',
            \App\Services\Ecf\Dgii\RepresentacionImpresa::qrUrl($p, false, 'prod'));

        // Sin comprador (gastos menores, pagos al exterior): no va RncComprador
        $this->assertStringNotContainsString('RncComprador', \App\Services\Ecf\Dgii\RepresentacionImpresa::qrUrl(['RncComprador' => null] + $p, false, 'cert'));

        // Consumo menor a 250 mil: servidor fc y solo 4 datos
        $this->assertSame('https://fc.dgii.gov.do/certecf/ConsultaTimbreFC?RncEmisor=131000001&ENCF=E310000000001&MontoTotal=1180.00&CodigoSeguridad=Ab%2B%2F9z',
            \App\Services\Ecf\Dgii\RepresentacionImpresa::qrUrl($p, true, 'cert'));
    }

    /** XAMPP y Laragon traen la extensión zip apagada: el Excel se lee igual (con zlib) */
    public function test_reads_the_excel_without_the_zip_extension(): void
    {
        $excel = $this->setDatos();
        $unzip = (new \ReflectionMethod(\App\Services\Ecf\Dgii\SetDatosReader::class, 'unzip'))->invoke(null, $excel);

        $zip = new \ZipArchive();
        $zip->open($excel);
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            $this->assertSame($zip->getFromName($name), $unzip[$name] ?? null, $name);
        }
        $zip->close();

        $this->expectException(\InvalidArgumentException::class);
        file_put_contents($this->dir . '/no-es.xlsx', 'esto no es un excel');
        (new \ReflectionMethod(\App\Services\Ecf\Dgii\SetDatosReader::class, 'unzip'))->invoke(null, $this->dir . '/no-es.xlsx');
    }

    public function test_certification_screen_asks_for_the_certificate_first(): void
    {
        Storage::fake('local');
        [$admin] = $this->store(withCertificate: false);

        $this->actingAs($admin)->get(route('ecf.certification.index'))
            ->assertOk()->assertSee('Primero suba el certificado digital');
    }

    /** Certificados con cifrado antiguo (RC2), como los entregan varias entidades: PHP 8.2 no los abre solo */
    public function test_opens_legacy_certificates(): void
    {
        $openssl = collect(['C:\\xampp\\apache\\bin\\openssl.exe', 'C:\\laragon\\bin\\git\\mingw64\\bin\\openssl.exe', 'C:\\Program Files\\Git\\mingw64\\bin\\openssl.exe', '/usr/bin/openssl'])->first(fn ($p) => is_file($p));
        if (!$openssl) {
            $this->markTestSkipped('No hay programa openssl en este equipo.');
        }

        $pem = $this->dir . DIRECTORY_SEPARATOR . 't.pem';
        $legacy = $this->dir . DIRECTORY_SEPARATOR . 'legacy.p12';
        $env = ['P' => 'clave123'];
        \Illuminate\Support\Facades\Process::env($env)->run([$openssl, 'pkcs12', '-in', $this->p12, '-nodes', '-passin', 'env:P', '-out', $pem])->throw();
        $made = \Illuminate\Support\Facades\Process::env($env)->run([$openssl, 'pkcs12', '-export', '-in', $pem, '-out', $legacy, '-passout', 'env:P', '-certpbe', 'PBE-SHA1-RC2-40', '-keypbe', 'PBE-SHA1-3DES', '-legacy']);
        if (!$made->successful()) { // OpenSSL 1.1 no conoce -legacy
            \Illuminate\Support\Facades\Process::env($env)->run([$openssl, 'pkcs12', '-export', '-in', $pem, '-out', $legacy, '-passout', 'env:P', '-certpbe', 'PBE-SHA1-RC2-40', '-keypbe', 'PBE-SHA1-3DES'])->throw();
        }
        unlink($pem);

        $certs = [];
        if (@openssl_pkcs12_read(file_get_contents($legacy), $certs, 'clave123')) {
            $this->markTestSkipped('El PHP de este equipo abre certificados antiguos por sí solo.');
        }

        $signer = XmlSigner::fromPkcs12($legacy, 'clave123');
        $this->assertSame('CONTRIBUYENTE DE PRUEBA', $signer->info()['nombre']);
        $this->assertTrue(XmlSigner::verify($signer->sign(self::SEED)));

        $this->expectExceptionMessage('contraseña es incorrecta');
        XmlSigner::fromPkcs12($legacy, 'mala');
    }

    // ------------------------------------------------------------------
    // Ventas reales con "DGII directo"
    // ------------------------------------------------------------------

    public function test_sales_and_credit_notes_go_directly_to_the_dgii(): void
    {
        Storage::fake('local');
        $this->fakeDgii();
        [$admin, $soda, $rice, $cheese] = $this->store();

        // Factura de crédito fiscal (E31): se envía completa y queda "enviada" con su trackId
        $this->actingAs($admin)->postJson(route('pos.store'), [
            'items' => [['product_id' => $soda->id, 'quantity' => 2], ['product_id' => $rice->id, 'quantity' => 1], ['product_id' => $cheese->id, 'quantity' => 1.237]],
            'payments' => [['method' => 'cash', 'amount' => 1000]],
            'ncf_type' => 'E31',
            'customer_document_type' => 'rnc', 'customer_document_number' => '130000002', 'customer_name' => 'Empresa X',
        ])->assertOk();

        $sale = Sale::latest('id')->first();
        $this->assertSame('sent', $sale->ecf_status, json_encode($sale->ecf_response));
        $this->assertStringStartsWith('TRK-', $sale->ecf_track_id);

        $xml = Storage::disk('local')->get('ecf/xml/131000001E310000000001.xml');
        $this->assertSame([], XsdDocument::for('31')->validate($xml));
        $this->assertTrue(XmlSigner::verify($xml));
        $this->assertSame(XmlSigner::securityCode($xml), $sale->ecf_security_code);
        $this->assertStringContainsString('<TelefonoEmisor>809-555-1234</TelefonoEmisor>', $xml);
        $this->assertStringContainsString('<CantidadItem>1.24</CantidadItem>', $xml); // peso: 2 decimales como pide la DGII

        // La consulta programada lo marca aceptado
        $sale->forceFill(['ecf_last_attempt_at' => now()->subMinutes(2)])->save();
        $this->artisan('ecf:process')->assertSuccessful();
        $this->assertSame('accepted', $sale->fresh()->ecf_status);

        // Nota de crédito E34 (referencia a la factura)
        $this->actingAs($admin)->post(route('credit-notes.store', $sale), [
            'reason' => 'Producto dañado', 'refund_method' => 'cash',
            'items' => [['sale_item_id' => $sale->items->first()->id, 'quantity' => 1, 'restock' => 1]],
        ])->assertRedirect();

        $note = CreditNote::first();
        $this->assertSame('sent', $note->ecf_status, json_encode($note->ecf_response));
        $noteXml = Storage::disk('local')->get('ecf/xml/131000001E340000000001.xml');
        $this->assertSame([], XsdDocument::for('34')->validate($noteXml));
        $this->assertStringContainsString('<NCFModificado>E310000000001</NCFModificado>', $noteXml);
        $this->assertSame('sent', $note->fresh()->ecf_status);

        // Consumo menor a RD$250,000 (E32): se firma el e-CF y se envía el RFCE; aceptado al instante
        $this->actingAs($admin)->postJson(route('pos.store'), [
            'items' => [['product_id' => $soda->id, 'quantity' => 1]],
            'payments' => [['method' => 'card', 'amount' => 118]],
            'ncf_type' => 'E32',
        ])->assertOk();

        $consumo = Sale::latest('id')->first();
        $this->assertSame('accepted', $consumo->ecf_status, json_encode($consumo->ecf_response));
        $full = Storage::disk('local')->get('ecf/xml/131000001E320000000001.xml');
        $summary = Storage::disk('local')->get('ecf/xml/131000001E320000000001_RFCE.xml');
        $this->assertSame([], XsdDocument::for('32')->validate($full));
        $this->assertSame([], XsdDocument::for('RFCE')->validate($summary));
        $this->assertSame(XmlSigner::securityCode($full), $consumo->ecf_security_code);
        $this->assertStringContainsString('<CodigoSeguridadeCF>' . $consumo->ecf_security_code . '</CodigoSeguridadeCF>', $summary);

        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'facturaselectronicas') && ($r->data()[0]['filename'] ?? '') === '131000001E320000000001.xml');
    }

    public function test_retry_resends_the_same_signed_xml(): void
    {
        Storage::fake('local');
        [$admin, $soda] = $this->store();

        // DGII caída (Http::failedConnection() tumba PHP en Windows dentro de las pruebas;
        // un corte real lanza ConnectionException y va igual a contingencia)
        $offline = true;
        Http::fake(['*' => function () use (&$offline) { // null = pasa a la DGII simulada
            return $offline ? Http::response('Servicio no disponible', 503) : null;
        }]);
        $this->fakeDgii();

        $this->actingAs($admin)->postJson(route('pos.store'), [
            'items' => [['product_id' => $soda->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 118]],
            'ncf_type' => 'E32',
        ])->assertOk();

        $sale = Sale::latest('id')->first();
        $this->assertSame('contingency', $sale->ecf_status, json_encode($sale->ecf_response));
        $code = $sale->ecf_security_code;
        $before = Storage::disk('local')->get('ecf/xml/131000001E320000000001.xml');

        // Vuelve internet: se envía el mismo XML (mismo código de seguridad impreso)
        $offline = false;
        $sale->forceFill(['ecf_last_attempt_at' => now()->subMinutes(5)])->save();
        $this->artisan('ecf:process')->assertSuccessful();

        $sale->refresh();
        $this->assertSame('accepted', $sale->ecf_status);
        $this->assertSame($before, Storage::disk('local')->get('ecf/xml/131000001E320000000001.xml'));
        $this->assertSame(XmlSigner::securityCode($before), $sale->ecf_security_code);
        $this->assertTrue($code === null || $code === $sale->ecf_security_code);
    }

    public function test_company_settings_certificate_upload(): void
    {
        Storage::fake('local');
        [$admin] = $this->store(withCertificate: false);
        $settings = CompanySetting::first();
        $base = ['name' => $settings->name, 'rnc' => '131000001', 'ncf_enabled' => 1, 'ecf_enabled' => 1, 'ecf_environment' => 'cert'];

        // DGII directo sin certificado
        $this->actingAs($admin)->from(route('company-settings.edit', $settings))->followingRedirects()
            ->put(route('company-settings.update', $settings), $base + ['ecf_provider' => 'dgii'])
            ->assertSee('Suba el certificado digital');

        // Contraseña equivocada
        $this->actingAs($admin)->from(route('company-settings.edit', $settings))->followingRedirects()
            ->put(route('company-settings.update', $settings), $base + ['ecf_provider' => 'dgii', 'ecf_certificate_password' => 'mala',
                'ecf_certificate' => UploadedFile::fake()->createWithContent('firma.p12', file_get_contents($this->p12))])
            ->assertSee('contraseña es incorrecta');
        $this->assertNull($settings->fresh()->ecf_certificate_path);

        // Correcto
        $this->actingAs($admin)->put(route('company-settings.update', $settings), $base + ['ecf_provider' => 'dgii', 'ecf_certificate_password' => 'clave123',
            'ecf_certificate' => UploadedFile::fake()->createWithContent('firma.p12', file_get_contents($this->p12))])
            ->assertRedirect(route('company-settings.index'));

        $settings->refresh();
        $this->assertSame('dgii', $settings->ecf_provider);
        Storage::disk('local')->assertExists($settings->ecf_certificate_path);
        $this->assertNotSame('clave123', \Illuminate\Support\Facades\DB::table('company_settings')->value('ecf_certificate_password'));

        // La pantalla muestra de quién es y cuándo vence (sin la contraseña)
        $this->actingAs($admin)->get(route('company-settings.edit', $settings))
            ->assertOk()->assertSee('CONTRIBUYENTE DE PRUEBA')->assertDontSee('clave123');
    }

    // ------------------------------------------------------------------

    /**
     * Pasos 7 a 11 de la certificación: la DGII (o un proveedor) nos envía un e-CF y
     * respondemos con el acuse de recibo ARECF firmado.
     */
    public function test_receives_ecf_and_answers_with_signed_arecf(): void
    {
        Storage::fake('local');
        $this->fakeDgii();
        [$admin, $soda] = $this->store();

        // Un e-CF real firmado: factura E31 del "proveedor" 131000001 al comprador 130000002
        $this->actingAs($admin)->postJson(route('pos.store'), [
            'items' => [['product_id' => $soda->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 118]],
            'ncf_type' => 'E31',
            'customer_document_type' => 'rnc', 'customer_document_number' => '130000002', 'customer_name' => 'Empresa X',
        ])->assertOk();
        $ecf = Storage::disk('local')->get('ecf/xml/131000001E310000000001.xml');

        // Ahora nosotros somos el comprador
        CompanySetting::first()->update(['rnc' => '130000002']);
        $send = fn (string $xml) => $this->call('POST', '/fe/recepcion/api/ecf', [], [], [
            'xml' => UploadedFile::fake()->createWithContent('131000001E310000000001.xml', $xml),
        ]);
        $arecf = function ($response, string $estado, ?string $motivo = null) {
            $response->assertOk()->assertHeader('Content-Type', 'application/xml; charset=utf-8');
            $xml = $response->getContent();
            $this->assertSame([], XsdDocument::for('ARECF')->validate($xml));
            $this->assertTrue(XmlSigner::verify($xml));
            $this->assertStringContainsString("<Estado>{$estado}</Estado>", $xml);
            $motivo
                ? $this->assertStringContainsString("<CodigoMotivoNoRecibido>{$motivo}</CodigoMotivoNoRecibido>", $xml)
                : $this->assertStringNotContainsString('CodigoMotivoNoRecibido', $xml);
            $this->assertStringContainsString('<RNCEmisor>131000001</RNCEmisor><RNCComprador>130000002</RNCComprador><eNCF>E310000000001</eNCF>', $xml);
        };

        $arecf($send($ecf), '0');
        Storage::disk('local')->assertExists('ecf/recibidos/131000001E310000000001.xml');
        $this->assertDatabaseHas('ecf_received_documents', ['kind' => 'ecf', 'encf' => 'E310000000001', 'status' => 'received', 'total' => 118]);

        $arecf($send($ecf), '1', '3'); // duplicado

        $tampered = preg_replace('#<RazonSocialEmisor>([^<]*)</RazonSocialEmisor>#', '<RazonSocialEmisor>$1 SRL</RazonSocialEmisor>', $ecf);
        $arecf($send($tampered), '1', '2'); // alterado después de firmado

        $arecf($send(str_replace('<TipoeCF>31</TipoeCF>', '<TipoeCF>31</TipoeCF><Inventado>1</Inventado>', $ecf)), '1', '1'); // no cumple el XSD

        CompanySetting::first()->update(['rnc' => '101000009']);
        \App\Models\EcfReceivedDocument::query()->delete();
        $response = $send($ecf);
        $response->assertOk();
        $this->assertStringContainsString('<CodigoMotivoNoRecibido>4</CodigoMotivoNoRecibido>', $response->getContent()); // no es para nosotros

        // Sin XML: error 400 con el motivo (no se puede armar un acuse)
        $this->call('POST', '/fe/recepcion/api/ecf', [], [], [], [], 'no es xml')->assertStatus(400)->assertJsonStructure(['mensaje']);
        $this->assertSame(1, \App\Models\EcfReceivedDocument::count());
    }

    public function test_receptor_authentication_and_commercial_approvals(): void
    {
        Storage::fake('local');
        $this->store();
        $signer = XmlSigner::fromPkcs12($this->p12, 'clave123');

        // Autenticación (igual que la de la DGII): semilla -> firmada -> token
        $seed = $this->get('/fe/autenticacion/api/semilla')->assertOk()->getContent();
        $this->assertStringContainsString('<SemillaModel', $seed);
        $signedSeed = $signer->sign($seed);
        $upload = fn (string $uri, string $xml, array $headers = []) => $this->call('POST', $uri, [], [], [
            'xml' => UploadedFile::fake()->createWithContent('archivo.xml', $xml),
        ], $this->transformHeadersToServerVars($headers));

        $token = $upload('/fe/autenticacion/api/ValidacionCertificado', $signedSeed)->assertOk()->assertJsonStructure(['token', 'expira', 'expedido'])->json('token');
        $upload('/fe/autenticacion/api/validacioncertificado', $signedSeed)->assertStatus(401); // una semilla sirve una sola vez

        // Aprobación comercial que el cliente hace de una factura nuestra
        $acecf = $signer->sign('<ACECF><DetalleAprobacionComercial><Version>1.0</Version><RNCEmisor>131000001</RNCEmisor>'
            . '<eNCF>E310000000001</eNCF><FechaEmision>18-11-2026</FechaEmision><MontoTotal>118.00</MontoTotal><RNCComprador>130000002</RNCComprador>'
            . '<Estado>2</Estado><DetalleMotivoRechazo>Precio incorrecto</DetalleMotivoRechazo>'
            . '<FechaHoraAprobacionComercial>18-11-2026 10:00:00</FechaHoraAprobacionComercial></DetalleAprobacionComercial></ACECF>');

        config(['pos.ecf_receptor_token' => true]);
        $upload('/fe/aprobacioncomercial/api/ecf', $acecf)->assertStatus(401);
        $upload('/fe/aprobacioncomercial/api/ecf', $acecf, ['Authorization' => 'Bearer ' . $token])->assertOk();

        $this->assertDatabaseHas('ecf_received_documents', [
            'kind' => 'approval', 'encf' => 'E310000000001', 'status' => 'rejected', 'reason' => 'Precio incorrecto', 'rnc_comprador' => '130000002',
        ]);

        config(['pos.ecf_receptor_token' => false]);
        $upload('/fe/aprobacioncomercial/api/ecf', str_replace('<Estado>2</Estado>', '<Estado>1</Estado>', $acecf))
            ->assertStatus(400)->assertJson(['mensaje' => 'La firma digital de la aprobación comercial no es válida.']);
    }

    /** @return array{0: User, 1: Product, 2: Product, 3: Product} */
    private function store(bool $withCertificate = true): array
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $settings = CompanySetting::create([
            'name' => 'Colmado Prueba', 'rnc' => '131000001', 'phone' => '(809) 555-1234', 'email' => 'colmado@prueba.do',
            'address' => 'Calle 1 #2, Santo Domingo', 'ncf_enabled' => true, 'ecf_enabled' => true,
            'ecf_provider' => $withCertificate ? 'dgii' : 'sandbox', 'ecf_environment' => 'cert',
        ]);

        if ($withCertificate) {
            Storage::disk('local')->put('ecf/certificado.p12', file_get_contents($this->p12));
            $settings->update(['ecf_certificate_path' => 'ecf/certificado.p12', 'ecf_certificate_password' => 'clave123']);
        }

        foreach (['E31', 'E32', 'E34'] as $type) {
            NcfSequence::create(['ncf_type' => $type, 'range_from' => 1, 'range_to' => 100, 'next_number' => 1, 'expiration_date' => now()->addYear(), 'active' => true]);
        }

        $admin = User::factory()->create();
        $admin->assignRole('Administrador');

        CashSession::create([
            'cash_register_id' => CashRegister::create(['name' => 'Caja 1', 'code' => 'C01'])->id,
            'opened_by' => $admin->id, 'opening_balance' => 1000, 'status' => 'open', 'opened_at' => now(),
        ]);

        $cat = ProductCategory::create(['name' => 'G']);

        return [
            $admin,
            Product::create(['category_id' => $cat->id, 'name' => 'Refresco', 'barcode' => '111', 'sale_price' => 118, 'tax_rate' => 18, 'stock' => 100]),
            Product::create(['category_id' => $cat->id, 'name' => 'Arroz', 'barcode' => '222', 'sale_price' => 50, 'tax_rate' => 0, 'stock' => 100]),
            Product::create(['category_id' => $cat->id, 'name' => 'Queso', 'barcode' => '333', 'sale_price' => 200, 'tax_rate' => 18, 'stock' => 100, 'unit' => 'lb']),
        ];
    }

    /**
     * Set de Datos de prueba con el mismo formato que entrega la DGII:
     * hoja ECF (E31, E32 de consumo, E34) y hoja RFCE (el resumen del E32).
     */
    private function setDatos(array $override = []): string
    {
        $issuer = ['Version' => '1.0', 'FechaVencimientoSecuencia' => '31-12-2028', 'TipoIngresos' => '01', 'TipoPago' => '1',
            'FormaPago[1]' => '1', 'RNCEmisor' => '131000001', 'RazonSocialEmisor' => 'EMISOR DE PRUEBA', 'DireccionEmisor' => 'CALLE 1',
            'FechaEmision' => '01-04-2020', 'TelefonoEmisor[1]' => '809-555-1234', 'TelefonoEmisor[2]' => '#e'];
        $item = ['NumeroLinea[1]' => '1', 'IndicadorFacturacion[1]' => '1', 'NombreItem[1]' => 'LECHE', 'IndicadorBienoServicio[1]' => '1',
            'CantidadItem[1]' => '10.00', 'PrecioUnitarioItem[1]' => '100.00', 'MontoItem[1]' => '1000.00'];
        $totals = ['MontoGravadoTotal' => '1000.00', 'MontoGravadoI1' => '1000.00', 'ITBIS1' => '18', 'TotalITBIS' => '180.00',
            'TotalITBIS1' => '180.00', 'MontoTotal' => '1180.00', 'MontoPago[1]' => '1180.00'];
        $buyer = ['RNCComprador' => '131880681', 'RazonSocialComprador' => 'COMPRADOR DE PRUEBA'];

        $ecf = [
            array_merge(['CasoPrueba' => '131000001E310000000001', 'TipoeCF' => '31', 'ENCF' => 'E310000000001'] + $issuer + $buyer + $totals + $item, $override),
            ['CasoPrueba' => '131000001E320000000012', 'TipoeCF' => '32', 'ENCF' => 'E320000000012'] + $issuer + $totals + $item,
            ['CasoPrueba' => '131000001E340000000001', 'TipoeCF' => '34', 'ENCF' => 'E340000000001', 'IndicadorNotaCredito' => '0',
                'NCFModificado' => 'E310000000001', 'FechaNCFModificado' => '01-04-2020', 'CodigoModificacion' => '3', 'RazonModificacion' => 'DEVOLUCION']
                + array_diff_key($issuer, ['FechaVencimientoSecuencia' => 1]) + $buyer + $totals + $item,
        ];
        $rfce = [
            ['CasoPrueba' => '131000001E320000000012', 'Version' => '1.0', 'TipoeCF' => '32', 'ENCF' => 'E320000000012', 'TipoIngresos' => '01',
                'TipoPago' => '1', 'FormaPago[1]' => '1', 'MontoPago[1]' => '1180.00', 'RNCEmisor' => '131000001', 'RazonSocialEmisor' => 'EMISOR DE PRUEBA',
                'FechaEmision' => '01-04-2020', 'MontoGravadoTotal' => '1000.00', 'MontoGravadoI1' => '1000.00', 'TotalITBIS' => '180.00',
                'TotalITBIS1' => '180.00', 'MontoTotal' => '1180.00', 'CodigoSeguridadeCF' => '#e'],
        ];

        $path = $this->dir . DIRECTORY_SEPARATOR . '131000001-16112026103013.xlsx';
        $this->writeXlsx($path, ['ECF' => $ecf, 'RFCE' => $rfce]);

        return $path;
    }

    private function writeXlsx(string $path, array $sheets): void
    {
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);

        $col = function (int $n): string {
            $s = '';
            for ($n++; $n > 0; $n = intdiv($n - 1, 26)) {
                $s = chr(65 + ($n - 1) % 26) . $s;
            }

            return $s;
        };
        $esc = fn ($v) => htmlspecialchars((string) $v, ENT_XML1);

        $sheetsXml = '';
        $rels = '';
        $i = 0;
        foreach ($sheets as $name => $rows) {
            $i++;
            $headers = array_values(array_unique(array_merge(...array_map('array_keys', $rows))));
            $xml = '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';
            foreach ([array_combine($headers, $headers), ...$rows] as $r => $row) {
                $xml .= '<row r="' . ($r + 1) . '">';
                foreach ($headers as $c => $h) {
                    $xml .= '<c r="' . $col($c) . ($r + 1) . '" t="inlineStr"><is><t>' . $esc($row[$h] ?? '#e') . '</t></is></c>';
                }
                $xml .= '</row>';
            }
            $zip->addFromString("xl/worksheets/sheet{$i}.xml", $xml . '</sheetData></worksheet>');
            $sheetsXml .= '<sheet name="' . $name . '" sheetId="' . $i . '" r:id="rId' . $i . '"/>';
            $rels .= '<Relationship Id="rId' . $i . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $i . '.xml"/>';
        }

        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>' . $sheetsXml . '</sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $rels . '</Relationships>');
        $zip->close();
    }
}
