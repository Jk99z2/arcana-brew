<?php

namespace App\Filament\Widgets;

use App\Support\Reports;
use Filament\Widgets\Widget;

/** Tablero: best sellers of the week (Monday to today) */
class TopProductsWidget extends Widget
{
    public const LIMIT = 5;

    protected static ?int $sort = 3;

    protected string $view = 'filament.widgets.report-table';

    protected ?string $pollingInterval = '60s';

    protected function getViewData(): array
    {
        $table = Reports::forPreset('semana')->byProduct();
        $table['rows'] = array_slice($table['rows'], 0, self::LIMIT);
        $table['total'] = null;
        $table['columns'] = array_intersect_key($table['columns'], array_flip(['product', 'units', 'sales']));

        return [
            'heading' => 'Más vendidos de la semana',
            'description' => 'Desde el lunes, por ventas.',
            'table' => $table,
            'empty' => 'Aún no hay ventas esta semana.',
            'emptyWhen' => $table['rows'] === [],
        ];
    }
}
