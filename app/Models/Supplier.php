<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Supplier extends Model
{
    use Concerns\NormalizesText;

    protected array $uppercase = ['name', 'contact_name', 'address', 'notes'];
    protected array $phoneFields = ['phone'];

    protected $fillable = [
        'name',
        'document_type',
        'document_number',
        'contact_name',
        'phone',
        'email',
        'address',
        'credit_days',
        'notes',
        'active',
    ];

    protected $casts = [
        'active' => 'boolean',
        'credit_days' => 'integer',
    ];

    public function purchases()
    {
        return $this->hasMany(Purchase::class);
    }

    public function payments()
    {
        return $this->hasMany(SupplierPayment::class);
    }

    /** Lo que se le debe al suplidor. */
    public function balance(): float
    {
        return round((float) $this->purchases()
            ->where('payment_status', '!=', 'paid')
            ->sum(\Illuminate\Support\Facades\DB::raw(Purchase::OWED_SQL)), 2);
    }
}
