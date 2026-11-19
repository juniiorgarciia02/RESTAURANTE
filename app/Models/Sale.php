<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Sale extends Model
{
    public const PAYMENT_METHODS = [
        'cash' => 'Efectivo',
        'card' => 'Tarjeta',
        'transfer' => 'Transferencia',
        'check' => 'Cheque',
        'credit' => 'Crédito',
    ];

    protected $fillable = [
        'invoice_number',
        'cash_session_id',
        'cash_register_id',
        'customer_id',
        'customer_name',
        'customer_document_type',
        'customer_document_number',
        'ncf_sequence_id',
        'ncf_type',
        'ncf_number',
        'ncf_expiration_date',
        'ecf_status',
        'ecf_track_id',
        'ecf_security_code',
        'ecf_qr_url',
        'ecf_signed_at',
        'ecf_response',
        'ecf_attempts',
        'ecf_last_attempt_at',
        'subtotal',
        'discount',
        'tax',
        'total',
        'amount_received',
        'change_amount',
        'balance_due',
        'due_date',
        'status',
        'voided_at',
        'voided_by',
        'void_reason',
        'void_type',
        'created_by',
        'order_id',
        'waiter_id',
        'service_charge',
    ];

    protected $casts = [
        'ncf_expiration_date' => 'date',
        'ecf_signed_at' => 'datetime',
        'ecf_response' => 'array',
        'ecf_last_attempt_at' => 'datetime',
        'voided_at' => 'datetime',
        'subtotal' => 'decimal:2',
        'discount' => 'decimal:2',
        'tax' => 'decimal:2',
        'total' => 'decimal:2',
        'amount_received' => 'decimal:2',
        'change_amount' => 'decimal:2',
        'balance_due' => 'decimal:2',
        'due_date' => 'date',
        'service_charge' => 'decimal:2',
    ];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function waiter()
    {
        return $this->belongsTo(User::class, 'waiter_id');
    }

    public function creditNotes()
    {
        return $this->hasMany(CreditNote::class);
    }

    public function paymentAllocations()
    {
        return $this->hasMany(CustomerPaymentAllocation::class);
    }

    public function getReturnedTotalAttribute(): float
    {
        return (float) $this->creditNotes->sum('total');
    }

    /** Hay algo que todavía se puede devolver. */
    public function getIsReturnableAttribute(): bool
    {
        return $this->status === 'completed' && $this->returned_total < (float) $this->total - 0.001;
    }

    public function items()
    {
        return $this->hasMany(SaleItem::class);
    }

    public function payments()
    {
        return $this->hasMany(SalePayment::class);
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function cashRegister()
    {
        return $this->belongsTo(CashRegister::class);
    }

    public function cashSession()
    {
        return $this->belongsTo(CashSession::class);
    }

    public function ncfSequence()
    {
        return $this->belongsTo(NcfSequence::class);
    }

    public function cashier()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function voidedByUser()
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function getNcfTypeLabelAttribute(): ?string
    {
        return $this->ncf_type ? (NcfSequence::TYPES[$this->ncf_type] ?? $this->ncf_type) : null;
    }

    public function getIsVoidedAttribute(): bool
    {
        return $this->status === 'voided';
    }

    /**
     * Lo que ahorró el cliente: en líneas con oferta o precio por mayor, la
     * diferencia contra el precio normal (ya incluye su descuento); en las
     * demás, el descuento aplicado.
     */
    public function getTotalSavingsAttribute(): float
    {
        return round((float) $this->items->sum(fn ($i) => in_array($i->price_source, ['promo', 'wholesale'], true)
            ? (float) $i->savings
            : (float) $i->discount), 2);
    }

    /**
     * Desglose de ITBIS por tasa: [tasa => ['base' => x, 'tax' => y]].
     */
    public function taxBreakdown(): array
    {
        return $this->items
            ->groupBy(fn ($item) => (string) (float) $item->tax_rate)
            ->map(fn ($items) => [
                'base' => round($items->sum('subtotal'), 2),
                'tax' => round($items->sum('tax'), 2),
            ])
            ->sortKeysDesc()
            ->all();
    }

    public function getPaymentSummaryAttribute(): string
    {
        return $this->payments
            ->map(fn ($p) => self::PAYMENT_METHODS[$p->method] ?? $p->method)
            ->unique()
            ->implode(' + ');
    }
}
