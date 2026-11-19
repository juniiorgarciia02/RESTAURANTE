<?php

namespace App\Http\Controllers;

use App\Models\CompanySetting;
use App\Models\CreditNote;
use App\Models\Sale;
use App\Services\CreditNoteService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class CreditNoteController extends Controller
{
    public function index(Request $request)
    {
        $notes = CreditNote::with(['sale', 'user'])
            ->when($request->filled('search'), function ($q) use ($request) {
                $s = trim((string) $request->search);
                $q->where(fn ($q) => $q->where('number', 'like', "%{$s}%")
                    ->orWhere('ncf_number', 'like', "%{$s}%")
                    ->orWhere('modified_ncf', 'like', "%{$s}%")
                    ->orWhereHas('sale', fn ($q) => $q->where('invoice_number', 'like', "%{$s}%")));
            })
            ->latest()
            ->paginate(25)
            ->withQueryString();

        return view('credit-notes.index', compact('notes'));
    }

    public function create(Sale $sale)
    {
        $sale->load(['items.creditNoteItems', 'creditNotes', 'payments']);

        if (!$sale->is_returnable) {
            return redirect()->route('sales.show', $sale)->with('error', 'Esta venta no tiene productos pendientes de devolver.');
        }

        return view('credit-notes.create', compact('sale'));
    }

    public function store(Request $request, Sale $sale, CreditNoteService $service)
    {
        $data = $request->validate([
            'reason' => 'required|string|min:5|max:255',
            'refund_method' => 'required|in:' . implode(',', array_keys(CreditNote::REFUND_METHODS)),
            'items' => 'required|array',
            'items.*.sale_item_id' => 'required|integer',
            'items.*.quantity' => 'nullable|numeric|min:0',
            'items.*.restock' => 'nullable|boolean',
        ], [
            'reason.required' => 'Indique el motivo de la devolución.',
            'reason.min' => 'El motivo debe ser más descriptivo.',
        ]);

        $lines = collect($data['items'])->map(fn ($l) => [
            'sale_item_id' => (int) $l['sale_item_id'],
            'quantity' => (float) ($l['quantity'] ?? 0),
            'restock' => (bool) ($l['restock'] ?? false),
        ])->all();

        try {
            $note = $service->create($sale, $lines, $data['reason'], $data['refund_method'], Auth::user());
        } catch (ValidationException $e) {
            return back()->withInput()->with('error', collect($e->errors())->flatten()->first());
        }

        if ($note->ecf_status === 'pending') {
            \App\Jobs\ProcessEcfDocument::dispatchAfterResponse($note);
        }

        return redirect()
            ->route('credit-notes.show', $note)
            ->with('success', 'Devolución ' . $note->number . ' registrada.')
            ->with('print', route('credit-notes.receipt', $note));
    }

    public function show(CreditNote $creditNote)
    {
        $creditNote->load(['items', 'sale', 'user']);

        return view('credit-notes.show', ['note' => $creditNote]);
    }

    public function receipt(CreditNote $creditNote, \App\Services\Ecf\EcfService $ecf)
    {
        if (in_array($creditNote->ecf_status, ['pending', 'contingency', 'sent'], true)) {
            $ecf->process($creditNote, wait: true);
        }

        $creditNote->load(['items', 'sale', 'user']);

        return view('credit-notes.receipt', [
            'note' => $creditNote,
            'companySetting' => CompanySetting::current(),
        ]);
    }
}
