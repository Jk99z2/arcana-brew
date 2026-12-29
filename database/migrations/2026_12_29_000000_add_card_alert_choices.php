<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Avisos de Mi tarjeta (1.22.0): what a customer wants on the phones where they turned
 * avisos on. Both start on, so a customer who already had promo avisos keeps them and also
 * gets the new ones about their own purchases; they switch either off in «Mi tarjeta».
 *
 * - alert_purchases: a purchase recorded on their card (with its sellos) and a free coffee
 *   ready (App\Support\CardAlerts).
 * - alert_promos: «Avisar a clientes» from Promociones (App\Support\PromoAlerts).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->boolean('alert_purchases')->default(true)->after('online_ordering');
            $table->boolean('alert_promos')->default(true)->after('alert_purchases');
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn(['alert_purchases', 'alert_promos']);
        });
    }
};
