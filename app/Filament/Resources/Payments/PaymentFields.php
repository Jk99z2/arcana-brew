<?php

namespace App\Filament\Resources\Payments;

use App\Models\Payment;
use App\Support\Ledger;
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
