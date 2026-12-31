<?php

namespace App\Filament\Resources\Payments;

use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Payments\Pages\ListPayments;
use App\Models\Payment;
use App\Models\User;
use App\Support\Ledger;
use App\Support\OrderTotals;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Cobros: every payment, who received it and how. Recorded from Pedidos (Cobrar, Entregado y
 * pagado), from Clientes (Registrar abono) or here. Never deleted: annulled with a reason.
 * «Editar» annuls it («Corregido: …») and records the corrected one (Ledger::correct).
 */
class PaymentResource extends Resource
{
    protected static ?string $model = Payment::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?string $modelLabel = 'cobro';

    protected static ?string $pluralModelLabel = 'cobros';

    protected static ?string $navigationLabel = 'Cobros';

    protected static ?string $slug = 'cobros';

    protected static ?int $navigationSort = -1;

    public static function canCreate(): bool
    {
        return false; // only through Ledger (Registrar abono, Cobrar)
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['customer', 'order', 'receiver', 'voider', 'allocations.order']))
            ->defaultSort('paid_at', 'desc')
            ->emptyStateHeading('No hay cobros aquí')
            ->emptyStateDescription('Se registran con «Cobrar» o «Entregado y pagado» en Pedidos, o con «Registrar abono».')
            ->columns([
                TextColumn::make('paid_at')
                    ->label('Fecha')
                    ->formatStateUsing(fn ($state) => $state?->locale('es')->isoFormat('D MMM YYYY, h:mm a'))
                    ->sortable(),
                TextColumn::make('payer')
                    ->label('Quién pagó')
                    ->state(fn (Payment $record) => $record->payerLabel())
                    ->description(fn (Payment $record) => $record->order ? 'Pedido '.$record->order->code : 'Abono a la cuenta')
                    ->searchable(query: fn (Builder $query, string $search) => $query->where(fn ($q) => $q
                        ->whereRelation('customer', 'name', 'like', "%{$search}%")
                        ->orWhereRelation('order', 'code', 'like', "%{$search}%")
                        ->orWhereRelation('order', 'customer_name', 'like', "%{$search}%"))),
                TextColumn::make('amount')
                    ->label('Monto')
                    ->formatStateUsing(fn ($state) => OrderTotals::format($state))
                    ->color(fn (Payment $record) => $record->isVoided() ? 'gray' : null)
                    ->weight(fn (Payment $record) => $record->isVoided() ? null : 'bold')
                    ->alignEnd()
                    ->sortable()
                    ->summarize(Sum::make()
                        ->label('Total')
                        ->query(fn ($query) => $query->whereNull('voided_at'))
                        ->formatStateUsing(fn ($state) => OrderTotals::format($state ?? 0))),
                TextColumn::make('method')
                    ->label('Forma')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => Payment::METHODS[$state] ?? $state)
                    ->color(fn (string $state) => Payment::METHOD_COLORS[$state] ?? 'gray')
                    ->description(fn (Payment $record) => $record->reference),
                TextColumn::make('receiver.name')
                    ->label('Recibió')
                    ->placeholder('—'),
                TextColumn::make('applied')
                    ->label('Pagó')
                    ->state(fn (Payment $record) => $record->isVoided() ? [] : $record->allocations
                        ->map(fn ($a) => ($a->order?->code ?? '—').' · '.OrderTotals::format($a->amount))->all())
                    ->listWithLineBreaks()
                    ->limitList(3)
                    ->expandableLimitedList()
                    ->placeholder(fn (Payment $record) => $record->isVoided() ? '—' : 'A favor del cliente')
                    ->toggleable(),
                TextColumn::make('voided_at')
                    ->label('Estado')
                    ->badge()
                    ->state(fn (Payment $record) => $record->isVoided() ? 'Anulado' : 'Vigente')
                    ->color(fn (Payment $record) => $record->isVoided() ? 'gray' : 'success')
                    ->description(fn (Payment $record) => $record->isVoided()
                        ? $record->void_reason.($record->voider ? ' ('.$record->voider->name.')' : '')
                        : null),
            ])
            ->filters([
                Filter::make('paid_at')
                    ->label('Fecha')
                    ->schema([
                        DatePicker::make('from')->label('Desde'),
                        DatePicker::make('until')->label('Hasta'),
                    ])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn ($q, $date) => $q->where('paid_at', '>=', Carbon::parse($date)->startOfDay()))
                        ->when($data['until'] ?? null, fn ($q, $date) => $q->where('paid_at', '<=', Carbon::parse($date)->endOfDay())))
                    ->indicateUsing(function (array $data) {
                        $from = filled($data['from'] ?? null) ? Carbon::parse($data['from'])->locale('es')->isoFormat('D MMM') : null;
                        $until = filled($data['until'] ?? null) ? Carbon::parse($data['until'])->locale('es')->isoFormat('D MMM') : null;

                        return match (true) {
                            $from && $until => "Del {$from} al {$until}",
                            (bool) $from => "Desde el {$from}",
                            (bool) $until => "Hasta el {$until}",
                            default => null,
                        };
                    }),
                SelectFilter::make('received_by')
                    ->label('Recibió')
                    ->options(fn () => User::orderBy('name')->pluck('name', 'id')->all()),
                SelectFilter::make('method')
                    ->label('Forma de pago')
                    ->options(Payment::METHODS),
                SelectFilter::make('estado')
                    ->label('Estado')
                    ->options(['vigentes' => 'Vigentes', 'anulados' => 'Anulados'])
                    ->default('vigentes')
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        'vigentes' => $query->whereNull('voided_at'),
                        'anulados' => $query->whereNotNull('voided_at'),
                        default => $query,
                    }),
            ])
            ->recordUrl(fn (Payment $record) => $record->order ? OrderResource::getUrl('view', ['record' => $record->order]) : null)
            ->recordActions([self::editAction(), self::voidAction()]);
    }

    /** «Editar»: a cobro with the wrong amount, method, reference or date (Ledger::correct) */
    public static function editAction(): Action
    {
        return Action::make('editPayment')
            ->label('Editar')
            ->icon(Heroicon::OutlinedPencil)
            ->color('gray')
            ->visible(fn (Payment $record) => ! $record->isVoided()
                && ! ($record->order?->status === 'cancelado' && ! $record->customer_id))
            ->modalHeading(fn (Payment $record) => 'Editar el cobro de '.OrderTotals::format($record->amount))
            ->modalDescription(fn (Payment $record) => $record->payerLabel().' · '.($record->order ? 'pedido '.$record->order->code : 'abono a la cuenta')
                .'. El cobro anterior queda anulado, con lo que cambió, y el nuevo sigue a nombre de quien lo recibió.')
            ->modalSubmitActionLabel('Guardar cobro')
            ->fillForm(fn (Payment $record) => PaymentFields::fillFrom($record))
            ->schema(fn (Payment $record) => PaymentFields::correction(
                $record->customer_id
                    ? 'Lo que pagó de verdad. Si sobra, queda a su favor.'
                    : 'Lo que pagó de verdad. Sin cliente, no puede pasar del total del pedido.'
            ))
            ->action(function (Payment $record, array $data) {
                $new = Ledger::correct($record, $data, auth()->id());
                if ($new->is($record)) {
                    Notification::make()->info()->title('Sin cambios')->body('El cobro quedó igual.')->send();

                    return;
                }
                Notification::make()->success()
                    ->title('Cobro corregido: '.OrderTotals::format($record->amount).' → '.OrderTotals::format($new->amount))
                    ->body($new->payerLabel())
                    ->send();
            });
    }

    public static function voidAction(): Action
    {
        return Action::make('void')
            ->label('Anular')
            ->icon(Heroicon::OutlinedNoSymbol)
            ->color('danger')
            ->visible(fn (Payment $record) => ! $record->isVoided())
            ->modalHeading(fn (Payment $record) => 'Anular el cobro de '.OrderTotals::format($record->amount))
            ->modalDescription('Para un cobro registrado por error o un dinero devuelto. El cobro no se borra: queda anulado con el motivo y sus pedidos vuelven a quedar por cobrar. Esto no se puede deshacer.')
            ->modalSubmitActionLabel('Anular cobro')
            ->modalCancelActionLabel('No anular')
            ->schema([
                Textarea::make('reason')
                    ->label('Motivo')
                    ->placeholder('Ej. se registró dos veces, la transferencia no llegó…')
                    ->required()
                    ->maxLength(255)
                    ->rows(2),
            ])
            ->action(function (Payment $record, array $data) {
                Ledger::void($record, $data['reason'], auth()->id());
                Notification::make()->success()->title('Cobro anulado')->body($record->payerLabel().' · '.OrderTotals::format($record->amount))->send();
            });
    }

    public static function getPages(): array
    {
        return ['index' => ListPayments::route('/')];
    }
}
