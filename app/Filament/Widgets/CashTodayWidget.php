<?php

namespace App\Filament\Widgets;

use App\Support\Reports;
use Filament\Widgets\Widget;

/** Tablero: money each partner received today, cash and transfers (who has the cash) */
class CashTodayWidget extends Widget
{
    protected static ?int $sort = 2;

    protected string $view = 'filament.widgets.report-table';

    protected ?string $pollingInterval = '60s';

    protected function getViewData(): array
    {
        $table = Reports::forPreset('hoy')->byPartner();
        unset($table['columns']['orders'], $table['columns']['sales']);

        return [
            'heading' => 'Recibido hoy por socio',
            'description' => 'Efectivo y transferencias cobrados hoy, por quien los recibió.',
            'table' => $table,
            'empty' => 'Aún no hay cobros hoy.',
            'emptyWhen' => ($table['total']['received'] ?? 0) === 0,
        ];
    }
}
