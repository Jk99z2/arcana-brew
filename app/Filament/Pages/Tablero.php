<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\CashTodayWidget;
use App\Filament\Widgets\SalesStatsWidget;
use App\Filament\Widgets\TopProductsWidget;
use App\Filament\Widgets\VisitsStatsWidget;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Dashboard;
use Filament\Support\Icons\Heroicon;

/** Tablero: the admin's home. Sales of today and the week, what's owed, visitas to the page, cash per partner, best sellers. */
class Tablero extends Dashboard
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHome;

    protected static ?string $navigationLabel = 'Tablero';

    protected static ?string $title = 'Tablero';

    protected static ?int $navigationSort = -4;

    public function getWidgets(): array
    {
        return [SalesStatsWidget::class, VisitsStatsWidget::class, CashTodayWidget::class, TopProductsWidget::class];
    }

    public function getColumns(): int|array
    {
        return ['default' => 1, 'lg' => 2];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('reports')->label('Ver reportes')->icon(Heroicon::OutlinedChartBar)->color('gray')->url(Reportes::getUrl()),
            Action::make('newOrder')->label('Nuevo pedido')->icon(Heroicon::OutlinedPlus)->url(fn () => \App\Filament\Resources\Orders\OrderResource::getUrl('create')),
        ];
    }
}
