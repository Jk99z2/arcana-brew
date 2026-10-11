<?php

namespace App\Filament\Resources\MenuItems\Pages;

use App\Filament\Concerns\HasLivePreview;
use App\Filament\Resources\MenuItems\MenuItemResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;

class EditMenuItem extends EditRecord
{
    use HasLivePreview;

    protected static string $resource = MenuItemResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Grid::make(['default' => 1, 'xl' => 2])->schema([
                $this->getFormContentComponent(),
                $this->previewPanel(),
            ]),
        ]);
    }

    protected function previewDraft(): array
    {
        $state = $this->data ?? [];

        return ['menu_item' => [
            'id'          => $this->getRecord()->getKey(),
            'name'        => $state['name'] ?? '',
            'description' => $state['description'] ?? '',
            'price'       => is_numeric($state['price'] ?? null) ? $state['price'] : 0,
            'tone'        => $state['tone'] ?? 'crema',
            'image'       => static::previewFile($state['image'] ?? null),
            'available'   => (bool) ($state['available'] ?? true),
            'category'    => $state['category'] ?? null,
        ]];
    }

    protected function afterFill(): void
    {
        $this->refreshPreview();
    }
}
