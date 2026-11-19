<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            // 0 = no se le vende a crédito
            $table->decimal('credit_limit', 12, 2)->default(0)->after('address');
            $table->unsignedSmallInteger('credit_days')->default(30)->after('credit_limit');
        });

        Schema::table('sales', function (Blueprint $table) {
            // Lo que el cliente todavía debe de esta factura (pagos a crédito)
            $table->decimal('balance_due', 12, 2)->default(0)->after('change_amount');
            $table->date('due_date')->nullable()->after('balance_due');
            $table->index(['customer_id', 'balance_due']);
        });

        Schema::create('customer_payments', function (Blueprint $table) {
            $table->id();
            $table->string('number')->unique();
            $table->foreignId('customer_id')->constrained('customers');
            $table->foreignId('cash_session_id')->nullable()->constrained('cash_sessions');
            $table->enum('method', ['cash', 'card', 'transfer', 'check']);
            $table->decimal('amount', 12, 2);
            $table->string('reference')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
        });

        Schema::create('customer_payment_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_payment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sale_id')->constrained('sales');
            $table->decimal('amount', 12, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_payment_allocations');
        Schema::dropIfExists('customer_payments');

        Schema::table('sales', function (Blueprint $table) {
            $table->dropIndex(['customer_id', 'balance_due']);
            $table->dropColumn(['balance_due', 'due_date']);
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn(['credit_limit', 'credit_days']);
        });
    }
};
