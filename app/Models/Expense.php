<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Expense extends Model
{
    protected $fillable = [
        'expense_category_id',
        'cash_session_id',
        'supplier_name',
        'supplier_document_number',
        'ncf',
        'expense_type',
        'amount',
        'tax',
        'payment_method',
        'description',
        'expense_date',
        'created_by',
        'itbis_withheld',
        'isr_withheld',
        'isr_withholding_type',
    ];

    protected $casts = [
        'expense_date' => 'date',
        'amount' => 'decimal:2',
        'tax' => 'decimal:2',
    ];

    public function category()
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
