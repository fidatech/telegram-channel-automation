<?php

namespace App\Filament\Resources\MediaAssets;

use App\Filament\Concerns\GuardedByPermission;
use App\Filament\Resources\MediaAssets\Pages;
use App\Models\AuditLog;
use App\Models\ImageProvider;
use App\Models\MediaAsset;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\RestoreAction;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;
use ZipArchive;

class MediaAssetResource extends Resource
{
    use GuardedByPermission;

    protected static string $viewPermission = 'media.manage';

    protected static ?string $model = MediaAsset::class;

    protected static ?string $navigationLabel = 'Media library';

    protected static string|UnitEnum|null $navigationGroup = 'Media & AI';

    protected static ?int $navigationSort = 4;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class])->with(['contentItem', 'provider']);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')->contentGrid(['md' => 3, 'xl' => 5])->paginated([20, 40, 100])
            ->columns([
                \Filament\Tables\Columns\Layout\Stack::make([
                    ImageColumn::make('preview')->state(fn (MediaAsset $record) => $record->url())->imageHeight(180)->extraImgAttributes(['style' => 'width:100%;object-fit:cover;border-radius:10px']),
                    TextColumn::make('contentItem.code')->fontFamily('mono')->searchable(),
                    TextColumn::make('contentItem.topic')->limit(60)->color('gray')->size('xs'),
                    TextColumn::make('status')->badge()->color(fn (MediaAsset $record) => $record->trashed() ? 'gray' : match ($record->status) { 'approved' => 'success', default => 'warning' })
                        ->formatStateUsing(fn ($state, MediaAsset $record) => $record->trashed() ? 'removed' : str($state)->replace('_', ' ')),
                    TextColumn::make('meta')->size('xs')->color('gray')->state(fn (MediaAsset $record) => collect([
                        $record->variant, $record->width.'×'.$record->height, $record->provider?->name ?? $record->source,
                        $record->cost !== null ? '$'.rtrim(rtrim((string) $record->cost, '0'), '.') : null,
                    ])->filter()->implode(' · ')),
                ])->space(1),
            ])
            ->filters([
                SelectFilter::make('status')->options(['approved' => 'Approved', 'pending_approval' => 'Waiting for approval']),
                SelectFilter::make('source')->options(['provider' => 'AI provider', 'import' => 'Imported', 'upload' => 'Uploaded', 'template' => 'Template']),
                SelectFilter::make('image_provider_id')->label('Provider')->options(fn () => ImageProvider::pluck('name', 'id')),
                TrashedFilter::make(),
            ])
            ->recordUrl(null)
            ->recordActions([
                Action::make('approve')->icon(Heroicon::OutlinedCheckBadge)->color('success')->iconButton()
                    ->visible(fn (MediaAsset $record) => ! $record->trashed() && $record->status !== 'approved')
                    ->action(fn (MediaAsset $record) => self::approve(new Collection([$record]))),
                Action::make('open')->icon(Heroicon::OutlinedArrowTopRightOnSquare)->iconButton()
                    ->url(fn (MediaAsset $record) => $record->url(), shouldOpenInNewTab: true),
                Action::make('remove')->icon(Heroicon::OutlinedTrash)->color('danger')->iconButton()->requiresConfirmation()
                    ->visible(fn (MediaAsset $record) => ! $record->trashed())
                    ->action(function (MediaAsset $record) {
                        AuditLog::record('media.removed', $record);
                        $record->delete();
                    }),
                RestoreAction::make()->iconButton(),
            ])
            ->toolbarActions([BulkActionGroup::make([
                BulkAction::make('approve')->icon(Heroicon::OutlinedCheckBadge)->action(fn (Collection $records) => self::approve($records))->deselectRecordsAfterCompletion(),
                BulkAction::make('download')->label('Download as ZIP')->icon(Heroicon::OutlinedArrowDownTray)
                    ->action(function (Collection $records) {
                        $path = storage_path('app/private/exports/media-'.now()->format('Ymd-His').'.zip');
                        @mkdir(dirname($path), 0775, true);
                        $zip = new ZipArchive;
                        $zip->open($path, ZipArchive::CREATE);
                        foreach ($records->take(200) as $a) {
                            $file = \Illuminate\Support\Facades\Storage::disk($a->disk)->path($a->path);
                            if (is_file($file)) {
                                $zip->addFile($file, basename($a->path));
                            }
                        }
                        $zip->close();

                        return response()->download($path)->deleteFileAfterSend();
                    }),
            ])]);
    }

    public static function approve(Collection $records): void
    {
        foreach ($records as $a) {
            $a->update(['status' => 'approved', 'approved_by' => auth()->id(), 'approved_at' => now()]);
            AuditLog::record('media.approved', $a);
        }
        Notification::make()->title($records->count().' images approved')->success()->send();
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListMediaAssets::route('/')];
    }
}
