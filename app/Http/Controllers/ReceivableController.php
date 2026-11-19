<?php

namespace App\Http\Controllers;

use App\Models\CompanySetting;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\Sale;
use App\Services\ReceivableService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Cuentas por cobrar (ventas a crédito).
 */
class ReceivableController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->query('search'));

        $customers = Customer::query()
            ->select('customers.*')
            ->withSum(['sales as balance' => fn ($q) => $q->where('status', 'completed')], 'balance_due')
            ->withMin(['sales as oldest_due' => fn ($q) => $q->where('status', 'completed')->where('balance_due', '>', 0)], 'due_date')
            ->whereHas('sales', fn ($q) => $q->where('status', 'completed')->where('balance_due', '>', 0))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('full_name', 'like', "%{$search}%")
                ->orWhere('document_number', 'like', "%{$search}%")))
            ->orderByDesc('balance')
            ->paginate(25)
            ->withQueryString();

        $totals = [
            'balance' => (float) Sale::where('status', 'completed')->sum('balance_due'),
            'overdue' => (float) Sale::where('status', 'completed')->where('balance_due', '>', 0)->whereDate('due_date', '<', today())->sum('balance_due'),
        ];

        return view('receivables.index', compact('customers', 'totals', 'search'));
    }

    public function show(Customer $customer)
    {
        $pending = Sale::where('customer_id', $customer->id)
            ->where('status', 'completed')
            ->where('balance_due', '>', 0)
            ->orderBy('due_date')
            ->get();

        $payments = CustomerPayment::with('allocations.sale', 'user')
            ->where('customer_id', $customer->id)
            ->latest()
            ->limit(30)
            ->get();

        return view('receivables.show', [
            'customer' => $customer,
            'pending' => $pending,
            'payments' => $payments,
            'balance' => round((float) $pending->sum('balance_due'), 2),
        ]);
    }

    public function store(Request $request, Customer $customer, ReceivableService $service)
    {
        $data = $request->validate([
            'amount' => 'required|numeric|min:0.01',
            'method' => 'required|in:' . implode(',', array_keys(CustomerPayment::METHODS)),
            'reference' => 'nullable|string|max:50',
            'notes' => 'nullable|string|max:500',
            'sale_id' => 'nullable|integer',
        ]);

        try {
            $payment = $service->receive($customer, $data, Auth::user(), $data['sale_id'] ?? null);
        } catch (ValidationException $e) {
            return back()->withInput()->with('error', collect($e->errors())->flatten()->first());
        }

        return redirect()
            ->route('receivables.show', $customer)
            ->with('success', 'Abono ' . $payment->number . ' registrado.')
            ->with('print', route('receivables.receipt', $payment));
    }

    public function receipt(CustomerPayment $payment)
    {
        $payment->load(['customer', 'allocations.sale', 'user']);

        return view('receivables.receipt', [
            'payment' => $payment,
            'companySetting' => CompanySetting::current(),
            'balance' => $payment->customer->balance(),
        ]);
    }
}
