<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CreditNote extends Model
{
    public const REFUND_METHODS = [
        'cash' => 'Efectivo',
        'card' => 'Reverso a tarjeta',
        'transfer' => 'Transferencia',
        'account' => 'Abono a la cuenta del cliente',
    ];

    protected $fillable = [
        'number',
        'sale_id',
        'cash_session_id',
        'ncf_sequence_id',
        'ncf_type',
        'ncf_number',
        'ncf_expiration_date',
        'modified_ncf',
        'ecf_status',
        'ecf_track_id',
        'ecf_security_code',
        'ecf_qr_url',
        'ecf_signed_at',
        'ecf_response',
        'ecf_attempts',
        'ecf_last_attempt_at',
        'reason',
        'refund_method',
        'subtotal',
        'tax',
        'total',
        'created_by',
    ];

    protected $casts = [
        'ncf_expiration_date' => 'date',
        'ecf_signed_at' => 'datetime',
        'ecf_response' => 'array',
        'ecf_last_attempt_at' => 'datetime',
        'subtotal' => 'decimal:2',
        'tax' => 'decimal:2',
        'total' => 'decimal:2',
    ];

    public function sale()
    {
        return $this->belongsTo(Sale::class);
    }

    public function items()
    {
        return $this->hasMany(CreditNoteItem::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function getRefundMethodLabelAttribute(): string
    {
        return self::REFUND_METHODS[$this->refund_method] ?? $this->refund_method;
    }

    public function getNcfTypeLabelAttribute(): ?string
    {
        return $this->ncf_type ? (NcfSequence::TYPES[$this->ncf_type] ?? $this->ncf_type) : null;
    }
}
