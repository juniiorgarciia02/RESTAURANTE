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

    protected $fillable = [
        'number', 'type', 'dining_table_id', 'waiter_id', 'guests', 'customer_name', 'customer_phone',
        'delivery_address', 'notes', 'status', 'closed_at', 'cancelled_by', 'cancel_reason',
    ];

    protected $casts = ['closed_at' => 'datetime', 'guests' => 'integer'];

    /** (No se llama "table": choca con la propiedad $table de Eloquent) */
    public function diningTable()
    {
        return $this->belongsTo(DiningTable::class, 'dining_table_id');
    }

    public function waiter()
    {
        return $this->belongsTo(User::class, 'waiter_id');
    }

    public function items()
    {
        return $this->hasMany(OrderItem::class)->orderBy('id');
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

    public function scopeOpen($query)
    {
        return $query->where('status', 'open');
    }

    /** "Mesa 4", "Para llevar #12 (Juan)" */
    public function getLabelAttribute(): string
    {
        if ($this->type === 'dine_in' && $this->diningTable) {
            return 'Mesa ' . $this->diningTable->name;
        }

        return (self::TYPES[$this->type] ?? $this->type) . ' ' . $this->number . ($this->customer_name ? ' (' . $this->customer_name . ')' : '');
    }

    /** Total pendiente de cobro (con ITBIS, sin propina) */
    public function getPendingTotalAttribute(): float
    {
        return round($this->activeItems->sum(fn (OrderItem $i) => $i->pending_quantity * (float) $i->unit_price), 2);
    }
}
