<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Support\Ledger;
use App\Support\OrderTotals;
use Illuminate\Console\Command;

/**
 * Spreads every cobro again and recomputes what each order has paid and each customer's
 * balance. The panel keeps them up to date on its own; this is a check after a restore or a
 * manual change in the database. Changes no cobro.
 */
class RebuildBalances extends Command
{
    protected $signature = 'arcana:recalcular-saldos';

    protected $description = 'Vuelve a calcular lo pagado de cada pedido y el saldo de cada cliente (no cambia los cobros)';

    public function handle(): int
    {
        Ledger::rebuildAll();

        $owing = Customer::where('balance', '>', 0);
        $this->info('Listo. Clientes que deben: '.$owing->count().', en total '.OrderTotals::format($owing->sum('balance')).'.');

        return self::SUCCESS;
    }
}
