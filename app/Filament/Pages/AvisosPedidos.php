<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Orders\OrderResource;
use App\Models\Order;
use App\Support\OrderTotals;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;

/**
 * Avisos de pedidos: the online orders of the last days as they arrive, to keep open on the
 * phone. Asks for news every few seconds (config cafe.online.alerts_poll_seconds); a new order
 * stands out until someone on the team marks it Visto or opens it. Seen is for the whole team
 * (orders.seen_at / seen_by, App\Models\Order::markSeen). The push avisos (the bell) still go out.
 */
class AvisosPedidos extends Page implements HasTable
{
    use InteractsWithTable;

    /** Online orders shown, counted back from today */
    public const DAYS = 7;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBellAlert;

    protected static ?string $navigationLabel = 'Avisos';

    protected static ?string $title = 'Avisos de pedidos';

    protected static ?string $slug = 'avisos-de-pedidos';

    protected static ?int $navigationSort = -3;

    protected string $view = 'filament.pages.avisos-pedidos';

    public static function getNavigationBadge(): ?string
    {
        $unseen = Order::unseen()->count();

        return $unseen > 0 ? (string) $unseen : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Pedidos en línea sin ver';
    }

    public function getSubheading(): ?string
    {
        return 'Los pedidos en línea de los últimos '.self::DAYS.' días. Esta página se actualiza sola: déjala abierta y los nuevos aparecen arriba, resaltados.';
    }

    /** Read by the page's script: a higher number than before = a new order (sound, title) */
    public function unseenCount(): int
    {
        return Order::unseen()->count();
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(Order::query()
                ->where('source', 'web')
                ->where('created_at', '>=', now()->subDays(self::DAYS - 1)->startOfDay())
                ->with(['items', 'seer']))
            ->defaultSort('created_at', 'desc')
            ->poll(max(2, (int) config('cafe.online.alerts_poll_seconds', 5)).'s')
            ->paginated([25, 50])
            ->recordClasses(fn (Order $record) => $record->seen_at === null ? 'arcana-unseen' : null)
            ->recordUrl(null)
            ->recordAction('open')
            ->emptyStateIcon(Heroicon::OutlinedBellSlash)
            ->emptyStateHeading('Sin pedidos en línea por ahora')
            ->emptyStateDescription('Cuando un cliente con liga haga su pedido, aparece aquí al momento.')
            ->columns([
                TextColumn::make('created_at')
                    ->label('Hora')
                    ->formatStateUsing(fn (Order $record) => $record->created_at->locale('es')->isoFormat('h:mm a'))
                    ->description(fn (Order $record) => $record->created_at->isToday()
                        ? $record->created_at->locale('es')->diffForHumans()
                        : $record->created_at->locale('es')->isoFormat('ddd D [de] MMM'))
                    ->sortable(),
                TextColumn::make('customer_name')
                    ->label('Cliente')
                    ->formatStateUsing(fn (Order $record) => $record->customerLabel())
                    ->description(fn (Order $record) => $record->phoneLabel())
                    ->weight(fn (Order $record) => $record->seen_at === null ? 'bold' : null)
                    ->searchable(),
                TextColumn::make('summary')
                    ->label('Productos')
                    ->state(fn (Order $record) => $record->summary())
                    ->description(fn (Order $record) => filled($record->notes) ? 'Notas: '.$record->notes : null)
                    ->wrap(),
                TextColumn::make('total')
                    ->label('Total')
                    ->formatStateUsing(fn ($state) => OrderTotals::format($state))
                    ->alignEnd(),
                TextColumn::make('status')
                    ->label('Estado')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => Order::STATUSES[$state] ?? $state)
                    ->color(fn (string $state) => Order::STATUS_COLORS[$state] ?? 'gray')
                    ->description(fn (Order $record) => $record->code),
                TextColumn::make('seen_at')
                    ->label('Visto')
                    ->state(fn (Order $record) => $record->seen_at === null ? 'Nuevo' : 'Visto')
                    ->badge()
                    ->color(fn (Order $record) => $record->seen_at === null ? 'danger' : 'gray')
                    ->description(fn (Order $record) => $record->seen_at
                        ? trim(($record->seer?->name ?? '').' '.$record->seen_at->locale('es')->isoFormat('h:mm a'))
                        : null),
            ])
            ->headerActions([
                Action::make('seeAll')
                    ->label('Marcar todo como visto')
                    ->icon(Heroicon::OutlinedCheck)
                    ->color('gray')
                    ->visible(fn () => Order::unseen()->exists())
                    ->action(function () {
                        $seen = Order::markSeen(Order::unseen()->pluck('id'), auth()->id());
                        Notification::make()->success()->title($seen === 1 ? '1 pedido marcado como visto' : "{$seen} pedidos marcados como vistos")->send();
                    }),
            ])
            ->recordActions([
                Action::make('see')
                    ->label('Visto')
                    ->icon(Heroicon::OutlinedEye)
                    ->color('gray')
                    ->visible(fn (Order $record) => $record->seen_at === null)
                    ->action(fn (Order $record) => Order::markSeen($record->id, auth()->id())),
                OrderResource::readyAction(),
                OrderResource::deliverAction(),
                // Also what tapping the row does: marks it seen and opens the order
                Action::make('open')
                    ->label('Abrir')
                    ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                    ->color('gray')
                    ->action(function (Order $record) {
                        Order::markSeen($record->id, auth()->id());
                        $this->redirect(OrderResource::getUrl('view', ['record' => $record]));
                    }),
            ]);
    }
}
