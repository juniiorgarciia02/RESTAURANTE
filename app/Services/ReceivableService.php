<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\CashMovement;
use App\Models\CashSession;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\CustomerPaymentAllocation;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Cobros a clientes por ventas a crédito.
 */
class ReceivableService
{
    /**
     * Registra un abono. Si se indica $saleId se aplica primero a esa
     * factura; el resto (o todo) va a las facturas más antiguas.
     */
    public function receive(Customer $customer, array $data, User $user, ?int $saleId = null): CustomerPayment
    {
        return DB::transaction(function () use ($customer, $data, $user, $saleId) {

            $customer = Customer::whereKey($customer->id)->lockForUpdate()->firstOrFail();
            $amount = round((float) $data['amount'], 2);
            $method = $data['method'];

            if ($amount <= 0) {
                throw ValidationException::withMessages(['amount' => 'El monto debe ser mayor que cero.']);
            }

            $sales = Sale::where('customer_id', $customer->id)
                ->where('status', 'completed')
                ->where('balance_due', '>', 0)
                ->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [$saleId ?? 0])
                ->orderBy('due_date')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $balance = round((float) $sales->sum('balance_due'), 2);

            if ($amount > $balance + 0.001) {
                throw ValidationException::withMessages([
                    'amount' => 'El abono supera lo que debe el cliente (RD$ ' . number_format($balance, 2) . ').',
                ]);
            }

            $session = CashSession::lockOpenFor($user->id);

            if ($method === 'cash' && !$session) {
                throw ValidationException::withMessages(['method' => 'Para recibir efectivo debe tener un turno de caja abierto.']);
            }

            $payment = CustomerPayment::create([
                'number' => 'TMP-' . Str::random(12),
                'customer_id' => $customer->id,
                'cash_session_id' => $session?->id,
                'method' => $method,
                'amount' => $amount,
                'reference' => $data['reference'] ?? null,
                'notes' => $data['notes'] ?? null,
                'created_by' => $user->id,
            ]);

            $payment->update(['number' => 'REC-' . str_pad((string) $payment->id, 8, '0', STR_PAD_LEFT)]);

            $remaining = $amount;

            foreach ($sales as $sale) {
                if ($remaining <= 0) {
                    break;
                }

                $applied = round(min($remaining, (float) $sale->balance_due), 2);

                CustomerPaymentAllocation::create([
                    'customer_payment_id' => $payment->id,
                    'sale_id' => $sale->id,
                    'amount' => $applied,
                ]);

                $sale->update(['balance_due' => round((float) $sale->balance_due - $applied, 2)]);
                $remaining = round($remaining - $applied, 2);
            }

            if ($session) {
                CashMovement::create([
                    'cash_session_id' => $session->id,
                    'user_id' => $user->id,
                    'type' => 'income',
                    'payment_method' => $method,
                    'amount' => $amount,
                    'description' => 'Abono ' . $payment->number . ' de ' . $customer->full_name,
                    'reference_type' => 'customer_payment',
                    'reference_id' => $payment->id,
                ]);
            }

            ActivityLog::record(
                'receivable.payment',
                'Recibió abono ' . $payment->number . ' de ' . $customer->full_name . ' por RD$ ' . number_format($amount, 2),
                $payment
            );

            return $payment->load('allocations.sale');
        });
    }
}
