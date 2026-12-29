<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Aviso del cupón de cumpleaños (1.23.0): rewards.notified_at is when its aviso went out (or
 * was skipped because the customer gets no avisos), so a coupon is announced once. Coupons
 * issued before this version stay null but are older than the two days the aviso looks back.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rewards', function (Blueprint $table) {
            $table->timestamp('notified_at')->nullable()->after('voided_at');
        });
    }

    public function down(): void
    {
        Schema::table('rewards', function (Blueprint $table) {
            $table->dropColumn('notified_at');
        });
    }
};
