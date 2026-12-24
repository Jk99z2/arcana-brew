<?php

namespace App\Filament\Resources\Promotions;

use App\Filament\Resources\Promotions\Pages\CreatePromotion;
use App\Filament\Resources\Promotions\Pages\EditPromotion;
use App\Filament\Resources\Promotions\Pages\ListPromotions;
use App\Models\Promotion;
use App\Support\OrderTotals;
use BackedEnum;
use Closure;
use App\Support\PromoAlerts;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Builder;
use LogicException;

/**
 * Promociones: discounts, 2x1, special prices and cupones, with the days, dates and hours they
 * run. They apply in Pedidos (the caja) and in pedidos en línea; App\Support\Promotions has
 * the rules.
 */
class PromotionResource extends Resource
{
    public const RULES = 'Una bebida recibe una sola promoción: la que más descuenta. Se usa un cupón por pedido. '
        .'Las bebidas con precio cambiado a mano (termo) y los cafés gratis de la tarjeta no reciben promociones.';

    protected static ?string $model = Promotion::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static ?string $modelLabel = 'promoción';

    protected static ?string $pluralModelLabel = 'promociones';

    protected static ?string $navigationLabel = 'Promociones';

    protected static ?string $slug = 'promociones';

    protected static ?int $navigationSort = 0;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Qué descuento')->schema([
                Grid::make(['default' => 1, 'md' => 2])->schema([
                    TextInput::make('name')
                        ->label('Nombre')
                        ->placeholder('Ej. 2x1 en lattes los lunes')
                        ->helperText('Así sale en el pedido.')
                        ->required()
                        ->maxLength(80),
                    Select::make('type')
                        ->label('Tipo')
                        ->options(Promotion::TYPES)
                        ->default('percent')
                        ->selectablePlaceholder(false)
                        ->required()
                        ->live()
                        ->afterStateUpdated(function (?string $state, Set $set, Get $get) {
                            if ($state === 'bogo' && blank($get('buy_qty'))) {
                                $set('buy_qty', 2);
                                $set('pay_qty', 1);
                            }
                        }),
                ]),
                Grid::make(['default' => 1, 'md' => 2])->schema([
                    TextInput::make('value')
                        ->label(fn (Get $get) => match ($get('type')) {
                            'fixed' => 'Cuánto se descuenta',
                            'price' => 'Precio de cada bebida',
                            default => 'Porcentaje',
                        })
                        ->helperText(fn (Get $get) => match ($get('type')) {
                            'fixed' => 'Una vez por pedido, sobre los productos elegidos.',
                            'price' => 'Cada bebida de la promoción cuesta esto (si ya cuesta menos, no cambia).',
                            default => 'Sobre el precio de los productos elegidos. 100% = gratis.',
                        })
                        ->prefix(fn (Get $get) => in_array($get('type'), ['fixed', 'price'], true) ? '$' : null)
                        ->suffix(fn (Get $get) => $get('type') === 'percent' ? '%' : null)
                        ->numeric()
                        ->minValue(fn (Get $get) => $get('type') === 'price' ? 0 : 0.01)
                        ->maxValue(fn (Get $get) => $get('type') === 'percent' ? 100 : 9999)
                        ->required(fn (Get $get) => $get('type') !== 'bogo')
                        ->hidden(fn (Get $get) => $get('type') === 'bogo'),
                    TextInput::make('buy_qty')
                        ->label('Lleva')
                        ->helperText('2x1: lleva 2, paga 1. 3x2: lleva 3, paga 2. Gratis va la más barata.')
                        ->integer()
                        ->minValue(2)
                        ->maxValue(10)
                        ->required(fn (Get $get) => $get('type') === 'bogo')
                        ->visible(fn (Get $get) => $get('type') === 'bogo'),
                    TextInput::make('pay_qty')
                        ->label('Paga')
                        ->integer()
                        ->minValue(1)
                        ->maxValue(9)
                        ->lt('buy_qty')
                        ->validationMessages(['lt' => 'Paga tiene que ser menos que Lleva.'])
                        ->required(fn (Get $get) => $get('type') === 'bogo')
                        ->visible(fn (Get $get) => $get('type') === 'bogo'),
                ]),
                Toggle::make('all_items')
                    ->label('Todo el menú')
                    ->helperText('Apágalo para elegir productos (todas sus presentaciones entran).')
                    ->default(true)
                    ->live(),
                Select::make('menuItems')
                    ->label('Productos')
                    ->relationship('menuItems', 'name', fn (Builder $query) => $query->orderBy('sort')->orderBy('id'))
                    ->multiple()
                    ->preload()
                    ->searchable()
                    ->required(fn (Get $get) => ! $get('all_items'))
                    ->hidden(fn (Get $get) => (bool) $get('all_items')),
            ]),

            Section::make('Cuándo')
                ->description('Deja vacío lo que no limite: sin días marcados aplica todos los días.')
                ->schema([
                    CheckboxList::make('days')
                        ->label('Días de la semana')
                        ->options(Promotion::DAYS)
                        ->columns(['default' => 2, 'md' => 4])
                        ->bulkToggleable(),
                    Grid::make(['default' => 1, 'md' => 2])->schema([
                        DatePicker::make('starts_on')->label('Desde')->native(false)->displayFormat('d/m/Y'),
                        DatePicker::make('ends_on')->label('Hasta')->native(false)->displayFormat('d/m/Y')
                            ->afterOrEqual('starts_on')
                            ->validationMessages(['after_or_equal' => 'Hasta tiene que ser el mismo día que Desde o después.']),
                        TimePicker::make('time_from')->label('De la hora')->seconds(false),
                        TimePicker::make('time_until')->label('A la hora')->seconds(false)
                            ->helperText('Ej. de 8:00 a 10:00 para la mañana.'),
                    ]),
                ]),

            Section::make('Cupón y límites')->schema([
                Grid::make(['default' => 1, 'md' => 2])->schema([
                    TextInput::make('code')
                        ->label('Código de cupón')
                        ->placeholder('Ej. AMIGO10')
                        ->helperText('Vacío: se aplica sola. Con código: solo cuando lo escriben en el pedido.')
                        ->maxLength(30)
                        ->regex('/^[A-Za-z0-9_\-]+$/')
                        ->validationMessages(['regex' => 'Usa letras, números, guion o guion bajo, sin espacios.'])
                        ->rule(fn (?Promotion $record) => function (string $attribute, mixed $value, Closure $fail) use ($record) {
                            $code = Promotion::normalizeCode($value);
                            if ($code && Promotion::where('code', $code)->when($record, fn ($q) => $q->whereKeyNot($record->id))->exists()) {
                                $fail('Ya hay otra promoción con el código '.$code.'.');
                            }
                        })
                        ->dehydrateStateUsing(fn (?string $state) => Promotion::normalizeCode($state)),
                    Select::make('channel')
                        ->label('Dónde aplica')
                        ->options(Promotion::CHANNELS)
                        ->default('all')
                        ->selectablePlaceholder(false)
                        ->required(),
                    TextInput::make('min_total')
                        ->label('Pedido mínimo')
                        ->helperText('Opcional: el pedido tiene que sumar esto antes de promociones.')
                        ->prefix('$')
                        ->numeric()
                        ->minValue(0)
                        ->maxValue(99999),
                    TextInput::make('max_uses')
                        ->label('Máximo de usos')
                        ->helperText('Opcional: cuántos pedidos pueden usarla en total (los cancelados no cuentan).')
                        ->integer()
                        ->minValue(1)
                        ->maxValue(100000),
                ]),
                Toggle::make('active')
                    ->label('Encendida')
                    ->helperText('Apágala para pausarla sin borrarla.')
                    ->default(true),
            ]),

            Section::make('Para tus clientes')
                ->description('Los clientes con tarjeta ven sus promociones en «Mi tarjeta». Desde la lista puedes mandarles un aviso al celular con «Avisar a clientes»; nunca sale solo.')
                ->schema([
                    Select::make('audience')
                        ->label('Quién la ve en «Mi tarjeta»')
                        ->options(Promotion::AUDIENCES)
                        ->placeholder('Nadie (no se muestra)')
                        ->default('partners')
                        ->helperText('Si tiene cupón, ellos ven el código. Esto no limita quién puede usarla: el cupón funciona para quien lo escriba.'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $notCancelled = fn (Builder $q) => $q->whereHas('order', fn (Builder $o) => $o->where('status', '!=', 'cancelado'));

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('menuItems')
                ->withCount(['orderPromotions as uses_count' => $notCancelled])
                ->withSum(['orderPromotions as discount_sum' => $notCancelled], 'amount'))
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('Aún no hay promociones')
            ->emptyStateDescription('Crea un 2x1, un descuento, un precio especial o un cupón, y elige qué días aplica.')
            ->columns([
                TextColumn::make('name')
                    ->label('Promoción')
                    ->description(fn (Promotion $record) => $record->summary().' · '.$record->itemsLabel())
                    ->searchable()
                    ->wrap(),
                TextColumn::make('when')
                    ->label('Cuándo')
                    ->state(fn (Promotion $record) => $record->whenLabel())
                    ->wrap(),
                TextColumn::make('audience')
                    ->label('La ven')
                    ->formatStateUsing(fn (?string $state) => match ($state) {
                        'card' => 'Con tarjeta',
                        'partners' => 'Socios',
                        default => 'Nadie',
                    })
                    ->placeholder('Nadie')
                    ->description(fn (Promotion $record) => $record->announced_at
                        ? 'Aviso: '.$record->announced_at->locale('es')->isoFormat('D MMM, h:mm a')
                        : null),
                TextColumn::make('code')
                    ->label('Cupón')
                    ->badge()
                    ->color('warning')
                    ->placeholder('Automática')
                    ->searchable(),
                TextColumn::make('status')
                    ->label('Estado')
                    ->badge()
                    ->state(fn (Promotion $record) => $record->status())
                    ->formatStateUsing(fn (string $state) => Promotion::STATUSES[$state] ?? $state)
                    ->color(fn (string $state) => Promotion::STATUS_COLORS[$state] ?? 'gray'),
                TextColumn::make('uses_count')
                    ->label('Usos')
                    ->state(fn (Promotion $record) => (int) $record->uses_count
                        .($record->max_uses ? ' de '.$record->max_uses : '')
                        .((int) $record->uses_count > 0 ? ' · '.OrderTotals::format($record->discount_sum).' descontado' : '')),
                ToggleColumn::make('active')->label('Encendida'),
            ])
            ->recordActions([
                self::announceAction(),
                EditAction::make(),
                DeleteAction::make()->modalDescription('Los pedidos que ya la usaron conservan su descuento y su nombre.'),
            ]);
    }

    /**
     * «Avisar a clientes»: one aviso to the phones of the customers who see this promotion and
     * turned promo avisos on in «Mi tarjeta» (App\Support\PromoAlerts). Asks first, with how
     * many phones it reaches and the text they'll read.
     */
    public static function announceAction(): Action
    {
        return Action::make('announce')
            ->label('Avisar a clientes')
            ->icon(Heroicon::OutlinedBellAlert)
            ->color('success')
            ->visible(fn (Promotion $record) => $record->audience !== null && in_array($record->status(), ['now', 'today', 'scheduled'], true))
            ->disabled(fn (Promotion $record) => PromoAlerts::blocker($record) !== null)
            ->tooltip(fn (Promotion $record) => PromoAlerts::blocker($record))
            ->requiresConfirmation()
            ->modalHeading(fn (Promotion $record) => 'Avisar de «'.$record->name.'»')
            ->modalDescription(function (Promotion $record) {
                $customers = PromoAlerts::customers($record)->count();
                $phones = PromoAlerts::phones($record)->count();
                $message = PromoAlerts::message($record);
                $partners = $record->audience === 'partners';
                $noun = $partners ? ($customers === 1 ? 'socio' : 'socios') : ($customers === 1 ? 'cliente con tarjeta' : 'clientes con tarjeta');
                $reach = $customers === 0
                    ? 'Todavía ningún '.($partners ? 'socio' : 'cliente').' activó los avisos de promociones en «Mi tarjeta», así que no le llega a nadie.'
                    : 'Le llega a '.$customers.' '.$noun.' ('.$phones.' '.($phones === 1 ? 'teléfono' : 'teléfonos').') que activaron los avisos.';
                $last = $record->announced_at ? ' Último aviso: '.$record->announced_at->locale('es')->isoFormat('D [de] MMMM, h:mm a').'.' : '';

                return $reach.$last.' Verán: «'.$message['title'].'» '.$message['body'];
            })
            ->modalSubmitActionLabel('Mandar aviso')
            ->action(function (Promotion $record) {
                try {
                    $sent = PromoAlerts::announce($record);
                } catch (LogicException $e) {
                    Notification::make()->danger()->title('No se mandó el aviso')->body($e->getMessage())->send();

                    return;
                }
                Notification::make()->success()
                    ->title($sent['phones'] === 0 ? 'Nadie tiene los avisos activados todavía' : 'Aviso enviado')
                    ->body($sent['phones'] === 0
                        ? 'Cuando tus clientes activen los avisos en «Mi tarjeta», podrás avisarles.'
                        : 'A '.$sent['customers'].' '.($sent['customers'] === 1 ? 'cliente' : 'clientes').' en '.$sent['phones'].' '.($sent['phones'] === 1 ? 'teléfono' : 'teléfonos').'.')
                    ->send();
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPromotions::route('/'),
            'create' => CreatePromotion::route('/nueva'),
            'edit' => EditPromotion::route('/{record}/editar'),
        ];
    }
}
