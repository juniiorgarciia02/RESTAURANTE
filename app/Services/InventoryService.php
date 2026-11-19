<?php

namespace App\Services;

use App\Models\InventoryMovement;
use App\Models\Product;
use Illuminate\Database\Eloquent\Model;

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
}
