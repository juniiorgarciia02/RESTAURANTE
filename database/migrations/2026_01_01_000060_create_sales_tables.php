<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->string('invoice_number')->unique();

            $table->foreignId('cash_session_id')->constrained('cash_sessions');
            $table->foreignId('cash_register_id')->constrained('cash_registers');

            // Cliente (snapshot de los datos al momento de facturar)
            $table->foreignId('customer_id')->nullable()->constrained('customers');
            $table->string('customer_name')->nullable();
            $table->string('customer_document_type', 10)->nullable();
            $table->string('customer_document_number', 20)->nullable();

            // Comprobante fiscal
            $table->foreignId('ncf_sequence_id')->nullable()->constrained('ncf_sequences');
            $table->string('ncf_type', 3)->nullable();
            $table->string('ncf_number', 19)->nullable()->unique();
            $table->date('ncf_expiration_date')->nullable();

            // Facturación electrónica (se llena al enviar al PSFE)
            $table->string('ecf_status', 20)->nullable(); // pending, sent, accepted, conditional, rejected, contingency
            $table->string('ecf_track_id')->nullable();
            $table->string('ecf_security_code', 20)->nullable();
            $table->text('ecf_qr_url')->nullable();
            $table->timestamp('ecf_signed_at')->nullable();
            $table->json('ecf_response')->nullable();

            // Montos: subtotal = base imponible (sin ITBIS)
            $table->decimal('subtotal', 12, 2);
            $table->decimal('discount', 12, 2)->default(0);
            $table->decimal('tax', 12, 2)->default(0);
            $table->decimal('total', 12, 2);
            $table->decimal('amount_received', 12, 2)->default(0);
            $table->decimal('change_amount', 12, 2)->default(0);

            // Anulación (nunca se borra una venta con comprobante)
            $table->enum('status', ['completed', 'voided'])->default('completed');
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users');
            $table->string('void_reason')->nullable();

            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();

            $table->index('created_at');
            $table->index(['status', 'created_at']);
        });

        Schema::create('sale_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products');

            // Snapshot del producto al momento de la venta
            $table->string('description');
            $table->string('barcode', 50)->nullable();
            $table->string('unit', 5)->default('unit');

            $table->decimal('quantity', 14, 3);
            $table->decimal('unit_price', 12, 2);   // incluye ITBIS
            $table->decimal('discount', 12, 2)->default(0);
            $table->decimal('tax_rate', 5, 2);
            $table->decimal('subtotal', 12, 2);     // base sin ITBIS
            $table->decimal('tax', 12, 2);          // ITBIS de la línea
            $table->decimal('total', 12, 2);        // subtotal + tax
            $table->decimal('cost_price', 12, 4)->default(0);
            $table->timestamps();
        });

        Schema::create('sale_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->enum('method', ['cash', 'card', 'transfer', 'check', 'credit']);
            $table->decimal('amount', 12, 2);
            $table->string('reference')->nullable(); // # aprobación tarjeta / transferencia
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_payments');
        Schema::dropIfExists('sale_items');
        Schema::dropIfExists('sales');
    }
};
