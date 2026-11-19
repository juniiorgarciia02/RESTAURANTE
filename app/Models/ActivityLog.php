<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class ActivityLog extends Model
{
    protected $fillable = [
        'user_id',
        'action',
        'description',
        'subject_type',
        'subject_id',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function subject()
    {
        return $this->morphTo();
    }

    /**
     * Registra una entrada en la bitácora de actividad.
     *
     * @param  string  $action  Identificador corto, ej. 'sale.void', 'cash.close'
     * @param  string  $description  Descripción legible de lo ocurrido
     * @param  \Illuminate\Database\Eloquent\Model|null  $subject  Modelo relacionado (opcional)
     */
    public static function record(string $action, string $description, $subject = null): self
    {
        return static::create([
            'user_id' => Auth::id(),
            'action' => $action,
            'description' => $description,
            'subject_type' => $subject ? get_class($subject) : null,
            'subject_id' => $subject?->id,
        ]);
    }
}
