<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DiningTable extends Model
{
    use Concerns\NormalizesText;

    protected array $uppercase = ['name'];

    protected $fillable = ['dining_area_id', 'name', 'seats', 'sort', 'active'];

    protected $casts = ['active' => 'boolean', 'seats' => 'integer'];

    public function area()
    {
        return $this->belongsTo(DiningArea::class, 'dining_area_id');
    }

    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    /** Pedido abierto en la mesa (una mesa tiene a lo sumo uno) */
    public function openOrder()
    {
        return $this->hasOne(Order::class)->where('status', 'open');
    }
}
