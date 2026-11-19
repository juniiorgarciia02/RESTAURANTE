<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_settings', function (Blueprint $table) {
            // Nada con fecha igual o anterior se puede registrar ni modificar (período declarado)
            $table->date('closed_until')->nullable()->after('allow_negative_stock');
            // Aviso al cajero para hacer un retiro de efectivo
            $table->decimal('cash_drawer_limit', 12, 2)->nullable()->after('closed_until');
        });

        Schema::table('purchases', function (Blueprint $table) {
            // B11: comprobante de compras que emite el supermercado a suplidores informales
            $table->foreignId('ncf_sequence_id')->nullable()->after('supplier_ncf')->constrained('ncf_sequences');
            $table->boolean('ncf_issued_by_us')->default(false)->after('ncf_sequence_id');
            $table->decimal('isc', 12, 2)->default(0)->after('tax');
            $table->decimal('other_taxes', 12, 2)->default(0)->after('isc');
            $table->decimal('itbis_withheld', 12, 2)->default(0)->after('other_taxes');
            $table->decimal('isr_withheld', 12, 2)->default(0)->after('itbis_withheld');
            $table->string('isr_withholding_type', 2)->nullable()->after('isr_withheld');
        });

        Schema::table('expenses', function (Blueprint $table) {
            $table->decimal('isc', 12, 2)->default(0)->after('tax');
            $table->decimal('other_taxes', 12, 2)->default(0)->after('isc');
            $table->decimal('itbis_withheld', 12, 2)->default(0)->after('other_taxes');
            $table->decimal('isr_withheld', 12, 2)->default(0)->after('itbis_withheld');
            $table->string('isr_withholding_type', 2)->nullable()->after('isr_withheld');
        });

        // Retenciones que hace el cliente (empresas / Estado) al pagar una factura
        Schema::table('customer_payment_allocations', function (Blueprint $table) {
            $table->decimal('itbis_withheld', 12, 2)->default(0)->after('amount');
            $table->decimal('isr_withheld', 12, 2)->default(0)->after('itbis_withheld');
        });
    }

    public function down(): void
    {
        Schema::table('customer_payment_allocations', function (Blueprint $table) {
            $table->dropColumn(['itbis_withheld', 'isr_withheld']);
        });

        Schema::table('expenses', function (Blueprint $table) {
            $table->dropColumn(['isc', 'other_taxes', 'itbis_withheld', 'isr_withheld', 'isr_withholding_type']);
        });

        Schema::table('purchases', function (Blueprint $table) {
            $table->dropConstrainedForeignId('ncf_sequence_id');
            $table->dropColumn(['ncf_issued_by_us', 'isc', 'other_taxes', 'itbis_withheld', 'isr_withheld', 'isr_withholding_type']);
        });

        Schema::table('company_settings', function (Blueprint $table) {
            $table->dropColumn(['closed_until', 'cash_drawer_limit']);
        });
    }
};
