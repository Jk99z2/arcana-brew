<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Compras a mano (1.16.0): a sello can come from a purchase that isn't a delivered order in
 * the app (order_id null), with the day of the purchase and a note. Sellos of orders keep
 * unique(order_id, seq), so an order is still never stamped twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stamps', function (Blueprint $table) {
            $table->foreignId('order_id')->nullable()->change();
            $table->date('purchased_on')->nullable()->after('seq');   // day of the purchase
            $table->string('note', 255)->nullable()->after('purchased_on');
        });

        // Sellos from 1.15.0: the purchase day is the order's delivery day
        foreach (DB::table('stamps')->join('orders', 'orders.id', '=', 'stamps.order_id')->whereNotNull('orders.delivered_at')
            ->get(['stamps.id', 'orders.delivered_at']) as $row) {
            DB::table('stamps')->where('id', $row->id)->update(['purchased_on' => substr((string) $row->delivered_at, 0, 10)]);
        }
    }

    public function down(): void
    {
        DB::table('stamps')->whereNull('order_id')->delete();
        Schema::table('stamps', function (Blueprint $table) {
            $table->dropColumn(['purchased_on', 'note']);
            $table->foreignId('order_id')->nullable(false)->change();
        });
    }
};
