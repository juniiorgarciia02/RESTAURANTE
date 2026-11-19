<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Purchase extends Model
{
    protected $fillable = [
        'number',
        'supplier_id',
        'supplier_invoice',
        'supplier_ncf',
        'expense_type',
        'payment_method',
        'purchase_date',
        'due_date',
        'subtotal',
        'tax',
        'total',
        'paid_amount',
        'payment_status',
        'notes',
        'created_by',
        'ncf_sequence_id',
        'ncf_issued_by_us',
        'itbis_withheld',
        'isr_withheld',
        'isr_withholding_type',
    ];

    protected $casts = [
        'purchase_date' => 'date',
        'due_date' => 'date',
        'subtotal' => 'decimal:2',
        'tax' => 'decimal:2',
        'total' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'itbis_withheld' => 'decimal:2',
        'isr_withheld' => 'decimal:2',
        'ncf_issued_by_us' => 'boolean',
    ];

    /**
     * Lo que se le debe al suplidor: el total menos las retenciones (que se
     * pagan a la DGII, no al suplidor) menos lo ya pagado. Para consultas SQL.
     */
    public const OWED_SQL = 'total - itbis_withheld - isr_withheld - paid_amount';

    /** Lo que se le paga al suplidor (total menos retenciones). */
    public function getNetPayableAttribute(): float
    {
        return round((float) $this->total - (float) $this->itbis_withheld - (float) $this->isr_withheld, 2);
    }

    public function items()
    {
        return $this->hasMany(PurchaseItem::class);
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function paymentAllocations()
    {
        return $this->hasMany(SupplierPaymentAllocation::class);
    }

    public function getBalanceAttribute(): float
    {
        return max(0, round($this->net_payable - (float) $this->paid_amount, 2));
    }
}
