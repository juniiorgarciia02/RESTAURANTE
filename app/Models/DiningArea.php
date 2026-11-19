<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Salón, Terraza, Barra... */
class DiningArea extends Model
{
    use Concerns\NormalizesText;

    protected array $uppercase = ['name'];

    protected $fillable = ['name', 'sort', 'active'];

    protected $casts = ['active' => 'boolean'];

    public function tables()
    {
        return $this->hasMany(DiningTable::class)->orderBy('sort')->orderBy('id');
    }
}
