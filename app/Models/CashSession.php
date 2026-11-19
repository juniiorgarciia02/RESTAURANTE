<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Turno de caja: un cajero abre una caja física, vende y la cierra con arqueo.
 */
class CashSession extends Model
{
    protected $fillable = [
        'cash_register_id',
        'opened_by',
        'closed_by',
        'opening_balance',
        'expected_cash',
        'counted_cash',
        'difference',
        'status',
        'opened_at',
        'closed_at',
        'closing_notes',
    ];

    protected $casts = [
        'opened_at' => 'datetime',
        'closed_at' => 'datetime',
        'opening_balance' => 'decimal:2',
        'expected_cash' => 'decimal:2',
        'counted_cash' => 'decimal:2',
        'difference' => 'decimal:2',
    ];

    public function cashRegister()
    {
        return $this->belongsTo(CashRegister::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    public function closedByUser()
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function movements()
    {
        return $this->hasMany(CashMovement::class);
    }

    public function sales()
    {
        return $this->hasMany(Sale::class);
    }

    /**
     * Turno abierto del usuario indicado (un cajero solo puede tener uno).
     */
    public static function openFor(?int $userId): ?self
    {
        if (!$userId) {
            return null;
        }

        return static::where('opened_by', $userId)
            ->where('status', 'open')
            ->with('cashRegister')
            ->first();
    }

    /**
     * Bloquea el turno (debe llamarse dentro de una transacción) y lo
     * devuelve solo si sigue abierto. Así un gasto, abono o anulación no
     * puede caer en un turno que otro usuario está cerrando en ese momento:
     * el cierre también bloquea la fila, uno espera al otro.
     */
    public static function lockOpen(?int $sessionId): ?self
    {
        if (!$sessionId) {
            return null;
        }

        $session = static::whereKey($sessionId)->lockForUpdate()->first();

        return $session && $session->status === 'open' ? $session : null;
    }

    /** Igual que openFor(), pero bloqueando el turno (dentro de una transacción). */
    public static function lockOpenFor(?int $userId): ?self
    {
        return static::lockOpen(static::openFor($userId)?->id);
    }

    /**
     * Verifica que haya efectivo suficiente en la gaveta para una salida.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function assertCashAvailable(float $amount, string $field = 'amount'): void
    {
        $available = $this->summary()['expected_cash'];

        if ($amount > $available + 0.001) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                $field => 'No hay suficiente efectivo en la caja (RD$ ' . number_format($available, 2) . ' disponibles).',
            ]);
        }
    }

    /**
     * Detalle para el cierre impreso: desglose de movimientos por origen y
     * rangos de NCF usados en el turno.
     */
    public function closingReport(): array
    {
        $movements = $this->movements()->get();

        $sum = fn (string $type, array $refs, ?string $method = null) => (float) $movements
            ->where('type', $type)
            ->whereIn('reference_type', $refs)
            ->when($method, fn ($c) => $c->where('payment_method', $method))
            ->sum('amount');

        $salesByMethod = $movements->where('type', 'income')->where('reference_type', 'sale')
            ->groupBy('payment_method')->map(fn ($m) => (float) $m->sum('amount'));

        $voided = $this->sales()->where('status', 'voided');

        $ncfRanges = $this->sales()
            ->whereNotNull('ncf_number')
            ->selectRaw('ncf_type, MIN(ncf_number) as first, MAX(ncf_number) as last, COUNT(*) as count')
            ->groupBy('ncf_type')
            ->get();

        $creditNotes = CreditNote::where('cash_session_id', $this->id);

        return [
            'sales_by_method' => $salesByMethod,
            'voided_count' => (clone $voided)->count(),
            'voided_total' => (float) (clone $voided)->sum('total'),
            'voids_out' => $sum('expense', ['sale_void']),
            'returns_count' => (clone $creditNotes)->count(),
            'returns_total' => (float) (clone $creditNotes)->sum('total'),
            'returns_cash' => $sum('expense', ['credit_note'], 'cash'),
            'customer_payments' => $sum('income', ['customer_payment']),
            'customer_payments_cash' => $sum('income', ['customer_payment'], 'cash'),
            'cash_in' => $sum('income', ['cash_in']),
            'cash_out' => $sum('expense', ['cash_out']),
            'expenses' => $sum('expense', ['expense']),
            'supplier_payments' => $sum('expense', ['supplier_payment']),
            'ncf_ranges' => $ncfRanges,
        ];
    }

    /**
     * Resumen del turno: totales por método de pago y efectivo esperado.
     */
    public function summary(): array
    {
        $byMethod = $this->movements()
            ->selectRaw("payment_method, SUM(CASE WHEN type = 'income' THEN amount ELSE -amount END) as total")
            ->groupBy('payment_method')
            ->pluck('total', 'payment_method')
            ->map(fn ($v) => (float) $v);

        $cashIn = (float) $this->movements()->where('type', 'income')->where('payment_method', 'cash')->sum('amount');
        $cashOut = (float) $this->movements()->where('type', 'expense')->where('payment_method', 'cash')->sum('amount');

        $salesQuery = $this->sales()->where('status', 'completed');

        return [
            'by_method' => $byMethod,
            'cash_in' => $cashIn,
            'cash_out' => $cashOut,
            'expected_cash' => round((float) $this->opening_balance + $cashIn - $cashOut, 2),
            'sales_count' => (clone $salesQuery)->count(),
            'sales_total' => (float) (clone $salesQuery)->sum('total'),
            'tax_total' => (float) (clone $salesQuery)->sum('tax'),
            'voided_count' => $this->sales()->where('status', 'voided')->count(),
        ];
    }
}
