<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Unidad base + presentaciones.
 *
 *  - El inventario de cada producto se lleva SIEMPRE en su unidad base
 *    (unidad, lb, kg u oz) y ahora con 4 decimales (1 oz = 0.0625 lb).
 *  - Una presentación (Caja x24, Paquete x6, Saco 50 lb...) equivale a
 *    "factor" unidades base y puede tener su propio código de barras y precio.
 *  - En ventas, compras y devoluciones, "quantity" es la cantidad en la
 *    unidad en que se vendió/compró (2 cajas, 4 oz) y "base_quantity" lo que
 *    se movió del inventario (48 unidades, 0.25 lb).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('unit', 5)->default('unit')->change(); // antes enum unit/lb/kg; ahora también oz
            $table->decimal('stock', 14, 4)->default(0)->change();
            $table->decimal('min_stock', 14, 4)->default(0)->change();
        });

        Schema::create('product_presentations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('name', 40);                         // Caja, Paquete, Fardo, Saco...
            $table->decimal('factor', 14, 4);                   // unidades base que contiene
            $table->string('barcode', 50)->nullable()->unique();
            $table->decimal('sale_price', 12, 2)->nullable();   // null = factor x precio base
            $table->boolean('sellable')->default(true);
            $table->boolean('purchasable')->default(true);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::table('sale_items', function (Blueprint $table) {
            $table->decimal('quantity', 14, 4)->change();
            $table->decimal('unit_price', 12, 4)->change();
            $table->foreignId('presentation_id')->nullable()->after('product_id')->constrained('product_presentations')->nullOnDelete();
            $table->string('unit_name', 40)->nullable()->after('unit');
            $table->decimal('unit_factor', 14, 4)->default(1)->after('unit_name');
            $table->decimal('base_quantity', 14, 4)->default(0)->after('quantity');
        });

        Schema::table('credit_note_items', function (Blueprint $table) {
            $table->decimal('quantity', 14, 4)->change();
            $table->decimal('unit_price', 12, 4)->change();
            $table->string('unit_name', 40)->nullable()->after('unit');
            $table->decimal('unit_factor', 14, 4)->default(1)->after('unit_name');
            $table->decimal('base_quantity', 14, 4)->default(0)->after('quantity');
        });

        Schema::table('purchase_items', function (Blueprint $table) {
            $table->decimal('quantity', 14, 4)->change();
            $table->foreignId('presentation_id')->nullable()->after('product_id')->constrained('product_presentations')->nullOnDelete();
            $table->string('unit_name', 40)->nullable()->after('presentation_id');
            $table->decimal('unit_factor', 14, 4)->default(1)->after('unit_name');
            $table->decimal('base_quantity', 14, 4)->default(0)->after('quantity');
        });

        Schema::table('inventory_movements', function (Blueprint $table) {
            $table->decimal('quantity', 14, 4)->change();
            $table->decimal('stock_before', 14, 4)->change();
            $table->decimal('stock_after', 14, 4)->change();
        });

        // Datos existentes: todo se vendió/compró en la unidad base
        DB::table('sale_items')->update(['base_quantity' => DB::raw('quantity'), 'unit_factor' => 1]);
        DB::table('credit_note_items')->update(['base_quantity' => DB::raw('quantity'), 'unit_factor' => 1]);
        DB::table('purchase_items')->update(['base_quantity' => DB::raw('quantity'), 'unit_factor' => 1]);
    }

    public function down(): void
    {
        Schema::table('purchase_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('presentation_id');
            $table->dropColumn(['unit_name', 'unit_factor', 'base_quantity']);
        });

        Schema::table('credit_note_items', function (Blueprint $table) {
            $table->dropColumn(['unit_name', 'unit_factor', 'base_quantity']);
        });

        Schema::table('sale_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('presentation_id');
            $table->dropColumn(['unit_name', 'unit_factor', 'base_quantity']);
        });

        Schema::dropIfExists('product_presentations');
    }
};
