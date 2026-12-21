<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\Reportes;
use App\Filament\Resources\Orders\OrderResource;
use App\Support\Reports;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Tablero: today, this week (Monday to today), average ticket and what customers owe */
class SalesStatsWidget extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected int|string|array $columnSpan = 'full';

    protected ?string $pollingInterval = '60s';

    protected function getStats(): array
    {
        $today = Reports::forPreset('hoy')->summary();
        $week = Reports::forPreset('semana')->summary();
        $owed = Reports::owed();

        return [
            Stat::make('Ventas de hoy', Reports::display($today['sales'], 'money'))
                ->description(self::orders($today['orders']).($today['ticket'] !== null ? ' · ticket '.Reports::display($today['ticket'], 'money') : ''))
                ->url(Reportes::getUrl(['periodo' => 'hoy'])),
            Stat::make('Ventas de la semana', Reports::display($week['sales'], 'money'))
                ->description(self::orders($week['orders']).' desde el lunes')
                ->url(Reportes::getUrl(['periodo' => 'semana'])),
            Stat::make('Ticket promedio de la semana', Reports::display($week['ticket'], 'money'))
                ->description($week['margin_pct'] !== null ? 'Margen bruto '.Reports::display($week['margin_pct'], 'pct') : 'Sin ventas todavía'),
            Stat::make('Por cobrar', Reports::display($owed['amount'], 'money'))
                ->description($owed['orders'] === 0 ? 'Nadie debe' : self::orders($owed['orders']).' entregados sin pagar')
                ->color($owed['amount'] > 0 ? 'danger' : 'success')
                ->url(OrderResource::getUrl('index', ['tab' => 'por_cobrar'])),
        ];
    }

    private static function orders(int $count): string
    {
        return $count === 1 ? '1 pedido' : "{$count} pedidos";
    }
}
