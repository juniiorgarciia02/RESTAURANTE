<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_dining_table', function (Blueprint $table) {
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('dining_table_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->primary(['order_id', 'dining_table_id']);
            $table->index(['dining_table_id', 'order_id']);
        });

        Schema::table('dining_tables', function (Blueprint $table) {
            $table->foreignId('active_order_id')->nullable()->after('dining_area_id')->constrained('orders')->nullOnDelete();
        });

        DB::table('orders')
            ->whereNotNull('dining_table_id')
            ->orderBy('id')
            ->chunkById(500, function ($orders) {
                foreach ($orders as $order) {
                    DB::table('order_dining_table')->insertOrIgnore([
                        'order_id' => $order->id,
                        'dining_table_id' => $order->dining_table_id,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                    if ($order->status === 'open') {
                        DB::table('dining_tables')
                            ->where('id', $order->dining_table_id)
                            ->update(['active_order_id' => $order->id]);
                    }
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_dining_table');

        Schema::table('dining_tables', function (Blueprint $table) {
            $table->dropConstrainedForeignId('active_order_id');
        });
    }
};
