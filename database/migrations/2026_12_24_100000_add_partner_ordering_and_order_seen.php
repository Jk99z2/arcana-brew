<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pedidos en línea solo para clientes con permiso (1.19.0): the staff switch ordering on per
 * customer in Clientes, and that customer orders from their own private link (/pedir/{order_key}).
 * The public menu keeps only WhatsApp.
 *
 * Avisos de pedidos: orders.seen_at / seen_by say that someone on the team already saw a new
 * online order. Online orders from before this version count as seen.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->boolean('online_ordering')->default(false)->after('active');
            // Secret part of the customer's link; kept while ordering is off, so turning it back on
            // brings back the same link. «Cambiar liga» makes a new one.
            $table->string('order_key', 48)->nullable()->unique()->after('online_ordering');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->timestamp('seen_at')->nullable()->after('ready_at');
            $table->foreignId('seen_by')->nullable()->after('seen_at')->constrained('users')->nullOnDelete();
        });

        DB::table('orders')->where('source', 'web')->update(['seen_at' => DB::raw('created_at')]);
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('seen_by');
            $table->dropColumn('seen_at');
        });
        Schema::table('customers', function (Blueprint $table) {
            $table->dropUnique(['order_key']);
            $table->dropColumn(['online_ordering', 'order_key']);
        });
    }
};
