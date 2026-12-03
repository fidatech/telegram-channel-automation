<?php

namespace App\Filament\Resources\ImageCampaigns\Pages;

use App\Filament\Resources\ImageCampaigns\ImageCampaignResource;
use Filament\Resources\Pages\ViewRecord;

class ViewImageCampaign extends ViewRecord
{
    protected static string $resource = ImageCampaignResource::class;

    protected function getHeaderActions(): array
    {
        return ImageCampaignResource::controls();
    }
}
