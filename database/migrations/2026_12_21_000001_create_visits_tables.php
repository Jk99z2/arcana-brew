<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Visitas to the public menu page, one row per day (App\Support\VisitCounter).
        // Only counts are kept. salt is a random value for today's visitor hashes; it is
        // cleared once the day is over, so those hashes can never be matched again.
        Schema::create('visit_days', function (Blueprint $table) {
            $table->date('day')->primary();
            $table->unsignedInteger('visitors')->default(0);   // people (one per browser and day)
            $table->unsignedInteger('views')->default(0);      // page loads
            $table->char('salt', 64)->nullable();
        });

        // Who already counted today: an HMAC of IP + browser with the day's salt, never the IP.
        // Rows of past days are deleted (VisitCounter::forgetBefore).
        Schema::create('visit_seen', function (Blueprint $table) {
            $table->date('day');
            $table->char('hash', 64);
            $table->primary(['day', 'hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visit_seen');
        Schema::dropIfExists('visit_days');
    }
};
