<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->decimal('tax_rate', 5, 2)->nullable()->after('unit_price');
        });

        DB::table('order_items')
            ->select('id', 'product_id')
            ->orderBy('id')
            ->chunkById(500, function ($items) {
                $rates = DB::table('products')
                    ->whereIn('id', $items->pluck('product_id'))
                    ->pluck('tax_rate', 'id');

                foreach ($items as $item) {
                    if (isset($rates[$item->product_id])) {
                        DB::table('order_items')
                            ->where('id', $item->id)
                            ->update(['tax_rate' => $rates[$item->product_id]]);
                    }
                }
            });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn('tax_rate');
        });
    }
};
