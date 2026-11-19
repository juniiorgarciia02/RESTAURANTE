<?php

namespace App\Http\Controllers;

use App\Models\InventoryMovement;
use App\Models\Product;
use App\Services\InventoryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InventoryAdjustmentController extends Controller
{
    public function index()
    {
        $adjustments = InventoryMovement::with(['product', 'user'])
            ->where('type', 'adjustment')
            ->latest('id')
            ->paginate(25);

        return view('inventory-adjustments.index', compact('adjustments'));
    }

    public function create(Request $request)
    {
        $product = $request->filled('product_id') ? Product::find($request->product_id) : null;

        return view('inventory-adjustments.create', compact('product'));
    }

    /**
     * Conteo físico: se indica la existencia real y el sistema registra la
     * diferencia como ajuste.
     */
    public function store(Request $request, InventoryService $inventory)
    {
        $data = $request->validate([
            'product_id' => 'required|exists:products,id',
            'physical_stock' => 'required|numeric|min:0',
            'description' => 'required|string|max:255',
        ], [
            'product_id.required' => 'Seleccione un producto.',
            'description.required' => 'Indique el motivo del ajuste.',
        ]);

        $result = DB::transaction(function () use ($data, $inventory) {
            $product = Product::whereKey($data['product_id'])->lockForUpdate()->first();

            $physical = round((float) $data['physical_stock'], 4);

            if (!$product->is_weighted && floor($physical) != $physical) {
                return 'Este producto se vende por unidad; la existencia debe ser un número entero.';
            }

            $difference = round($physical - (float) $product->stock, 4);

            if ($difference == 0) {
                return 'La existencia física es igual a la del sistema; no hay nada que ajustar.';
            }

            $inventory->move($product, $difference, 'adjustment', $data['description'], $product);

            return $product;
        });

        if (is_string($result)) {
            return back()->withInput()->with('error', $result);
        }

        return redirect()
            ->route('inventory-adjustments.create')
            ->with('success', 'Ajuste de "' . $result->name . '" registrado. Nueva existencia: ' . $result->formatQuantity($result->stock));
    }
}
