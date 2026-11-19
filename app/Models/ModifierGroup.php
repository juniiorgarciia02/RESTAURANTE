<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Grupo de opciones de un plato: "Término" (elegir 1, obligatorio), "Extras" (varios) */
class ModifierGroup extends Model
{
    protected $fillable = ['name', 'min_select', 'max_select', 'active'];

    protected $casts = ['active' => 'boolean', 'min_select' => 'integer', 'max_select' => 'integer'];

    public function modifiers()
    {
        return $this->hasMany(Modifier::class)->orderBy('sort')->orderBy('id');
    }

    public function products()
    {
        return $this->belongsToMany(Product::class);
    }
}
