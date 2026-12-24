<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\HasLivePreview;
use App\Support\CafeSettings;
use App\Support\ImageOptimizer;
use App\Support\WebPush;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\MarkdownEditor;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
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
                        Tab::make('Textos')->schema($this->sectionFields()),
                        Tab::make('Colores')->schema($this->colorFields()),
                        Tab::make('Legal')->schema($this->legalFields()),
                        Tab::make('Ventas')->schema($this->salesFields()),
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
        foreach (['hero_title', 'menu_title', 'sticker', 'hours', 'privacy_text', 'terms_text'] as $key) {
            $data[$key] = str_replace("\r\n", "\n", (string) $data[$key]);
        }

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
            Grid::make(2)->schema(static::livePreviewFields([
                Textarea::make('hours')->label('Horario')->maxLength(300)->rows(3)
                    ->placeholder("Lunes a viernes: 7:00 – 20:00\nSábado: 8:00 – 14:00\nDomingo: cerrado")
                    ->helperText('Una línea por renglón. Se muestra en el pie de página; vacío no se muestra.'),
                TextInput::make('maps_url')->label('Enlace de Google Maps')
                    ->url()->rule('url:http,https')->maxLength(500)
                    ->placeholder('https://maps.app.goo.gl/...')
                    ->helperText('En Google Maps: Compartir → Copiar vínculo. La dirección del pie de página abrirá este enlace.'),
            ])),
            Grid::make(3)->schema(static::livePreviewFields([
                $this->socialField('instagram', 'Instagram'),
                $this->socialField('facebook', 'Facebook'),
                $this->socialField('tiktok', 'TikTok'),
            ])),
            Grid::make(2)->schema(static::livePreviewFields([
                $this->imageField('logo', 'Logo', 0)
                    ->saveUploadedFileUsing(fn (TemporaryUploadedFile $file) => ImageOptimizer::storeLogo($file))
                    ->helperText('PNG con fondo transparente recomendado. Se ajusta a 192 px de alto (máximo 768 px de ancho) y se guarda en WebP. Sin logo se muestra el nombre en texto.'),
                $this->imageField('share_image', 'Imagen para compartir', 1200, 'jpeg')
                    ->helperText('La que aparece cuando alguien comparte el enlace por WhatsApp o redes. Ideal: horizontal, 1200 × 630. Sin imagen se usa el perrito.')
                    ->columnSpanFull(),
                FileUpload::make('favicon')->label('Ícono del sitio (favicon)')
                    ->helperText('PNG, JPG o WebP de al menos 512 × 512, mejor cuadrado (si no, se centra con fondo transparente). Se generan todos los tamaños: pestaña del navegador, Google, iPhone y Android. Sin ícono se usa el del perrito.')
                    ->image()
                    ->acceptedFileTypes(['image/png', 'image/jpeg', 'image/webp'])
                    ->maxSize(8192)
                    ->rule('dimensions:min_width='.ImageOptimizer::FAVICON_MASTER.',min_height='.ImageOptimizer::FAVICON_MASTER)
                    ->validationMessages(['dimensions' => 'El ícono debe medir al menos 512 × 512 píxeles.'])
                    ->disk('public')->directory(CafeSettings::UPLOAD_DIR)->visibility('public')
                    ->saveUploadedFileUsing(fn (TemporaryUploadedFile $file) => ImageOptimizer::storeFavicon(
                        $file,
                        // iOS icon background: the site's cream (as saved, or the default)
                        app(CafeSettings::class)->all()['colors']['crema'],
                    )),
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
                TextInput::make('hero_alt')->label('Descripción de la imagen (texto alternativo)')->maxLength(150)->columnSpanFull()
                    ->helperText('Describe la imagen en una frase. La leen Google y los lectores de pantalla. Vacío = imagen decorativa.'),
                $this->imageField('hero_image', 'Imagen de portada', 1600)
                    ->helperText('Sin imagen se usa el perrito original. Recorta los bordes vacíos y que el sujeto mire a la izquierda: la imagen sale por el borde derecho.')
                    ->columnSpanFull(),
            ])),
        ];
    }

    /** Fixed texts of the menu heading and the strip below the menu */
    private function sectionFields(): array
    {
        return [
            Section::make('Encabezado del menú')
                ->description('Arriba de los productos.')
                ->schema(static::livePreviewFields([
                    TextInput::make('menu_eyebrow')->label('Texto pequeño superior')->maxLength(60),
                    Textarea::make('menu_title')->label('Título')->required()->maxLength(120)->rows(2)
                        ->helperText('Cada salto de línea aquí es un salto de línea en la página.'),
                    Textarea::make('menu_text')->label('Texto')->maxLength(300)->rows(2),
                ])),
            Section::make('Franja')
                ->description('La franja verde debajo del menú: tres frases y el sticker redondo.')
                ->schema(static::livePreviewFields([
                    Grid::make(3)->schema(static::livePreviewFields([
                        TextInput::make('perk_1')->label('Texto 1')->maxLength(40),
                        TextInput::make('perk_2')->label('Texto 2')->maxLength(40),
                        TextInput::make('perk_3')->label('Texto 3')->maxLength(40),
                    ])),
                    Textarea::make('sticker')->label('Sticker')->maxLength(40)->rows(2)
                        ->helperText('Texto corto, en dos líneas. Cada salto de línea es un salto de línea en el sticker.'),
                ])),
        ];
    }

    /** Aviso de privacidad and Términos y condiciones (pages /aviso-de-privacidad and /terminos) */
    private function legalFields(): array
    {
        $placeholders = 'Puedes usar {empresa}, {correo}, {domicilio}, {nombre} y {sitio}: se reemplazan por los datos de arriba y de la pestaña Negocio.';

        return [
            Grid::make(2)->schema([
                TextInput::make('legal_name')->label('Responsable (razón social)')->required()->maxLength(120),
                TextInput::make('legal_email')->label('Correo para privacidad y contacto')->required()->email()->maxLength(120),
            ]),
            MarkdownEditor::make('privacy_text')->label('Aviso de privacidad')->required()->maxLength(20000)
                ->toolbarButtons([['bold', 'italic', 'link'], ['heading', 'bulletList', 'orderedList'], ['undo', 'redo']])
                ->helperText($placeholders.' Es una plantilla: revísala con tu asesor.'),
            MarkdownEditor::make('terms_text')->label('Términos y condiciones')->required()->maxLength(20000)
                ->toolbarButtons([['bold', 'italic', 'link'], ['heading', 'bulletList', 'orderedList'], ['undo', 'redo']])
                ->helperText($placeholders),
        ];
    }

    /** Margin colors in Menú and order codes (admin only), and whether the page takes orders. */
    private function salesFields(): array
    {
        return [
            Section::make('Pedidos en línea')
                ->description('Solo piden desde la página los clientes con «Puede pedir en línea» en Clientes, cada uno con su propia liga. Siguen su pedido en vivo y pagan al recoger. En la página pública el carrito solo ofrece WhatsApp. '
                    .(WebPush::configured()
                        ? 'Los avisos al celular están listos: actívalos en este teléfono con la campana de arriba.'
                        : 'Los avisos al celular todavía no están configurados en el servidor (faltan las claves VAPID; ver la guía).'))
                ->schema([
                    Toggle::make('online_orders')
                        ->label('Recibir pedidos desde la página')
                        ->helperText('Apagado, nadie puede pedir en línea (ni con su liga): el carrito solo ofrece mandar el pedido por WhatsApp. Úsalo cuando no estén atendiendo.'),
                ]),
            Section::make('Niveles de margen')
                ->description('Margen = (precio − costo) ÷ precio. En la tabla del Menú, cada presentación se colorea según estos niveles.')
                ->schema([
                    Grid::make(2)->schema([
                        TextInput::make('margin_low')
                            ->label('Margen bajo: menos de')
                            ->helperText('Abajo de este porcentaje se ve en rojo.')
                            ->required()->integer()->minValue(0)->maxValue(100)->suffix('%'),
                        TextInput::make('margin_mid')
                            ->label('Margen bueno: desde')
                            ->helperText('Desde este porcentaje se ve en verde; entre los dos, en ámbar.')
                            ->required()->integer()->minValue(0)->maxValue(100)->suffix('%')
                            ->gte('margin_low'),
                    ]),
                ]),
            Section::make('Pedidos')
                ->schema([
                    TextInput::make('order_code_prefix')
                        ->label('Prefijo del código de pedido')
                        ->helperText('Cada pedido recibe un código corto como A-1220-7K: este prefijo, el mes y el día, y dos letras o números (tres en los pedidos que mandan desde la página por WhatsApp). De 1 a 3 letras o números.')
                        ->required()
                        ->maxLength(3)
                        ->regex('/^[A-Za-z0-9]{1,3}$/')
                        ->validationMessages(['regex' => 'Usa de 1 a 3 letras o números, sin espacios ni acentos.'])
                        ->dehydrateStateUsing(fn ($state) => strtoupper(trim((string) $state)))
                        ->extraInputAttributes(['style' => 'text-transform:uppercase']),
                ]),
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
    private function imageField(string $name, string $label, int $maxSize, string $format = 'webp'): FileUpload
    {
        return FileUpload::make($name)->label($label)
            ->image()
            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
            ->maxSize(8192)
            ->disk('public')->directory(CafeSettings::UPLOAD_DIR)->visibility('public')
            ->saveUploadedFileUsing(fn (TemporaryUploadedFile $file) => ImageOptimizer::store($file, $maxSize, $format));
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
