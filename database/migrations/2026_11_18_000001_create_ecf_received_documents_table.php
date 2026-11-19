<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lo que otros contribuyentes (o la DGII en la certificación) le envían a la empresa:
 * e-CF de proveedores (recepción) y aprobaciones comerciales de los clientes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ecf_received_documents', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 10);                 // ecf | approval
            $table->string('rnc_emisor', 11);
            $table->string('rnc_comprador', 11)->nullable();
            $table->string('encf', 13);
            $table->string('ecf_type', 2)->nullable();
            $table->decimal('total', 16, 2)->nullable();
            $table->string('fecha_emision', 10)->nullable(); // dd-mm-aaaa, tal cual viene en el XML
            $table->string('status', 20);               // received | not_received | approved | rejected
            $table->string('reason')->nullable();       // motivo de no recibido / de rechazo
            $table->string('file_path')->nullable();    // XML recibido
            $table->string('response_path')->nullable(); // acuse de recibo (ARECF) firmado
            $table->string('ip', 45)->nullable();
            $table->timestamps();

            $table->index(['rnc_emisor', 'encf']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ecf_received_documents');
    }
};
