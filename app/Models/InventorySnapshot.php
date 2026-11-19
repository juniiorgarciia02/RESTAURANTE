<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InventorySnapshot extends Model
{
    protected $fillable = ['period', 'snapshot_date', 'product_id', 'stock', 'cost_price', 'value'];

    protected $casts = [
        'snapshot_date' => 'date',
        'stock' => 'decimal:4',
        'cost_price' => 'decimal:4',
        'value' => 'decimal:2',
    ];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
