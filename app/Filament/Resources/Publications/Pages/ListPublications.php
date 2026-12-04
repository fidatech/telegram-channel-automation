<?php

namespace App\Filament\Resources\Publications\Pages;

use App\Filament\Pages\ImportImages;
use App\Filament\Resources\Publications\PublicationResource;
use App\Filament\Resources\Publications\Widgets\ScheduledPostsStats;
use App\Filament\Support\ImageGenerationForm;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Services\Media\PromptExporter;
use App\Services\Scheduling\UpcomingSelector;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Artisan;

class ListPublications extends ListRecords
{
    protected static string $resource = PublicationResource::class;

    protected function getHeaderWidgets(): array
    {
        return [ScheduledPostsStats::class];
    }

    protected function getHeaderActions(): array
    {
        $presetFields = fn (bool $missingDefault) => [
            Select::make('preset')->label('Which posts')->options(UpcomingSelector::PRESETS)->default('next_10')->required()->live(),
            Grid::make(2)->visible(fn (Get $get) => $get('preset') === 'range')->schema([
                DatePicker::make('from')->default(now('Asia/Kabul')->toDateString())->live(),
                DatePicker::make('until')->default(now('Asia/Kabul')->addDays(6)->toDateString())->live(),
            ]),
            Toggle::make('missing')->label('Only topics without an image')->default($missingDefault)->live(),
        ];
        $select = fn (Get|array $g) => app(UpcomingSelector::class)->select(
            is_array($g) ? $g['preset'] : $g('preset') ?? 'next_10',
            (bool) (is_array($g) ? $g['missing'] : $g('missing')),
            is_array($g) ? ($g['from'] ?? null) : $g('from'),
            is_array($g) ? ($g['until'] ?? null) : $g('until'),
        );

        return [
            Action::make('pauseAll')
                ->label(fn () => Setting::get('publishing_paused', false) ? 'Resume publishing' : 'Pause all publishing')
                ->icon(fn () => Setting::get('publishing_paused', false) ? Heroicon::OutlinedPlay : Heroicon::OutlinedPause)
                ->color(fn () => Setting::get('publishing_paused', false) ? 'success' : 'warning')
                ->visible(fn () => auth()->user()->can('publishing.manage'))
                ->requiresConfirmation()
                ->action(function () {
                    $paused = ! Setting::get('publishing_paused', false);
                    Setting::put('publishing_paused', $paused, 'publishing');
                    AuditLog::record('publishing.'.($paused ? 'paused' : 'resumed'));
                    Notification::make()->title($paused ? 'Publishing paused on every channel' : 'Publishing resumed')->success()->send();
                }),
            Action::make('generateImages')->label('Generate images')->icon(Heroicon::OutlinedSparkles)
                ->visible(fn () => auth()->user()->can('media.manage'))
                ->modalWidth('2xl')
                ->modalDescription('One image per topic is shared by the Pashto and Dari posts. Requests run in the background, a few at a time.')
                ->schema(fn () => [...$presetFields(true), ...ImageGenerationForm::schema(fn (Get $get) => $select($get))])
                ->action(function (array $data) use ($select) {
                    $items = $select($data);
                    if ($items->isEmpty()) {
                        Notification::make()->title('Nothing to generate')->body('No upcoming posts match.')->warning()->send();

                        return;
                    }
                    ImageGenerationForm::start($items, $data);
                }),
            Action::make('exportPrompts')->label('Export image prompts')->icon(Heroicon::OutlinedDocumentArrowDown)->color('gray')
                ->modalDescription('For generating images outside the app. Pashto and Dari posts of one topic share one image, so each topic is exported once (max 100).')
                ->schema([
                    Select::make('preset')->label('Which posts')->options(UpcomingSelector::PRESETS)->default('next_10')->required()->live(),
                    Grid::make(2)->visible(fn (Get $get) => $get('preset') === 'range')->schema([
                        DatePicker::make('from')->default(now('Asia/Kabul')->toDateString()),
                        DatePicker::make('until')->default(now('Asia/Kabul')->addDays(6)->toDateString()),
                    ]),
                    Toggle::make('missing')->label('Only topics without an image')->default(true),
                    Select::make('format')->options(PromptExporter::FORMATS)->default('zip')->required(),
                ])
                ->action(function (array $data) {
                    $items = app(UpcomingSelector::class)->select($data['preset'], (bool) $data['missing'], $data['from'] ?? null, $data['until'] ?? null);
                    if ($items->isEmpty()) {
                        Notification::make()->title('Nothing to export')->body('No upcoming posts match.')->warning()->send();

                        return null;
                    }

                    return PublicationResource::exportPrompts($items, $data['format']);
                }),
            Action::make('importImages')->label('Import images')->icon(Heroicon::OutlinedPhoto)->color('gray')
                ->visible(fn () => auth()->user()->can('media.manage'))
                ->url(fn () => ImportImages::getUrl()),
            Action::make('schedule')->label('Fill schedule')->icon(Heroicon::OutlinedCalendarDays)
                ->visible(fn () => auth()->user()->can('publishing.manage'))
                ->requiresConfirmation()
                ->modalDescription('Fills every empty slot of every channel for the publishing horizon (Settings). Existing posts are not changed.')
                ->action(function () {
                    Artisan::call('content:schedule');
                    Notification::make()->title('Schedule updated')->body(trim(Artisan::output()))->success()->send();
                }),
        ];
    }
}
