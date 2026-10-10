<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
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

        // Start with the menu from config/cafe.php
        $now = now();
        DB::table('menu_items')->insert(collect(config('cafe.menu'))->values()->map(fn ($item, $i) => [
            'name'        => $item['name'],
            'description' => $item['description'] ?? '',
            'price'       => $item['price'],
            'tone'        => $item['tone'] ?? 'crema',
            'image'       => null,
            'sort'        => $i + 1,
            'created_at'  => $now,
            'updated_at'  => $now,
        ])->all());
    }

    public function down(): void
    {
        Schema::dropIfExists('menu_items');
    }
};
