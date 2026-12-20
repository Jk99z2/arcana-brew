<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Recetas: empty to start with. Text and/or an uploaded file (private "local" disk).
        // They don't change prices or costs.
        Schema::create('recipes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('menu_item_variant_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 120);
            $table->text('ingredients')->nullable();
            $table->text('steps')->nullable();
            $table->text('notes')->nullable();
            $table->string('attachment')->nullable();      // path on the "local" disk
            $table->string('attachment_name')->nullable(); // original file name, for downloads
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recipes');
    }
};
