<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Promociones (1.20.0): discounts, 2x1 / 3x2, special prices and coupons, with the days, dates
 * and hours they run. App\Support\Promotions works them out; OrderBook writes the result:
 * each line's discount (order_items.discount, line_total already net), the order's discount,
 * and one order_promotions row per promotion used (a copy of its name, so history stays).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('promotions', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('type', 20);                        // percent | fixed | price | bogo
            $table->decimal('value', 10, 2)->nullable();       // % (percent), $ off (fixed), $ each (price)
            $table->unsignedTinyInteger('buy_qty')->nullable(); // bogo: lleva 2…
            $table->unsignedTinyInteger('pay_qty')->nullable(); // …paga 1
            $table->boolean('all_items')->default(true);       // false = only promotion_menu_item
            $table->string('code', 30)->nullable()->unique();   // cupón: only when the code is entered
            $table->json('days')->nullable();                  // ISO weekdays 1-7; null = every day
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->time('time_from')->nullable();
            $table->time('time_until')->nullable();
            $table->decimal('min_total', 10, 2)->nullable();   // order subtotal needed
            $table->unsignedInteger('max_uses')->nullable();   // orders (not cancelled) that can use it
            $table->string('channel', 10)->default('all');     // all | panel | online
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('menu_item_promotion', function (Blueprint $table) {
            $table->foreignId('promotion_id')->constrained()->cascadeOnDelete();
            $table->foreignId('menu_item_id')->constrained()->cascadeOnDelete();
            $table->primary(['promotion_id', 'menu_item_id']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->decimal('discount', 10, 2)->default(0)->after('total');
            $table->string('coupon_code', 30)->nullable()->after('discount');
            $table->boolean('promos_off')->default(false)->after('coupon_code');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->decimal('discount', 10, 2)->default(0)->after('unit_cost');
        });

        Schema::create('order_promotions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('promotion_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 80);
            $table->string('code', 30)->nullable();
            $table->decimal('amount', 10, 2);
            $table->timestamps();
            $table->index('promotion_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_promotions');
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn('discount');
        });
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['discount', 'coupon_code', 'promos_off']);
        });
        Schema::dropIfExists('menu_item_promotion');
        Schema::dropIfExists('promotions');
    }
};
