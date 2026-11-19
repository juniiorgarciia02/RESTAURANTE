<?php

namespace App\Support;

/**
 * Formatos dominicanos: cédula 001-0000000-1, RNC 1-31-12345-6,
 * teléfono 809-555-1234. En la base, cédula y RNC se guardan solo con
 * dígitos (como los pide la DGII en el 606/607); el teléfono, con guiones.
 */
class DominicanFormat
{
    public const PHONE_DIGITS = 10;
    public const CEDULA_DIGITS = 11;
    public const RNC_DIGITS = 9;

    /** MAYÚSCULA respetando acentos y Ñ; quita espacios sobrantes. Vacío → null. */
    public static function upper(?string $value): ?string
    {
        $value = trim(preg_replace('/\s+/u', ' ', (string) $value));

        return $value === '' ? null : mb_strtoupper($value, 'UTF-8');
    }

    /**
     * 8095551234 / (809) 555-1234 / +1 809 555 1234 → 809-555-1234.
     * Lo que no tenga 10 dígitos se deja como se escribió (la validación lo rechaza antes).
     */
    public static function phone(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        $digits = preg_replace('/\D/', '', $value);
        if (strlen($digits) === 11 && str_starts_with($digits, '1')) {
            $digits = substr($digits, 1);
        }

        return strlen($digits) === self::PHONE_DIGITS
            ? substr($digits, 0, 3) . '-' . substr($digits, 3, 3) . '-' . substr($digits, 6)
            : $value;
    }

    public static function isPhone(?string $value): bool
    {
        $digits = preg_replace('/\D/', '', (string) $value);

        return strlen($digits) === self::PHONE_DIGITS
            || (strlen($digits) === 11 && str_starts_with($digits, '1'));
    }

    /** Documento para mostrar: 00100000001 → 001-0000000-1; 131123456 → 1-31-12345-6. */
    public static function document(?string $type, ?string $number): string
    {
        $d = preg_replace('/\D/', '', (string) $number);

        return match (true) {
            $type === 'cedula' && strlen($d) === self::CEDULA_DIGITS => substr($d, 0, 3) . '-' . substr($d, 3, 7) . '-' . substr($d, 10),
            $type === 'rnc' && strlen($d) === self::RNC_DIGITS => substr($d, 0, 1) . '-' . substr($d, 1, 2) . '-' . substr($d, 3, 5) . '-' . substr($d, 8),
            default => (string) $number,
        };
    }
}
