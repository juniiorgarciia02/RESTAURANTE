<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Oferta de un producto:
 *  - price:  precio especial por unidad base durante las fechas indicadas.
 *  - bundle: "lleve N por RD$ X" (3 por 100; 2x1 = 2 por el precio de 1).
 */
class Promotion extends Model
{
    public const TYPES = [
        'price' => 'Precio especial',
        'bundle' => 'Lleve N por RD$ X (2x1, 3x100...)',
    ];

    protected $fillable = [
        'name',
        'product_id',
        'type',
        'price',
        'bundle_qty',
        'bundle_price',
        'starts_at',
        'ends_at',
        'active',
        'created_by',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'bundle_qty' => 'integer',
        'bundle_price' => 'decimal:2',
        'starts_at' => 'date',
        'ends_at' => 'date',
        'active' => 'boolean',
    ];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    /** Vigentes hoy. */
    public function scopeCurrent(Builder $query): Builder
    {
        $today = now()->toDateString();

        return $query->where('active', true)
            ->whereDate('starts_at', '<=', $today)
            ->whereDate('ends_at', '>=', $today);
    }

    public function getIsCurrentAttribute(): bool
    {
        return $this->active && $this->starts_at->lte(today()) && $this->ends_at->gte(today());
    }

    /** "Oferta: 2 x RD$ 118.00" / "Oferta: RD$ 99.00" */
    public function getShortLabelAttribute(): string
    {
        return $this->type === 'bundle'
            ? "Oferta: {$this->bundle_qty} x RD$ " . number_format((float) $this->bundle_price, 2)
            : 'Oferta: RD$ ' . number_format((float) $this->price, 2);
    }
}
