<?php

namespace App\Http\Controllers;

use App\Models\CashRegister;
use App\Models\CompanySetting;
use App\Models\Sale;
use App\Services\SaleService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class SaleController extends Controller
{
    public function index(Request $request)
    {
        $from = $this->date($request->query('from')) ?? now()->toDateString();
        $to = $this->date($request->query('to')) ?? $from;
        $search = trim((string) $request->query('search'));

        $query = Sale::with(['cashRegister', 'cashier', 'payments'])
            ->whereDate('created_at', '>=', $from)
            ->whereDate('created_at', '<=', $to)
            ->when($request->filled('cash_register_id'), fn ($q) => $q->where('cash_register_id', $request->cash_register_id))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($q) use ($search) {
                    $q->where('invoice_number', 'like', "%{$search}%")
                        ->orWhere('ncf_number', 'like', "%{$search}%")
                        ->orWhere('customer_name', 'like', "%{$search}%")
                        ->orWhere('customer_document_number', 'like', "%{$search}%");
                });
            });

        $completed = (clone $query)->where('status', 'completed');

        $stats = [
            'count' => (clone $completed)->count(),
            'total' => (float) (clone $completed)->sum('total'),
            'tax' => (float) (clone $completed)->sum('tax'),
            'voided' => (clone $query)->where('status', 'voided')->count(),
        ];

        $sales = $query->latest()->paginate(25)->withQueryString();
        $registers = CashRegister::orderBy('code')->get();

        return view('sales.index', compact('sales', 'stats', 'from', 'to', 'search', 'registers'));
    }

    public function show(Sale $sale)
    {
        $sale->load(['items', 'payments', 'cashRegister', 'cashier', 'voidedByUser', 'customer', 'creditNotes']);

        return view('sales.show', compact('sale'));
    }

    /**
     * Quien solo puede vender (cajero) ve únicamente los recibos de sus
     * ventas o de su turno; el listado completo requiere sales.view.
     */
    private function authorizeReceipt(Sale $sale): void
    {
        $user = Auth::user();

        abort_unless(
            $user->can('sales.view')
                || (int) $sale->created_by === (int) $user->id
                || (int) $sale->cashSession?->opened_by === (int) $user->id,
            403
        );
    }

    public function receipt(Sale $sale, \App\Services\Ecf\EcfService $ecf)
    {
        $this->authorizeReceipt($sale);

        // El e-CF debe imprimirse con su código de seguridad y QR: si aún no
        // fue aceptado se intenta en este momento (en contingencia, imprime igual).
        if (in_array($sale->ecf_status, ['pending', 'contingency', 'sent'], true)) {
            $ecf->process($sale, wait: true);
        }

        $sale->load(['items', 'payments', 'cashRegister', 'cashier']);
        $companySetting = CompanySetting::current();

        return view('sales.receipt', compact('sale', 'companySetting'));
    }

    public function receiptPdf(Sale $sale)
    {
        $this->authorizeReceipt($sale);

        $sale->load(['items', 'payments', 'cashRegister', 'cashier']);
        $companySetting = CompanySetting::current();

        return Pdf::loadView('sales.receipt-pdf', compact('sale', 'companySetting'))
            ->setPaper('letter')
            ->stream("Factura-{$sale->invoice_number}.pdf");
    }

    public function void(Request $request, Sale $sale, SaleService $sales)
    {
        $data = $request->validate([
            'reason' => 'required|string|min:5|max:255',
            'void_type' => 'nullable|in:' . implode(',', array_keys(\App\Support\Dgii::VOID_TYPES)),
        ], [
            'reason.required' => 'Indique el motivo de la anulación.',
            'reason.min' => 'El motivo debe ser más descriptivo.',
        ]);

        try {
            $sales->void($sale, $data['reason'], Auth::user(), $data['void_type'] ?? '04');
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return back()->with('success', 'Venta ' . $sale->invoice_number . ' anulada. El inventario fue devuelto.');
    }

    private function date($value): ?string
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : null;
    }
}
