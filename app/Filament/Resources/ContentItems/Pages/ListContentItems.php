<?php

namespace App\Filament\Resources\ContentItems\Pages;

use App\Filament\Resources\ContentItems\ContentItemResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Artisan;

class ListContentItems extends ListRecords
{
    protected static string $resource = ContentItemResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('import')->label('Import new batches')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
                ->visible(fn () => auth()->user()->can('content.import'))
                ->requiresConfirmation()
                ->modalDescription('Loads every new validated batch from content-library/validated. Approved posts are never overwritten.')
                ->action(function () {
                    Artisan::call('content:import');
                    Notification::make()->title('Import finished')->body(trim(Artisan::output()))->success()->persistent()->send();
                }),
            CreateAction::make()->label('New post'),
        ];
    }
}
