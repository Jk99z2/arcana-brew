<?php

namespace App\Filament\Resources\Customers\Pages;

use App\Filament\Resources\Customers\CustomerResource;
use App\Models\Customer;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListCustomers extends ListRecords
{
    protected static string $resource = CustomerResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }

    /** Por cobrar: who owes, the oldest debt first (for payday) */
    public function getTabs(): array
    {
        return [
            'todos' => Tab::make('Todos'),
            'por_cobrar' => Tab::make('Por cobrar')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('balance', '>', 0)
                    ->reorder()->orderBy('owing_since')->orderBy('name'))
                ->badge(fn () => Customer::where('balance', '>', 0)->count() ?: null)
                ->badgeColor('danger'),
        ];
    }
}
