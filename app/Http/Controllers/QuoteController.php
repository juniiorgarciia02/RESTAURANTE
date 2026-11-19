<?php

namespace App\Http\Controllers;

use App\Models\CompanySetting;
use App\Models\Quote;
use App\Services\QuoteService;
use App\Support\WhatsApp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Listado, impresión y anulación de pre-cuentas. Nada aquí mueve
 * inventario, caja ni comprobantes.
 */
class QuoteController extends Controller
{
    public function index(Request $request)
    {
        $status = $request->query('status', 'all');
        $search = trim((string) $request->query('search'));
        $today = today()->toDateString();

        $quotes = Quote::with(['customer', 'sale', 'creator'])
            ->when($status === 'pending', fn ($q) => $q->where('status', 'pending')->whereDate('valid_until', '>=', $today))
            ->when($status === 'expired', fn ($q) => $q->where('status', 'pending')->whereDate('valid_until', '<', $today))
            ->when(in_array($status, ['invoiced', 'voided'], true), fn ($q) => $q->where('status', $status))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('number', 'like', "%{$search}%")
                ->orWhere('customer_name', 'like', "%{$search}%")))
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        // Cuántas pre-cuentas terminan en venta (últimos 30 días)
        $recent = Quote::where('created_at', '>=', now()->subDays(30));
        $stats = [
            'total' => (clone $recent)->count(),
            'invoiced' => (clone $recent)->where('status', 'invoiced')->count(),
            'pending' => Quote::where('status', 'pending')->whereDate('valid_until', '>=', $today)->count(),
        ];

        return view('quotes.index', compact('quotes', 'status', 'search', 'stats'));
    }

    public function print(Quote $quote)
    {
        $quote->load(['items', 'creator', 'sale']);

        return view('quotes.print', ['quote' => $quote, 'companySetting' => CompanySetting::current()]);
    }

    /**
     * Redirige a WhatsApp con la pre-cuenta escrita para el teléfono indicado
     * (o el del cliente). No cambia nada en el sistema.
     */
    public function whatsapp(Request $request, Quote $quote)
    {
        $quote->load(['items', 'customer']);
        $phone = $request->query('phone') ?: $quote->customer?->phone;

        if ($quote->effective_status === 'voided') {
            return back()->with('error', "La pre-cuenta {$quote->number} está anulada.");
        }

        return redirect()->away(WhatsApp::link($phone, $quote->whatsappText(CompanySetting::current())));
    }

    public function void(Request $request, Quote $quote, QuoteService $quotes)
    {
        $data = $request->validate(['reason' => 'required|string|min:5|max:255']);

        try {
            $quotes->void($quote, $data['reason'], Auth::user());
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return back()->with('success', "Pre-cuenta {$quote->number} anulada.");
    }
}
