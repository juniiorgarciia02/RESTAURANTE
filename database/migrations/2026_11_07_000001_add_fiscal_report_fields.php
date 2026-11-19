<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 608: tipo de anulación según la tabla de la DGII
        Schema::table('sales', function (Blueprint $table) {
            $table->string('void_type', 2)->nullable()->after('void_reason');
        });

        // 606: tipo de bienes/servicios y forma de pago de la compra
        Schema::table('purchases', function (Blueprint $table) {
            $table->string('expense_type', 2)->default('09')->after('supplier_ncf');
            $table->string('payment_method', 20)->nullable()->after('payment_status');
        });

        // 606: los gastos con comprobante fiscal (luz, teléfono, alquiler...)
        Schema::table('expenses', function (Blueprint $table) {
            $table->string('supplier_name')->nullable()->after('cash_session_id');
            $table->string('supplier_document_number', 11)->nullable()->after('supplier_name');
            $table->string('ncf', 19)->nullable()->after('supplier_document_number');
            $table->string('expense_type', 2)->default('02')->after('ncf');
            $table->decimal('tax', 12, 2)->default(0)->after('amount'); // ITBIS incluido en amount
            $table->string('payment_method', 20)->default('cash')->after('tax');
        });
    }

    public function down(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->dropColumn(['supplier_name', 'supplier_document_number', 'ncf', 'expense_type', 'tax', 'payment_method']);
        });

        Schema::table('purchases', function (Blueprint $table) {
            $table->dropColumn(['expense_type', 'payment_method']);
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->dropColumn('void_type');
        });
    }
};
