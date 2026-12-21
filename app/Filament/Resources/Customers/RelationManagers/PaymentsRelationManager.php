<?php

namespace App\Filament\Resources\Customers\RelationManagers;

use App\Filament\Resources\Payments\PaymentResource;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;

/** The customer's cobros, read only (annulled in Cobros) */
class PaymentsRelationManager extends RelationManager
{
    protected static string $relationship = 'payments';

    protected static ?string $title = 'Cobros';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return PaymentResource::table($table)
            ->filters([])
            ->recordActions([])
            ->toolbarActions([])
            ->headerActions([])
            ->emptyStateHeading('Sin cobros todavía');
    }
}
