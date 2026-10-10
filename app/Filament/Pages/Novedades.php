<?php

namespace App\Filament\Pages;

use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

/** Changelog from config/changelog.php */
class Novedades extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    protected static ?string $navigationLabel = 'Novedades';

    protected static ?string $title = 'Novedades';

    protected static ?string $slug = 'novedades';

    protected static ?int $navigationSort = 9;

    protected string $view = 'filament.pages.novedades';

    protected function getViewData(): array
    {
        return ['releases' => config('changelog')];
    }
}
