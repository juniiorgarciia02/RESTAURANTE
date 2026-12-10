<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\PurchaseItem;
use App\Models\SaleItem;
use App\Services\InventoryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->query('search'));

        $products = Product::with('category')
            ->search($search)
            ->when($request->filled('category_id'), fn ($q) => $q->where('category_id', $request->category_id))
            ->when($request->query('filter') === 'low', fn ($q) => $q->where('active', true)->whereColumn('stock', '<=', 'min_stock'))
            ->when($request->query('filter') === 'inactive', fn ($q) => $q->where('active', false))
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        $stats = [
            'total' => Product::count(),
            'active' => Product::where('active', true)->count(),
            'low' => Product::where('active', true)->whereColumn('stock', '<=', 'min_stock')->count(),
        ];

        $categories = ProductCategory::orderBy('name')->get();

        return view('products.index', compact('products', 'search', 'stats', 'categories'));
    }

    public function importForm()
    {
        return view('products.import');
    }

    public function import(Request $request, \App\Services\ProductImportService $importer)
    {
        $request->validate([
            'file' => 'required|file|mimes:csv,txt|max:10240',
        ], [
            'file.mimes' => 'El archivo debe ser CSV. En Excel: Archivo > Guardar como > CSV UTF-8.',
        ]);

        try {
            $result = $importer->import($request->file('file')->getRealPath(), $request->boolean('update_stock'));
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('products.import')->with('import_result', $result);
    }

    public function importTemplate()
    {
        $rows = [
            \App\Services\ProductImportService::HEADERS,
            ['7501234567890', '', 'Refresco Cola 2L', 'BEBIDAS', 'unidad', '125.00', '90.50', '18', '24', '6'],
            ['', '00123', 'Queso de freír', 'LÁCTEOS', 'lb', '185.00', '140.00', 'exento', '30.5', '5'],
            ['7460000000011', '', 'Arroz Selecto 5lb', 'GRANOS', 'unidad', '210.00', '175.00', '0', '50', '10'],
        ];

        $out = fopen('php://temp', 'r+');
        fwrite($out, "\xEF\xBB\xBF");
        foreach ($rows as $row) {
            fputcsv($out, $row, ';');
        }
        rewind($out);

        return response(stream_get_contents($out), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="plantilla_productos.csv"',
        ]);
    }

    /**
     * Búsqueda JSON para compras y ajustes de inventario.
     */
    public function search(Request $request)
    {
        $term = trim((string) $request->query('q'));

        if (mb_strlen($term) < 2) {
            return response()->json([]);
        }

        $products = Product::with('presentations')
            ->search($term)
            ->orderBy('name')
            ->limit(20)
            ->get();

        return response()->json($products->map(fn (Product $p) => $p->only(['id', 'name', 'barcode', 'internal_code', 'unit', 'cost_price', 'sale_price', 'tax_rate', 'stock']) + [
            // Unidades en que se puede comprar (base, lb/oz/kg, Caja x24...)
            'units' => self::purchaseUnits($p),
            // Si se escaneó el código de una caja, se preselecciona esa presentación
            'scanned_unit' => optional($p->presentations->firstWhere('barcode', $term), fn ($pres) => 'p:' . $pres->id),
        ]));
    }

    public static function purchaseUnits(Product $product): array
    {
        return collect($product->unitOptions('purchase'))
            ->map(fn ($o) => ['key' => $o['key'], 'label' => $o['label'], 'factor' => $o['factor'], 'integer' => $o['integer']])
            ->values()
            ->all();
    }

    public function create()
    {
        return view('products.form', [
            'product' => new Product(['active' => true, 'unit' => 'unit', 'tax_rate' => 18]),
            'categories' => ProductCategory::where('active', true)->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request, InventoryService $inventory)
    {
        $data = $this->validated($request);
        $presentations = $this->validatedPresentations($request);
        $initialStock = round((float) $request->input('initial_stock', 0), 4);

        $product = DB::transaction(function () use ($data, $presentations, $initialStock, $inventory) {
            $product = Product::create($data + ['stock' => 0]);
            $this->syncPresentations($product, $presentations);

            if ($initialStock != 0) {
                $inventory->move($product, $initialStock, 'adjustment', 'Inventario inicial', $product);
            }

            return $product;
        });

        ActivityLog::record('product.create', 'Creó el producto ' . $product->name, $product);

        return redirect()
            ->route($request->boolean('create_another') ? 'products.create' : 'products.index')
            ->with('success', 'Producto "' . $product->name . '" creado.');
    }

    public function edit(Product $product)
    {
        return view('products.form', [
            'product' => $product,
            'categories' => ProductCategory::orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, Product $product)
    {
        $data = $this->validated($request, $product);
        $presentations = $this->validatedPresentations($request, $product);

        if ($data['unit'] !== $product->unit && (float) $product->stock != 0) {
            return back()->withInput()->with('error', 'No se puede cambiar la unidad base de un producto con existencia (' . $product->formatQuantity($product->stock) . ' ' . $product->unit . '). Ajuste la existencia a cero primero o use presentaciones.');
        }

        $priceChanged = (float) $product->sale_price !== (float) $data['sale_price'];
        $oldPrice = $product->sale_price;

        DB::transaction(function () use ($product, $data, $presentations) {
            $product->update($data);
            $this->syncPresentations($product, $presentations);
        });

        if ($priceChanged) {
            ActivityLog::record(
                'product.price',
                'Cambió el precio de ' . $product->name . ' de RD$ ' . number_format((float) $oldPrice, 2)
                    . ' a RD$ ' . number_format((float) $product->sale_price, 2),
                $product
            );
        }

        return redirect()->route('products.index')->with('success', 'Producto actualizado.');
    }

    public function destroy(Product $product)
    {
        $used = SaleItem::where('product_id', $product->id)->exists()
            || PurchaseItem::where('product_id', $product->id)->exists();

        if ($used) {
            $product->update(['active' => false]);

            return back()->with('success', '"' . $product->name . '" tiene ventas o compras registradas; se desactivó en lugar de eliminarse.');
        }

        $product->inventoryMovements()->delete();
        $product->delete();

        return back()->with('success', 'Producto eliminado.');
    }

    private function validated(Request $request, ?Product $product = null): array
    {
        $data = $request->validate([
            'category_id' => 'required|exists:product_categories,id',
            'name' => 'required|string|max:150',
            'description' => 'nullable|string|max:1000',
            'barcode' => ['nullable', 'string', 'max:50', Rule::unique('products', 'barcode')->ignore($product?->id)],
            'internal_code' => ['nullable', 'string', 'max:20', Rule::unique('products', 'internal_code')->ignore($product?->id)],
            'unit' => 'required|in:' . implode(',', array_keys(Product::UNITS)),
            'sale_price' => 'required|numeric|min:0',
            'wholesale_price' => 'nullable|numeric|min:0|lt:sale_price',
            'wholesale_min_qty' => 'nullable|numeric|min:0',
            'cost_price' => 'nullable|numeric|min:0',
            'tax_rate' => 'required|in:0,16,18',
            'kind' => 'nullable|in:dish,direct,ingredient',
            'station' => 'nullable|in:kitchen,bar,none',
            'min_stock' => 'nullable|numeric|min:0',
            'initial_stock' => 'nullable|numeric|min:0',
        ], [
            'barcode.unique' => 'Ya existe un producto con ese código de barras.',
            'internal_code.unique' => 'Ya existe un producto con ese código interno.',
            'wholesale_price.lt' => 'El precio por mayor debe ser menor que el precio de venta.',
        ]);

        $data['wholesale_price'] = ($data['wholesale_price'] ?? null) !== null && (float) $data['wholesale_price'] > 0 ? $data['wholesale_price'] : null;
        $data['wholesale_min_qty'] = $data['wholesale_price'] && (float) ($data['wholesale_min_qty'] ?? 0) > 0 ? $data['wholesale_min_qty'] : null;

        unset($data['initial_stock']);

        // El código del producto no puede ser el de una presentación (de este u otro producto)
        $barcode = trim((string) ($data['barcode'] ?? ''));

        if ($barcode !== '' && \App\Models\ProductPresentation::where('barcode', $barcode)->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['barcode' => 'Ese código de barras ya está asignado a una presentación (caja/paquete).']);
        }

        $data['barcode'] = trim((string) ($data['barcode'] ?? '')) ?: null;
        $data['internal_code'] = trim((string) ($data['internal_code'] ?? '')) ?: null;
        $data['description'] = $data['description'] ?? null;
        $data['cost_price'] = $data['cost_price'] ?? 0;
        $data['min_stock'] = $data['min_stock'] ?? 0;
        $data['allow_price_change'] = $request->boolean('allow_price_change');
        $data['active'] = $request->boolean('active');
        $data['kind'] = $data['kind'] ?? 'direct';
        $data['station'] = $data['station'] ?? null;

        return $data;
    }

    /**
     * Presentaciones del formulario (Caja x24, Paquete x6...). Las filas sin
     * nombre se ignoran.
     *
     * @return array<int, array>
     */
    private function validatedPresentations(Request $request, ?Product $product = null): array
    {
        $rows = collect($request->input('presentations', []))
            ->filter(fn ($r) => trim((string) ($r['name'] ?? '')) !== '')
            ->values();

        $request->merge(['presentations' => $rows->all()]);

        $existingIds = $product ? $product->presentations()->pluck('id')->all() : [];

        $request->validate([
            'presentations' => 'array|max:10',
            'presentations.*.id' => ['nullable', 'integer', Rule::in($existingIds)],
            'presentations.*.name' => 'required|string|max:30',
            'presentations.*.factor' => 'required|numeric|gt:0|max:100000',
            'presentations.*.barcode' => 'nullable|string|max:50',
            'presentations.*.sale_price' => 'nullable|numeric|min:0',
        ], [
            'presentations.*.factor.required' => 'Indique cuántas unidades contiene la presentación.',
            'presentations.*.factor.gt' => 'La cantidad que contiene la presentación debe ser mayor que cero.',
        ], [
            'presentations.*.name' => 'nombre de la presentación',
            'presentations.*.factor' => 'contenido de la presentación',
        ]);

        $seen = [];

        return $rows->map(function ($r, $i) use ($request, $product, &$seen) {
            $barcode = trim((string) ($r['barcode'] ?? '')) ?: null;
            $id = !empty($r['id']) ? (int) $r['id'] : null;

            if ($barcode) {
                $taken = in_array($barcode, $seen, true)
                    || $barcode === trim((string) $request->input('barcode'))
                    || Product::where(fn ($q) => $q->where('barcode', $barcode)->orWhere('internal_code', $barcode))
                        ->when($product, fn ($q) => $q->whereKeyNot($product->id))->exists()
                    || \App\Models\ProductPresentation::where('barcode', $barcode)->when($id, fn ($q) => $q->whereKeyNot($id))->exists();

                if ($taken) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        "presentations.$i.barcode" => "El código de barras {$barcode} ya está en uso.",
                    ]);
                }

                $seen[] = $barcode;
            }

            return [
                'id' => $id,
                'name' => trim($r['name']),
                'factor' => round((float) $r['factor'], 4),
                'barcode' => $barcode,
                'sale_price' => ($r['sale_price'] ?? '') === '' || $r['sale_price'] === null ? null : round((float) $r['sale_price'], 2),
                'sellable' => filter_var($r['sellable'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'purchasable' => filter_var($r['purchasable'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'active' => true,
            ];
        })->all();
    }

    private function syncPresentations(Product $product, array $rows): void
    {
        $keep = [];

        foreach ($rows as $row) {
            $id = $row['id'];
            unset($row['id']);

            $presentation = $id
                ? tap($product->presentations()->findOrFail($id))->update($row)
                : $product->presentations()->create($row);

            $keep[] = $presentation->id;
        }

        // Las quitadas se borran: las ventas/compras viejas conservan su nombre y factor
        $product->presentations()->whereNotIn('id', $keep)->delete();
    }
}
