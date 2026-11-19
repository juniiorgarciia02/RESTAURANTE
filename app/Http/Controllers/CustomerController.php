<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Http\Requests\CustomerRequest;
use Illuminate\Http\Request;

class CustomerController extends Controller
{
    public function index(Request $request)
    {
        $search = $request->query('search');

        $customers = Customer::when($search, function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('full_name', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('document_number', 'like', "%{$search}%");
                });
            })
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return view(
            'customers.index',
            compact('customers', 'search')
        );
    }

    public function create()
    {
        return view('customers.form', ['customer' => new Customer(['active' => true, 'document_type' => 'cedula', 'credit_days' => 30])]);
    }

    public function store(CustomerRequest $request)
    {
        Customer::create(
            $request->validated()
        );

        return redirect()
            ->route('customers.index')
            ->with(
                'success',
                'Cliente creado correctamente'
            );
    }

    public function edit(Customer $customer)
    {
        return view(
            'customers.form',
            compact('customer')
        );
    }

    public function update(
        CustomerRequest $request,
        Customer $customer
    ) {
        $customer->update(
            $request->validated()
        );

        return redirect()
            ->route('customers.index')
            ->with(
                'success',
                'Cliente actualizado'
            );
    }

    public function destroy(Customer $customer)
    {
        // Con facturas o abonos no se puede borrar (rompería el historial fiscal)
        if ($customer->sales()->exists() || $customer->payments()->exists()) {
            $customer->update(['active' => false]);

            return redirect()
                ->route('customers.index')
                ->with('success', 'El cliente tiene facturas registradas; se desactivó en lugar de eliminarse.');
        }

        $customer->delete();

        return redirect()
            ->route('customers.index')
            ->with(
                'success',
                'Cliente eliminado'
            );
    }
}