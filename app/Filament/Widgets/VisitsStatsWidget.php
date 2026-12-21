<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\Reportes;
use App\Support\Reports;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Tablero: visitas to the menu page today, this week and this month, against WhatsApp orders */
class VisitsStatsWidget extends StatsOverviewWidget
{
    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    protected ?string $pollingInterval = '60s';

    protected ?string $heading = 'Visitas a la página';

    protected ?string $description = 'Una persona cuenta una vez al día. No cuenta robots ni a quien abrió el panel.';

    protected function getStats(): array
    {
        $today = Reports::forPreset('hoy')->visitSummary();
        $week = Reports::forPreset('semana')->visitSummary();
        $month = Reports::forPreset('mes')->visitSummary();

        return [
            Stat::make('Visitas de hoy', Reports::display($today['visitors'], 'int'))
                ->description(self::views($today['views']))
                ->url(Reportes::getUrl(['periodo' => 'hoy'])),
            Stat::make('Visitas de la semana', Reports::display($week['visitors'], 'int'))
                ->description(self::views($week['views']).' desde el lunes')
                ->url(Reportes::getUrl(['periodo' => 'semana'])),
            Stat::make('Pedidos por WhatsApp de la semana', Reports::display($week['whatsapp'], 'int'))
                ->description($week['rate'] !== null
                    ? Reports::display($week['rate'], 'pct').' de las visitas'
                    : 'Sin visitas todavía esta semana'),
            Stat::make('Visitas del mes', Reports::display($month['visitors'], 'int'))
                ->description(self::views($month['views']))
                ->url(Reportes::getUrl(['periodo' => 'mes'])),
        ];
    }

    private static function views(int $count): string
    {
        return $count === 1 ? '1 vista de la página' : number_format($count).' vistas de la página';
    }
}
