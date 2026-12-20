<?php

namespace App\Filament\Resources\MenuItems\Schemas;

use App\Models\MenuItem;
use App\Models\MenuItemVariant;
use App\Support\CafeSettings;
use App\Support\ImageOptimizer;
use Closure;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class MenuItemForm
{
    public static function configure(Schema $schema): Schema
    {
        // Fields sync while typing so the Vista previa can follow (see HasLivePreview)
        return $schema
            ->components([
                ...self::live([
                    TextInput::make('name')
                        ->label('Nombre')
                        ->required()
                        ->maxLength(60),
                    TextInput::make('category')
                        ->label('Categoría')
                        ->maxLength(40)
                        ->datalist(fn () => MenuItem::whereNotNull('category')->distinct()->orderBy('category')->pluck('category')->all())
                        ->helperText('Opcional. Ej. Cold brew latte, Latte, Clásicos. Los productos se agrupan con este título, en el orden en que aparecen en la tabla.')
                        ->dehydrateStateUsing(fn (?string $state) => filled($state) ? trim($state) : null),
                    TextInput::make('description')
                        ->label('Descripción')
                        ->maxLength(160)
                        ->default('')
                        ->dehydrateStateUsing(fn (?string $state) => $state ?? '')
                        ->columnSpanFull(),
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
                    self::photo('image')
                        ->helperText('JPG, PNG o WebP, máximo 8 MB. Se reduce automáticamente. Sin foto se muestra el ícono de taza.'),
                ]),
                Repeater::make('variants')
                    ->label('Presentaciones')
                    ->helperText('Cada forma en que se vende: botella o vaso, fría o caliente, con su precio y su costo. Solo las encendidas aparecen en la página; un producto sin ninguna encendida no aparece.')
                    ->relationship()
                    ->orderColumn('sort')
                    ->reorderable()
                    ->collapsible()
                    ->defaultItems(1)
                    ->addActionLabel('Agregar presentación')
                    ->itemLabel(fn (array $state) => MenuItemVariant::label($state['container'] ?? null, $state['temperature'] ?? null) ?: 'Presentación')
                    ->live(debounce: 600)
                    ->columnSpanFull()
                    ->schema([
                        Grid::make(['default' => 1, 'sm' => 2, 'lg' => 4])->schema(self::live([
                            Select::make('container')
                                ->label('Envase')
                                ->options(MenuItemVariant::CONTAINERS)
                                ->default('vaso')
                                ->required()
                                ->selectablePlaceholder(false)
                                ->rule(fn (Get $get) => self::uniquePresentation($get)),
                            Select::make('temperature')
                                ->label('Temperatura')
                                ->options(MenuItemVariant::TEMPERATURES)
                                ->placeholder('Sin indicar'),
                            TextInput::make('price')
                                ->label('Precio')
                                ->required()
                                ->numeric()
                                ->minValue(0)
                                ->maxValue(999999)
                                ->step(0.01)
                                ->prefix(fn () => app(CafeSettings::class)->all()['currency']),
                            TextInput::make('cost')
                                ->label('Costo')
                                ->numeric()
                                ->minValue(0)
                                ->maxValue(999999)
                                ->step(0.01)
                                ->prefix(fn () => app(CafeSettings::class)->all()['currency'])
                                ->helperText(fn (Get $get) => self::marginText($get('price'), $get('cost'))),
                        ])),
                        Grid::make(['default' => 1, 'sm' => 2])->schema(self::live([
                            Toggle::make('available')
                                ->label('Encendida')
                                ->helperText('Apagada no aparece en la página (ej. sin botellas esta semana).')
                                ->default(true)
                                ->inline(false),
                            self::photo('image')
                                ->label('Foto de la presentación')
                                ->helperText('Opcional. Sin foto se usa la del producto.'),
                        ])),
                    ]),
            ]);
    }

    /** "Margen: 52 % ($20.93)" for the cost field; empty without a cost. */
    public static function marginText(mixed $price, mixed $cost): ?string
    {
        $margin = MenuItemVariant::marginOf($price, $cost);
        if ($margin === null) {
            return 'Sin costo, no se calcula el margen.';
        }
        $currency = app(CafeSettings::class)->all()['currency'];

        return sprintf('Margen: %s %% (%s%s por pieza)', round($margin * 100), $currency, number_format((float) $price - (float) $cost, 2));
    }

    /** One presentación per envase + temperatura in a product. */
    private static function uniquePresentation(Get $get): Closure
    {
        return function (string $attribute, $value, Closure $fail) use ($get) {
            $mine = [$value, $get('temperature') ?: null];
            $same = collect($get('../../variants') ?? [])
                ->filter(fn ($v) => [$v['container'] ?? null, ($v['temperature'] ?? null) ?: null] === $mine)
                ->count();
            if ($same > 1) {
                $fail('Ya hay otra presentación con este envase y esta temperatura.');
            }
        };
    }

    private static function photo(string $name): FileUpload
    {
        return FileUpload::make($name)
            ->label('Foto')
            ->image()
            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
            ->maxSize(8192)
            ->disk('public')
            ->directory(CafeSettings::UPLOAD_DIR)
            ->visibility('public')
            ->saveUploadedFileUsing(fn (TemporaryUploadedFile $file) => ImageOptimizer::store($file, 800));
    }

    /** @param  list<Field>  $fields */
    private static function live(array $fields): array
    {
        return array_map(fn (Field $field) => $field->live(debounce: 600), $fields);
    }
}
