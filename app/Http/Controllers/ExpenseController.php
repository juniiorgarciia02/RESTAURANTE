<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\CashMovement;
use App\Models\CashSession;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class ExpenseController extends Controller
{
    public function index()
    {
        $expenses = Expense::with('category')->latest()->paginate(15);

        $totalAmount = Expense::whereMonth('expense_date', now()->month)
            ->whereYear('expense_date', now()->year)
            ->sum('amount');

        return view('expenses.index', compact('expenses', 'totalAmount'));
    }

    public function create()
    {
        $categories = ExpenseCategory::where('active', true)->orderBy('name')->get();
        $session = CashSession::openFor(Auth::id());

        return view('expenses.create', compact('categories', 'session'));
    }

    public function store(Request $request)
    {
        $request->merge([
            'supplier_document_number' => preg_replace('/\D/', '', (string) $request->supplier_document_number) ?: null,
            'ncf' => strtoupper(trim((string) $request->ncf)) ?: null,
        ]);

        $data = $request->validate([
            'expense_category_id' => 'required|exists:expense_categories,id',
            'amount' => 'required|numeric|min:0.01',
            'tax' => 'nullable|numeric|min:0|lte:amount',
            'expense_date' => 'nullable|date|before_or_equal:today',
            'description' => 'nullable|string|max:500',
            'supplier_name' => 'nullable|required_with:ncf|string|max:150',
            'supplier_document_number' => ['nullable', 'required_with:ncf', 'regex:/^(\d{9}|\d{11})$/'],
            'ncf' => ['nullable', 'regex:/^(B\d{10}|E\d{12})$/'],
            'expense_type' => 'nullable|in:' . implode(',', array_keys(\App\Support\Dgii::EXPENSE_TYPES)),
            'payment_method' => 'nullable|in:cash,transfer,check,card',
            'itbis_withheld' => 'nullable|numeric|min:0|lte:tax',
            'isr_withheld' => 'nullable|numeric|min:0|lt:amount',
            'isr_withholding_type' => 'nullable|in:' . implode(',', array_keys(\App\Support\Dgii::ISR_WITHHOLDING_TYPES)),
        ], [
            'itbis_withheld.lte' => 'El ITBIS retenido no puede ser mayor que el ITBIS del gasto.',
            'supplier_document_number.regex' => 'El RNC debe tener 9 dígitos (o 11 si es cédula).',
            'supplier_document_number.required_with' => 'Indique el RNC del suplidor del comprobante.',
            'supplier_name.required_with' => 'Indique el nombre del suplidor del comprobante.',
            'ncf.regex' => 'El NCF debe tener el formato B0100000001 o E310000000001.',
        ]);

        \App\Support\FiscalPeriod::assertOpen($data['expense_date'] ?? now()->toDateString(), 'expense_date');

        // Gasto menor (B13): lo emite el propio supermercado (pasajes, parqueos...)
        $b13Type = null;

        if ($request->boolean('issue_b13')) {
            $settings = \App\Models\CompanySetting::current();
            $b13Type = \App\Models\NcfSequence::minorExpenseType($settings);

            if (!$b13Type) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'issue_b13' => 'Con facturación electrónica el comprobante de gastos menores (E43) se emite desde el PSFE: escriba ese número en el campo NCF.',
                ]);
            }

            if (!empty($data['ncf'])) {
                throw \Illuminate\Validation\ValidationException::withMessages(['ncf' => 'Si el supermercado emite el comprobante de gasto menor, deje vacío el NCF.']);
            }

            // En el 606 el gasto menor va a nombre de la propia empresa (verificar con el contador)
            $data['supplier_name'] = $data['supplier_name'] ?? 'GASTOS MENORES';
            $data['supplier_document_number'] = $data['supplier_document_number'] ?? $settings->rnc;
        }

        $data['itbis_withheld'] = round((float) ($data['itbis_withheld'] ?? 0), 2);
        $data['isr_withheld'] = round((float) ($data['isr_withheld'] ?? 0), 2);

        if ($data['isr_withheld'] > 0 && empty($data['isr_withholding_type'])) {
            throw \Illuminate\Validation\ValidationException::withMessages(['isr_withholding_type' => 'Indique el tipo de retención de ISR.']);
        }
        // Lo que sale de caja: total menos lo retenido (lo retenido se paga a la DGII)
        $netPaid = round((float) $data['amount'] - $data['itbis_withheld'] - $data['isr_withheld'], 2);

        $fromCash = $request->boolean('paid_from_cash');

        if ($fromCash && !CashSession::openFor(Auth::id())) {
            return back()->withInput()->with('error', 'Para pagar desde la caja debe tener un turno abierto.');
        }

        $session = null;

        $expense = DB::transaction(function () use ($data, $fromCash, $b13Type, $netPaid, &$session) {
            if ($fromCash) {
                // Turno bloqueado y vuelto a verificar dentro de la transacción
                $session = CashSession::lockOpenFor(Auth::id());

                if (!$session) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['paid_from_cash' => 'Su turno de caja se cerró. Abra un turno para pagar desde la caja.']);
                }

                $session->assertCashAvailable($netPaid);
            }

            if ($b13Type) {
                try {
                    $data['ncf'] = app(\App\Services\NcfService::class)->assignNext($b13Type)['ncf_number'];
                } catch (\RuntimeException $e) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['issue_b13' => $e->getMessage() . ' Registre un rango de ' . $b13Type . ' en Comprobantes.']);
                }
            }

            $expense = Expense::create([
                'itbis_withheld' => $data['itbis_withheld'],
                'isr_withheld' => $data['isr_withheld'],
                'isr_withholding_type' => $data['isr_withheld'] > 0 ? ($data['isr_withholding_type'] ?? null) : null,
                'expense_category_id' => $data['expense_category_id'],
                'cash_session_id' => $session?->id,
                'supplier_name' => $data['supplier_name'] ?? null,
                'supplier_document_number' => $data['supplier_document_number'] ?? null,
                'ncf' => $data['ncf'] ?? null,
                'expense_type' => $data['expense_type'] ?? '02',
                'tax' => $data['tax'] ?? 0,
                'payment_method' => $session ? 'cash' : ($data['payment_method'] ?? 'transfer'),
                'amount' => $data['amount'],
                'expense_date' => $data['expense_date'] ?? now()->toDateString(),
                'description' => $data['description'] ?? null,
                'created_by' => Auth::id(),
            ]);

            if ($session) {
                CashMovement::create([
                    'cash_session_id' => $session->id,
                    'user_id' => Auth::id(),
                    'type' => 'expense',
                    'payment_method' => 'cash',
                    'amount' => $netPaid,
                    'description' => 'Gasto: ' . ($expense->description ?: $expense->category->name),
                    'reference_type' => 'expense',
                    'reference_id' => $expense->id,
                ]);
            }

            return $expense;
        });

        ActivityLog::record(
            'expense.create',
            'Registró gasto de RD$ ' . number_format((float) $expense->amount, 2) . ($session ? ' (pagado de caja)' : ''),
            $expense
        );

        return redirect()->route('expenses.index')->with('success', 'Gasto registrado correctamente.');
    }
}
