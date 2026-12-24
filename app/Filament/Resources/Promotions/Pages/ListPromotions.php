<?php

namespace App\Filament\Resources\Promotions\Pages;

use App\Filament\Resources\Promotions\PromotionResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListPromotions extends ListRecords
{
    protected static string $resource = PromotionResource::class;

    public function getSubheading(): ?string
    {
        return PromotionResource::RULES;
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Nueva promoción'),
        ];
    }
}
