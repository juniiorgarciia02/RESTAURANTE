<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RestaurantReservation extends Model
{
    public const STATUSES = [
        'reserved' => 'Reservada',
        'seated' => 'Sentados',
        'completed' => 'Completada',
        'cancelled' => 'Cancelada',
        'no_show' => 'No asistió',
    ];

    protected $fillable = [
        'dining_table_id', 'created_by', 'customer_name', 'customer_phone',
        'reservation_at', 'guests', 'status', 'notes',
    ];

    protected $casts = [
        'reservation_at' => 'datetime',
        'guests' => 'integer',
    ];

    public function table()
    {
        return $this->belongsTo(DiningTable::class, 'dining_table_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeUpcoming($query)
    {
        return $query->whereIn('status', ['reserved', 'seated'])
            ->where('reservation_at', '>=', now()->subHours(2));
    }
}
