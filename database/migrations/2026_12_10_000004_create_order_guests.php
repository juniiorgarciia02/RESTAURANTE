<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_guests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('name');
            $table->timestamps();
            $table->unique(['order_id', 'position']);
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->foreignId('guest_id')->nullable()->after('order_id')->constrained('order_guests')->nullOnDelete();
        });

        DB::table('orders')
            ->where('type', 'dine_in')
            ->orderBy('id')
            ->chunkById(500, function ($orders) {
                foreach ($orders as $order) {
                    $guestCount = max(1, (int) ($order->guests ?? 1));

                    for ($position = 1; $position <= $guestCount; $position++) {
                        DB::table('order_guests')->insert([
                            'order_id' => $order->id,
                            'position' => $position,
                            'name' => 'Cliente ' . $position,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                }
            });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('guest_id');
        });

        Schema::dropIfExists('order_guests');
    }
};
