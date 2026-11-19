<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class QuoteItem extends Model
{
    protected $fillable = [
        'quote_id', 'product_id', 'description', 'unit_key', 'unit_name',
        'quantity', 'unit_price', 'discount', 'total', 'price_label',
    ];

    protected $casts = [
        'quantity' => 'decimal:4',
        'unit_price' => 'decimal:4',
        'discount' => 'decimal:2',
        'total' => 'decimal:2',
    ];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function getFormattedQuantityAttribute(): string
    {
        $q = (float) $this->quantity;
        $number = floor($q) == $q ? number_format($q, 0) : rtrim(rtrim(number_format($q, 3, '.', ','), '0'), '.');

        return $number . ($this->unit_name ? ' ' . $this->unit_name : '');
    }
}
