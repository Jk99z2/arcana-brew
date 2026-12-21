<?php

namespace App\Filament\Resources\Customers\Pages;

use App\Filament\Resources\Customers\CustomerResource;
use App\Models\Customer;
use App\Support\OrderTotals;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditCustomer extends EditRecord
{
    protected static string $resource = CustomerResource::class;

    public function getSubheading(): ?string
    {
        $customer = $this->getRecord()->refresh();

        return $customer->balanceLabel()
            .($customer->owes() && $customer->owing_since ? ' desde el '.$customer->owing_since->locale('es')->isoFormat('D [de] MMMM') : '')
            .($customer->credit_limit !== null ? ' · límite '.OrderTotals::format($customer->credit_limit) : '');
    }

    protected function getHeaderActions(): array
    {
        return [
            CustomerResource::abonoAction(),
            DeleteAction::make()->visible(fn (Customer $record) => CustomerResource::canDelete($record)),
        ];
    }
}
