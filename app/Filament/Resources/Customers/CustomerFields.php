<?php

namespace App\Filament\Resources\Customers;

use App\Models\Customer;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;

/** Customer fields, shared by Clientes and the «Nuevo cliente» window of the caja */
class CustomerFields
{
    public static function make(bool $withActive = false): array
    {
        return [
            Grid::make(['default' => 1, 'md' => 2])->schema([
                TextInput::make('name')
                    ->label('Nombre')
                    ->required()
                    ->maxLength(120),
                TextInput::make('area')
                    ->label('Área u oficina')
                    ->placeholder('Ej. Contabilidad')
                    ->maxLength(120),
                TextInput::make('phone')
                    ->label('Celular o WhatsApp')
                    ->tel()
                    ->maxLength(30)
                    ->helperText('Con él entra a su tarjeta de lealtad. Se guarda a 10 dígitos.')
                    // One customer per phone (the tarjeta's login); compared as saved, 10 digits
                    ->rule(fn (?Customer $record) => function (string $attribute, mixed $value, Closure $fail) use ($record) {
                        $phone = Customer::normalizePhone((string) $value);
                        if ($phone !== null && Customer::where('phone', $phone)->when($record, fn ($q) => $q->whereKeyNot($record->getKey()))->exists()) {
                            $fail('Ya hay un cliente con ese celular.');
                        }
                    }),
                TextInput::make('credit_limit')
                    ->label('Límite de fiado')
                    ->prefix('$')
                    ->numeric()
                    ->minValue(0)
                    ->maxValue(99999)
                    ->placeholder('Sin límite')
                    ->helperText('Opcional. El panel avisa (no bloquea) cuando un pedido lo pasa.'),
            ]),
            Grid::make(['default' => 2, 'md' => 4])->schema([
                Select::make('birth_day')
                    ->label('Cumpleaños: día')
                    ->options(array_combine(range(1, 31), range(1, 31)))
                    ->requiredWith('birth_month'),
                Select::make('birth_month')
                    ->label('Mes')
                    ->options(array_map('ucfirst', Customer::MONTHS))
                    ->requiredWith('birth_day')
                    ->rule(fn (Get $get) => function (string $attribute, mixed $value, Closure $fail) use ($get) {
                        if (filled($value) && ! Customer::validBirthday($get('birth_day'), $value)) {
                            $fail('Esa fecha no existe.');
                        }
                    })
                    ->helperText('Para su cupón de cumpleaños. El cliente no puede cambiarlo.'),
            ]),
            Textarea::make('notes')
                ->label('Notas')
                ->placeholder('Ej. le gusta sin azúcar')
                ->rows(2)
                ->maxLength(2000),
            ...($withActive ? [
                Toggle::make('active')
                    ->label('Activo')
                    ->helperText('Apágalo para que ya no salga al registrar pedidos. Sus pedidos se quedan.')
                    ->default(true),
            ] : []),
        ];
    }
}
