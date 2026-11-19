<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Product;
use App\Models\Promotion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Ofertas: precio especial por fechas y "lleve N por RD$ X" (2x1, 3x100).
 * Se aplican solas en la caja mientras estén vigentes.
 */
class PromotionController extends Controller
{
    public function index(Request $request)
    {
        $filter = $request->query('filter', 'current');
        $today = now()->toDateString();

        $promotions = Promotion::with('product')
            ->when($filter === 'current', fn ($q) => $q->current())
            ->when($filter === 'upcoming', fn ($q) => $q->where('active', true)->whereDate('starts_at', '>', $today))
            ->when($filter === 'ended', fn ($q) => $q->where(fn ($q) => $q->where('active', false)->orWhereDate('ends_at', '<', $today)))
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('promotions.index', compact('promotions', 'filter'));
    }

    public function create(Request $request)
    {
        $promotion = new Promotion([
            'type' => 'price',
            'starts_at' => today(),
            'ends_at' => today()->addDays(7),
            'active' => true,
            'product_id' => $request->query('product_id'),
        ]);

        return view('promotions.form', ['promotion' => $promotion, 'product' => $promotion->product_id ? Product::find($promotion->product_id) : null]);
    }

    public function store(Request $request)
    {
        $promotion = Promotion::create($this->validated($request) + ['created_by' => Auth::id()]);

        ActivityLog::record('promotion.create', 'Creó la oferta "' . $promotion->name . '" para ' . $promotion->product->name, $promotion);

        return redirect()->route('promotions.index')->with('success', 'Oferta creada. Se aplica sola en la caja durante las fechas indicadas.');
    }

    public function edit(Promotion $promotion)
    {
        return view('promotions.form', ['promotion' => $promotion, 'product' => $promotion->product]);
    }

    public function update(Request $request, Promotion $promotion)
    {
        $promotion->update($this->validated($request));

        ActivityLog::record('promotion.update', 'Modificó la oferta "' . $promotion->name . '"', $promotion);

        return redirect()->route('promotions.index')->with('success', 'Oferta actualizada.');
    }

    /** Terminar una oferta (no se borra: las ventas la referencian). */
    public function destroy(Promotion $promotion)
    {
        $promotion->update(['active' => false]);

        ActivityLog::record('promotion.end', 'Terminó la oferta "' . $promotion->name . '"', $promotion);

        return back()->with('success', 'Oferta terminada.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:80',
            'product_id' => 'required|exists:products,id',
            'type' => 'required|in:' . implode(',', array_keys(Promotion::TYPES)),
            'price' => 'nullable|required_if:type,price|numeric|min:0',
            'bundle_qty' => 'nullable|required_if:type,bundle|integer|min:2|max:1000',
            'bundle_price' => 'nullable|required_if:type,bundle|numeric|min:0',
            'starts_at' => 'required|date',
            'ends_at' => 'required|date|after_or_equal:starts_at',
        ], [
            'price.required_if' => 'Indique el precio de oferta.',
            'bundle_qty.required_if' => 'Indique cuántas unidades lleva el cliente.',
            'bundle_qty.min' => 'La cantidad de la oferta debe ser al menos 2.',
            'bundle_price.required_if' => 'Indique cuánto paga por esas unidades.',
            'ends_at.after_or_equal' => 'La fecha final debe ser igual o posterior a la inicial.',
        ], [
            'product_id' => 'producto',
            'starts_at' => 'desde',
            'ends_at' => 'hasta',
        ]);

        $product = Product::findOrFail($data['product_id']);

        if ($data['type'] === 'price') {
            if ((float) $data['price'] >= (float) $product->sale_price) {
                throw \Illuminate\Validation\ValidationException::withMessages(['price' => 'El precio de oferta debe ser menor que el precio normal (RD$ ' . number_format((float) $product->sale_price, 2) . ').']);
            }
            $data['bundle_qty'] = null;
            $data['bundle_price'] = null;
        } else {
            if ($product->is_weighted) {
                throw \Illuminate\Validation\ValidationException::withMessages(['type' => 'Las ofertas "lleve N por X" son para productos por unidad. Para productos por peso use precio especial.']);
            }
            if ((float) $data['bundle_price'] >= $data['bundle_qty'] * (float) $product->sale_price) {
                throw \Illuminate\Validation\ValidationException::withMessages(['bundle_price' => 'La oferta debe salir más barata que ' . $data['bundle_qty'] . ' unidades a precio normal (RD$ ' . number_format($data['bundle_qty'] * (float) $product->sale_price, 2) . ').']);
            }
            $data['price'] = null;
        }

        $data['active'] = $request->boolean('active', true);

        return $data;
    }
}
