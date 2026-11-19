<?php

namespace App\Services\Ecf;

/**
 * Contrato que debe cumplir cualquier Proveedor de Servicios de Facturación
 * Electrónica (PSFE). Para conectar un PSFE real se crea una clase que
 * implemente esta interfaz traduciendo su API (ver HttpProvider).
 *
 * El proveedor se encarga de: firmar el XML con el certificado digital,
 * enviarlo a la DGII (o el RFCE para consumo < RD$250,000) y devolver
 * el TrackId, el estado y el código de seguridad.
 */
interface EcfProvider
{
    /**
     * Envía el documento. Debe lanzar EcfConnectionException si no hubo
     * comunicación (el sistema lo pondrá en contingencia y reintentará).
     */
    public function send(array $payload): EcfResponse;

    /**
     * Consulta el estado de un documento enviado.
     */
    public function status(string $trackId, array $payload): EcfResponse;
}
