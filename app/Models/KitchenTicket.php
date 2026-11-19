<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Comanda: lo que se envió de una vez a cocina o bar */
class KitchenTicket extends Model
{
    protected $fillable = ['order_id', 'station', 'sent_by', 'printed_at', 'completed_at'];

    protected $casts = ['printed_at' => 'datetime', 'completed_at' => 'datetime'];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function items()
    {
        return $this->hasMany(OrderItem::class)->orderBy('id');
    }

    public function sender()
    {
        return $this->belongsTo(User::class, 'sent_by');
    }
}
