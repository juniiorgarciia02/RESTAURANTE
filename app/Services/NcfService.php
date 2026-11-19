<?php

namespace App\Services;

use App\Models\NcfSequence;

class NcfService
{
    /**
     * Asigna atómicamente el siguiente número de un rango NCF activo y
     * vigente. Debe invocarse dentro de una transacción DB::transaction ya
     * abierta por el llamador, ya que usa lockForUpdate() para evitar que
     * dos ventas concurrentes reciban el mismo número.
     *
     * @throws \RuntimeException si no hay un rango disponible para el tipo dado
     */
    public function assignNext(string $ncfType): array
    {
        $sequence = NcfSequence::where('ncf_type', $ncfType)
            ->assignable()
            ->orderBy('id')
            ->lockForUpdate()
            ->first();

        if (!$sequence) {
            throw new \RuntimeException(
                "No hay un rango de NCF activo y vigente para el tipo {$ncfType}."
            );
        }

        $assignedNumber = $sequence->next_number;

        $sequence->increment('next_number');

        return [
            'sequence' => $sequence,
            'ncf_number' => NcfSequence::format($ncfType, $assignedNumber),
            'expiration_date' => $sequence->expiration_date,
        ];
    }
}
