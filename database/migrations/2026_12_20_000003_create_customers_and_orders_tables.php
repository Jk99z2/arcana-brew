<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Clientes: coworkers and anyone else who orders. Optional on an order (counter sales).
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('phone', 30)->nullable();
            $table->string('area', 120)->nullable();      // área u oficina
            $table->text('notes')->nullable();
            $table->boolean('active')->default(true);     // false = hidden when taking orders
            $table->timestamps();
            $table->index('name');
        });

        // Pedidos: recorded in the admin only (the public page has no forms).
        // Never deleted: cancelled with a reason, so the sales figures can't change without a trace.
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();         // A-1220-7K
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('customer_name', 120)->nullable(); // as it was when ordered
            $table->string('source', 20)->default('panel');    // panel | whatsapp
            $table->string('status', 20)->default('nuevo');    // nuevo | listo | entregado | cancelado
            $table->decimal('total', 10, 2)->default(0);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancel_reason', 255)->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
            $table->index('delivered_at');
        });

        // Renglones: a copy of the product, presentación, price and cost at the time of the order,
        // so a later price change doesn't change past sales.
        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('menu_item_variant_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 120);
            $table->string('temperature', 10)->nullable();
            $table->string('container', 20)->nullable();
            $table->unsignedInteger('qty');
            $table->decimal('list_price', 10, 2)->nullable(); // menu price when added
            $table->decimal('unit_price', 10, 2);             // charged (editable, e.g. a thermo)
            $table->decimal('unit_cost', 10, 2)->nullable();
            $table->decimal('line_total', 10, 2);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('customers');
    }
};
