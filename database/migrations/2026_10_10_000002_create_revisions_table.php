<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Historial: one row per saved change in the admin (see App\Support\History)
        Schema::create('revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('subject', 20);                       // sitio | producto
            $table->unsignedBigInteger('subject_id')->nullable(); // menu_items.id for productos
            $table->string('label', 120);                         // what the row is about, for the list
            $table->string('action', 20);                         // created | updated | deleted | restored
            $table->json('changes');                              // {"field": [old, new], ...}
            $table->timestamp('created_at')->useCurrent();
            $table->index(['subject', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('revisions');
    }
};
