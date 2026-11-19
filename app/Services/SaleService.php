<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\CashMovement;
use App\Models\CashSession;
use App\Models\CompanySetting;
use App\Models\Customer;
use App\Models\NcfSequence;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalePayment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Toda la lógica de facturación del POS. Los precios, el ITBIS y los
 * totales se calculan SIEMPRE aquí, con los datos de la base de datos;
 * del navegador solo se aceptan producto, cantidad y (si el producto lo
 * permite) un precio manual.
 */
class SaleService
{
    public function __construct(
        private NcfService $ncfService,
        private InventoryService $inventory,
    ) {
    }

    /**
     * Calcula una línea de venta. El precio incluye ITBIS.
     */
    public static function calculateLine(float $quantity, float $unitPrice, float $taxRate, float $discount = 0): array
    {
        // Se calcula en enteros (diezmilésimas x centavos) para evitar errores
        // de punto flotante: 1.255 x 45.00 debe dar 56.48, no 56.47; y
        // 0.0625 lb (1 oz) x 85.00 = 5.31.
        $grossCents = (int) round(((int) round($quantity * 10000)) * ((int) round($unitPrice * 100)) / 10000);
        $discountCents = min(max((int) round($discount * 100), 0), $grossCents);
        $totalCents = $grossCents - $discountCents;
        $taxCents = $taxRate > 0 ? (int) round($totalCents * $taxRate / (100 + $taxRate)) : 0;

        return [
            'discount' => $discountCents / 100,
            'total' => $totalCents / 100,
            'tax' => $taxCents / 100,
            'subtotal' => ($totalCents - $taxCents) / 100,
        ];
    }

    /**
     * @param array{
     *   items: array<int, array{product_id:int, quantity:float, unit_price?:float, discount?:float}>,
     *   payments: array<int, array{method:string, amount:float, reference?:string}>,
     *   customer_id?: int|null,
     *   customer_name?: string|null,
     *   customer_document_type?: string|null,
     *   customer_document_number?: string|null,
     *   ncf_type?: string|null,
     * } $data
     */
    public function create(array $data, CashSession $session, User $user): Sale
    {
        $settings = CompanySetting::current();

        return DB::transaction(function () use ($data, $session, $user, $settings) {

            // Bloquear el turno evita vender sobre un turno que se está cerrando
            $session = CashSession::whereKey($session->id)->lockForUpdate()->first();

            if (!$session || $session->status !== 'open') {
                throw ValidationException::withMessages([
                    'cash_session' => 'El turno de caja ya no está abierto.',
                ]);
            }

            /* ---------------- Líneas ---------------- */

            $rawItems = collect($data['items'] ?? [])
                ->filter(fn ($i) => isset($i['product_id']) && (float) ($i['quantity'] ?? 0) > 0)
                ->values();

            if ($rawItems->isEmpty()) {
                throw ValidationException::withMessages(['items' => 'La venta no tiene productos.']);
            }

            $products = Product::with(['presentations', 'promotions' => fn ($q) => $q->current()])
                ->whereIn('id', $rawItems->pluck('product_id')->unique())
                ->orderBy('id') // orden fijo para evitar deadlocks entre cajas
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            // Solo para decidir el precio por mayor (se bloquea más abajo, al validar el crédito)
            $pricingCustomer = !empty($data['customer_id']) ? Customer::find($data['customer_id']) : null;

            $lines = $this->priceLines($rawItems, $products, $pricingCustomer, $user);

            // Stock en unidad base (se suma por producto por si aparece en varias líneas)
            if (!$settings->allow_negative_stock) {
                collect($lines)->groupBy(fn ($l) => $l['product']->id)->each(function ($group) {
                    $product = $group->first()['product'];
                    $needed = round($group->sum('baseQuantity'), 4);

                    if ((float) $product->stock + 0.00005 < $needed) {
                        throw ValidationException::withMessages([
                            'items' => "Stock insuficiente de {$product->name} (disponible: {$product->formatQuantity($product->stock)}).",
                        ]);
                    }
                });
            }

            $total = round(collect($lines)->sum('total'), 2);
            $tax = round(collect($lines)->sum('tax'), 2);
            $subtotal = round(collect($lines)->sum('subtotal'), 2);
            $discountTotal = round(collect($lines)->sum('discount'), 2);

            if ($total <= 0) {
                throw ValidationException::withMessages(['items' => 'El total de la venta debe ser mayor que cero.']);
            }

            /* ---------------- Cliente ---------------- */

            // Bloqueado para que dos cajas no excedan el límite de crédito a la vez
            $customer = !empty($data['customer_id'])
                ? Customer::whereKey($data['customer_id'])->lockForUpdate()->first()
                : null;

            $customerName = trim((string) ($data['customer_name'] ?? '')) ?: ($customer?->full_name ?? 'CONSUMIDOR FINAL');
            $documentType = $data['customer_document_type'] ?? $customer?->document_type;
            $documentNumber = preg_replace('/\D/', '', (string) ($data['customer_document_number'] ?? $customer?->document_number ?? '')) ?: null;

            /* ---------------- Pagos ---------------- */

            [$payments, $amountReceived, $change] = $this->normalizePayments($data['payments'] ?? [], $total, $customer);

            $creditAmount = round(collect($payments)->where('method', 'credit')->sum('amount'), 2);

            if ($creditAmount > 0) {
                if ((float) $customer->credit_limit <= 0) {
                    throw ValidationException::withMessages([
                        'payments' => "{$customer->full_name} no tiene crédito autorizado.",
                    ]);
                }

                $available = $customer->availableCredit();

                if ($creditAmount > $available + 0.001) {
                    throw ValidationException::withMessages([
                        'payments' => "Crédito insuficiente. Disponible para {$customer->full_name}: RD$ " . number_format($available, 2) . '.',
                    ]);
                }
            }

            /* ---------------- Comprobante fiscal ---------------- */

            $ncfType = null;

            if ($settings->ncf_enabled) {
                $ncfType = (string) ($data['ncf_type'] ?? '');
                $this->validateFiscalData($ncfType, $documentType, $documentNumber, $total, $settings);
            }

            $ncfAssignment = $ncfType ? $this->ncfService->assignNext($ncfType) : null;

            /* ---------------- Guardar ---------------- */

            $sale = Sale::create([
                'invoice_number' => 'TMP-' . Str::random(12),
                'cash_session_id' => $session->id,
                'cash_register_id' => $session->cash_register_id,
                'customer_id' => $customer?->id,
                'customer_name' => $customerName,
                'customer_document_type' => $documentNumber ? $documentType : null,
                'customer_document_number' => $documentNumber,
                'ncf_sequence_id' => $ncfAssignment['sequence']->id ?? null,
                'ncf_type' => $ncfType ?: null,
                'ncf_number' => $ncfAssignment['ncf_number'] ?? null,
                'ncf_expiration_date' => $ncfAssignment['expiration_date'] ?? null,
                'ecf_status' => $ncfType && NcfSequence::isElectronic($ncfType) ? 'pending' : null,
                'subtotal' => $subtotal,
                'discount' => $discountTotal,
                'tax' => $tax,
                'total' => $total,
                'amount_received' => $amountReceived,
                'change_amount' => $change,
                'balance_due' => $creditAmount,
                'due_date' => $creditAmount > 0 ? now()->addDays((int) $customer->credit_days)->toDateString() : null,
                'status' => 'completed',
                'created_by' => $user->id,
            ]);

            $sale->update([
                'invoice_number' => config('pos.invoice_prefix') . str_pad((string) $sale->id, 8, '0', STR_PAD_LEFT),
            ]);

            // Venta que viene de una pre-cuenta: queda marcada como facturada
            if (!empty($data['quote_id'])) {
                $quote = \App\Models\Quote::whereKey($data['quote_id'])->lockForUpdate()->first();

                if (!$quote || !$quote->is_usable) {
                    throw ValidationException::withMessages([
                        'quote_id' => 'La pre-cuenta ya fue facturada, anulada o venció.',
                    ]);
                }

                $quote->update(['status' => 'invoiced', 'sale_id' => $sale->id, 'invoiced_at' => now()]);
            }

            foreach ($lines as $line) {
                $product = $line['product'];

                $option = $line['option'];

                SaleItem::create([
                    'sale_id' => $sale->id,
                    'product_id' => $product->id,
                    'presentation_id' => $option['presentation_id'],
                    'description' => $product->name,
                    'barcode' => $option['barcode'] ?? $product->barcode,
                    'unit' => $option['unit'],
                    'unit_name' => $option['key'] === 'base' ? null : $option['label'],
                    'unit_factor' => $option['factor'],
                    'quantity' => $line['quantity'],
                    'base_quantity' => $line['baseQuantity'],
                    'unit_price' => $line['unitPrice'],
                    'regular_price' => $line['regularPrice'],
                    'price_source' => $line['priceSource'],
                    'promotion_id' => $line['promotion']?->id,
                    'savings' => $line['savings'],
                    'discount' => $line['discount'],
                    'tax_rate' => $product->tax_rate,
                    'subtotal' => $line['subtotal'],
                    'tax' => $line['tax'],
                    'total' => $line['total'],
                    'cost_price' => $product->cost_price,
                ]);

                $this->inventory->move(
                    $product,
                    -$line['baseQuantity'],
                    'sale',
                    'Venta ' . $sale->invoice_number,
                    $sale,
                    $user->id
                );
            }

            foreach ($payments as $payment) {
                SalePayment::create(['sale_id' => $sale->id] + $payment);

                CashMovement::create([
                    'cash_session_id' => $session->id,
                    'user_id' => $user->id,
                    'type' => 'income',
                    'payment_method' => $payment['method'],
                    'amount' => $payment['amount'],
                    'description' => 'Venta ' . $sale->invoice_number,
                    'reference_type' => 'sale',
                    'reference_id' => $sale->id,
                ]);
            }

            return $sale->load('items', 'payments');
        });
    }

    /**
     * Cotiza el carrito para la pantalla de caja SIN guardar nada: mismo
     * cálculo que la venta (ofertas, precio por mayor, presentaciones), así
     * lo que ve la cajera es exactamente lo que se cobra.
     */
    public function quote(array $data, User $user): array
    {
        $lines = $this->pricedLines($data, $user);

        if (!$lines) {
            return ['lines' => [], 'subtotal' => 0, 'tax' => 0, 'discount' => 0, 'total' => 0, 'savings' => 0];
        }

        return [
            'lines' => collect($lines)->map(fn ($l) => [
                'unit_price' => round($l['unitPrice'], 4),
                'regular_price' => $l['regularPrice'],
                'discount' => $l['discount'],
                'manual_discount' => $l['manualDiscount'],
                'subtotal' => $l['subtotal'],
                'tax' => $l['tax'],
                'total' => $l['total'],
                'savings' => $l['savings'],
                'label' => $l['priceLabel'],
            ])->all(),
            'subtotal' => round(collect($lines)->sum('subtotal'), 2),
            'tax' => round(collect($lines)->sum('tax'), 2),
            'discount' => round(collect($lines)->sum('discount'), 2),
            'total' => round(collect($lines)->sum('total'), 2),
            'savings' => round(collect($lines)->sum('savings'), 2),
        ];
    }

    /**
     * Líneas con precio (producto, unidad, montos) sin guardar nada. Lo usan
     * la cotización en vivo de la caja y las pre-cuentas.
     */
    public function pricedLines(array $data, User $user): array
    {
        $rawItems = collect($data['items'] ?? [])
            ->filter(fn ($i) => isset($i['product_id']) && (float) ($i['quantity'] ?? 0) > 0)
            ->values();

        if ($rawItems->isEmpty()) {
            return [];
        }

        $products = Product::with(['presentations', 'promotions' => fn ($q) => $q->current()])
            ->whereIn('id', $rawItems->pluck('product_id')->unique())
            ->get()
            ->keyBy('id');

        $customer = !empty($data['customer_id']) ? Customer::find($data['customer_id']) : null;

        return $this->priceLines($rawItems, $products, $customer, $user);
    }

    /**
     * Precio de cada línea. El precio por unidad base es el MENOR entre:
     *  - el precio normal;
     *  - el precio por mayor, si el cliente es mayorista o si la cantidad del
     *    producto en el carrito llega al mínimo para por mayor;
     *  - el precio de la oferta vigente.
     * Encima se aplica la oferta "N por RD$ X" (como descuento) y el descuento
     * manual (requiere permiso). Las presentaciones con precio propio (Caja a
     * 2,600) y el precio manual no reciben ofertas.
     */
    private function priceLines(\Illuminate\Support\Collection $rawItems, \Illuminate\Support\Collection $products, ?Customer $customer, User $user): array
    {
        // Para el mínimo de por mayor cuenta todo el producto en el carrito (en unidad base)
        $baseByProduct = [];

        foreach ($rawItems as $raw) {
            $product = $products->get($raw['product_id']);
            $option = $product?->unitOption($raw['unit'] ?? null);

            if ($option) {
                $baseByProduct[$product->id] = ($baseByProduct[$product->id] ?? 0) + (float) $raw['quantity'] * $option['factor'];
            }
        }

        $lines = [];

        foreach ($rawItems as $index => $raw) {
            $product = $products->get($raw['product_id']);

            if (!$product || !$product->active) {
                throw ValidationException::withMessages([
                    "items.$index" => 'Producto no disponible.',
                ]);
            }

            // Unidad en que se vende: base, otra unidad de peso (oz) o una presentación (Caja x24)
            $option = $product->unitOption($raw['unit'] ?? null);

            if (!$option) {
                throw ValidationException::withMessages([
                    "items.$index" => "{$product->name}: la unidad de venta seleccionada no está disponible.",
                ]);
            }

            $quantity = round((float) $raw['quantity'], 4);

            if ($option['integer'] && floor($quantity) != $quantity) {
                throw ValidationException::withMessages([
                    "items.$index" => "{$product->name} se vende por " . mb_strtolower($option['label']) . '; la cantidad debe ser entera.',
                ]);
            }

            $baseQuantity = round($quantity * $option['factor'], 4);
            $manualDiscount = round(max(0, (float) ($raw['discount'] ?? 0)), 2);

            if ($manualDiscount > 0 && !$user->can('sales.discount')) {
                throw ValidationException::withMessages([
                    "items.$index" => 'No tiene permiso para aplicar descuentos.',
                ]);
            }

            $taxRate = (float) $product->tax_rate;
            $regular = (float) $product->sale_price;
            $promotion = null;
            $priceSource = null;
            $priceLabel = null;
            $promoDiscount = 0.0;
            $savings = 0.0;

            if ($product->allow_price_change && isset($raw['unit_price']) && $raw['unit_price'] !== '' && $raw['unit_price'] !== null) {
                // Precio manual por unidad vendida
                $unitPrice = round(max(0, (float) $raw['unit_price']), 2);
                $calc = self::calculateLine($quantity, $unitPrice, $taxRate, $manualDiscount);
                $priceSource = 'manual';
            } elseif ($option['own_price']) {
                // Presentación con precio propio (la caja puede salir más barata)
                $unitPrice = $option['price'];
                $calc = self::calculateLine($quantity, $unitPrice, $taxRate, $manualDiscount);
            } else {
                // Precio por unidad base: el menor entre normal, por mayor y oferta
                $effective = $regular;

                $wholesale = (float) $product->wholesale_price;
                $minQty = (float) $product->wholesale_min_qty;

                if ($wholesale > 0 && $wholesale < $effective
                    && (($customer?->wholesale) || ($minQty > 0 && ($baseByProduct[$product->id] ?? 0) + 0.00005 >= $minQty))) {
                    $effective = $wholesale;
                    $priceSource = 'wholesale';
                    $priceLabel = 'Precio por mayor';
                }

                $pricePromo = $product->currentPromotion('price');

                if ($pricePromo && (float) $pricePromo->price < $effective) {
                    $effective = (float) $pricePromo->price;
                    $promotion = $pricePromo;
                    $priceSource = 'promo';
                    $priceLabel = $pricePromo->short_label;
                }

                // "Lleve N por RD$ X": solo en la unidad base de productos por unidad
                $bundle = $product->currentPromotion('bundle');

                if ($bundle && $option['key'] === 'base' && !$product->is_weighted && $bundle->bundle_qty > 0
                    && $quantity >= $bundle->bundle_qty) {
                    $groups = intdiv((int) $quantity, (int) $bundle->bundle_qty);
                    $perGroup = round($bundle->bundle_qty * $effective - (float) $bundle->bundle_price, 2);

                    if ($perGroup > 0) {
                        $promoDiscount = round($groups * $perGroup, 2);
                        $promotion = $bundle;
                        $priceSource = 'promo';
                        $priceLabel = $bundle->short_label;
                    }
                }

                $unitPrice = round($effective * $option['factor'], 4);
                $calc = self::calculateLine($baseQuantity, $effective, $taxRate, $manualDiscount + $promoDiscount);

                if ($priceSource) {
                    // Ahorro del cliente = lo que costaría a precio normal - lo que paga
                    $regularTotal = self::calculateLine($baseQuantity, $regular, $taxRate)['total'];
                    $savings = max(0, round($regularTotal - $calc['total'], 2));
                }
            }

            $lines[] = compact('product', 'option', 'quantity', 'baseQuantity', 'unitPrice', 'promotion', 'priceSource', 'priceLabel', 'savings', 'manualDiscount')
                + ['regularPrice' => $regular]
                + $calc;
        }

        return $lines;
    }

    /**
     * Valida pagos y calcula el cambio. El efectivo es el único medio que
     * puede exceder lo adeudado (se devuelve cambio). Lo que se guarda en
     * sale_payments es el monto aplicado a la factura.
     *
     * @return array{0: array, 1: float, 2: float}
     */
    private function normalizePayments(array $rawPayments, float $total, ?Customer $customer): array
    {
        $payments = collect($rawPayments)
            ->filter(fn ($p) => (float) ($p['amount'] ?? 0) > 0)
            ->map(fn ($p) => [
                'method' => (string) ($p['method'] ?? ''),
                'amount' => round((float) $p['amount'], 2),
                'reference' => isset($p['reference']) ? (trim((string) $p['reference']) ?: null) : null,
            ])
            ->values();

        if ($payments->isEmpty()) {
            throw ValidationException::withMessages(['payments' => 'Debe registrar al menos un pago.']);
        }

        foreach ($payments as $p) {
            if (!array_key_exists($p['method'], Sale::PAYMENT_METHODS)) {
                throw ValidationException::withMessages(['payments' => 'Método de pago no válido.']);
            }
        }

        if ($payments->contains('method', 'credit') && !$customer) {
            throw ValidationException::withMessages(['payments' => 'Para vender a crédito debe seleccionar un cliente.']);
        }

        $tendered = round($payments->sum('amount'), 2);
        $nonCash = round($payments->where('method', '!=', 'cash')->sum('amount'), 2);
        $cash = round($payments->where('method', 'cash')->sum('amount'), 2);

        if ($tendered + 0.001 < $total) {
            throw ValidationException::withMessages([
                'payments' => 'El pago (RD$ ' . number_format($tendered, 2) . ') no cubre el total (RD$ ' . number_format($total, 2) . ').',
            ]);
        }

        if ($nonCash - 0.001 > $total) {
            throw ValidationException::withMessages([
                'payments' => 'Los pagos con tarjeta, transferencia, cheque o crédito no pueden exceder el total.',
            ]);
        }

        $change = round($tendered - $total, 2);

        if ($change > $cash + 0.001) {
            throw ValidationException::withMessages(['payments' => 'Solo se puede dar cambio sobre pagos en efectivo.']);
        }

        // El efectivo aplicado es lo entregado menos el cambio
        $cashApplied = round($cash - $change, 2);

        // Todo el efectivo se consolida en una sola línea; los demás medios
        // se guardan tal cual (cada voucher de tarjeta con su referencia).
        $normalized = $payments->where('method', '!=', 'cash')->values()->all();

        if ($cashApplied > 0) {
            array_unshift($normalized, ['method' => 'cash', 'amount' => $cashApplied, 'reference' => null]);
        }

        return [$normalized, $tendered, $change];
    }

    private function validateFiscalData(string $ncfType, ?string $documentType, ?string $documentNumber, float $total, CompanySetting $settings): void
    {
        $allowed = $settings->ecf_enabled
            ? NcfSequence::SALE_TYPES['electronic']
            : NcfSequence::SALE_TYPES['traditional'];

        if (!in_array($ncfType, $allowed, true)) {
            throw ValidationException::withMessages(['ncf_type' => 'Seleccione un tipo de comprobante válido.']);
        }

        $isFinalConsumer = in_array($ncfType, NcfSequence::FINAL_CONSUMER_TYPES, true);

        if ($isFinalConsumer) {
            if ($total >= (float) config('pos.final_consumer_id_threshold') && !$documentNumber) {
                throw ValidationException::withMessages([
                    'customer_document_number' => 'Para facturas de consumo desde RD$ ' . number_format((float) config('pos.final_consumer_id_threshold'), 2) . ' se requiere la cédula o RNC del cliente.',
                ]);
            }

            return;
        }

        if (!$documentNumber) {
            throw ValidationException::withMessages([
                'customer_document_number' => 'Este tipo de comprobante requiere el RNC o cédula del cliente.',
            ]);
        }

        if (!in_array(strlen($documentNumber), [9, 11], true)) {
            throw ValidationException::withMessages([
                'customer_document_number' => 'El RNC debe tener 9 dígitos y la cédula 11.',
            ]);
        }
    }

    /**
     * Anula una venta: devuelve el stock y registra la salida de dinero en
     * caja. Nunca se borra el registro (el comprobante debe quedar para el 608).
     */
    public function void(Sale $sale, string $reason, User $user, string $voidType = '04'): Sale
    {
        return DB::transaction(function () use ($sale, $reason, $user, $voidType) {

            $sale = Sale::whereKey($sale->id)->lockForUpdate()->with('items', 'payments')->firstOrFail();

            if ($sale->status === 'voided') {
                throw ValidationException::withMessages(['sale' => 'La venta ya está anulada.']);
            }

            if (\App\Support\FiscalPeriod::isClosed($sale->created_at)) {
                throw ValidationException::withMessages([
                    'sale' => 'Esta venta es de un período fiscal ya cerrado (declarado). No se puede anular; use una nota de crédito.',
                ]);
            }

            if ($sale->creditNotes()->exists()) {
                throw ValidationException::withMessages([
                    'sale' => 'La venta tiene devoluciones registradas; no se puede anular. Use una nota de crédito por lo que falta.',
                ]);
            }

            if ($sale->paymentAllocations()->exists()) {
                throw ValidationException::withMessages([
                    'sale' => 'El cliente ya abonó a esta factura a crédito; no se puede anular. Use una nota de crédito.',
                ]);
            }

            // Un e-CF enviado (o en cola de envío) llega a la DGII aunque se anule
            // aquí; solo uno rechazado por la DGII se puede anular localmente.
            if ($sale->ncf_type && NcfSequence::isElectronic($sale->ncf_type) && $sale->ecf_status !== 'rejected') {
                throw ValidationException::withMessages([
                    'sale' => 'Este e-CF ya fue enviado (o está en cola) a la DGII. Debe emitir una nota de crédito (E34) en lugar de anularlo.',
                ]);
            }

            // El dinero sale del turno original si sigue abierto; si no, del turno actual de quien anula
            $session = CashSession::lockOpen($sale->cash_session_id)
                ?? CashSession::lockOpenFor($user->id);

            if (!$session) {
                throw ValidationException::withMessages([
                    'sale' => 'El turno de esta venta ya cerró. Abra un turno de caja para registrar la devolución del dinero.',
                ]);
            }

            // El efectivo de la venta debe estar en la gaveta para devolverlo
            $cashOut = round((float) $sale->payments->where('method', 'cash')->sum('amount'), 2);

            if ($cashOut > 0) {
                $session->assertCashAvailable($cashOut, 'sale');
            }

            $products = Product::whereIn('id', $sale->items->pluck('product_id')->unique())
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ($sale->items as $item) {
                $this->inventory->move(
                    $products[$item->product_id],
                    (float) $item->base_quantity,
                    'void',
                    'Anulación ' . $sale->invoice_number,
                    $sale,
                    $user->id
                );
            }

            foreach ($sale->payments as $payment) {
                CashMovement::create([
                    'cash_session_id' => $session->id,
                    'user_id' => $user->id,
                    'type' => 'expense',
                    'payment_method' => $payment->method,
                    'amount' => $payment->amount,
                    'description' => 'Anulación ' . $sale->invoice_number,
                    'reference_type' => 'sale_void',
                    'reference_id' => $sale->id,
                ]);
            }

            $sale->update([
                'balance_due' => 0,
                'status' => 'voided',
                'voided_at' => now(),
                'voided_by' => $user->id,
                'void_reason' => $reason,
                'void_type' => $voidType,
            ]);

            ActivityLog::record(
                'sale.void',
                'Anuló la venta ' . $sale->invoice_number
                    . ($sale->ncf_number ? ' (NCF ' . $sale->ncf_number . ')' : '')
                    . ' por RD$ ' . number_format((float) $sale->total, 2) . '. Motivo: ' . $reason,
                $sale
            );

            return $sale;
        });
    }
}
