<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CreditNoteItem extends Model
{
    use \App\Models\Concerns\HasSoldUnit;

    protected $fillable = [
        'credit_note_id',
        'sale_item_id',
        'product_id',
        'description',
        'unit',
        'unit_name',
        'unit_factor',
        'quantity',
        'base_quantity',
        'unit_price',
        'tax_rate',
        'subtotal',
        'tax',
        'total',
        'restocked',
    ];

    protected $casts = [
        'quantity' => 'decimal:4',
        'base_quantity' => 'decimal:4',
        'unit_factor' => 'decimal:4',
        'unit_price' => 'decimal:4',
        'tax_rate' => 'decimal:2',
        'subtotal' => 'decimal:2',
        'tax' => 'decimal:2',
        'total' => 'decimal:2',
        'restocked' => 'boolean',
    ];

    public function creditNote()
    {
        return $this->belongsTo(CreditNote::class);
    }

    public function saleItem()
    {
        return $this->belongsTo(SaleItem::class);
    }
}
