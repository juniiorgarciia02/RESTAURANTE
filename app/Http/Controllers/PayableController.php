<?php

namespace App\Http\Controllers;

use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Services\PayableService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Cuentas por pagar a suplidores.
 */
class PayableController extends Controller
{
    public function index()
    {
        $suppliers = Supplier::query()
            ->whereHas('purchases', fn ($q) => $q->where('payment_status', '!=', 'paid'))
            ->withSum(['purchases as owed_pending' => fn ($q) => $q->where('payment_status', '!=', 'paid')], \Illuminate\Support\Facades\DB::raw(Purchase::OWED_SQL))
            ->withMin(['purchases as oldest_due' => fn ($q) => $q->where('payment_status', '!=', 'paid')], 'due_date')
            ->orderBy('name')
            ->get()
            ->each(fn ($s) => $s->balance_amount = round((float) $s->owed_pending, 2))
            ->sortByDesc('balance_amount')
            ->values();

        $pending = Purchase::where('payment_status', '!=', 'paid');

        $owed = \Illuminate\Support\Facades\DB::raw(Purchase::OWED_SQL);

        $totals = [
            'balance' => (float) (clone $pending)->sum($owed),
            'overdue' => (float) (clone $pending)->whereDate('due_date', '<', today())->sum($owed),
            'week' => (float) (clone $pending)->whereBetween('due_date', [today()->toDateString(), today()->addDays(7)->toDateString()])->sum($owed),
        ];

        return view('payables.index', compact('suppliers', 'totals'));
    }

    public function show(Supplier $supplier)
    {
        $pending = Purchase::where('supplier_id', $supplier->id)
            ->where('payment_status', '!=', 'paid')
            ->orderBy('due_date')
            ->get();

        $payments = SupplierPayment::with('allocations.purchase', 'user')
            ->where('supplier_id', $supplier->id)
            ->latest()
            ->limit(30)
            ->get();

        return view('payables.show', [
            'supplier' => $supplier,
            'pending' => $pending,
            'payments' => $payments,
            'balance' => round($pending->sum(fn ($p) => $p->balance), 2),
        ]);
    }

    public function store(Request $request, Supplier $supplier, PayableService $service)
    {
        $data = $request->validate([
            'amount' => 'required|numeric|min:0.01',
            'method' => 'required|in:' . implode(',', array_keys(SupplierPayment::METHODS)),
            'payment_date' => 'required|date|before_or_equal:today',
            'reference' => 'nullable|string|max:50',
            'notes' => 'nullable|string|max:500',
            'purchase_id' => 'nullable|integer',
        ]);

        try {
            $payment = $service->pay($supplier, $data, Auth::user(), $data['purchase_id'] ?? null);
        } catch (ValidationException $e) {
            return back()->withInput()->with('error', collect($e->errors())->flatten()->first());
        }

        return redirect()->route('payables.show', $supplier)->with('success', 'Pago ' . $payment->number . ' registrado.');
    }
}
