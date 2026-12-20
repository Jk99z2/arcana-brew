<?php

namespace App\Console\Commands;

use App\Models\MenuItem;
use App\Support\MenuSeeder;
use Illuminate\Console\Command;

/**
 * Replaces the current menu with the one in config/cafe.php (drinks, presentaciones, prices
 * and costs). A fresh install already starts with it; this is for an install that still has
 * an older menu. The deleted products stay in the Historial, so each one can be undone.
 */
class LoadMenu extends Command
{
    protected $signature = 'arcana:cargar-menu {--force : No preguntar}';

    protected $description = 'Reemplaza el menú actual por el de config/cafe.php (bebidas, presentaciones, precios y costos)';

    public function handle(): int
    {
        $menu = config('cafe.menu');
        $current = MenuItem::count();

        $this->line("Menú actual: {$current} productos. Menú nuevo: ".count($menu).' productos.');
        $this->warn('Antes, haz un respaldo: docker compose exec backup sh /scripts/backup.sh antes-de-menu');

        if (! $this->option('force') && ! $this->confirm('¿Reemplazar el menú actual?')) {
            $this->line('No se cambió nada.');

            return self::FAILURE;
        }

        // One by one, so each deletion is in the Historial (with its presentaciones) and can be undone
        MenuItem::orderBy('id')->get()->each->delete();
        MenuSeeder::insert($menu);

        $this->info('Listo: '.MenuItem::count().' productos cargados. Revísalos en el panel, en Menú.');

        return self::SUCCESS;
    }
}
