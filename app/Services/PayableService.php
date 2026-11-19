<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\CashMovement;
use App\Models\CashSession;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\SupplierPaymentAllocation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Pagos a suplidores (cuentas por pagar).
 */
class PayableService
{
    public function pay(Supplier $supplier, array $data, User $user, ?int $purchaseId = null): SupplierPayment
    {
        return DB::transaction(function () use ($supplier, $data, $user, $purchaseId) {

            $amount = round((float) $data['amount'], 2);
            $method = $data['method'];

            if ($amount <= 0) {
                throw ValidationException::withMessages(['amount' => 'El monto debe ser mayor que cero.']);
            }

            $purchases = Purchase::where('supplier_id', $supplier->id)
                ->where('payment_status', '!=', 'paid')
                ->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [$purchaseId ?? 0])
                ->orderBy('due_date')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $balance = round($purchases->sum(fn ($p) => $p->balance), 2);

            if ($amount > $balance + 0.001) {
                throw ValidationException::withMessages([
                    'amount' => 'El pago supera lo que se le debe al suplidor (RD$ ' . number_format($balance, 2) . ').',
                ]);
            }

            $session = null;

            if ($method === 'cash') {
                $session = CashSession::lockOpenFor($user->id);

                if (!$session) {
                    throw ValidationException::withMessages(['method' => 'Para pagar con efectivo de caja debe tener un turno abierto.']);
                }

                $session->assertCashAvailable($amount);
            }

            $payment = SupplierPayment::create([
                'number' => 'TMP-' . Str::random(12),
                'supplier_id' => $supplier->id,
                'cash_session_id' => $session?->id,
                'method' => $method,
                'amount' => $amount,
                'payment_date' => $data['payment_date'] ?? now()->toDateString(),
                'reference' => $data['reference'] ?? null,
                'notes' => $data['notes'] ?? null,
                'created_by' => $user->id,
            ]);

            $payment->update(['number' => 'PAG-' . str_pad((string) $payment->id, 8, '0', STR_PAD_LEFT)]);

            $remaining = $amount;

            foreach ($purchases as $purchase) {
                if ($remaining <= 0) {
                    break;
                }

                $applied = round(min($remaining, $purchase->balance), 2);

                if ($applied <= 0) {
                    continue;
                }

                SupplierPaymentAllocation::create([
                    'supplier_payment_id' => $payment->id,
                    'purchase_id' => $purchase->id,
                    'amount' => $applied,
                ]);

                $paid = round((float) $purchase->paid_amount + $applied, 2);

                $purchase->update([
                    'paid_amount' => $paid,
                    'payment_status' => $paid >= $purchase->net_payable - 0.001 ? 'paid' : 'partial',
                ]);

                $remaining = round($remaining - $applied, 2);
            }

            if ($session) {
                CashMovement::create([
                    'cash_session_id' => $session->id,
                    'user_id' => $user->id,
                    'type' => 'expense',
                    'payment_method' => 'cash',
                    'amount' => $amount,
                    'description' => 'Pago ' . $payment->number . ' a ' . $supplier->name,
                    'reference_type' => 'supplier_payment',
                    'reference_id' => $payment->id,
                ]);
            }

            ActivityLog::record(
                'payable.payment',
                'Registró el pago ' . $payment->number . ' a ' . $supplier->name . ' por RD$ ' . number_format($amount, 2),
                $payment
            );

            return $payment->load('allocations.purchase');
        });
    }
}
