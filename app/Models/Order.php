<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Cuenta abierta: de una mesa, para llevar o delivery. Se cobra en caja (una o varias
 * facturas si se divide) y queda cerrada cuando no le falta nada por cobrar.
 */
class Order extends Model
{
    public const TYPES = [
        'dine_in' => 'Mesa',
        'takeout' => 'Para llevar',
        'delivery' => 'Delivery',
    ];

    public const DELIVERY_STATUSES = [
        'preparing' => 'En preparación',
        'ready' => 'Listo para entregar',
        'dispatched' => 'En ruta',
        'delivered' => 'Entregado',
        'cancelled' => 'Cancelado',
    ];

    protected $fillable = [
        'number', 'type', 'dining_table_id', 'waiter_id', 'guests', 'customer_name', 'customer_phone',
        'delivery_address', 'delivery_status', 'courier_name', 'estimated_delivery_at',
        'notes', 'status', 'closed_at', 'cancelled_by', 'cancel_reason',
    ];

    protected $casts = [
        'closed_at' => 'datetime',
        'estimated_delivery_at' => 'datetime',
        'guests' => 'integer',
    ];

    /** (No se llama "table": choca con la propiedad $table de Eloquent) */
    public function diningTable()
    {
        return $this->belongsTo(DiningTable::class, 'dining_table_id');
    }

    public function diningTables()
    {
        return $this->belongsToMany(DiningTable::class, 'order_dining_table')
            ->withTimestamps()
            ->orderBy('dining_tables.id');
    }

    public function waiter()
    {
        return $this->belongsTo(User::class, 'waiter_id');
    }

    public function items()
    {
        return $this->hasMany(OrderItem::class)->orderBy('id');
    }

    public function orderGuests()
    {
        return $this->hasMany(OrderGuest::class)->orderBy('position');
    }

    /** Lo que sigue en la cuenta (sin lo anulado) */
    public function activeItems()
    {
        return $this->hasMany(OrderItem::class)->where('status', '!=', 'cancelled')->orderBy('id');
    }

    public function sales()
    {
        return $this->hasMany(Sale::class);
    }

    public function tickets()
    {
        return $this->hasMany(KitchenTicket::class);
    }

    public function activityLogs()
    {
        return $this->morphMany(ActivityLog::class, 'subject');
    }

    public function scopeOpen($query)
    {
        return $query->where('status', 'open');
    }

    /** "Mesa 4", "Mesas unidas en 1, 2", or "Para llevar #12 (Juan)" */
    public function getLabelAttribute(): string
    {
        if ($this->type === 'dine_in' && $this->diningTable) {
            $tableNames = $this->diningTables->pluck('name');

            if ($tableNames->count() > 1) {
                return 'Mesas unidas en ' . $tableNames->implode(', ');
            }

            return 'Mesa ' . ($tableNames->first() ?? $this->diningTable->name);
        }

        return (self::TYPES[$this->type] ?? $this->type) . ' ' . $this->number . ($this->customer_name ? ' (' . $this->customer_name . ')' : '');
    }

    /** Total pendiente de cobro (con ITBIS, sin propina) */
    public function getPendingTotalAttribute(): float
    {
        return round($this->activeItems->sum(fn (OrderItem $i) => $i->pending_quantity * (float) $i->unit_price), 2);
    }
}
