<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('credit_notes', function (Blueprint $table) {
            $table->id();
            $table->string('number')->unique();                 // control interno NC-00000001
            $table->foreignId('sale_id')->constrained('sales');
            $table->foreignId('cash_session_id')->nullable()->constrained('cash_sessions');

            // Comprobante (B04 / E34) y el NCF de la factura que modifica
            $table->foreignId('ncf_sequence_id')->nullable()->constrained('ncf_sequences');
            $table->string('ncf_type', 3)->nullable();
            $table->string('ncf_number', 19)->nullable()->unique();
            $table->date('ncf_expiration_date')->nullable();
            $table->string('modified_ncf', 19)->nullable();

            // e-CF
            $table->string('ecf_status', 20)->nullable();
            $table->string('ecf_track_id')->nullable();
            $table->string('ecf_security_code', 20)->nullable();
            $table->text('ecf_qr_url')->nullable();
            $table->timestamp('ecf_signed_at')->nullable();
            $table->json('ecf_response')->nullable();

            $table->string('reason');
            $table->enum('refund_method', ['cash', 'card', 'transfer', 'account']);
            $table->decimal('subtotal', 12, 2);
            $table->decimal('tax', 12, 2);
            $table->decimal('total', 12, 2);

            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();

            $table->index('created_at');
        });

        Schema::create('credit_note_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('credit_note_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sale_item_id')->constrained('sale_items');
            $table->foreignId('product_id')->constrained('products');
            $table->string('description');
            $table->string('unit', 5)->default('unit');
            $table->decimal('quantity', 14, 3);
            $table->decimal('unit_price', 12, 2);
            $table->decimal('tax_rate', 5, 2);
            $table->decimal('subtotal', 12, 2);
            $table->decimal('tax', 12, 2);
            $table->decimal('total', 12, 2);
            $table->boolean('restocked')->default(true);   // false = producto dañado, no vuelve al inventario
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_note_items');
        Schema::dropIfExists('credit_notes');
    }
};
