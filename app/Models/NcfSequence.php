<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class NcfSequence extends Model
{
    public const TYPES = [
        // NCF tradicionales (serie B, 8 dígitos)
        'B01' => 'Crédito Fiscal',
        'B02' => 'Consumo',
        'B04' => 'Nota de Crédito',
        'B11' => 'Comprobante de Compras',
        'B13' => 'Gastos Menores',
        'B14' => 'Régimen Especial',
        'B15' => 'Gubernamental',
        // Comprobantes electrónicos (serie E, 10 dígitos)
        'E31' => 'Crédito Fiscal Electrónico',
        'E32' => 'Consumo Electrónico',
        'E34' => 'Nota de Crédito Electrónica',
        'E41' => 'Compras Electrónico',
        'E43' => 'Gastos Menores Electrónico',
        'E44' => 'Régimen Especial Electrónico',
        'E45' => 'Gubernamental Electrónico',
    ];

    /**
     * Tipos de comprobante que se pueden elegir al facturar una venta,
     * según si la empresa emite NCF tradicional o electrónico.
     */
    public const SALE_TYPES = [
        'traditional' => ['B01', 'B02', 'B14', 'B15'],
        'electronic' => ['E31', 'E32', 'E44', 'E45'],
    ];

    /**
     * Comprobantes que emite el propio supermercado al comprar/gastar:
     * compras a suplidores informales (B11/E41) y gastos menores (B13/E43).
     */
    public static function purchaseType(CompanySetting $settings): ?string
    {
        // E41/E43 deben transmitirse a la DGII como e-CF: por ahora se emiten
        // desde el PSFE y aquí se registra el número (campo NCF normal).
        return $settings->ncf_enabled && !$settings->ecf_enabled ? 'B11' : null;
    }

    public static function minorExpenseType(CompanySetting $settings): ?string
    {
        return $settings->ncf_enabled && !$settings->ecf_enabled ? 'B13' : null;
    }

    /** Tipos de consumidor final: no exigen RNC/cédula del cliente. */
    public const FINAL_CONSUMER_TYPES = ['B02', 'E32'];

    public static function isElectronic(string $type): bool
    {
        return str_starts_with($type, 'E');
    }

    /** Dígitos de la secuencia: 8 para serie B, 10 para serie E. */
    public static function sequenceDigits(string $type): int
    {
        return self::isElectronic($type) ? 10 : 8;
    }

    public static function format(string $type, int $number): string
    {
        return $type . str_pad((string) $number, self::sequenceDigits($type), '0', STR_PAD_LEFT);
    }

    protected $fillable = [
        'ncf_type',
        'range_from',
        'range_to',
        'next_number',
        'expiration_date',
        'active',
        'created_by',
    ];

    protected $casts = [
        'active' => 'boolean',
        'expiration_date' => 'date',
    ];

    public function sales()
    {
        return $this->hasMany(Sale::class);
    }

    public function scopeAssignable(Builder $query): Builder
    {
        return $query->where('active', true)
            ->whereDate('expiration_date', '>=', now()->toDateString())
            ->whereColumn('next_number', '<=', 'range_to');
    }

    public function getRemainingAttribute(): int
    {
        return max(0, $this->range_to - $this->next_number + 1);
    }

    public function getIsExhaustedAttribute(): bool
    {
        return $this->next_number > $this->range_to;
    }

    public function getIsExpiredAttribute(): bool
    {
        return $this->expiration_date->isPast();
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->ncf_type] ?? $this->ncf_type;
    }

    /**
     * Tipos que la empresa necesita sí o sí para operar: consumo, crédito
     * fiscal y nota de crédito (devoluciones), tradicionales o electrónicos.
     */
    public static function requiredTypes(CompanySetting $settings): array
    {
        if (!$settings->ncf_enabled) {
            return [];
        }

        return $settings->ecf_enabled ? ['E32', 'E31', 'E34'] : ['B02', 'B01', 'B04'];
    }

    /**
     * Alertas de comprobantes: tipos sin rango, rangos que alcanzan para
     * pocos días según el consumo real de la última semana, y rangos por vencer.
     *
     * @return array<int, array{type:string, level:string, message:string}>
     */
    public static function alerts(?CompanySetting $settings = null): array
    {
        $settings ??= CompanySetting::current();
        $alerts = [];

        foreach (self::requiredTypes($settings) as $type) {
            $ranges = static::assignable()->where('ncf_type', $type)->get();
            $label = $type . ' (' . self::TYPES[$type] . ')';

            if ($ranges->isEmpty()) {
                $alerts[] = [
                    'type' => $type,
                    'level' => 'danger',
                    'message' => "No hay rango vigente de {$label}: " . ($type === 'B04' || $type === 'E34'
                        ? 'no se podrán hacer devoluciones.'
                        : 'no se podrá facturar con ese comprobante.'),
                ];

                continue;
            }

            $remaining = $ranges->sum(fn ($r) => $r->remaining);

            // Consumo diario promedio de la última semana (ventas + notas de crédito)
            $model = in_array($type, ['B04', 'E34'], true) ? CreditNote::class : Sale::class;
            $usedLastWeek = $model::where('ncf_type', $type)->where('created_at', '>=', now()->subDays(7))->count();
            $perDay = $usedLastWeek / 7;
            $daysLeft = $perDay > 0 ? (int) floor($remaining / $perDay) : null;

            if ($remaining < 50 || ($daysLeft !== null && $daysLeft <= 15)) {
                $alerts[] = [
                    'type' => $type,
                    'level' => ($daysLeft !== null && $daysLeft <= 5) || $remaining < 20 ? 'danger' : 'warning',
                    'message' => "Quedan " . number_format($remaining) . " NCF {$label}"
                        . ($daysLeft !== null ? " (alcanzan para unos {$daysLeft} día(s) al ritmo actual)" : '')
                        . '. Solicite un nuevo rango a la DGII.',
                ];
            }

            $lastExpiration = $ranges->max('expiration_date');

            if ($lastExpiration && $lastExpiration->lte(now()->addDays(30))) {
                $alerts[] = [
                    'type' => $type,
                    'level' => $lastExpiration->lte(now()->addDays(7)) ? 'danger' : 'warning',
                    'message' => "Los rangos de {$label} vencen el " . $lastExpiration->format('d/m/Y') . '. Solicite uno nuevo o la prórroga a la DGII.',
                ];
            }
        }

        return $alerts;
    }
}
