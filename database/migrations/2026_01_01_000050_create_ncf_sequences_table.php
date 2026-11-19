<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Rangos autorizados por la DGII. Sirve tanto para NCF tradicionales
        // (B01, B02...) como para e-NCF (E31, E32...).
        Schema::create('ncf_sequences', function (Blueprint $table) {
            $table->id();
            $table->string('ncf_type', 3);
            $table->unsignedBigInteger('range_from');
            $table->unsignedBigInteger('range_to');
            $table->unsignedBigInteger('next_number');
            $table->date('expiration_date');
            $table->boolean('active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->timestamps();

            $table->index(['ncf_type', 'active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ncf_sequences');
    }
};
