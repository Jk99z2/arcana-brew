<?php

namespace App\Filament\Resources\Revisions\Pages;

use App\Filament\Resources\Revisions\RevisionResource;
use Filament\Resources\Pages\ListRecords;

class ListRevisions extends ListRecords
{
    protected static string $resource = RevisionResource::class;

    protected static ?string $title = 'Historial';

    public function getBreadcrumbs(): array
    {
        return [];
    }
}
