<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Foto" del inventario valorizado al cierre de cada mes: existencia y
 * costo promedio de cada producto ese día. El contador la necesita para el
 * costo de ventas y el balance (el costo cambia con cada compra).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_snapshots', function (Blueprint $table) {
            $table->id();
            $table->char('period', 6);                   // AAAAMM
            $table->date('snapshot_date');
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->decimal('stock', 14, 4);
            $table->decimal('cost_price', 12, 4);
            $table->decimal('value', 14, 2);
            $table->timestamps();

            $table->unique(['period', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_snapshots');
    }
};
