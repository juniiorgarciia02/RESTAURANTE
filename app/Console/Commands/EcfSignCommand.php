<?php

namespace App\Console\Commands;

use App\Services\Ecf\Dgii\XmlSigner;
use Illuminate\Console\Command;

/**
 * Firma un XML con el certificado digital del contribuyente.
 * Sirve para el archivo de postulación del portal de certificación de la DGII
 * y para cualquier otro XML que el portal pida firmado.
 *
 *   php artisan ecf:firmar C:\ruta\postulacion.xml --cert=C:\ruta\certificado.p12
 *
 * La contraseña del certificado se pide por teclado (no queda en el historial).
 */
class EcfSignCommand extends Command
{
    protected $signature = 'ecf:firmar
        {archivo : XML a firmar (por ejemplo, el que descarga el portal con "Generar archivo")}
        {--cert= : Certificado digital .p12 o .pfx}
        {--salida= : Dónde guardar el XML firmado (por defecto: <archivo>_firmado.xml)}
        {--password= : Contraseña del certificado (mejor no usarla: se pide por teclado)}';

    protected $description = 'Firma un XML con el certificado digital (postulación y pruebas de la DGII)';

    public function handle(): int
    {
        $file = (string) $this->argument('archivo');
        $cert = (string) $this->option('cert');

        if (!is_file($file)) {
            $this->error("No se encontró el archivo: {$file}");

            return self::FAILURE;
        }

        if ($cert === '') {
            $this->error('Indique el certificado: --cert=C:\ruta\certificado.p12');

            return self::FAILURE;
        }

        $password = $this->option('password');
        if ($password === null) {
            $password = (string) $this->secret('Contraseña del certificado');
        }

        try {
            $signer = XmlSigner::fromPkcs12($cert, $password);
            $info = $signer->info();

            $this->line('');
            $this->line('Certificado de: <info>' . $info['nombre'] . '</info>' . ($info['cedula_rnc'] ? '  (' . $info['cedula_rnc'] . ')' : ''));
            $this->line('Emitido por:    ' . $info['emisor']);
            $this->line('Válido:         ' . $info['desde']->format('d/m/Y') . ' al ' . $info['hasta']->format('d/m/Y'));

            if ($info['vencido']) {
                $this->error('El certificado está vencido o todavía no es válido. La DGII lo rechazará.');

                return self::FAILURE;
            }

            $signed = $signer->sign((string) file_get_contents($file));
        } catch (\InvalidArgumentException|\DomainException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if (!XmlSigner::verify($signed)) {
            $this->error('La firma no pasó la verificación. No se guardó el archivo.');

            return self::FAILURE;
        }

        $output = (string) ($this->option('salida') ?: preg_replace('/\.xml$/i', '', $file) . '_firmado.xml');
        file_put_contents($output, $signed);

        $this->line('');
        $this->info('XML firmado y verificado: ' . $output);
        $this->line('Súbalo en el portal en "Envío de archivo de postulación firmado".');

        return self::SUCCESS;
    }
}
