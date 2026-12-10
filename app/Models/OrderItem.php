<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderItem extends Model
{
    public const KITCHEN_ALERT_TYPES = [
        'unavailable' => 'No hay este producto o ingrediente',
        'needs_waiter' => 'Se necesita al mesero en cocina',
        'issue' => 'Problema durante la preparación',
    ];

    public const STATUSES = [
        'pending' => 'Sin enviar',
        'sent' => 'En espera',
        'preparing' => 'Preparando',
        'ready' => 'Listo',
        'served' => 'Entregado',
        'cancelled' => 'Anulado',
    ];

    protected $fillable = [
        'order_id', 'guest_id', 'product_id', 'kitchen_ticket_id', 'description', 'modifiers', 'notes', 'quantity', 'unit_price',
        'tax_rate', 'paid_quantity', 'station', 'status', 'sent_at', 'ready_at', 'cancelled_at', 'cancelled_by', 'cancel_reason', 'created_by',
        'kitchen_alert_type', 'kitchen_alert_note', 'kitchen_alerted_at', 'kitchen_alerted_by',
        'kitchen_alert_acknowledged_at', 'kitchen_alert_acknowledged_by',
    ];

    protected $casts = [
        'modifiers' => 'array',
        'quantity' => 'decimal:3',
        'unit_price' => 'decimal:2',
        'tax_rate' => 'decimal:2',
        'paid_quantity' => 'decimal:3',
        'sent_at' => 'datetime',
        'ready_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'kitchen_alerted_at' => 'datetime',
        'kitchen_alert_acknowledged_at' => 'datetime',
    ];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function guest()
    {
        return $this->belongsTo(OrderGuest::class, 'guest_id');
    }

    public function ticket()
    {
        return $this->belongsTo(KitchenTicket::class, 'kitchen_ticket_id');
    }

    public function kitchenAlertedBy()
    {
        return $this->belongsTo(User::class, 'kitchen_alerted_by');
    }

    public function kitchenAlertAcknowledgedBy()
    {
        return $this->belongsTo(User::class, 'kitchen_alert_acknowledged_by');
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
