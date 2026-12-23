<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pedidos en línea (1.18.0): customers order from the menu page and follow the order at
 * /pedido/{public_token}. Avisos al celular (Web Push): one row per phone/browser that said
 * yes, for a staff user (user_id) and/or for the orders it follows (order_push_subscription).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            // Secret part of the tracking address; only orders placed from the page have one
            $table->string('public_token', 48)->nullable()->unique()->after('code');
            $table->string('customer_phone', 15)->nullable()->after('customer_name');
            $table->timestamp('ready_at')->nullable()->after('status');
        });

        Schema::create('push_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->text('endpoint');
            $table->char('endpoint_hash', 64)->unique();          // sha256 of endpoint (text can't be unique)
            $table->string('public_key', 120);                    // p256dh, base64url
            $table->string('auth_token', 40);                     // auth, base64url
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();  // staff: new orders
            $table->string('device', 120)->nullable();
            $table->timestamp('last_sent_at')->nullable();
            $table->timestamps();
        });

        Schema::create('order_push_subscription', function (Blueprint $table) {
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('push_subscription_id')->constrained()->cascadeOnDelete();
            $table->primary(['order_id', 'push_subscription_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_push_subscription');
        Schema::dropIfExists('push_subscriptions');
        Schema::table('orders', function (Blueprint $table) {
            $table->dropUnique(['public_token']);
            $table->dropColumn(['public_token', 'customer_phone', 'ready_at']);
        });
    }
};
