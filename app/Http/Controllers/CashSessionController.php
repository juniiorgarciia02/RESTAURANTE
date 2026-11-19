<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\CashSession;
use App\Models\Sale;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Turnos de caja: apertura, arqueo y cierre.
 */
class CashSessionController extends Controller
{
    /**
     * Mi turno: si el usuario tiene uno abierto, muestra el resumen y el
     * formulario de cierre; si no, las cajas disponibles para abrir.
     */
    public function current()
    {
        $session = CashSession::openFor(Auth::id());

        if ($session) {
            $summary = $session->summary();

            return view('cash-sessions.current', compact('session', 'summary'));
        }

        $registers = CashRegister::where('active', true)
            ->with('openSession.user')
            ->orderBy('code')
            ->get();

        return view('cash-sessions.open', compact('registers'));
    }

    public function open(Request $request)
    {
        $data = $request->validate([
            'cash_register_id' => 'required|exists:cash_registers,id',
            'opening_balance' => 'required|numeric|min:0',
        ]);

        $session = DB::transaction(function () use ($data) {
            // Bloquea al usuario: dos clics/pestañas no pueden abrirle dos turnos en cajas distintas
            \App\Models\User::whereKey(Auth::id())->lockForUpdate()->first();

            $register = CashRegister::whereKey($data['cash_register_id'])->lockForUpdate()->first();

            if (!$register->active) {
                return 'La caja seleccionada está desactivada.';
            }

            if (CashSession::where('cash_register_id', $register->id)->where('status', 'open')->exists()) {
                return 'Esa caja ya tiene un turno abierto por otro usuario.';
            }

            if (CashSession::where('opened_by', Auth::id())->where('status', 'open')->exists()) {
                return 'Usted ya tiene un turno abierto en otra caja.';
            }

            return CashSession::create([
                'cash_register_id' => $register->id,
                'opened_by' => Auth::id(),
                'opening_balance' => $data['opening_balance'],
                'status' => 'open',
                'opened_at' => now(),
            ]);
        });

        if (is_string($session)) {
            return back()->with('error', $session);
        }

        ActivityLog::record(
            'cash.open',
            'Abrió turno #' . $session->id . ' en ' . $session->cashRegister->name
                . ' con fondo RD$ ' . number_format((float) $session->opening_balance, 2),
            $session
        );

        return redirect()->route('pos.index')->with('success', 'Turno abierto. ¡Buenas ventas!');
    }

    /**
     * Retiro o entrada manual de efectivo durante el turno
     * (ej. retiro parcial para la bóveda, cambio adicional).
     */
    public function movement(Request $request, CashSession $cashSession)
    {
        $this->authorizeSession($cashSession);

        $data = $request->validate([
            'type' => 'required|in:income,expense',
            'amount' => 'required|numeric|min:0.01',
            'description' => 'required|string|max:200',
        ]);

        try {
            DB::transaction(function () use ($cashSession, $data) {
                $session = CashSession::lockOpen($cashSession->id);

                if (!$session) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['amount' => 'El turno ya está cerrado.']);
                }

                if ($data['type'] === 'expense') {
                    $session->assertCashAvailable((float) $data['amount']);
                }

                CashMovement::create([
                    'cash_session_id' => $session->id,
                    'user_id' => Auth::id(),
                    'type' => $data['type'],
                    'payment_method' => 'cash',
                    'amount' => $data['amount'],
                    'description' => $data['description'],
                    'reference_type' => $data['type'] === 'expense' ? 'cash_out' : 'cash_in',
                ]);
            });
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        ActivityLog::record(
            $data['type'] === 'expense' ? 'cash.out' : 'cash.in',
            ($data['type'] === 'expense' ? 'Retiro' : 'Entrada') . ' de efectivo RD$ ' . number_format((float) $data['amount'], 2)
                . ' en turno #' . $cashSession->id . ': ' . $data['description'],
            $cashSession
        );

        return back()->with('success', 'Movimiento registrado.');
    }

    public function close(Request $request, CashSession $cashSession)
    {
        $this->authorizeSession($cashSession);

        $data = $request->validate([
            'counted_cash' => 'required|numeric|min:0',
            'closing_notes' => 'nullable|string|max:500',
        ]);

        $result = DB::transaction(function () use ($cashSession, $data) {
            $session = CashSession::whereKey($cashSession->id)->lockForUpdate()->first();

            if ($session->status !== 'open') {
                return null;
            }

            $expected = $session->summary()['expected_cash'];
            $counted = round((float) $data['counted_cash'], 2);

            $session->update([
                'expected_cash' => $expected,
                'counted_cash' => $counted,
                'difference' => round($counted - $expected, 2),
                'status' => 'closed',
                'closed_by' => Auth::id(),
                'closed_at' => now(),
                'closing_notes' => $data['closing_notes'] ?? null,
            ]);

            return $session;
        });

        if (!$result) {
            return back()->with('error', 'El turno ya estaba cerrado.');
        }

        ActivityLog::record(
            'cash.close',
            'Cerró turno #' . $result->id . ' (esperado RD$ ' . number_format((float) $result->expected_cash, 2)
                . ', contado RD$ ' . number_format((float) $result->counted_cash, 2)
                . ', diferencia RD$ ' . number_format((float) $result->difference, 2) . ')',
            $result
        );

        return redirect()
            ->route('cash-sessions.show', $result)
            ->with('success', 'Turno cerrado correctamente.')
            ->with('print', route('cash-sessions.print', $result));
    }

    public function history(Request $request)
    {
        $sessions = CashSession::with(['cashRegister', 'user', 'closedByUser'])
            ->when($request->filled('cash_register_id'), fn ($q) => $q->where('cash_register_id', $request->cash_register_id))
            ->when(!Auth::user()->can('cash.supervise'), fn ($q) => $q->where('opened_by', Auth::id()))
            ->latest('opened_at')
            ->paginate(20)
            ->withQueryString();

        $registers = CashRegister::orderBy('code')->get();

        return view('cash-sessions.history', compact('sessions', 'registers'));
    }

    public function show(CashSession $cashSession)
    {
        $this->authorizeSession($cashSession);

        $cashSession->load(['cashRegister', 'user', 'closedByUser']);

        $summary = $cashSession->summary();

        $movements = $cashSession->movements()->with('user')->latest()->get();

        $sales = Sale::where('cash_session_id', $cashSession->id)->latest()->get();

        return view('cash-sessions.show', [
            'session' => $cashSession,
            'summary' => $summary,
            'movements' => $movements,
            'sales' => $sales,
        ]);
    }

    /**
     * Cierre de caja en formato ticket (también sirve como corte parcial X
     * mientras el turno está abierto).
     */
    public function print(CashSession $cashSession)
    {
        $this->authorizeSession($cashSession);

        $cashSession->load(['cashRegister', 'user', 'closedByUser']);

        return view('cash-sessions.print', [
            'session' => $cashSession,
            'summary' => $cashSession->summary(),
            'report' => $cashSession->closingReport(),
            'companySetting' => \App\Models\CompanySetting::current(),
        ]);
    }

    /**
     * Un cajero solo ve/opera sus propios turnos; un supervisor, todos.
     */
    private function authorizeSession(CashSession $session): void
    {
        abort_unless(
            (int) $session->opened_by === (int) Auth::id() ||Auth::user()->can('cash.supervise'),
            403
        );
    }
}
