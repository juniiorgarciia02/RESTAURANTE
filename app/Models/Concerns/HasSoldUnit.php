<?php

namespace App\Models\Concerns;

/**
 * Líneas (venta, devolución, compra) que guardan la cantidad en la unidad
 * en que se vendió/compró (unit_name, unit_factor) y la cantidad movida del
 * inventario en unidad base (base_quantity).
 */
trait HasSoldUnit
{
    /** "3", "1.250 lb", "4 oz", "2 Caja x24" */
    public function getFormattedQuantityAttribute(): string
    {
        $q = (float) $this->quantity;
        $isWeight = in_array($this->unit, ['lb', 'oz', 'kg'], true);

        $number = !$isWeight
            ? number_format($q, floor($q) == $q ? 0 : 3)
            : rtrim(rtrim(number_format($q, 3, '.', ','), '0'), '.');

        if ($this->unit_name) {
            return $number . ' ' . $this->unit_name;
        }

        return $isWeight ? number_format($q, 3) . ' ' . $this->unit : $number;
    }

    /** La cantidad debe ser entera (unidades y presentaciones). */
    public function getIsIntegerUnitAttribute(): bool
    {
        return !in_array($this->unit, ['lb', 'oz', 'kg'], true);
    }
}
