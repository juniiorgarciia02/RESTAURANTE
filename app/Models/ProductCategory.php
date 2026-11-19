<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductCategory extends Model
{
    use Concerns\NormalizesText;

    protected array $uppercase = ['name', 'description'];

    protected $fillable = [
 
        'name',
        'description',
        'active'

    ];

    public function products()
    {
        return $this->hasMany(
            Product::class
        );
    }
}