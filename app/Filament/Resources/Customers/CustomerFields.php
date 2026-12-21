<?php

namespace App\Filament\Resources\Customers;

use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;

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
                    ->label('Teléfono o WhatsApp')
                    ->tel()
                    ->maxLength(30),
                TextInput::make('credit_limit')
                    ->label('Límite de fiado')
                    ->prefix('$')
                    ->numeric()
                    ->minValue(0)
                    ->maxValue(99999)
                    ->placeholder('Sin límite')
                    ->helperText('Opcional. El panel avisa (no bloquea) cuando un pedido lo pasa.'),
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
