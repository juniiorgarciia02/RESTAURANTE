<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Restaurante y bar: menú (cocina / bar), recetas, modificadores, salón (áreas y mesas),
 * pedidos con sus comandas y propina legal.
 */
return new class extends Migration
{
    public function up(): void
    {
        /* ---------------- Menú ---------------- */

        Schema::table('product_categories', function (Blueprint $table) {
            // Dónde se preparan los productos de la categoría: kitchen | bar | none (no pasa por estación)
            $table->string('station', 10)->default('kitchen');
            $table->unsignedInteger('sort')->default(0);
        });

        Schema::table('products', function (Blueprint $table) {
            // dish = plato con receta; direct = se vende tal cual (cerveza, refresco); ingredient = insumo, no se vende
            $table->string('kind', 12)->default('direct');
            $table->string('station', 10)->nullable(); // null = la de su categoría
            $table->unsignedInteger('sort')->default(0);
        });

        Schema::create('recipe_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();   // el plato
            $table->foreignId('ingredient_id')->constrained('products');                  // el insumo
            $table->decimal('quantity', 14, 4);                                            // en la unidad del insumo
            $table->timestamps();

            $table->unique(['product_id', 'ingredient_id']);
        });

        Schema::create('modifier_groups', function (Blueprint $table) {
            $table->id();
            $table->string('name');                               // "Término", "Acompañante", "Extras"
            $table->unsignedTinyInteger('min_select')->default(0); // 1 = obligatorio
            $table->unsignedTinyInteger('max_select')->default(1); // 0 = sin límite
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('modifiers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('modifier_group_id')->constrained()->cascadeOnDelete();
            $table->string('name');                                 // "Término medio", "Sin cebolla", "Queso extra"
            $table->decimal('price', 12, 2)->default(0);            // se suma al precio del plato (con ITBIS)
            $table->foreignId('ingredient_id')->nullable()->constrained('products'); // inventario por recetas
            $table->decimal('ingredient_quantity', 14, 4)->default(0);
            $table->unsignedInteger('sort')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('modifier_group_product', function (Blueprint $table) {
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('modifier_group_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('sort')->default(0);
            $table->primary(['product_id', 'modifier_group_id']);
        });

        /* ---------------- Salón ---------------- */

        Schema::create('dining_areas', function (Blueprint $table) {
            $table->id();
            $table->string('name');                       // Salón, Terraza, Barra
            $table->unsignedInteger('sort')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('dining_tables', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dining_area_id')->constrained();
            $table->string('name', 20);                   // "1", "T3", "Barra 2"
            $table->unsignedTinyInteger('seats')->default(4);
            $table->unsignedInteger('sort')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        /* ---------------- Pedidos ---------------- */

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();
            $table->string('type', 10)->default('dine_in');   // dine_in | takeout | delivery
            $table->foreignId('dining_table_id')->nullable()->constrained();
            $table->foreignId('waiter_id')->constrained('users');
            $table->unsignedTinyInteger('guests')->nullable();
            $table->string('customer_name')->nullable();
            $table->string('customer_phone', 20)->nullable();
            $table->string('delivery_address')->nullable();
            $table->string('notes')->nullable();
            $table->string('status', 10)->default('open');    // open | closed | cancelled
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users');
            $table->string('cancel_reason')->nullable();
            $table->timestamps();

            $table->index(['status', 'dining_table_id']);
        });

        // Comanda: lo que se envía de una vez a una estación (cocina o bar)
        Schema::create('kitchen_tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('station', 10);
            $table->foreignId('sent_by')->constrained('users');
            $table->timestamp('printed_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['station', 'completed_at']);
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained();
            $table->foreignId('kitchen_ticket_id')->nullable()->constrained()->nullOnDelete();
            $table->string('description');                     // nombre del producto al pedirlo
            $table->json('modifiers')->nullable();             // [{id, name, price}]
            $table->string('notes')->nullable();               // "sin sal", "para compartir"
            $table->decimal('quantity', 10, 3);
            $table->decimal('unit_price', 12, 2);              // con modificadores e ITBIS
            $table->decimal('paid_quantity', 10, 3)->default(0); // cuenta dividida: lo ya cobrado
            $table->string('station', 10);                     // kitchen | bar | none
            // pending (sin enviar) | sent | preparing | ready | served | cancelled
            $table->string('status', 10)->default('pending');
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('ready_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users');
            $table->string('cancel_reason')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();

            $table->index(['station', 'status']);
        });

        /* ---------------- Facturación ---------------- */

        Schema::table('sales', function (Blueprint $table) {
            $table->foreignId('order_id')->nullable()->constrained();
            $table->foreignId('waiter_id')->nullable()->constrained('users');
            $table->decimal('service_charge', 12, 2)->default(0); // propina legal (10%), incluida en el total
        });

        Schema::table('sale_items', function (Blueprint $table) {
            $table->foreignId('order_item_id')->nullable()->constrained();
        });

        Schema::table('company_settings', function (Blueprint $table) {
            $table->string('inventory_mode', 10)->default('none');           // none = solo vender | recipes = por recetas
            $table->decimal('service_charge_rate', 5, 2)->default(10);       // propina legal; 0 = no se cobra
            $table->string('kitchen_output', 10)->default('screen');         // screen | printer | both
            $table->string('bar_output', 10)->default('screen');
        });
    }

    public function down(): void
    {
        Schema::table('company_settings', fn (Blueprint $t) => $t->dropColumn(['inventory_mode', 'service_charge_rate', 'kitchen_output', 'bar_output']));
        Schema::table('sale_items', fn (Blueprint $t) => $t->dropConstrainedForeignId('order_item_id'));
        Schema::table('sales', function (Blueprint $t) {
            $t->dropConstrainedForeignId('order_id');
            $t->dropConstrainedForeignId('waiter_id');
            $t->dropColumn('service_charge');
        });
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('kitchen_tickets');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('dining_tables');
        Schema::dropIfExists('dining_areas');
        Schema::dropIfExists('modifier_group_product');
        Schema::dropIfExists('modifiers');
        Schema::dropIfExists('modifier_groups');
        Schema::dropIfExists('recipe_items');
        Schema::table('products', fn (Blueprint $t) => $t->dropColumn(['kind', 'station', 'sort']));
        Schema::table('product_categories', fn (Blueprint $t) => $t->dropColumn(['station', 'sort']));
    }
};
