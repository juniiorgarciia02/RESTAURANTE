<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Certificado digital para enviar e-CF directo a la DGII (conector "dgii", sin PSFE).
 * El archivo se guarda en storage/app/private (no accesible desde la web) y la
 * contraseña cifrada con la APP_KEY.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_settings', function (Blueprint $table) {
            $table->string('ecf_certificate_path')->nullable()->after('ecf_api_key');
            $table->text('ecf_certificate_password')->nullable()->after('ecf_certificate_path'); // cifrada
        });
    }

    public function down(): void
    {
        Schema::table('company_settings', function (Blueprint $table) {
            $table->dropColumn(['ecf_certificate_path', 'ecf_certificate_password']);
        });
    }
};
