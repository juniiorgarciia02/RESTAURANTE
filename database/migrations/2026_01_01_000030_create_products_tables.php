<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('description')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained('product_categories');

            // Código de barras (EAN/UPC) y código interno / PLU de balanza
            $table->string('barcode', 50)->nullable()->unique();
            $table->string('internal_code', 20)->nullable()->unique();

            $table->string('name');
            $table->text('description')->nullable();

            // unit = se vende por unidad; lb/kg = se vende por peso
            $table->enum('unit', ['unit', 'lb', 'kg'])->default('unit');

            // El precio de venta INCLUYE el ITBIS (como se exhibe en góndola)
            $table->decimal('sale_price', 12, 2);
            $table->decimal('cost_price', 12, 4)->default(0);
            $table->decimal('tax_rate', 5, 2)->default(18); // 18, 16 o 0 (exento)

            $table->decimal('stock', 14, 3)->default(0);
            $table->decimal('min_stock', 14, 3)->default(0);

            $table->boolean('allow_price_change')->default(false);
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->index('name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
        Schema::dropIfExists('product_categories');
    }
};
