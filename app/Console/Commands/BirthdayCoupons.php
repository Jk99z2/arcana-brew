<?php

namespace App\Console\Commands;

use App\Support\Loyalty;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/** Issues the day's birthday coupons. Runs on its own at 00:05 (schedule); by hand for a missed day. */
class BirthdayCoupons extends Command
{
    protected $signature = 'arcana:cupones-cumpleanos {--fecha= : Día a revisar, AAAA-MM-DD (hoy si se omite)}';

    protected $description = 'Da el cupón de cumpleaños a los clientes que cumplen años ese día';

    public function handle(): int
    {
        $day = $this->option('fecha') ? Carbon::createFromFormat('Y-m-d', $this->option('fecha'))->startOfDay() : now();
        $count = Loyalty::birthdayCoupons($day);
        $this->info($count === 1 ? '1 cupón de cumpleaños.' : "$count cupones de cumpleaños.");

        return self::SUCCESS;
    }
}
