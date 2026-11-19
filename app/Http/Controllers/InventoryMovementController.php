<?php

namespace App\Http\Controllers;

use App\Models\InventoryMovement;
use App\Models\Product;
use Illuminate\Http\Request;

/**
 * Kardex: historial de entradas y salidas de inventario.
 */
class InventoryMovementController extends Controller
{
    public function index(Request $request)
    {
        $product = $request->filled('product_id') ? Product::find($request->product_id) : null;

        $movements = InventoryMovement::with(['product', 'user'])
            ->when($product, fn ($q) => $q->where('product_id', $product->id))
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->type))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('created_at', '>=', $request->from))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('created_at', '<=', $request->to))
            ->latest('id')
            ->paginate(50)
            ->withQueryString();

        return view('inventory-movements.index', compact('movements', 'product'));
    }
}
