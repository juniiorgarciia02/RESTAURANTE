<?php

namespace App\Http\Controllers;

use App\Models\Supplier;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SupplierController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->query('search'));

        $suppliers = Supplier::withCount('purchases')
            ->withSum(['purchases as pending_balance' => fn ($q) => $q->where('payment_status', '!=', 'paid')], \Illuminate\Support\Facades\DB::raw(\App\Models\Purchase::OWED_SQL))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%{$search}%")
                ->orWhere('document_number', 'like', "%{$search}%")))
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return view('suppliers.index', compact('suppliers', 'search'));
    }

    public function create()
    {
        return view('suppliers.form', ['supplier' => new Supplier(['active' => true, 'document_type' => 'rnc'])]);
    }

    public function store(Request $request)
    {
        Supplier::create($this->validated($request));

        return redirect()->route('suppliers.index')->with('success', 'Suplidor creado.');
    }

    public function edit(Supplier $supplier)
    {
        return view('suppliers.form', compact('supplier'));
    }

    public function update(Request $request, Supplier $supplier)
    {
        $supplier->update($this->validated($request, $supplier));

        return redirect()->route('suppliers.index')->with('success', 'Suplidor actualizado.');
    }

    public function destroy(Supplier $supplier)
    {
        if ($supplier->purchases()->exists()) {
            $supplier->update(['active' => false]);

            return back()->with('success', 'El suplidor tiene compras registradas; se desactivó.');
        }

        $supplier->delete();

        return back()->with('success', 'Suplidor eliminado.');
    }

    private function validated(Request $request, ?Supplier $supplier = null): array
    {
        $request->merge([
            'document_number' => preg_replace('/\D/', '', (string) $request->document_number) ?: null,
        ]);

        $data = $request->validate([
            'name' => 'required|string|max:150',
            'document_type' => 'required|in:rnc,cedula',
            'document_number' => [
                'nullable',
                Rule::unique('suppliers', 'document_number')->ignore($supplier?->id),
                function ($attribute, $value, $fail) use ($request) {
                    $expected = $request->document_type === 'cedula' ? 11 : 9;
                    if ($value && strlen($value) !== $expected) {
                        $fail($request->document_type === 'cedula' ? 'La cédula debe tener 11 dígitos.' : 'El RNC debe tener 9 dígitos.');
                    }
                },
            ],
            'contact_name' => 'nullable|string|max:150',
            'phone' => ['nullable', 'string', 'max:20', new \App\Rules\DominicanPhone()],
            'email' => 'nullable|email|max:150',
            'address' => 'nullable|string|max:500',
            'credit_days' => 'nullable|integer|min:0|max:365',
            'notes' => 'nullable|string|max:1000',
        ], [
            'document_number.unique' => 'Ya existe un suplidor con ese RNC/cédula.',
        ]);

        $data['credit_days'] = $data['credit_days'] ?? 0;
        $data['active'] = $request->boolean('active');

        return $data;
    }
}
