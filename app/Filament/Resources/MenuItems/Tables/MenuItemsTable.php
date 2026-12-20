<?php

namespace App\Filament\Resources\MenuItems\Tables;

use App\Models\MenuItem;
use App\Models\MenuItemVariant;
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
            ->modifyQueryUsing(fn ($query) => $query->with('variants'))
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
                TextColumn::make('presentations')
                    ->label('Presentaciones')
                    ->state(fn (MenuItem $record) => $record->variants->map(fn (MenuItemVariant $v) => self::presentation($v))->all())
                    ->listWithLineBreaks()
                    ->badge()
                    ->color(fn (string $state, MenuItem $record) => self::marginColor($record, $state))
                    ->placeholder('Sin presentaciones'),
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

    /** "Vaso frío · $40 · 52 %" (no margin without a cost; "apagada" when it's off) */
    public static function presentation(MenuItemVariant $v): string
    {
        $price = (float) $v->price;
        $parts = [$v->presentationLabel(), app(CafeSettings::class)->all()['currency'].number_format($price, fmod($price, 1) ? 2 : 0)];
        if (($margin = $v->margin()) !== null) {
            $parts[] = round($margin * 100).' %';
        }
        if (! $v->available) {
            $parts[] = 'apagada';
        }

        return implode(' · ', $parts);
    }

    /** Red under the low level, amber in between, green from the good level (Sitio › Ventas). Gray: off or no cost. */
    public static function marginColor(MenuItem $record, string $state): string
    {
        $variant = $record->variants->first(fn (MenuItemVariant $v) => self::presentation($v) === $state);
        $margin = $variant?->margin();
        if (! $variant?->available || $margin === null) {
            return 'gray';
        }
        $settings = app(CafeSettings::class)->all();

        return match (true) {
            $margin * 100 < (float) $settings['margin_low'] => 'danger',
            $margin * 100 < (float) $settings['margin_mid'] => 'warning',
            default => 'success',
        };
    }
}
