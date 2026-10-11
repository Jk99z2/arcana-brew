<?php

namespace App\Filament\Resources\MenuItems\Schemas;

use App\Models\MenuItem;
use App\Support\CafeSettings;
use App\Support\ImageOptimizer;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class MenuItemForm
{
    public static function configure(Schema $schema): Schema
    {
        // Fields sync while typing so the Vista previa can follow (see HasLivePreview)
        return $schema
            ->components(array_map(fn (Field $field) => $field->live(debounce: 600), [
                TextInput::make('name')
                    ->label('Nombre')
                    ->required()
                    ->maxLength(60),
                TextInput::make('price')
                    ->label('Precio')
                    ->required()
                    ->numeric()
                    ->minValue(0)
                    ->maxValue(999999)
                    ->step(0.01)
                    ->prefix(fn () => app(CafeSettings::class)->all()['currency']),
                TextInput::make('description')
                    ->label('Descripción')
                    ->maxLength(160)
                    ->default('')
                    ->dehydrateStateUsing(fn (?string $state) => $state ?? '')
                    ->columnSpanFull(),
                TextInput::make('category')
                    ->label('Categoría')
                    ->maxLength(40)
                    ->datalist(fn () => MenuItem::whereNotNull('category')->distinct()->orderBy('category')->pluck('category')->all())
                    ->helperText('Opcional. Ej. Calientes, Fríos, Panadería. Los productos se agrupan con este título, en el orden en que aparecen en la tabla.')
                    ->dehydrateStateUsing(fn (?string $state) => filled($state) ? trim($state) : null),
                Toggle::make('available')
                    ->label('Disponible')
                    ->helperText('Apágalo cuando se acabe: se muestra como «Agotado» y no se puede pedir.')
                    ->default(true)
                    ->inline(false),
                Select::make('tone')
                    ->label('Color de tarjeta')
                    ->options(MenuItem::TONES)
                    ->default('crema')
                    ->required()
                    ->selectablePlaceholder(false),
                FileUpload::make('image')
                    ->label('Foto')
                    ->helperText('JPG, PNG o WebP, máximo 8 MB. Se reduce automáticamente. Sin foto se muestra el ícono de taza.')
                    ->image()
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                    ->maxSize(8192)
                    ->disk('public')
                    ->directory(CafeSettings::UPLOAD_DIR)
                    ->visibility('public')
                    ->saveUploadedFileUsing(fn (TemporaryUploadedFile $file) => ImageOptimizer::store($file, 800)),
            ]));
    }
}
