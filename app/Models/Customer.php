<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Customer extends Model
{
    use Concerns\NormalizesText;

    protected array $uppercase = ['full_name', 'address', 'notes'];
    protected array $phoneFields = ['phone'];

    public const DOCUMENT_TYPES = [
        'cedula' => 'Cédula',
        'rnc' => 'RNC',
        'pasaporte' => 'Pasaporte',
    ];

    protected $fillable = [
        'full_name',
        'document_type',
        'document_number',
        'phone',
        'email',
        'address',
        'credit_limit',
        'credit_days',
        'wholesale',
        'notes',
        'active',
    ];

    protected $casts = [
        'active' => 'boolean',
        'credit_limit' => 'decimal:2',
        'credit_days' => 'integer',
        'wholesale' => 'boolean',
    ];

    public function sales()
    {
        return $this->hasMany(Sale::class);
    }

    public function payments()
    {
        return $this->hasMany(CustomerPayment::class);
    }

    /** Lo que el cliente debe en total. */
    public function balance(): float
    {
        return (float) $this->sales()->where('status', 'completed')->sum('balance_due');
    }

    public function availableCredit(): float
    {
        return max(0, (float) $this->credit_limit - $this->balance());
    }
}
