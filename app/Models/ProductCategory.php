<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductCategory extends Model
{
    use Concerns\NormalizesText;

    protected array $uppercase = ['name', 'description'];

    /** Dónde se preparan los productos: a qué pantalla o impresora va la comanda */
    public const STATIONS = [
        'kitchen' => 'Cocina',
        'bar' => 'Bar',
        'none' => 'No se prepara (se entrega directo)',
    ];

    protected $fillable = [
        'name',
        'description',
        'active',
        'station',
        'sort',
    ];

    protected $casts = ['active' => 'boolean'];

    public function products()
    {
        return $this->hasMany(
            Product::class
        );
    }
}