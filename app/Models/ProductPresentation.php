<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Presentación de un producto: Caja x24, Paquete x6, Saco 50 lb...
 * "factor" = cuántas unidades base contiene. Si no tiene precio propio,
 * se vende a factor x precio base.
 */
class ProductPresentation extends Model
{
    use Concerns\NormalizesText;

    protected array $uppercase = ['name'];

    protected $fillable = [
        'product_id',
        'name',
        'factor',
        'barcode',
        'sale_price',
        'sellable',
        'purchasable',
        'active',
    ];

    protected $casts = [
        'factor' => 'decimal:4',
        'sale_price' => 'decimal:2',
        'sellable' => 'boolean',
        'purchasable' => 'boolean',
        'active' => 'boolean',
    ];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    /** "Caja x24", "Saco x50 lb" */
    public function getLabelAttribute(): string
    {
        $product = $this->product;
        $factor = rtrim(rtrim(number_format((float) $this->factor, 4, '.', ''), '0'), '.');
        $unit = $product && $product->unit !== 'unit' ? ' ' . $product->unit : '';

        return $this->name . ' x' . $factor . $unit;
    }
}
