<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Una opción: "Término medio", "Sin cebolla", "Queso extra (+RD$ 50)" */
class Modifier extends Model
{
    protected $fillable = ['modifier_group_id', 'name', 'price', 'ingredient_id', 'ingredient_quantity', 'sort', 'active'];

    protected $casts = ['price' => 'decimal:2', 'ingredient_quantity' => 'decimal:4', 'active' => 'boolean'];

    public function group()
    {
        return $this->belongsTo(ModifierGroup::class, 'modifier_group_id');
    }

    public function ingredient()
    {
        return $this->belongsTo(Product::class, 'ingredient_id');
    }
}
