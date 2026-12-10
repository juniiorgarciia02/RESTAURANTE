<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->string('kitchen_alert_type', 30)->nullable();
            $table->string('kitchen_alert_note')->nullable();
            $table->timestamp('kitchen_alerted_at')->nullable();
            $table->foreignId('kitchen_alerted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('kitchen_alert_acknowledged_at')->nullable();
            $table->foreignId('kitchen_alert_acknowledged_by')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('kitchen_alerted_by');
            $table->dropConstrainedForeignId('kitchen_alert_acknowledged_by');
            $table->dropColumn([
                'kitchen_alert_type',
                'kitchen_alert_note',
                'kitchen_alerted_at',
                'kitchen_alert_acknowledged_at',
            ]);
        });
    }
};
