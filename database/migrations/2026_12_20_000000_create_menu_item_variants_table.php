<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Presentaciones: each drink is sold in one or more containers (botella, vaso...),
        // cold or hot, each with its own price, cost and optional photo.
        Schema::create('menu_item_variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('menu_item_id')->constrained()->cascadeOnDelete();
            $table->string('temperature', 10)->nullable(); // frio | caliente
            $table->string('container', 20);               // pet | vaso | vaso_papel
            $table->decimal('price', 10, 2);
            $table->decimal('cost', 10, 2)->nullable();
            $table->string('image')->nullable();           // path on the "public" disk
            $table->boolean('available')->default(true);    // false = not shown on the page
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
            $table->unique(['menu_item_id', 'temperature', 'container']);
        });

        // Existing products keep their price as a single "Vaso" presentation
        $now = now();
        DB::table('menu_items')->orderBy('id')->get(['id', 'price'])->each(fn ($item) => DB::table('menu_item_variants')->insert([
            'menu_item_id' => $item->id,
            'temperature'  => null,
            'container'    => 'vaso',
            'price'        => $item->price,
            'cost'         => null,
            'available'    => true,
            'sort'         => 1,
            'created_at'   => $now,
            'updated_at'   => $now,
        ]));

        Schema::table('menu_items', function (Blueprint $table) {
            $table->dropColumn('price');
        });
    }

    public function down(): void
    {
        Schema::table('menu_items', function (Blueprint $table) {
            $table->decimal('price', 10, 2)->default(0);
        });

        foreach (DB::table('menu_item_variants')->select('menu_item_id', DB::raw('MIN(price) as price'))->groupBy('menu_item_id')->get() as $row) {
            DB::table('menu_items')->where('id', $row->menu_item_id)->update(['price' => $row->price]);
        }

        Schema::dropIfExists('menu_item_variants');
    }
};
