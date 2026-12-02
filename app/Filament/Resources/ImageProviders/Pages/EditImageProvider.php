<?php

namespace App\Filament\Resources\ImageProviders\Pages;

use App\Filament\Resources\ImageProviders\ImageProviderResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditImageProvider extends EditRecord
{
    protected static string $resource = ImageProviderResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }
}
