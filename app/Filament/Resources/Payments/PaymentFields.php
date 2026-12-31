<?php

namespace App\Filament\Resources\Payments;

use App\Models\Payment;
use App\Support\Ledger;
use App\Support\OrderTotals;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;

/** Fields of a cobro, shared by Cobrar, Entregado y pagado, Registrar abono and the caja */
class PaymentFields
{
    public static function method(string $name = 'method'): ToggleButtons
    {
        return ToggleButtons::make($name)
            ->label('Forma de pago')
            ->options(Payment::METHODS)
            ->colors(Payment::METHOD_COLORS)
            ->default('efectivo')
            ->inline()
            ->live()
            ->required();
    }

    public static function reference(string $name = 'reference', string $methodField = 'method'): TextInput
    {
        return TextInput::make($name)
            ->label('Referencia de la transferencia')
            ->placeholder('Opcional')
            ->maxLength(120)
            ->visible(fn (Get $get) => $get($methodField) === 'transferencia');
    }

    /** The form of «Editar cobro»: amount, date, method, reference and an optional note */
    public static function correction(?string $amountHelp = null): array
    {
        return [
            ...self::make(amountHelp: $amountHelp),
            TextInput::make('note')
                ->label('Motivo (opcional)')
                ->placeholder('Ej. pagó $50, no $40')
                ->maxLength(150),
        ];
    }

    /** What fills «Editar cobro» for $payment */
    public static function fillFrom(Payment $payment): array
    {
        return [
            'payment_id' => $payment->id,
            'amount' => $payment->amount,
            'paid_at' => $payment->paid_at->format('Y-m-d H:i:s'),
            'method' => $payment->method,
            'reference' => $payment->reference,
            'note' => null,
        ];
    }

    /** "$45 · Efectivo · 20 dic, 10:30" */
    public static function label(Payment $payment): string
    {
        return OrderTotals::format($payment->amount)
            .' · '.(Payment::METHODS[$payment->method] ?? $payment->method)
            .' · '.$payment->paid_at->locale('es')->isoFormat('D MMM, h:mm a');
    }

    /** Amount, method, reference and date. $amountHelp explains where the money goes. */
    public static function make(?string $defaultAmount = null, ?string $maxAmount = null, ?string $amountHelp = null): array
    {
        return [
            Grid::make(['default' => 1, 'sm' => 2])->schema([
                TextInput::make('amount')
                    ->label('Monto')
                    ->prefix('$')
                    ->numeric()
                    ->minValue(0.01)
                    ->maxValue($maxAmount ?? Ledger::MAX_AMOUNT)
                    ->step(0.01)
                    ->default($defaultAmount)
                    ->helperText($amountHelp)
                    ->required(),
                DateTimePicker::make('paid_at')
                    ->label('Fecha')
                    ->seconds(false)
                    ->default(now())
                    ->maxDate(now()->addMinutes(5))
                    ->required(),
            ]),
            self::method(),
            self::reference(),
        ];
    }
}
