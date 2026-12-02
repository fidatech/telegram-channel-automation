<?php

namespace App\Filament\Resources\ImageProviders\Pages;

use App\Filament\Resources\ImageProviders\ImageProviderResource;
use Filament\Resources\Pages\ListRecords;

class ListImageProviders extends ListRecords
{
    protected static string $resource = ImageProviderResource::class;

    protected function getHeaderActions(): array
    {
        return [\Filament\Actions\CreateAction::make()];
    }
}
