<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mi tarjeta como cuenta del cliente (1.21.0).
 *
 * - promotions.audience: who sees the promotion in «Mi tarjeta» and can get its aviso.
 *   null = nobody (only the staff know it), card = every customer with a tarjeta,
 *   partners = only customers with «Puede pedir en línea». Promotions made before this
 *   version stay hidden, so no coupon code shows up on its own.
 * - promotions.announced_at: the last time the staff sent its aviso.
 * - customer_push_subscription: the phones where a customer turned on promo avisos from
 *   «Mi tarjeta». Order avisos stay per order (order_push_subscription).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('promotions', function (Blueprint $table) {
            $table->string('audience', 10)->nullable()->after('channel');
            $table->timestamp('announced_at')->nullable()->after('active');
        });

        Schema::create('customer_push_subscription', function (Blueprint $table) {
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('push_subscription_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->primary(['customer_id', 'push_subscription_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_push_subscription');
        Schema::table('promotions', function (Blueprint $table) {
            $table->dropColumn(['audience', 'announced_at']);
        });
    }
};
