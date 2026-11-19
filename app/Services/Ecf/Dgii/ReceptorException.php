<?php

namespace App\Services\Ecf\Dgii;

/** Error en lo que nos enviaron a los servicios /fe/...; se responde con este código HTTP */
class ReceptorException extends \RuntimeException
{
    public function __construct(string $message, public readonly int $status = 400)
    {
        parent::__construct($message);
    }
}
