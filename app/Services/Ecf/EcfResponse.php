<?php

namespace App\Services\Ecf;

use Carbon\CarbonInterface;

/**
 * Respuesta normalizada del PSFE.
 *
 * status: sent (recibido, en proceso) | accepted | conditional (aceptado
 *         condicional) | rejected
 */
final class EcfResponse
{
    public const FINAL_STATUSES = ['accepted', 'conditional', 'rejected'];

    public function __construct(
        public readonly string $status,
        public readonly ?string $trackId = null,
        public readonly ?string $securityCode = null,
        public readonly ?CarbonInterface $signedAt = null,
        public readonly ?string $qrUrl = null,
        public readonly ?string $message = null,
        public readonly array $raw = [],
    ) {
        if (!in_array($status, ['sent', 'accepted', 'conditional', 'rejected'], true)) {
            throw new \InvalidArgumentException("Estado e-CF desconocido: {$status}");
        }
    }

    public function isFinal(): bool
    {
        return in_array($this->status, self::FINAL_STATUSES, true);
    }
}
