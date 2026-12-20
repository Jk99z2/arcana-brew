<?php

namespace App\Filament\Resources\Recipes;

use App\Filament\Resources\Recipes\Pages\CreateRecipe;
use App\Filament\Resources\Recipes\Pages\EditRecipe;
use App\Filament\Resources\Recipes\Pages\ListRecipes;
use App\Models\MenuItemVariant;
use App\Models\Recipe;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Storage;

/**
 * Recetas: empty to start with, filled in whenever they like (text and/or a file).
 * Admin only: files go to the private "local" disk, never to the public page.
 */
class RecipeResource extends Resource
{
    protected static ?string $model = Recipe::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static ?string $modelLabel = 'receta';

    protected static ?string $pluralModelLabel = 'recetas';

    protected static ?string $navigationLabel = 'Recetas';

    protected static ?string $slug = 'recetas';

    protected static ?int $navigationSort = 3;

    /** "Latte vainilla · Vaso frío" for every presentación, grouped by product order */
    public static function presentationOptions(): array
    {
        return MenuItemVariant::with('menuItem')->get()
            ->sortBy(fn (MenuItemVariant $v) => [$v->menuItem?->sort, $v->menu_item_id, $v->sort])
            ->mapWithKeys(fn (MenuItemVariant $v) => [$v->id => ($v->menuItem?->name ?? 'Producto').' · '.$v->presentationLabel()])
            ->all();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Grid::make(2)->schema([
                TextInput::make('title')
                    ->label('Nombre de la receta')
                    ->required()
                    ->maxLength(120),
                Select::make('menu_item_variant_id')
                    ->label('Presentación')
                    ->options(fn () => self::presentationOptions())
                    ->searchable()
                    ->placeholder('Ninguna en particular')
                    ->helperText('Opcional. La receta no cambia precios ni costos.'),
            ]),
            Textarea::make('ingredients')->label('Ingredientes')->rows(6)->maxLength(5000)->placeholder("130 ml de cold brew\n150 ml de leche fría"),
            Textarea::make('steps')->label('Preparación')->rows(6)->maxLength(5000),
            Textarea::make('notes')->label('Notas')->rows(3)->maxLength(2000),
            FileUpload::make('attachment')
                ->label('Archivo')
                ->helperText('Opcional: PDF, imagen, Excel o Word, máximo 20 MB. Solo se ve en el panel.')
                ->disk(Recipe::DISK)
                ->directory(Recipe::DIR)
                ->visibility('private')
                ->acceptedFileTypes([
                    'application/pdf', 'image/jpeg', 'image/png', 'image/webp', 'text/csv',
                    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/vnd.ms-excel',
                    'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                ])
                ->maxSize(20480)
                ->storeFileNamesIn('attachment_name')
                ->downloadable()
                ->previewable(false),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('variant.menuItem'))
            ->defaultSort('title')
            ->emptyStateHeading('Aún no hay recetas')
            ->emptyStateDescription('Agrega la primera cuando quieras: escríbela o sube un archivo (PDF, imagen o tu Excel).')
            ->columns([
                TextColumn::make('title')->label('Receta')->searchable()->sortable(),
                TextColumn::make('presentation')
                    ->label('Presentación')
                    ->state(fn (Recipe $record) => $record->variant
                        ? ($record->variant->menuItem?->name ?? 'Producto').' · '.$record->variant->presentationLabel()
                        : null)
                    ->placeholder('—'),
                IconColumn::make('attachment')
                    ->label('Archivo')
                    ->state(fn (Recipe $record) => filled($record->attachment))
                    ->boolean(),
                TextColumn::make('updated_at')->label('Actualizada')->since()->sortable(),
            ])
            ->recordActions([
                Action::make('download')
                    ->label('Descargar')
                    ->icon(Heroicon::OutlinedArrowDownTray)
                    ->color('gray')
                    ->visible(fn (Recipe $record) => filled($record->attachment) && Storage::disk(Recipe::DISK)->exists($record->attachment))
                    ->action(fn (Recipe $record) => Storage::disk(Recipe::DISK)->download($record->attachment, $record->attachment_name ?: basename($record->attachment))),
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRecipes::route('/'),
            'create' => CreateRecipe::route('/create'),
            'edit' => EditRecipe::route('/{record}/edit'),
        ];
    }
}
