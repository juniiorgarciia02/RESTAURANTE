<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DiningTable extends Model
{
    use Concerns\NormalizesText;

    protected array $uppercase = ['name'];

    protected $fillable = ['dining_area_id', 'name', 'seats', 'shape', 'sort', 'active'];

    protected $casts = ['active' => 'boolean', 'seats' => 'integer', 'active_order_id' => 'integer'];

    public function area()
    {
        return $this->belongsTo(DiningArea::class, 'dining_area_id');
    }

    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    /** Pedido abierto compartido por esta mesa, si existe */
    public function openOrder()
    {
        return $this->belongsTo(Order::class, 'active_order_id')->where('status', 'open');
    }
}
