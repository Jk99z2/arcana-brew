<?php

namespace App\Filament\Resources\Payments\Pages;

use App\Filament\Resources\Payments\PaymentFields;
use App\Filament\Resources\Payments\PaymentResource;
use App\Models\Customer;
use App\Support\Ledger;
use App\Support\OrderTotals;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListPayments extends ListRecords
{
    protected static string $resource = PaymentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('abono')
                ->label('Registrar abono')
                ->icon(Heroicon::OutlinedBanknotes)
                ->modalHeading('Registrar abono')
                ->modalDescription('Un pago a la cuenta de un cliente: paga sus pedidos del más viejo al más nuevo y, si sobra, queda a su favor. Para cobrar un pedido sin cliente, usa «Cobrar» en Pedidos.')
                ->modalSubmitActionLabel('Registrar abono')
                ->schema([
                    Select::make('customer_id')
                        ->label('Cliente')
                        ->options(fn () => Customer::orderByDesc('balance')->orderBy('name')->get()
                            ->mapWithKeys(fn (Customer $c) => [$c->id => $c->label().($c->owes() ? ' · '.$c->balanceLabel() : '')])->all())
                        ->searchable()
                        ->required(),
                    ...PaymentFields::make(),
                ])
                ->action(function (array $data) {
                    $payment = Ledger::record($data);
                    $customer = $payment->customer->refresh();
                    Notification::make()->success()
                        ->title('Abono registrado: '.OrderTotals::format($payment->amount))
                        ->body("{$customer->name} · ".$customer->balanceLabel())
                        ->send();
                }),
        ];
    }
}
