<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('restaurant_reservations')) {
            Schema::create('restaurant_reservations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('dining_table_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('created_by')->constrained('users');
                $table->string('customer_name');
                $table->string('customer_phone', 20)->nullable();
                $table->dateTime('reservation_at');
                $table->unsignedTinyInteger('guests')->default(1);
                $table->string('status', 12)->default('reserved');
                $table->string('notes', 255)->nullable();
                $table->timestamps();

                $table->index(['reservation_at', 'status']);
            });
        }

        Schema::table('orders', function (Blueprint $table) {
            if (!Schema::hasColumn('orders', 'delivery_status')) {
                $table->string('delivery_status', 16)->nullable()->after('delivery_address');
            }
            if (!Schema::hasColumn('orders', 'courier_name')) {
                $table->string('courier_name', 100)->nullable()->after('delivery_status');
            }
            if (!Schema::hasColumn('orders', 'estimated_delivery_at')) {
                $table->timestamp('estimated_delivery_at')->nullable()->after('courier_name');
            }
        });

        if (!Schema::hasColumn('dining_tables', 'shape')) {
            Schema::table('dining_tables', function (Blueprint $table) {
                $table->string('shape', 12)->default('square')->after('seats');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('dining_tables', 'shape')) {
            Schema::table('dining_tables', fn (Blueprint $table) => $table->dropColumn('shape'));
        }
        if (Schema::hasColumn('orders', 'delivery_status')) {
            Schema::table('orders', fn (Blueprint $table) => $table->dropColumn([
                'delivery_status', 'courier_name', 'estimated_delivery_at',
            ]));
        }
        Schema::dropIfExists('restaurant_reservations');
    }
};
