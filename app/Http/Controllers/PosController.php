<?php

namespace App\Http\Controllers;

use App\Models\CashSession;
use App\Models\CompanySetting;
use App\Models\Customer;
use App\Models\NcfSequence;
use App\Models\Product;
use App\Services\ProductLookupService;
use App\Services\SaleService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class PosController extends Controller
{
    public function index()
    {
        $session = CashSession::openFor(Auth::id());

        if (!$session) {
            return redirect()
                ->route('cash-sessions.current')
                ->with('error', 'Debe abrir un turno de caja antes de vender.');
        }

        $settings = CompanySetting::current();

        $ncfTypes = [];

        if ($settings->ncf_enabled) {
            $allowed = NcfSequence::SALE_TYPES[$settings->ecf_enabled ? 'electronic' : 'traditional'];

            $available = NcfSequence::assignable()->whereIn('ncf_type', $allowed)->pluck('ncf_type')->unique();

            foreach ($allowed as $type) {
                $ncfTypes[] = [
                    'code' => $type,
                    'label' => $type . ' - ' . NcfSequence::TYPES[$type],
                    'available' => $available->contains($type),
                    'final_consumer' => in_array($type, NcfSequence::FINAL_CONSUMER_TYPES, true),
                ];
            }
        }

        return view('pos.index', [
            'session' => $session,
            'settings' => $settings,
            'ncfTypes' => $ncfTypes,
            'paymentMethods' => \App\Models\Sale::PAYMENT_METHODS,
            'canDiscount' => Auth::user()->can('sales.discount'),
            'finalConsumerThreshold' => (float) config('pos.final_consumer_id_threshold'),
            'ecfUnsent' => $settings->ecf_enabled ? app(\App\Services\Ecf\EcfService::class)->unsentCount() : 0,
        ]);
    }

    /**
     * Escaneo / código exacto. Devuelve el producto y, si es etiqueta de
     * balanza, la cantidad leída.
     */
    public function lookup(Request $request, ProductLookupService $lookup)
    {
        $result = $lookup->lookup((string) $request->query('code'));

        if (!$result) {
            return response()->json(['found' => false], 404);
        }

        return response()->json([
            'found' => true,
            'product' => $lookup->toArray($result['product'], $result['quantity'], $result['unit'] ?? null),
        ]);
    }

    public function search(Request $request, ProductLookupService $lookup)
    {
        $term = trim((string) $request->query('q'));

        if (mb_strlen($term) < 2) {
            return response()->json([]);
        }

        $products = Product::active()
            ->with('presentations')
            ->search($term)
            ->orderBy('name')
            ->limit(25)
            ->get();

        return response()->json($products->map(fn ($p) => $lookup->toArray($p)));
    }

    public function customers(Request $request)
    {
        $term = trim((string) $request->query('q'));

        if (mb_strlen($term) < 2) {
            return response()->json([]);
        }

        $digits = preg_replace('/\D/', '', $term);

        $customers = Customer::where('active', true)
            ->where(function ($q) use ($term, $digits) {
                $q->where('full_name', 'like', '%' . $term . '%');
                if ($digits !== '') {
                    $q->orWhere('document_number', 'like', $digits . '%');
                }
            })
            ->withSum(['sales as balance' => fn ($q) => $q->where('status', 'completed')], 'balance_due')
            ->orderBy('full_name')
            ->limit(15)
            ->get(['id', 'full_name', 'document_type', 'document_number', 'credit_limit', 'wholesale']);

        return response()->json($customers->map(fn ($c) => [
            'id' => $c->id,
            'full_name' => $c->full_name,
            'document_type' => $c->document_type,
            'document_number' => $c->document_number,
            'credit_limit' => (float) $c->credit_limit,
            'wholesale' => (bool) $c->wholesale,
            'available_credit' => max(0, round((float) $c->credit_limit - (float) $c->balance, 2)),
        ]));
    }

    /**
     * Alta rápida de cliente desde la caja (ventana emergente). Solo datos de
     * contacto y fiscales: el crédito y el precio por mayor los asigna un
     * supervisor desde Clientes, nunca el cajero en plena venta.
     */
    public function storeCustomer(Request $request)
    {
        $request->merge([
            'document_type' => $request->input('document_type') ?: null,
            'document_number' => $request->input('document_type') === 'pasaporte'
                ? trim((string) $request->input('document_number')) ?: null
                : (preg_replace('/\D/', '', (string) $request->input('document_number')) ?: null),
        ]);

        $data = $request->validate([
            'full_name' => 'required|string|max:150',
            'document_type' => 'nullable|in:cedula,rnc,pasaporte|required_with:document_number',
            'document_number' => [
                'nullable', 'max:30',
                function ($attribute, $value, $fail) use ($request) {
                    $len = strlen((string) $value);
                    if ($request->input('document_type') === 'rnc' && $len !== 9) $fail('El RNC debe tener 9 dígitos.');
                    if ($request->input('document_type') === 'cedula' && $len !== 11) $fail('La cédula debe tener 11 dígitos.');
                },
            ],
            'phone' => ['nullable', 'string', 'max:20', new \App\Rules\DominicanPhone()],
            'email' => 'nullable|email|max:150',
            'address' => 'nullable|string|max:500',
        ], [
            'full_name.required' => 'Escriba el nombre del cliente.',
            'document_type.required_with' => 'Seleccione el tipo de documento.',
        ]);

        // Mismo documento ya registrado: se devuelve ese cliente para usarlo
        if ($data['document_number']) {
            $existing = Customer::where('document_type', $data['document_type'])
                ->where('document_number', $data['document_number'])
                ->first();

            if ($existing) {
                return response()->json([
                    'success' => false,
                    'duplicate' => true,
                    'message' => "Ya existe un cliente con ese documento: {$existing->full_name}." . ($existing->active ? '' : ' (está inactivo)'),
                    'customer' => $existing->active ? $this->customerPayload($existing) : null,
                ], 409);
            }
        }

        $customer = Customer::create($data + ['credit_limit' => 0, 'credit_days' => 30, 'wholesale' => false, 'active' => true]);

        \App\Models\ActivityLog::record('customer.create', "Creó el cliente {$customer->full_name} desde la caja", $customer);

        return response()->json(['success' => true, 'customer' => $this->customerPayload($customer)]);
    }

    private function customerPayload(Customer $c): array
    {
        return [
            'id' => $c->id,
            'full_name' => $c->full_name,
            'document_type' => $c->document_type,
            'document_number' => $c->document_number,
            'credit_limit' => (float) $c->credit_limit,
            'wholesale' => (bool) $c->wholesale,
            'available_credit' => $c->availableCredit(),
        ];
    }

    /**
     * Cotización en vivo del carrito (ofertas, por mayor): la pantalla de
     * caja muestra estos montos, que son los mismos que se cobran.
     */
    public function quote(Request $request, SaleService $sales)
    {
        $data = $request->validate([
            'items' => 'array',
            'items.*.product_id' => 'required|integer',
            'items.*.quantity' => 'required|numeric|min:0.001',
            'items.*.unit' => 'nullable|string|max:20',
            'items.*.unit_price' => 'nullable|numeric|min:0',
            'items.*.discount' => 'nullable|numeric|min:0',
            'customer_id' => 'nullable|integer',
        ]);

        try {
            return response()->json(['success' => true] + $sales->quote($data, Auth::user()));
        } catch (ValidationException $e) {
            return response()->json(['success' => false, 'message' => collect($e->errors())->flatten()->first()], 422);
        }
    }

    /**
     * Pre-cuenta (NO es venta): guarda los precios e imprime "NO ES FACTURA".
     */
    public function storeQuote(Request $request, \App\Services\QuoteService $quotes)
    {
        $data = $request->validate([
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|integer',
            'items.*.quantity' => 'required|numeric|min:0.001',
            'items.*.unit' => 'nullable|string|max:20',
            'items.*.unit_price' => 'nullable|numeric|min:0',
            'items.*.discount' => 'nullable|numeric|min:0',
            'customer_id' => 'nullable|integer|exists:customers,id',
            'customer_name' => 'nullable|string|max:150',
            'valid_days' => 'nullable|integer|min:0|max:30',
        ]);

        try {
            $quote = $quotes->create($data, Auth::user());
        } catch (ValidationException $e) {
            return response()->json(['success' => false, 'message' => collect($e->errors())->flatten()->first()], 422);
        }

        return response()->json([
            'success' => true,
            'quote_id' => $quote->id,
            'number' => $quote->number,
            'total' => (float) $quote->total,
            'print_url' => route('quotes.print', $quote),
            'whatsapp_url' => route('quotes.whatsapp', $quote),
            'customer_phone' => $quote->customer?->phone,
        ]);
    }

    /** Recupera una pre-cuenta escaneando/escribiendo su número (PC-00000045 o PC45). */
    public function lookupQuote(Request $request, \App\Services\QuoteService $quotes)
    {
        $quote = \App\Models\Quote::findByCode((string) $request->query('code'));

        if (!$quote) {
            return response()->json(['success' => false, 'message' => 'Pre-cuenta no encontrada.'], 404);
        }

        try {
            return response()->json(['success' => true] + $quotes->recover($quote, Auth::user()));
        } catch (ValidationException $e) {
            return response()->json(['success' => false, 'message' => collect($e->errors())->flatten()->first()], 422);
        }
    }

    public function store(Request $request, SaleService $sales)
    {
        $session = CashSession::openFor(Auth::id());

        if (!$session) {
            return response()->json([
                'success' => false,
                'message' => 'No tiene un turno de caja abierto.',
            ], 422);
        }

        $data = $request->validate([
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|integer',
            'items.*.quantity' => 'required|numeric|min:0.001',
            'items.*.unit' => 'nullable|string|max:20',
            'items.*.unit_price' => 'nullable|numeric|min:0',
            'items.*.discount' => 'nullable|numeric|min:0',
            'payments' => 'required|array|min:1',
            'payments.*.method' => 'required|string',
            'payments.*.amount' => 'required|numeric|min:0',
            'payments.*.reference' => 'nullable|string|max:50',
            'customer_id' => 'nullable|integer|exists:customers,id',
            'customer_name' => 'nullable|string|max:150',
            'customer_document_type' => 'nullable|in:cedula,rnc,pasaporte',
            'customer_document_number' => 'nullable|string|max:20',
            'ncf_type' => 'nullable|string|max:3',
            'quote_id' => 'nullable|integer',
        ]);

        try {
            $sale = $sales->create($data, $session, Auth::user());
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first(),
            ], 422);
        } catch (\RuntimeException $e) {
            // p. ej. no hay rango de NCF disponible
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Ocurrió un error inesperado al registrar la venta. Intente nuevamente.',
            ], 500);
        }

        if ($sale->ecf_status === 'pending') {
            \App\Jobs\ProcessEcfDocument::dispatchAfterResponse($sale);
        }

        return response()->json([
            'success' => true,
            'sale_id' => $sale->id,
            'invoice_number' => $sale->invoice_number,
            'ncf_number' => $sale->ncf_number,
            'total' => (float) $sale->total,
            'change' => (float) $sale->change_amount,
            'receipt_url' => route('sales.receipt', $sale),
            // Aviso en la caja: facturas que no han llegado a la DGII (sin internet)
            'ecf_unsent' => CompanySetting::current()->ecf_enabled ? app(\App\Services\Ecf\EcfService::class)->unsentCount() : 0,
        ]);
    }
}
