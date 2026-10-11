<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('menu_items', function (Blueprint $table) {
            // false = "Agotado": still listed, but can't be ordered
            $table->boolean('available')->default(true)->after('image');
            // Free text; the page groups products by it in drag order
            $table->string('category', 40)->nullable()->after('available');
        });
    }

    public function down(): void
    {
        Schema::table('menu_items', function (Blueprint $table) {
            $table->dropColumn(['available', 'category']);
        });
    }
};
