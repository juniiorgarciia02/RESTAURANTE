<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ofertas (precio especial por fechas o "N por RD$ X") y precio al por mayor
 * (por cantidad o para clientes mayoristas).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('promotions', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('type', 10);                          // price | bundle
            $table->decimal('price', 12, 2)->nullable();          // price: precio especial por unidad base
            $table->unsignedInteger('bundle_qty')->nullable();    // bundle: lleve N...
            $table->decimal('bundle_price', 12, 2)->nullable();   // ...por RD$ X (2x1 = 2 por el precio de 1)
            $table->date('starts_at');
            $table->date('ends_at');
            $table->boolean('active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['product_id', 'active', 'starts_at', 'ends_at']);
        });

        Schema::table('products', function (Blueprint $table) {
            $table->decimal('wholesale_price', 12, 2)->nullable()->after('sale_price');
            $table->decimal('wholesale_min_qty', 14, 4)->nullable()->after('wholesale_price');
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->boolean('wholesale')->default(false)->after('credit_days');
        });

        Schema::table('sale_items', function (Blueprint $table) {
            $table->decimal('regular_price', 12, 2)->nullable()->after('unit_price');   // precio normal por unidad base
            $table->string('price_source', 12)->nullable()->after('regular_price');      // promo | wholesale | manual
            $table->foreignId('promotion_id')->nullable()->after('price_source')->constrained()->nullOnDelete();
            $table->decimal('savings', 12, 2)->default(0)->after('promotion_id');        // ahorro del cliente en la línea
        });
    }

    public function down(): void
    {
        Schema::table('sale_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('promotion_id');
            $table->dropColumn(['regular_price', 'price_source', 'savings']);
        });

        Schema::table('customers', fn (Blueprint $table) => $table->dropColumn('wholesale'));
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn(['wholesale_price', 'wholesale_min_qty']));
        Schema::dropIfExists('promotions');
    }
};
