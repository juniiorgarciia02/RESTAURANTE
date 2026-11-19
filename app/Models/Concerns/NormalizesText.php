<?php

namespace App\Models\Concerns;

use App\Support\DominicanFormat;

/**
 * Normaliza al guardar, venga de donde venga el dato (formulario, caja,
 * importación CSV):
 *  - $uppercase: textos en MAYÚSCULA (con acentos y Ñ), sin espacios repetidos.
 *  - $phoneFields: teléfonos dominicanos como 809-555-1234.
 */
trait NormalizesText
{
    public function setAttribute($key, $value)
    {
        if (is_string($value)) {
            if (in_array($key, $this->uppercase ?? [], true)) {
                $value = DominicanFormat::upper($value);
            } elseif (in_array($key, $this->phoneFields ?? [], true)) {
                $value = DominicanFormat::phone($value);
            }
        }

        return parent::setAttribute($key, $value);
    }
}
