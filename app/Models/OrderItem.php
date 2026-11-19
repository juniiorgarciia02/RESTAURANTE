<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderItem extends Model
{
    public const STATUSES = [
        'pending' => 'Sin enviar',
        'sent' => 'En espera',
        'preparing' => 'Preparando',
        'ready' => 'Listo',
        'served' => 'Entregado',
        'cancelled' => 'Anulado',
    ];

    protected $fillable = [
        'order_id', 'product_id', 'kitchen_ticket_id', 'description', 'modifiers', 'notes', 'quantity', 'unit_price',
        'paid_quantity', 'station', 'status', 'sent_at', 'ready_at', 'cancelled_at', 'cancelled_by', 'cancel_reason', 'created_by',
    ];

    protected $casts = [
        'modifiers' => 'array',
        'quantity' => 'decimal:3',
        'unit_price' => 'decimal:2',
        'paid_quantity' => 'decimal:3',
        'sent_at' => 'datetime',
        'ready_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function ticket()
    {
        return $this->belongsTo(KitchenTicket::class, 'kitchen_ticket_id');
    }

    public function getPendingQuantityAttribute(): float
    {
        return $this->status === 'cancelled' ? 0.0 : round((float) $this->quantity - (float) $this->paid_quantity, 3);
    }

    /** "Churrasco · Término medio, Papas fritas" */
    public function getFullDescriptionAttribute(): string
    {
        $mods = collect($this->modifiers ?? [])->pluck('name')->filter()->implode(', ');

        return $this->description . ($mods !== '' ? ' · ' . $mods : '');
    }
}
