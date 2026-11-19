<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\CashRegister;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Administración de cajas físicas (Caja 1, Caja 2, Express...).
 */
class CashRegisterController extends Controller
{
    public function index()
    {
        $registers = CashRegister::with('openSession.user')
            ->withCount('sessions')
            ->orderBy('code')
            ->get();

        return view('cash-registers.index', compact('registers'));
    }

    public function create()
    {
        return view('cash-registers.form', ['register' => new CashRegister(['active' => true])]);
    }

    public function store(Request $request)
    {
        $register = CashRegister::create($this->validated($request));

        ActivityLog::record('cash-register.create', 'Creó la caja ' . $register->code . ' - ' . $register->name, $register);

        return redirect()->route('cash-registers.index')->with('success', 'Caja creada correctamente.');
    }

    public function edit(CashRegister $cashRegister)
    {
        return view('cash-registers.form', ['register' => $cashRegister]);
    }

    public function update(Request $request, CashRegister $cashRegister)
    {
        $data = $this->validated($request, $cashRegister);

        if (!$data['active'] && $cashRegister->openSession()->exists()) {
            return back()->withInput()->with('error', 'No puede desactivar una caja con un turno abierto.');
        }

        $cashRegister->update($data);

        return redirect()->route('cash-registers.index')->with('success', 'Caja actualizada.');
    }

    public function destroy(CashRegister $cashRegister)
    {
        if ($cashRegister->sessions()->exists()) {
            return back()->with('error', 'La caja tiene turnos registrados; desactívela en lugar de eliminarla.');
        }

        $cashRegister->delete();

        return back()->with('success', 'Caja eliminada.');
    }

    private function validated(Request $request, ?CashRegister $register = null): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'code' => ['required', 'string', 'max:10', 'alpha_dash', Rule::unique('cash_registers', 'code')->ignore($register?->id)],
            'location' => 'nullable|string|max:150',
        ], [
            'code.unique' => 'Ya existe una caja con ese código.',
        ]);

        $data['code'] = strtoupper($data['code']);
        $data['active'] = $request->boolean('active');

        return $data;
    }
}
