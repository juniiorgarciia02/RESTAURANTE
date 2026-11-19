<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pre-cuentas / cotizaciones: un papel con precios que NO es venta.
 * No lleva NCF, no cobra, no mueve inventario ni caja. Se convierte en
 * factura (con NCF) cuando el cliente paga.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quotes', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();                  // PC-00000045
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('customer_name', 150)->nullable();
            $table->string('status', 10)->default('pending');        // pending | invoiced | voided
            $table->date('valid_until');
            $table->decimal('subtotal', 12, 2);
            $table->decimal('discount', 12, 2)->default(0);
            $table->decimal('tax', 12, 2);
            $table->decimal('total', 12, 2);
            $table->decimal('savings', 12, 2)->default(0);
            $table->foreignId('sale_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('invoiced_at')->nullable();
            $table->string('void_reason')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->string('notes', 500)->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();

            $table->index(['status', 'valid_until']);
        });

        Schema::create('quote_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quote_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained();
            $table->string('description');
            $table->string('unit_key', 20)->default('base');          // base | w:oz | p:{id}
            $table->string('unit_name', 40)->nullable();
            $table->decimal('quantity', 14, 4);
            $table->decimal('unit_price', 12, 4);
            $table->decimal('discount', 12, 2)->default(0);
            $table->decimal('total', 12, 2);
            $table->string('price_label', 60)->nullable();            // "Oferta: ...", "Precio por mayor"
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quote_items');
        Schema::dropIfExists('quotes');
    }
};
