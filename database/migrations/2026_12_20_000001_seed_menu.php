<?php

use App\Support\MenuSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Fresh install: start with the menu from config/cafe.php.
        // An existing menu is left alone (load it with `php artisan arcana:cargar-menu`).
        if (DB::table('menu_items')->doesntExist()) {
            MenuSeeder::insert(config('cafe.menu'));
        }
    }

    public function down(): void
    {
        // Data only: nothing to undo
    }
};
