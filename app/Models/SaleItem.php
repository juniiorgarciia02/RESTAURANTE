<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SaleItem extends Model
{
    use \App\Models\Concerns\HasSoldUnit;

    protected $fillable = [
        'sale_id',
        'product_id',
        'presentation_id',
        'description',
        'barcode',
        'unit',
        'unit_name',
        'unit_factor',
        'quantity',
        'base_quantity',
        'unit_price',
        'regular_price',
        'price_source',
        'promotion_id',
        'savings',
        'discount',
        'tax_rate',
        'subtotal',
        'tax',
        'total',
        'cost_price',
        'order_item_id',
    ];

    protected $casts = [
        'quantity' => 'decimal:4',
        'base_quantity' => 'decimal:4',
        'unit_factor' => 'decimal:4',
        'unit_price' => 'decimal:4',
        'regular_price' => 'decimal:2',
        'savings' => 'decimal:2',
        'discount' => 'decimal:2',
        'tax_rate' => 'decimal:2',
        'subtotal' => 'decimal:2',
        'tax' => 'decimal:2',
        'total' => 'decimal:2',
        'cost_price' => 'decimal:4',
    ];

    public function sale()
    {
        return $this->belongsTo(Sale::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function creditNoteItems()
    {
        return $this->hasMany(CreditNoteItem::class);
    }

    public function getReturnedQuantityAttribute(): float
    {
        return (float) $this->creditNoteItems->sum('quantity');
    }

    public function getReturnableQuantityAttribute(): float
    {
        return max(0, round((float) $this->quantity - $this->returned_quantity, 4));
    }

}
