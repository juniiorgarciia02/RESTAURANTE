<?php

namespace App\Services\Ecf;

/**
 * No hubo comunicación con el PSFE (sin internet, servicio caído, timeout).
 * El documento pasa a contingencia y se reintenta automáticamente.
 */
class EcfConnectionException extends \RuntimeException
{
}
