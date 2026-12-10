<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderGuest extends Model
{
    protected $fillable = ['order_id', 'position', 'name'];

    protected $casts = ['position' => 'integer'];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function items()
    {
        return $this->hasMany(OrderItem::class, 'guest_id');
    }
}
