<?php

namespace App\Filament\Resources\ContentImports\Pages;

use App\Filament\Resources\ContentImports\ContentImportResource;
use Filament\Resources\Pages\ListRecords;

class ListContentImports extends ListRecords
{
    protected static string $resource = ContentImportResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
