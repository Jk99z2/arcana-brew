<?php

namespace App\Filament\Resources\MenuItems\Tables;

use App\Models\MenuItem;
use App\Support\CafeSettings;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\ImageColumn;
use Filament\Forms\Components\TextInput;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Support\Collection;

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
                TextColumn::make('category')
                    ->label('Categoría')
                    ->placeholder('—'),
                ToggleColumn::make('available')
                    ->label('Disponible')
                    ->tooltip('Apágalo cuando se acabe'),
                TextColumn::make('tone')
                    ->label('Tarjeta')
                    ->formatStateUsing(fn (string $state) => MenuItem::TONES[$state] ?? $state),
            ])
            ->filters([
                SelectFilter::make('category')
                    ->label('Categoría')
                    ->options(fn () => MenuItem::whereNotNull('category')->distinct()->orderBy('category')->pluck('category', 'category')->all()),
                TernaryFilter::make('available')
                    ->label('Disponibilidad')
                    ->trueLabel('Disponibles')
                    ->falseLabel('Agotados'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('setCategory')
                        ->label('Cambiar categoría')
                        ->icon(Heroicon::OutlinedTag)
                        ->schema([
                            TextInput::make('category')
                                ->label('Categoría')
                                ->maxLength(40)
                                ->helperText('Vacío = sin categoría.')
                                ->datalist(fn () => MenuItem::whereNotNull('category')->distinct()->orderBy('category')->pluck('category')->all()),
                        ])
                        ->action(fn (Collection $records, array $data) => $records->each->update([
                            'category' => filled($data['category'] ?? null) ? trim($data['category']) : null,
                        ]))
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('markSoldOut')
                        ->label('Marcar como agotados')
                        ->icon(Heroicon::OutlinedNoSymbol)
                        ->action(fn (Collection $records) => $records->each->update(['available' => false]))
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('markAvailable')
                        ->label('Marcar como disponibles')
                        ->icon(Heroicon::OutlinedCheckCircle)
                        ->action(fn (Collection $records) => $records->each->update(['available' => true]))
                        ->deselectRecordsAfterCompletion(),
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
