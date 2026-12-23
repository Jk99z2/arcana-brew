<?php

namespace App\Console\Commands;

use App\Support\WebPush;
use Illuminate\Console\Command;

/**
 * Makes the VAPID key pair for the avisos al celular and prints the two lines for .env.
 * Run it once: a new pair means every phone has to turn its avisos on again.
 */
class PushKeys extends Command
{
    protected $signature = 'arcana:claves-avisos {--force : Hacer otro par aunque ya haya uno configurado}';

    protected $description = 'Crea las claves VAPID de los avisos al celular (Web Push) para ponerlas en .env';

    public function handle(): int
    {
        if (WebPush::configured() && ! $this->option('force')) {
            $this->warn('Ya hay claves de avisos configuradas. Si haces otras, todos los teléfonos tendrán que activar sus avisos otra vez.');
            $this->line('Para hacerlas de todos modos: php artisan arcana:claves-avisos --force');

            return self::FAILURE;
        }

        $keys = WebPush::generateKeys();
        $this->info('Agrega estas dos líneas a .env (en el VPS: ~/arcana/.env) y aplica con update --force:');
        $this->newLine();
        $this->line('VAPID_PUBLIC_KEY='.$keys['public']);
        $this->line('VAPID_PRIVATE_KEY='.$keys['private']);
        $this->newLine();
        $this->comment('La clave privada es secreta: no la subas al repositorio ni la compartas.');

        return self::SUCCESS;
    }
}
