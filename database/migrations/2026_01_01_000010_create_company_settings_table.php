<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_settings', function (Blueprint $table) {
            $table->id();

            // Datos generales
            $table->string('name');
            $table->string('commercial_name')->nullable();
            $table->string('rnc', 11)->nullable();
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->string('website')->nullable();
            $table->text('address')->nullable();
            $table->string('logo')->nullable();
            $table->string('facebook')->nullable();
            $table->string('instagram')->nullable();
            $table->string('currency', 3)->default('DOP');
            $table->text('receipt_footer')->nullable();

            // Fiscal
            $table->boolean('ncf_enabled')->default(false);
            $table->boolean('ecf_enabled')->default(false);

            // Etiquetas de balanza (código de barras con peso/precio embebido)
            $table->boolean('scale_barcode_enabled')->default(false);
            $table->string('scale_barcode_prefix', 2)->default('2');
            $table->unsignedTinyInteger('scale_item_code_length')->default(5);
            $table->enum('scale_value_type', ['weight', 'price'])->default('weight');
            $table->unsignedTinyInteger('scale_value_decimals')->default(3);

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_settings');
    }
};
