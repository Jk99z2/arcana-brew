<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('menu_items', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60);
            $table->string('description', 160)->default('');
            $table->decimal('price', 10, 2);
            $table->string('tone', 20)->default('crema');
            $table->string('image')->nullable(); // path on the "public" disk
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        // The starting menu is seeded by 2026_12_20_000001_seed_menu (config/cafe.php)
    }

    public function down(): void
    {
        Schema::dropIfExists('menu_items');
    }
};
