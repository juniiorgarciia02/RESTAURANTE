<?php

namespace App\Services;

use App\Models\CompanySetting;
use App\Models\InventoryMovement;
use App\Models\Modifier;
use App\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class InventoryService
{
    /**
     * Mueve el stock de un producto y deja el rastro en inventory_movements.
     * $quantity con signo: positivo entra, negativo sale.
     * Debe llamarse dentro de una transacción y con el producto bloqueado
     * (lockForUpdate) por el llamador.
     */
    public function move(
        Product $product,
        float $quantity,
        string $type,
        string $description,
        ?Model $reference = null,
        ?int $userId = null
    ): InventoryMovement {
        $before = (float) $product->stock;
        $quantity = round($quantity, 4);
        $after = round($before + $quantity, 4);

        $product->stock = $after;
        $product->save();

        return InventoryMovement::create([
            'product_id' => $product->id,
            'type' => $type,
            'quantity' => $quantity,
            'stock_before' => $before,
            'stock_after' => $after,
            'description' => $description,
            'reference_type' => $reference ? $reference->getMorphClass() : null,
            'reference_id' => $reference?->getKey(),
            'created_by' => $userId ?? auth()->id(),
        ]);
    }

    /**
     * Descuenta del inventario lo vendido, según el modo elegido en Empresa:
     *  - "Solo vender": no se mueve nada.
     *  - "Por recetas": un plato descuenta sus ingredientes (y los de sus modificadores,
     *    p. ej. "queso extra"); un producto que se vende tal cual se descuenta él mismo.
     *
     * @param  int[]  $modifierIds
     */
    public function consumeSale(Product $product, float $quantity, Model $sale, string $description, ?int $userId, array $modifierIds = []): void
    {
        $settings = CompanySetting::current();

        if (!$settings->tracksInventory() || $quantity <= 0) {
            return;
        }

        if ($product->kind !== 'dish') {
            $product = Product::whereKey($product->id)->lockForUpdate()->firstOrFail();

            if (!$settings->allow_negative_stock && (float) $product->stock + 0.00005 < $quantity) {
                throw ValidationException::withMessages([
                    'items' => "Stock insuficiente de {$product->name} (disponible: {$product->formatQuantity($product->stock)}).",
                ]);
            }

            $this->move($product, -$quantity, 'sale', $description, $sale, $userId);

            return;
        }

        $needs = [];
        $recipeItems = $product->recipeItems;

        if ($recipeItems->isEmpty()) {
            throw ValidationException::withMessages([
                'items' => "{$product->name}: configure al menos un ingrediente en la receta antes de venderlo con inventario por recetas.",
            ]);
        }

        foreach ($recipeItems as $item) {
            $needs[$item->ingredient_id] = ($needs[$item->ingredient_id] ?? 0) + $quantity * (float) $item->quantity;
        }
        foreach (Modifier::whereIn('id', $modifierIds)->whereNotNull('ingredient_id')->get() as $modifier) {
            $needs[$modifier->ingredient_id] = ($needs[$modifier->ingredient_id] ?? 0) + $quantity * (float) $modifier->ingredient_quantity;
        }

        $ingredients = Product::whereIn('id', array_keys($needs))
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        foreach ($needs as $ingredientId => $required) {
            $ingredient = $ingredients->get($ingredientId);
            $required = round($required, 4);

            if (!$ingredient) {
                throw ValidationException::withMessages([
                    'items' => "{$product->name}: uno de los ingredientes de la receta ya no está disponible.",
                ]);
            }

            if (!$settings->allow_negative_stock && (float) $ingredient->stock + 0.00005 < $required) {
                throw ValidationException::withMessages([
                    'items' => "Stock insuficiente de {$ingredient->name} (disponible: {$ingredient->formatQuantity($ingredient->stock)}).",
                ]);
            }
        }

        foreach ($ingredients as $ingredient) {
            $required = round($needs[$ingredient->id], 4);

            if ($required > 0) {
                $this->move($ingredient, -$required, 'sale', $description . ' (' . $product->name . ')', $sale, $userId);
            }
        }
    }

    /**
     * Devuelve al inventario todo lo que salió por una venta (anulación).
     * Funciona igual con productos directos y con recetas, porque se basa en lo que realmente se movió.
     */
    public function reverseSale(Model $sale, string $type, string $description, ?int $userId): void
    {
        $moved = InventoryMovement::where('reference_type', $sale->getMorphClass())
            ->where('reference_id', $sale->getKey())
            ->where('type', 'sale')
            ->get()
            ->groupBy('product_id')
            ->map(fn ($rows) => -round($rows->sum('quantity'), 4));

        if ($moved->isEmpty()) {
            return;
        }

        foreach (Product::whereIn('id', $moved->keys())->orderBy('id')->lockForUpdate()->get() as $product) {
            if ($moved[$product->id] > 0) {
                $this->move($product, $moved[$product->id], $type, $description, $sale, $userId);
            }
        }
    }
}
