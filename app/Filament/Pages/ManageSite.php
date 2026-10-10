<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\HasLivePreview;
use App\Support\CafeSettings;
use App\Support\ImageOptimizer;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/** Business info, hero and palette. Stored by App\Support\CafeSettings. */
class ManageSite extends Page
{
    use HasLivePreview;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static ?string $navigationLabel = 'Sitio';

    protected static ?string $title = 'Sitio';

    protected static ?string $slug = 'sitio';

    protected static ?int $navigationSort = 1;

    public ?array $data = [];

    public function mount(CafeSettings $settings): void
    {
        $this->form->fill($settings->formState());
        $this->refreshPreview();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Tabs::make()
                    ->persistTabInQueryString()
                    ->tabs([
                        Tab::make('Negocio')->schema($this->businessFields()),
                        Tab::make('Portada')->schema($this->heroFields()),
                        Tab::make('Colores')->schema($this->colorFields()),
                    ]),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Grid::make(['default' => 1, 'xl' => 2])->schema([
                Form::make([EmbeddedSchema::make('form')])
                    ->id('form')
                    ->livewireSubmitHandler('save')
                    ->footer([
                        Actions::make([
                            Action::make('save')->label('Guardar cambios')->submit('save')->keyBindings(['mod+s']),
                            Action::make('view')->label('Ver sitio')->color('gray')->url(route('home'), shouldOpenInNewTab: true),
                        ])->sticky(),
                    ]),
                $this->previewPanel(),
            ]),
        ]);
    }

    public function save(CafeSettings $settings): void
    {
        $data = $this->form->getState();
        $data['hero_title'] = str_replace("\r\n", "\n", $data['hero_title']);

        $settings->save($data);
        $this->form->fill($settings->formState());
        $this->refreshPreview();

        Notification::make()->success()->title('Cambios guardados')->send();
    }

    private function businessFields(): array
    {
        return [
            Grid::make(2)->schema(static::livePreviewFields([
                TextInput::make('name')->label('Nombre del negocio')->required()->maxLength(60)
                    ->helperText('Se usa en el logo de texto y en el mensaje de WhatsApp.'),
                TextInput::make('site_title')->label('Título de la página')->required()->maxLength(120)
                    ->helperText('El texto de la pestaña del navegador y de Google.'),
                TextInput::make('tagline')->label('Lema (encabezado)')->maxLength(80),
                TextInput::make('whatsapp')->label('WhatsApp para pedidos')->required()
                    ->regex('/^[0-9]{8,15}$/')
                    ->validationMessages(['regex' => 'Escribe el número con código de país, solo dígitos (ej. 523141234567).'])
                    ->helperText('Código de país + número, solo dígitos. Ej. 523141234567'),
                Textarea::make('about')->label('Nosotros')->maxLength(1000)->rows(3)->columnSpanFull()
                    ->helperText('Sección «Nosotros» y descripción para buscadores.'),
                TextInput::make('address')->label('Dirección')->maxLength(160),
                TextInput::make('address_note')->label('Texto bajo la dirección')->maxLength(160),
                TextInput::make('currency')->label('Símbolo de moneda')->required()->maxLength(5),
            ])),
            Grid::make(3)->schema(static::livePreviewFields([
                $this->socialField('instagram', 'Instagram'),
                $this->socialField('facebook', 'Facebook'),
                $this->socialField('tiktok', 'TikTok'),
            ])),
            Grid::make(2)->schema(static::livePreviewFields([
                $this->imageField('logo', 'Logo', 600)
                    ->helperText('PNG con fondo transparente recomendado. Sin logo se muestra el nombre en texto.'),
                FileUpload::make('favicon')->label('Ícono de la pestaña (favicon)')
                    ->helperText('PNG cuadrado (ej. 64×64) o ICO, máximo 512 KB.')
                    ->acceptedFileTypes(['image/png', 'image/x-icon', 'image/vnd.microsoft.icon'])
                    ->maxSize(512)
                    ->disk('public')->directory(CafeSettings::UPLOAD_DIR)->visibility('public'),
            ])),
        ];
    }

    private function heroFields(): array
    {
        return [
            Grid::make(2)->schema(static::livePreviewFields([
                TextInput::make('hero_eyebrow')->label('Texto pequeño superior')->maxLength(60),
                TextInput::make('hero_button')->label('Texto del botón')->required()->maxLength(30),
                Textarea::make('hero_title')->label('Título')->required()->maxLength(120)->rows(2)->columnSpanFull()
                    ->helperText('Cada salto de línea aquí es un salto de línea en la página.'),
                Textarea::make('hero_text')->label('Párrafo')->maxLength(600)->rows(3)->columnSpanFull(),
                $this->imageField('hero_image', 'Imagen de portada', 1600)
                    ->helperText('Sin imagen se usa el perrito original. Recorta los bordes vacíos y que el sujeto mire a la izquierda: la imagen sale por el borde derecho.')
                    ->columnSpanFull(),
            ])),
        ];
    }

    private function colorFields(): array
    {
        $fields = [];
        foreach (CafeSettings::COLORS as $var => [$label, $default]) {
            $fields[] = ColorPicker::make("colors.$var")
                ->label($label)
                ->hex()
                ->required()
                ->regex(CafeSettings::HEX)
                ->validationMessages(['regex' => 'Usa un código hexadecimal como #264429.'])
                ->hintAction(
                    Action::make("reset-$var")
                        ->label('Original')
                        ->icon(Heroicon::OutlinedArrowUturnLeft)
                        ->action(fn ($set) => $set("colors.$var", $default)),
                );
        }

        return [Grid::make(['default' => 1, 'sm' => 2, 'lg' => 3])->schema(static::livePreviewFields($fields))];
    }

    private function socialField(string $network, string $label): TextInput
    {
        return TextInput::make("socials.$network")->label($label)
            ->url()->rule('url:http,https')->maxLength(255)
            ->placeholder('https://')
            ->helperText('Vacío oculta el ícono.');
    }

    /** Photos are scaled down to $maxSize px and converted to WebP on save (see ImageOptimizer). */
    private function imageField(string $name, string $label, int $maxSize): FileUpload
    {
        return FileUpload::make($name)->label($label)
            ->image()
            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
            ->maxSize(8192)
            ->disk('public')->directory(CafeSettings::UPLOAD_DIR)->visibility('public')
            ->saveUploadedFileUsing(fn (TemporaryUploadedFile $file) => ImageOptimizer::store($file, $maxSize));
    }

    protected function previewDraft(): array
    {
        $state = $this->data ?? [];
        foreach (CafeSettings::FILES as $key) {
            $state[$key] = static::previewFile($state[$key] ?? null);
        }

        return ['settings' => $state];
    }
}
