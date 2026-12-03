<?php

namespace App\Filament\Resources\ImageCampaigns;

use App\Filament\Concerns\GuardedByPermission;
use App\Filament\Resources\ImageCampaigns\Pages;
use App\Filament\Resources\ImageCampaigns\RelationManagers\TasksRelationManager;
use App\Models\ImageGenerationCampaign;
use App\Models\ImageProvider;
use App\Services\Images\ImageGenerationService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class ImageCampaignResource extends Resource
{
    use GuardedByPermission;

    protected static string $viewPermission = 'media.manage';

    protected static ?string $model = ImageGenerationCampaign::class;

    protected static ?string $navigationLabel = 'Image campaigns';

    protected static string|UnitEnum|null $navigationGroup = 'Media & AI';

    protected static ?int $navigationSort = 2;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function progress(ImageGenerationCampaign $c): string
    {
        $n = $c->counts();
        $parts = [];
        foreach (['generated' => 'done', 'pending' => 'queued', 'processing' => 'running', 'waiting_quota' => 'waiting for quota', 'failed' => 'failed', 'skipped' => 'skipped', 'paused' => 'paused', 'cancelled' => 'cancelled'] as $k => $label) {
            if (! empty($n[$k])) {
                $parts[] = $n[$k].' '.$label;
            }
        }

        return implode(' · ', $parts) ?: '—';
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columnSpanFull()->columns(4)->schema([
                TextEntry::make('name'),
                TextEntry::make('status')->badge(),
                TextEntry::make('provider.name')->label('Provider'),
                TextEntry::make('trigger'),
                TextEntry::make('progress')->state(fn ($record) => self::progress($record))->columnSpan(2),
                TextEntry::make('estimated_cost')->money('usd')->placeholder('unknown'),
                TextEntry::make('actual_cost')->money('usd'),
                TextEntry::make('size'),
                TextEntry::make('variations'),
                TextEntry::make('created_at')->dateTime(),
                TextEntry::make('finished_at')->dateTime()->placeholder('—'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')->poll('10s')->columns([
            TextColumn::make('name')->searchable(),
            TextColumn::make('status')->badge()->color(fn ($state) => match ($state) { 'running' => 'info', 'paused' => 'warning', 'completed' => 'success', default => 'gray' }),
            TextColumn::make('progress')->state(fn (ImageGenerationCampaign $record) => self::progress($record))->wrap(),
            TextColumn::make('provider.name')->label('Provider'),
            TextColumn::make('actual_cost')->label('Cost')->money('usd'),
            TextColumn::make('created_at')->since(),
        ])->recordActions(self::controls());
    }

    public static function controls(): array
    {
        $svc = fn () => app(ImageGenerationService::class);

        return [
            Action::make('pause')->icon(Heroicon::OutlinedPause)->color('warning')
                ->visible(fn (ImageGenerationCampaign $record) => $record->status === 'running')
                ->action(fn (ImageGenerationCampaign $record) => $svc()->pause($record)),
            Action::make('resume')->icon(Heroicon::OutlinedPlay)
                ->visible(fn (ImageGenerationCampaign $record) => $record->status === 'paused')
                ->action(function (ImageGenerationCampaign $record) use ($svc) {
                    $n = $svc()->resume($record);
                    Notification::make()->title("$n tasks queued")->success()->send();
                }),
            Action::make('retry')->label('Retry failed')->icon(Heroicon::OutlinedArrowPath)
                ->visible(fn (ImageGenerationCampaign $record) => $record->tasks()->where('status', 'failed')->exists())
                ->action(function (ImageGenerationCampaign $record) use ($svc) {
                    $n = $svc()->retryFailed($record);
                    Notification::make()->title("$n tasks queued again")->success()->send();
                }),
            Action::make('switch')->label('Switch provider')->icon(Heroicon::OutlinedArrowsRightLeft)
                ->visible(fn (ImageGenerationCampaign $record) => in_array($record->status, ['running', 'paused'], true) || $record->tasks()->whereIn('status', ['failed', 'waiting_quota'])->exists())
                ->schema([Select::make('provider')->options(fn () => ImageProvider::where('enabled', true)->orderBy('priority')->pluck('name', 'id'))->required()])
                ->modalDescription('Applies to tasks that are not finished yet. Press "Retry failed" or "Resume" afterwards if needed.')
                ->action(function (ImageGenerationCampaign $record, array $data) use ($svc) {
                    $n = $svc()->switchProvider($record, ImageProvider::findOrFail($data['provider']));
                    Notification::make()->title("$n tasks moved")->success()->send();
                }),
            Action::make('cancel')->icon(Heroicon::OutlinedXMark)->color('danger')->requiresConfirmation()
                ->modalDescription('Queued tasks are cancelled. Images already made are kept.')
                ->visible(fn (ImageGenerationCampaign $record) => in_array($record->status, ['running', 'paused'], true))
                ->action(fn (ImageGenerationCampaign $record) => $svc()->cancel($record)),
        ];
    }

    public static function getRelations(): array
    {
        return [TasksRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListImageCampaigns::route('/'),
            'view' => Pages\ViewImageCampaign::route('/{record}'),
        ];
    }
}
