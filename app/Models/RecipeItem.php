<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Un ingrediente de la receta de un plato (cantidad en la unidad del insumo) */
class RecipeItem extends Model
{
    protected $fillable = ['product_id', 'ingredient_id', 'quantity'];

    protected $casts = ['quantity' => 'decimal:4'];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function ingredient()
    {
        return $this->belongsTo(Product::class, 'ingredient_id');
    }
}
