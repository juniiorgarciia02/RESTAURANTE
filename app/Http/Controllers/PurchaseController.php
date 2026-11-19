<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\NcfSequence;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Supplier;
use App\Services\InventoryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PurchaseController extends Controller
{
    public function index(Request $request)
    {
        $purchases = Purchase::with('supplier')
            ->when($request->filled('supplier_id'), fn ($q) => $q->where('supplier_id', $request->supplier_id))
            ->when($request->filled('payment_status'), fn ($q) => $q->where('payment_status', $request->payment_status))
            ->latest('purchase_date')
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        $suppliers = Supplier::orderBy('name')->get();

        return view('purchases.index', compact('purchases', 'suppliers'));
    }

    public function create()
    {
        $suppliers = Supplier::where('active', true)->orderBy('name')->get();

        // Si la validación falló, se reconstruyen las líneas que el usuario ya había cargado
        $oldItems = collect(old('items', []))->filter(fn ($row) => !empty($row['product_id']));
        $products = Product::with('presentations')->whereIn('id', $oldItems->pluck('product_id'))->get()->keyBy('id');

        $oldRows = $oldItems
            ->filter(fn ($row) => $products->has($row['product_id']))
            ->map(fn ($row) => [
                'product' => $products[$row['product_id']]->only(['id', 'name', 'barcode', 'internal_code', 'unit', 'cost_price', 'tax_rate', 'stock'])
                    + ['units' => ProductController::purchaseUnits($products[$row['product_id']])],
                'unit' => $row['unit'] ?? 'base',
                'quantity' => $row['quantity'] ?? '',
                'cost' => $row['cost'] ?? null,
                'tax_rate' => $row['tax_rate'] ?? null,
            ])
            ->values();

        return view('purchases.create', compact('suppliers', 'oldRows'));
    }

    public function store(Request $request, InventoryService $inventory)
    {
        $data = $request->validate([
            'supplier_id' => 'required|exists:suppliers,id',
            'supplier_invoice' => 'nullable|string|max:50',
            'supplier_ncf' => ['nullable', 'string', 'regex:/^(B\d{10}|E\d{12})$/'],
            'purchase_date' => 'required|date|before_or_equal:today',
            'payment_status' => 'required|in:pending,paid',
            'payment_method' => 'nullable|in:cash,transfer,check,card',
            'expense_type' => 'nullable|in:' . implode(',', array_keys(\App\Support\Dgii::EXPENSE_TYPES)),
            'notes' => 'nullable|string|max:1000',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.quantity' => 'required|numeric|min:0.001',
            'items.*.unit' => 'nullable|string|max:20',
            'items.*.cost' => 'required|numeric|min:0',
            'items.*.tax_rate' => 'required|in:0,16,18',
            'issue_b11' => 'nullable|boolean',
            'itbis_withheld' => 'nullable|numeric|min:0',
            'isr_withheld' => 'nullable|numeric|min:0',
            'isr_withholding_type' => 'nullable|in:' . implode(',', array_keys(\App\Support\Dgii::ISR_WITHHOLDING_TYPES)),
        ], [
            'supplier_ncf.regex' => 'El NCF debe tener el formato B0100000001 (11 caracteres) o E310000000001 (13 caracteres).',
            'items.required' => 'Agregue al menos un producto.',
        ]);

        \App\Support\FiscalPeriod::assertOpen($data['purchase_date'], 'purchase_date');

        if (!empty($data['supplier_ncf'])) {
            $data['supplier_ncf'] = strtoupper($data['supplier_ncf']);

            $duplicate = Purchase::where('supplier_id', $data['supplier_id'])
                ->where('supplier_ncf', $data['supplier_ncf'])
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages(['supplier_ncf' => 'Ya se registró una compra de este suplidor con ese NCF.']);
            }
        }

        $supplier = Supplier::find($data['supplier_id']);

        // Comprobante de compras (B11): lo emite el supermercado cuando el
        // suplidor es informal (agricultor, carnicero sin RNC).
        $b11Type = null;

        if ($request->boolean('issue_b11')) {
            $b11Type = NcfSequence::purchaseType(\App\Models\CompanySetting::current());

            if (!$b11Type) {
                throw ValidationException::withMessages([
                    'issue_b11' => 'Con facturación electrónica el comprobante de compras (E41) se emite desde el PSFE: escriba ese número en "NCF del suplidor".',
                ]);
            }

            if (!empty($data['supplier_ncf'])) {
                throw ValidationException::withMessages(['supplier_ncf' => 'Si el supermercado emite el comprobante de compras, deje vacío el NCF del suplidor.']);
            }

            if (!$supplier->document_number) {
                throw ValidationException::withMessages(['issue_b11' => 'Para emitir el comprobante de compras, registre la cédula del suplidor en su ficha.']);
            }
        }

        $purchase = DB::transaction(function () use ($data, $supplier, $inventory, $b11Type) {
            $b11 = null;

            if ($b11Type) {
                try {
                    $b11 = app(\App\Services\NcfService::class)->assignNext($b11Type);
                } catch (\RuntimeException $e) {
                    throw ValidationException::withMessages(['issue_b11' => $e->getMessage() . ' Registre un rango de ' . $b11Type . ' en Comprobantes.']);
                }
            }

            $purchase = Purchase::create([
                'ncf_sequence_id' => $b11['sequence']->id ?? null,
                'ncf_issued_by_us' => (bool) $b11,
                'number' => 'TMP-' . uniqid(),
                'supplier_id' => $supplier->id,
                'supplier_invoice' => $data['supplier_invoice'] ?? null,
                'supplier_ncf' => $b11['ncf_number'] ?? ($data['supplier_ncf'] ?? null),
                'purchase_date' => $data['purchase_date'],
                'due_date' => $supplier->credit_days > 0
                    ? \Carbon\Carbon::parse($data['purchase_date'])->addDays($supplier->credit_days)
                    : $data['purchase_date'],
                'payment_status' => $data['payment_status'],
                'payment_method' => $data['payment_status'] === 'paid' ? ($data['payment_method'] ?? 'transfer') : null,
                'expense_type' => $data['expense_type'] ?? '09',
                'notes' => $data['notes'] ?? null,
                'created_by' => Auth::id(),
            ]);

            $purchase->update(['number' => 'COM-' . str_pad((string) $purchase->id, 6, '0', STR_PAD_LEFT)]);

            $products = Product::with('presentations')
                ->whereIn('id', collect($data['items'])->pluck('product_id')->unique())
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $subtotal = 0;
            $tax = 0;

            foreach ($data['items'] as $index => $row) {
                $product = $products[$row['product_id']];

                // Unidad comprada: base, otra unidad de peso o presentación (Caja x24)
                $option = $product->unitOption($row['unit'] ?? null, 'purchase');

                if (!$option) {
                    throw ValidationException::withMessages(["items.$index.unit" => "{$product->name}: la unidad de compra no es válida."]);
                }

                $quantity = round((float) $row['quantity'], 4);

                if ($option['integer'] && floor($quantity) != $quantity) {
                    throw ValidationException::withMessages(["items.$index.quantity" => "{$product->name}: la cantidad de " . mb_strtolower($option['label']) . ' debe ser entera.']);
                }

                $baseQuantity = round($quantity * $option['factor'], 4);
                $cost = round((float) $row['cost'], 4);          // costo por unidad comprada (por caja)
                $baseCost = $cost / $option['factor'];           // costo por unidad base
                $lineSubtotal = round($quantity * $cost, 2);
                $lineTax = round($lineSubtotal * (float) $row['tax_rate'] / 100, 2);

                PurchaseItem::create([
                    'purchase_id' => $purchase->id,
                    'product_id' => $product->id,
                    'presentation_id' => $option['presentation_id'],
                    'unit_name' => $option['key'] === 'base' ? null : $option['label'],
                    'unit_factor' => $option['factor'],
                    'quantity' => $quantity,
                    'base_quantity' => $baseQuantity,
                    'cost' => $cost,
                    'tax_rate' => $row['tax_rate'],
                    'subtotal' => $lineSubtotal,
                    'tax' => $lineTax,
                    'total' => $lineSubtotal + $lineTax,
                ]);

                // Costo promedio ponderado (en unidad base)
                $currentStock = max(0, (float) $product->stock);
                $newCost = ($currentStock + $baseQuantity) > 0
                    ? (($currentStock * (float) $product->cost_price) + ($baseQuantity * $baseCost)) / ($currentStock + $baseQuantity)
                    : $baseCost;

                $product->cost_price = round($newCost, 4);

                $inventory->move($product, $baseQuantity, 'purchase', 'Compra ' . $purchase->number . ' - ' . $supplier->name, $purchase);

                $subtotal += $lineSubtotal;
                $tax += $lineTax;
            }

            $total = round($subtotal + $tax, 2);

            // Retenciones: se descuentan de lo que se le paga al suplidor y se pagan a la DGII (IR-17)
            $itbisWithheld = round((float) ($data['itbis_withheld'] ?? 0), 2);
            $isrWithheld = round((float) ($data['isr_withheld'] ?? 0), 2);

            if ($itbisWithheld > round($tax, 2) + 0.001) {
                throw ValidationException::withMessages(['itbis_withheld' => 'El ITBIS retenido no puede ser mayor que el ITBIS de la compra (RD$ ' . number_format($tax, 2) . ').']);
            }

            if ($isrWithheld > round($subtotal, 2) + 0.001) {
                throw ValidationException::withMessages(['isr_withheld' => 'La retención de ISR no puede ser mayor que el monto sin ITBIS.']);
            }

            if ($isrWithheld > 0 && empty($data['isr_withholding_type'])) {
                throw ValidationException::withMessages(['isr_withholding_type' => 'Indique el tipo de retención de ISR.']);
            }

            $netPayable = round($total - $itbisWithheld - $isrWithheld, 2);

            $purchase->update([
                'subtotal' => round($subtotal, 2),
                'tax' => round($tax, 2),
                'total' => $total,
                'itbis_withheld' => $itbisWithheld,
                'isr_withheld' => $isrWithheld,
                'isr_withholding_type' => $isrWithheld > 0 ? $data['isr_withholding_type'] : null,
                'paid_amount' => $data['payment_status'] === 'paid' ? $netPayable : 0,
            ]);

            // Pagada con efectivo de la gaveta: sale del turno abierto (igual que en CxP)
            if ($purchase->payment_method === 'cash') {
                $session = \App\Models\CashSession::lockOpenFor(Auth::id());

                if (!$session) {
                    throw ValidationException::withMessages([
                        'payment_method' => 'Para pagar con efectivo de caja debe tener un turno abierto. Si se pagó con dinero de fuera de la caja, elija otra forma de pago.',
                    ]);
                }

                $session->assertCashAvailable($netPayable, 'payment_method');

                \App\Models\CashMovement::create([
                    'cash_session_id' => $session->id,
                    'user_id' => Auth::id(),
                    'type' => 'expense',
                    'payment_method' => 'cash',
                    'amount' => $netPayable,
                    'description' => 'Compra ' . $purchase->number . ' - ' . $supplier->name,
                    'reference_type' => 'supplier_payment',
                    'reference_id' => $purchase->id,
                ]);
            }

            return $purchase;
        });

        ActivityLog::record(
            'purchase.create',
            'Registró la compra ' . $purchase->number . ' a ' . $supplier->name . ' por RD$ ' . number_format((float) $purchase->total, 2),
            $purchase
        );

        return redirect()->route('purchases.show', $purchase)->with('success', 'Compra registrada y existencias actualizadas.');
    }

    public function show(Purchase $purchase)
    {
        $purchase->load(['items.product', 'supplier', 'user']);

        return view('purchases.show', compact('purchase'));
    }
}
