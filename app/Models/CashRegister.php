<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Caja física / terminal de venta (Caja 1, Caja 2, Caja Express...).
 */
class CashRegister extends Model
{
    protected $fillable = [
        'name',
        'code',
        'location',
        'active',
    ];

    protected $casts = [
        'active' => 'boolean',
    ];

    public function sessions()
    {
        return $this->hasMany(CashSession::class);
    }

    public function openSession()
    {
        return $this->hasOne(CashSession::class)->where('status', 'open');
    }
}
