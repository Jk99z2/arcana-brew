<?php

namespace App\Filament\Resources\MenuItems\Tables;

use App\Models\MenuItem;
use App\Support\CafeSettings;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class MenuItemsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->reorderable('sort')
            ->defaultSort('sort')
            ->paginated(false)
            ->description('Arrastra los productos para cambiar el orden en la página.')
            ->columns([
                ImageColumn::make('image')
                    ->label('Foto')
                    ->disk('public')
                    ->square(),
                TextColumn::make('name')
                    ->label('Nombre')
                    ->searchable()
                    ->description(fn (MenuItem $record) => $record->description),
                TextColumn::make('price')
                    ->label('Precio')
                    ->formatStateUsing(function ($state) {
                        $price = (float) $state;

                        return app(CafeSettings::class)->all()['currency'].number_format($price, fmod($price, 1) ? 2 : 0);
                    }),
                TextColumn::make('tone')
                    ->label('Tarjeta')
                    ->formatStateUsing(fn (string $state) => MenuItem::TONES[$state] ?? $state),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
