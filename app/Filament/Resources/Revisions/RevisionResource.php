<?php

namespace App\Filament\Resources\Revisions;

use App\Filament\Resources\Revisions\Pages\ListRevisions;
use App\Models\Revision;
use App\Support\History;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/** Historial: read-only list of admin changes with undo */
class RevisionResource extends Resource
{
    protected static ?string $model = Revision::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static ?string $modelLabel = 'cambio';

    protected static ?string $pluralModelLabel = 'cambios';

    protected static ?string $navigationLabel = 'Historial';

    protected static ?string $slug = 'historial';

    protected static ?int $navigationSort = 4;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->poll('15s')
            ->description('Cada cambio guardado en Sitio y Menú (productos y presentaciones). «Deshacer» vuelve a los valores anteriores de ese cambio.')
            ->columns([
                TextColumn::make('created_at')
                    ->label('Cuándo')
                    ->since()
                    ->dateTimeTooltip('d/m/Y H:i'),
                TextColumn::make('user.name')
                    ->label('Quién')
                    ->placeholder('Sistema'),
                TextColumn::make('action')
                    ->label('Acción')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => History::ACTIONS[$state] ?? $state)
                    ->color(fn (string $state) => match ($state) {
                        'created' => 'success',
                        'deleted' => 'danger',
                        'restored' => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('label')
                    ->label('Qué')
                    ->description(fn (Revision $record) => $record->subject === 'sitio' ? null : (History::SUBJECTS[$record->subject] ?? null))
                    ->searchable(),
                TextColumn::make('changes')
                    ->label('Campos')
                    ->state(fn (Revision $record) => collect($record->changes)->keys()
                        ->reject(fn ($f) => in_array($f, ['sort', 'menu_item_id'], true))
                        ->map(fn ($f) => History::label($f))
                        ->implode(', '))
                    ->wrap()
                    ->limit(80),
            ])
            ->filters([
                SelectFilter::make('subject')->label('Sección')->options(['sitio' => 'Sitio', 'producto' => 'Menú: productos', 'presentacion' => 'Menú: presentaciones']),
            ])
            ->recordActions([
                Action::make('details')
                    ->label('Ver')
                    ->icon(Heroicon::OutlinedEye)
                    ->color('gray')
                    ->modalHeading(fn (Revision $record) => (History::ACTIONS[$record->action] ?? $record->action).': '.$record->label)
                    ->modalContent(fn (Revision $record) => view('filament.revision-changes', ['revision' => $record]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Cerrar'),
                Action::make('undo')
                    ->label('Deshacer')
                    ->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->color('warning')
                    ->visible(fn (Revision $record) => History::canUndo($record))
                    ->requiresConfirmation()
                    ->modalHeading('¿Deshacer este cambio?')
                    ->modalDescription('Se restauran los valores anteriores de este cambio. Quedará registrado en el historial y también se puede deshacer.')
                    ->modalSubmitActionLabel('Deshacer')
                    ->action(function (Revision $record) {
                        History::undo($record);
                        Notification::make()->success()->title('Cambio deshecho')->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRevisions::route('/'),
        ];
    }
}
