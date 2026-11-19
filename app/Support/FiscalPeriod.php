<?php

namespace App\Support;

use App\Models\CompanySetting;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Bloqueo de períodos fiscales ya declarados: no se puede registrar ni
 * modificar nada con fecha igual o anterior a "cerrado hasta".
 */
final class FiscalPeriod
{
    public static function closedUntil(): ?Carbon
    {
        $date = CompanySetting::current()->closed_until;

        return $date ? Carbon::parse($date)->endOfDay() : null;
    }

    public static function isClosed($date): bool
    {
        $closed = self::closedUntil();

        return $closed !== null && Carbon::parse($date)->lte($closed);
    }

    /**
     * @throws ValidationException
     */
    public static function assertOpen($date, string $field = 'date'): void
    {
        if (self::isClosed($date)) {
            throw ValidationException::withMessages([
                $field => 'El período hasta el ' . self::closedUntil()->format('d/m/Y')
                    . ' está cerrado (ya declarado). Use una fecha posterior o pida al administrador reabrirlo.',
            ]);
        }
    }
}
