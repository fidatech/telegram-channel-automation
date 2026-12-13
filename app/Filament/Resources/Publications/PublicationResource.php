<?php

namespace App\Filament\Resources\Publications;

use App\Enums\ContentStatus;
use App\Enums\PublicationStatus;
use App\Filament\Concerns\GuardedByPermission;
use App\Filament\Resources\ContentItems\ContentItemResource;
use App\Filament\Support\ImageGenerationForm;
use App\Jobs\PublishTelegramPostJob;
use App\Services\Publishing\PublicationGate;
use App\Services\Publishing\TelegramPublisher;
use App\Filament\Resources\Publications\Pages\ListPublications;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Channel;
use App\Models\ContentItem;
use App\Models\Language;
use App\Models\MediaAsset;
use App\Models\Publication;
use App\Services\Media\MediaStore;
use App\Services\Media\PromptExporter;
use App\Services\Scheduling\ContentScheduler;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Html;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Js;
use Throwable;
use UnitEnum;

class PublicationResource extends Resource
{
    use GuardedByPermission;

    protected static string $viewPermission = 'content.view';

    protected static ?string $editPermission = 'publishing.manage';

    protected static ?string $model = Publication::class;

    protected static ?string $navigationLabel = 'Scheduled posts';

    protected static ?string $modelLabel = 'scheduled post';

    protected static string|UnitEnum|null $navigationGroup = 'Publishing';

    protected static ?int $navigationSort = 1;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with([
                'channel.language', 'translation', 'contentItem.category', 'contentItem.imagePrompt', 'contentItem.baseImage.provider',
            ]))
            ->defaultSort('scheduled_at')
            ->paginated([25, 50, 100])
            ->defaultPaginationPageOption(50)
            ->striped()
            ->columns([
                TextColumn::make('contentItem.code')->label('ID')->fontFamily('mono')->copyable()
                    ->searchable(query: fn (Builder $query, string $search) => $query->whereHas('contentItem', fn ($q) => $q->where('code', 'like', "%$search%"))),
                ImageColumn::make('thumb')->label('Image')->square()->imageSize(44)
                    ->state(fn (Publication $record) => $record->contentItem?->baseImage?->url())
                    ->defaultImageUrl(asset('brand/logo-avatar.svg')),
                TextColumn::make('translation.title')->label('Post')->wrap()->lineClamp(2)->width('28%')
                    ->extraAttributes(['dir' => 'rtl', 'class' => 'ms-rtl'])
                    ->searchable(query: fn (Builder $query, string $search) => $query->whereHas('translation', fn ($q) => $q->where('title', 'like', "%$search%"))
                        ->orWhereHas('contentItem', fn ($q) => $q->where('topic', 'like', "%$search%"))),
                TextColumn::make('contentItem.category.name')->label('Category')->wrap()->toggleable(),
                TextColumn::make('channel.language.name')->label('Language')->badge()->color('gray'),
                TextColumn::make('channel.name')->label('Channel')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('scheduled_at')->label('Date')->sortable()
                    ->formatStateUsing(fn (Publication $record) => $record->scheduled_at->setTimezone($record->channel->timezone)->format('D j M Y')),
                TextColumn::make('time')->label('Time')
                    ->state(fn (Publication $record) => $record->scheduled_at->setTimezone($record->channel->timezone)->format('H:i')),
                TextColumn::make('prompt_status')->label('Prompt')->badge()
                    ->state(fn (Publication $record) => $record->contentItem?->imagePrompt ? 'Ready' : 'Missing')
                    ->color(fn ($state) => $state === 'Ready' ? 'success' : 'danger')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('image_status')->label('Image')->badge()
                    ->state(fn (Publication $record) => $record->contentItem->imageState()->label())
                    ->color(fn (Publication $record) => $record->contentItem->imageState()->color()),
                TextColumn::make('translation.status')->label('Text')->badge()
                    ->formatStateUsing(fn ($state) => $state?->label())
                    ->color(fn ($state) => $state?->color() ?? 'gray'),
                TextColumn::make('status')->label('Publication')->badge()
                    ->formatStateUsing(fn (PublicationStatus $state) => $state->label())
                    ->color(fn (PublicationStatus $state) => $state->color())
                    ->description(fn (Publication $record) => $record->hold_reason ?? ($record->status === PublicationStatus::Failed || $record->status === PublicationStatus::Uncertain ? str($record->last_error)->limit(80) : null))
                    ->url(fn (Publication $record) => $record->telegramUrl(), shouldOpenInNewTab: true),
                TextColumn::make('provider')->label('AI provider')->toggleable(isToggledHiddenByDefault: true)
                    ->state(fn (Publication $record) => $record->contentItem?->baseImage?->provider?->name ?? $record->contentItem?->baseImage?->source)
                    ->placeholder('—'),
                TextColumn::make('cost')->label('Image cost')->toggleable(isToggledHiddenByDefault: true)
                    ->state(fn (Publication $record) => $record->contentItem?->baseImage?->cost)->money('usd')->placeholder('—'),
            ])
            ->filters([
                Filter::make('dates')->label('Date range')
                    ->schema([DatePicker::make('from')->default(now()->toDateString()), DatePicker::make('until')])
                    ->columns(2)
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn ($q, $d) => $q->where('scheduled_at', '>=', CarbonImmutable::parse($d, 'Asia/Kabul')->startOfDay()->utc()))
                        ->when($data['until'] ?? null, fn ($q, $d) => $q->where('scheduled_at', '<=', CarbonImmutable::parse($d, 'Asia/Kabul')->endOfDay()->utc())))
                    ->indicateUsing(fn (array $data) => array_filter([
                        ($data['from'] ?? null) ? 'From '.$data['from'] : null, ($data['until'] ?? null) ? 'Until '.$data['until'] : null,
                    ])),
                SelectFilter::make('status')->label('Publication')->options(PublicationStatus::options())->multiple()
                    ->default([PublicationStatus::Scheduled->value, PublicationStatus::Held->value]),
                SelectFilter::make('channel_id')->label('Channel')->options(fn () => Channel::pluck('name', 'id')),
                SelectFilter::make('language')->label('Language')
                    ->options(fn () => Language::pluck('name', 'id'))
                    ->query(fn (Builder $query, array $data) => $data['value'] ? $query->whereHas('channel', fn ($q) => $q->where('language_id', $data['value'])) : $query),
                SelectFilter::make('category')->label('Category')->searchable()
                    ->options(fn () => Category::whereNull('parent_id')->orderBy('sort')->pluck('name', 'id'))
                    ->query(fn (Builder $query, array $data) => $data['value'] ? $query->whereHas('contentItem', fn ($q) => $q->where('category_id', $data['value'])) : $query),
                SelectFilter::make('image')->label('Image')
                    ->options(['missing' => 'Missing image', 'pending' => 'Waiting for approval', 'approved' => 'Approved image'])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        'missing' => $query->whereHas('contentItem', fn ($q) => $q->whereDoesntHave('media', fn ($m) => $m->where('variant', 'BASE'))),
                        'pending' => $query->whereHas('contentItem', fn ($q) => $q->whereHas('media', fn ($m) => $m->where('variant', 'BASE')->where('status', 'pending_approval'))),
                        'approved' => $query->whereHas('contentItem', fn ($q) => $q->whereHas('media', fn ($m) => $m->where('variant', 'BASE')->where('status', 'approved'))),
                        default => $query,
                    }),
                SelectFilter::make('text')->label('Text')
                    ->options(['pending_review' => 'Waiting for review', 'approved' => 'Approved'])
                    ->query(fn (Builder $query, array $data) => $data['value'] ? $query->whereHas('translation', fn ($q) => $q->where('status', $data['value'])) : $query),
            ])
            ->filtersFormColumns(3)
            ->recordActions([
                Action::make('preview')->icon(Heroicon::OutlinedEye)->iconButton()->tooltip('Preview')
                    ->modalHeading(fn (Publication $record) => $record->contentItem->code.' — '.$record->contentItem->topic)
                    ->modalWidth('5xl')->modalSubmitAction(false)->modalCancelActionLabel('Close')
                    ->schema(fn (Publication $record) => ContentItemResource::previewSchema($record->contentItem)),
                ActionGroup::make([
                    Action::make('publishNow')->label('Publish now')->icon(Heroicon::OutlinedPaperAirplane)->color('success')
                        ->visible(fn (Publication $record) => in_array($record->status, [PublicationStatus::Scheduled, PublicationStatus::Held, PublicationStatus::Failed], true) && auth()->user()->can('publishing.manage'))
                        ->requiresConfirmation()
                        ->modalDescription(fn (Publication $record) => self::readiness($record))
                        ->action(function (Publication $record) {
                            if ($record->status === PublicationStatus::Failed) {
                                $record->update(['status' => PublicationStatus::Scheduled, 'attempts' => 0]);
                            }
                            PublishTelegramPostJob::dispatchSync($record->id, true);
                            $record->refresh();
                            $record->status === PublicationStatus::Published
                                ? Notification::make()->title('Published')->success()->actions([Action::make('open')->label('Open in Telegram')->url($record->telegramUrl(), shouldOpenInNewTab: true)])->send()
                                : Notification::make()->title('Not published: '.$record->status->label())->body($record->hold_reason ?? $record->last_error)->warning()->persistent()->send();
                        }),
                    Action::make('markPublished')->label('It was published')->icon(Heroicon::OutlinedCheck)
                        ->visible(fn (Publication $record) => $record->status === PublicationStatus::Uncertain && auth()->user()->can('publishing.manage'))
                        ->modalDescription('Use this when the post did appear in the channel. Paste its link (right-click the post → Copy link).')
                        ->schema([TextInput::make('link')->label('Post link')->placeholder('https://t.me/channel/123')->required()->regex('#/(\d+)/?$#')])
                        ->action(function (Publication $record, array $data) {
                            preg_match('#/(\d+)/?$#', $data['link'], $m);
                            $record->update(['status' => PublicationStatus::Published, 'external_id' => $m[1], 'published_at' => $record->publishing_started_at ?? now(), 'last_error' => null]);
                            AuditLog::record('publication.marked_published', $record, ['link' => $data['link']]);
                            Notification::make()->title('Marked as published')->success()->send();
                        }),
                    Action::make('sendAgain')->label('It was not published — send again')->icon(Heroicon::OutlinedArrowPath)
                        ->visible(fn (Publication $record) => $record->status === PublicationStatus::Uncertain && auth()->user()->can('publishing.manage'))
                        ->requiresConfirmation()->modalDescription('Only use this after checking the channel: if the post is there, it would appear twice.')
                        ->action(function (Publication $record) {
                            $record->update(['status' => PublicationStatus::Scheduled, 'attempts' => 0]);
                            AuditLog::record('publication.resend_after_uncertain', $record);
                            PublishTelegramPostJob::dispatchSync($record->id, true);
                            Notification::make()->title('Status: '.$record->fresh()->status->label())->send();
                        }),
                    Action::make('updateOnTelegram')->label('Update on Telegram')->icon(Heroicon::OutlinedPencil)
                        ->visible(fn (Publication $record) => $record->status === PublicationStatus::Published && auth()->user()->can('publishing.manage'))
                        ->requiresConfirmation()->modalDescription('Replaces the text of the published post with the current text of this post.')
                        ->action(function (Publication $record) {
                            try {
                                app(TelegramPublisher::class)->edit($record);
                                Notification::make()->title('Updated on Telegram')->success()->send();
                            } catch (Throwable $e) {
                                Notification::make()->title('Not updated')->body($e->getMessage())->danger()->send();
                            }
                        }),
                    Action::make('deleteFromTelegram')->label('Delete from Telegram')->icon(Heroicon::OutlinedTrash)->color('danger')
                        ->visible(fn (Publication $record) => $record->status === PublicationStatus::Published && auth()->user()->can('publishing.manage'))
                        ->requiresConfirmation()->modalDescription('Deletes the message from the channel (Telegram allows this for 48 hours after posting).')
                        ->action(function (Publication $record) {
                            try {
                                app(TelegramPublisher::class)->delete($record);
                                Notification::make()->title('Deleted from the channel')->success()->send();
                            } catch (Throwable $e) {
                                Notification::make()->title('Not deleted')->body($e->getMessage())->danger()->send();
                            }
                        }),
                    Action::make('edit')->label('Edit post')->icon(Heroicon::OutlinedPencilSquare)
                        ->url(fn (Publication $record) => ContentItemResource::getUrl('edit', ['record' => $record->content_item_id])),
                    Action::make('generate')
                        ->label(fn (Publication $record) => $record->contentItem->baseImage ? 'Regenerate image' : 'Generate image')
                        ->icon(Heroicon::OutlinedSparkles)
                        ->visible(fn (Publication $record) => (bool) $record->contentItem->imagePrompt && auth()->user()->can('media.manage'))
                        ->modalHeading(fn (Publication $record) => 'Generate image — '.$record->contentItem->code)
                        ->modalDescription(fn (Publication $record) => str($record->contentItem->imagePrompt?->prompt)->limit(300))
                        ->schema(fn (Publication $record) => ImageGenerationForm::schema(fn () => collect([$record->contentItem]), single: true))
                        ->action(fn (Publication $record, array $data) => ImageGenerationForm::start(collect([$record->contentItem]), $data, 'single')),
                    self::editPromptAction(),
                    Action::make('copyPrompt')->label('Copy image prompt')->icon(Heroicon::OutlinedClipboardDocument)
                        ->visible(fn (Publication $record) => (bool) $record->contentItem->imagePrompt)
                        ->alpineClickHandler(fn (Publication $record) => 'window.navigator.clipboard.writeText('.Js::from($record->contentItem->imagePrompt?->prompt).'); new FilamentNotification().title('.Js::from('Prompt copied').').success().send()'),
                    self::uploadAction(),
                    Action::make('download')->label('Download image')->icon(Heroicon::OutlinedArrowDownTray)
                        ->visible(fn (Publication $record) => (bool) $record->contentItem->baseImage)
                        ->url(fn (Publication $record) => $record->contentItem->baseImage?->url(), shouldOpenInNewTab: true),
                    Action::make('approveImage')->label('Approve image')->icon(Heroicon::OutlinedCheckBadge)->color('success')
                        ->visible(fn (Publication $record) => $record->contentItem->baseImage?->status === 'pending_approval' && auth()->user()->can('media.manage'))
                        ->action(fn (Publication $record) => self::approveImages(new Collection([$record]))),
                    Action::make('removeImage')->label('Remove image')->icon(Heroicon::OutlinedTrash)->color('danger')
                        ->visible(fn (Publication $record) => $record->contentItem->baseImage && auth()->user()->can('media.manage'))
                        ->requiresConfirmation()->modalDescription('The image is moved to the media history; it can be restored by an administrator.')
                        ->action(function (Publication $record) {
                            $asset = $record->contentItem->baseImage;
                            AuditLog::record('media.removed', $asset);
                            $asset->delete();
                            Notification::make()->title('Image removed')->success()->send();
                        }),
                    Action::make('history')->label('Image history')->icon(Heroicon::OutlinedClock)
                        ->modalSubmitAction(false)->modalCancelActionLabel('Close')
                        ->schema(fn (Publication $record) => [Html::make(new HtmlString(self::historyHtml($record->contentItem)))]),
                    self::rescheduleAction(),
                    Action::make('cancel')->label('Cancel publication')->icon(Heroicon::OutlinedXCircle)->color('danger')
                        ->visible(fn (Publication $record) => in_array($record->status, [PublicationStatus::Scheduled, PublicationStatus::Held], true) && auth()->user()->can('publishing.manage'))
                        ->requiresConfirmation()->modalDescription('The slot is freed and the scheduler fills it with another post on its next run.')
                        ->action(fn (Publication $record) => self::cancel(new Collection([$record]))),
                ])->tooltip('Actions'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('approveText')->label('Approve text')->icon(Heroicon::OutlinedCheckCircle)->color('success')
                        ->visible(fn () => auth()->user()->can('content.approve'))->requiresConfirmation()
                        ->action(function (Collection $records) {
                            $records->each(fn (Publication $p) => $p->translation->update(['status' => ContentStatus::Approved, 'approved_at' => now(), 'approved_by' => auth()->id()]));
                            $records->pluck('contentItem')->unique('id')->each(function (ContentItem $i) {
                                if ($i->translations()->where('status', '!=', ContentStatus::Approved->value)->doesntExist()) {
                                    $i->update(['status' => ContentStatus::Approved]);
                                }
                            });
                            app(ContentScheduler::class)->promoteApproved();
                            Notification::make()->title($records->count().' posts approved')->success()->send();
                        })->deselectRecordsAfterCompletion(),
                    BulkAction::make('approveImages')->label('Approve images')->icon(Heroicon::OutlinedCheckBadge)
                        ->visible(fn () => auth()->user()->can('media.manage'))
                        ->action(fn (Collection $records) => self::approveImages($records))->deselectRecordsAfterCompletion(),
                    BulkAction::make('generateImages')->label('Generate images')->icon(Heroicon::OutlinedSparkles)
                        ->visible(fn () => auth()->user()->can('media.manage'))
                        ->schema(fn (Collection $records) => ImageGenerationForm::schema(fn () => $records->pluck('contentItem')->unique('id')->values()))
                        ->action(fn (Collection $records, array $data) => ImageGenerationForm::start($records->pluck('contentItem')->unique('id')->values(), $data))
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('exportPrompts')->label('Export image prompts')->icon(Heroicon::OutlinedDocumentArrowDown)
                        ->schema([Select::make('format')->options(PromptExporter::FORMATS)->default('zip')->required()])
                        ->action(fn (Collection $records, array $data) => self::exportPrompts($records->pluck('contentItem')->unique('id')->values(), $data['format'])),
                    BulkAction::make('cancel')->label('Cancel publications')->icon(Heroicon::OutlinedXCircle)->color('danger')
                        ->visible(fn () => auth()->user()->can('publishing.manage'))->requiresConfirmation()
                        ->action(fn (Collection $records) => self::cancel($records))->deselectRecordsAfterCompletion(),
                ]),
            ])
            ->checkIfRecordIsSelectableUsing(fn () => true)
            ->selectCurrentPageOnly();
    }

    /** Plain-language readiness check shown before "Publish now". */
    public static function readiness(Publication $record): string
    {
        [$decision, $detail] = app(PublicationGate::class)->check($record, true);

        return match ($decision) {
            'send' => $detail ? 'Ready: text approved, image approved. It will be posted right away.' : 'Ready: it will be posted as text only (this channel allows posts without an image).',
            'reschedule' => 'No approved image: the channel is set to move such posts by one day.',
            default => 'Not ready: '.$detail.'. Fix this first.',
        };
    }

    public static function editPromptAction(): Action
    {
        return Action::make('editPrompt')->label('Edit image prompt')->icon(Heroicon::OutlinedPaintBrush)
            ->visible(fn () => auth()->user()->can('content.edit'))
            ->fillForm(fn (Publication $record) => $record->contentItem->imagePrompt?->only(['prompt', 'negative_prompt', 'visual_style', 'aspect_ratio', 'resolution', 'alt_text']) ?? [])
            ->schema([
                Textarea::make('prompt')->rows(7)->required(),
                Textarea::make('negative_prompt')->rows(2),
                Grid::make(3)->schema([
                    TextInput::make('visual_style'),
                    Select::make('aspect_ratio')->options(['1:1' => '1:1', '4:5' => '4:5', '16:9' => '16:9', '9:16' => '9:16'])->default('1:1'),
                    TextInput::make('resolution')->default('1080x1080'),
                ]),
                TextInput::make('alt_text')->label('Alternative text'),
            ])
            ->action(function (Publication $record, array $data) {
                $prompt = $record->contentItem->imagePrompt()->firstOrNew();
                if ($prompt->exists && $prompt->prompt !== $data['prompt']) {
                    $prompt->versions()->create(['revision' => $prompt->revision, 'data' => $prompt->only(['prompt', 'negative_prompt']), 'reason' => 'edited in scheduled posts', 'user_id' => auth()->id()]);
                    $prompt->revision++;
                }
                $prompt->fill($data)->save();
                Notification::make()->title('Image prompt saved')->success()->send();
            });
    }

    public static function uploadAction(): Action
    {
        return Action::make('upload')
            ->label(fn (Publication $record) => $record->contentItem->baseImage ? 'Replace image' : 'Upload image')
            ->icon(Heroicon::OutlinedArrowUpTray)
            ->visible(fn () => auth()->user()->can('media.manage'))
            ->modalDescription('One image is shared by the Pashto and Dari posts of this topic. The previous image stays in the history.')
            ->schema([
                FileUpload::make('image')->image()->required()->disk('local')->directory('upload-tmp')->visibility('private')
                    ->acceptedFileTypes(array_keys(MediaStore::MIMES))->maxSize(15 * 1024),
                Toggle::make('approve')->label('Approve now')->default(true),
            ])
            ->action(function (Publication $record, array $data) {
                try {
                    app(MediaStore::class)->storeUpload($record->contentItem, $data['image'], (bool) $data['approve']);
                    Notification::make()->title('Image saved')->success()->send();
                } catch (Throwable $e) {
                    Notification::make()->title('Image not saved')->body($e->getMessage())->danger()->send();
                }
            });
    }

    public static function rescheduleAction(): Action
    {
        return Action::make('reschedule')->label('Reschedule')->icon(Heroicon::OutlinedCalendar)
            ->visible(fn (Publication $record) => in_array($record->status, [PublicationStatus::Scheduled, PublicationStatus::Held], true) && auth()->user()->can('publishing.manage'))
            ->fillForm(fn (Publication $record) => ['at' => $record->scheduled_at->setTimezone($record->channel->timezone)->format('Y-m-d H:i')])
            ->schema(fn (Publication $record) => [
                DateTimePicker::make('at')->label('New time ('.$record->channel->timezone.')')->seconds(false)->required()
                    ->minDate(now($record->channel->timezone)),
            ])
            ->action(function (Publication $record, array $data) {
                $old = $record->scheduled_at;
                $record->update(['scheduled_at' => CarbonImmutable::parse($data['at'], $record->channel->timezone)->utc()]);
                AuditLog::record('publication.rescheduled', $record, ['from' => $old->toIso8601String(), 'to' => $record->scheduled_at->toIso8601String()]);
                Notification::make()->title('Rescheduled')->success()->send();
            });
    }

    public static function approveImages(Collection $records): void
    {
        $n = 0;
        foreach ($records->pluck('contentItem')->unique('id') as $item) {
            $asset = $item->baseImage;
            if ($asset && $asset->status !== 'approved') {
                $asset->update(['status' => 'approved', 'approved_by' => auth()->id(), 'approved_at' => now()]);
                AuditLog::record('media.approved', $asset);
                $n++;
            }
        }
        Notification::make()->title("$n images approved")->success()->send();
    }

    public static function cancel(Collection $records): void
    {
        $n = 0;
        foreach ($records as $p) {
            if (in_array($p->status, [PublicationStatus::Scheduled, PublicationStatus::Held], true)) {
                $p->update(['status' => PublicationStatus::Cancelled, 'slot_key' => null]);
                AuditLog::record('publication.cancelled', $p);
                $n++;
            }
        }
        Notification::make()->title("$n publications cancelled")->success()->send();
    }

    public static function exportPrompts($items, string $format)
    {
        try {
            $file = app(PromptExporter::class)->export($items, $format);
            AuditLog::record('prompts.exported', null, ['count' => $items->count(), 'format' => $format]);

            return response()->download($file['path'], $file['name'])->deleteFileAfterSend();
        } catch (Throwable $e) {
            Notification::make()->title('Export failed')->body($e->getMessage())->danger()->send();
        }
    }

    private static function historyHtml(ContentItem $item): string
    {
        $assets = MediaAsset::withTrashed()->where('content_item_id', $item->id)->latest()->get();
        if ($assets->isEmpty()) {
            return '<p>No images yet.</p>';
        }
        $rows = $assets->map(fn (MediaAsset $a) => sprintf(
            '<tr><td style="padding:4px"><img src="%s" style="width:64px;height:64px;object-fit:cover;border-radius:8px"></td><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>',
            e($a->url()), e($a->variant), e($a->source), e($a->width.'×'.$a->height), e($a->trashed() ? 'removed' : $a->status), e($a->created_at->diffForHumans())
        ))->implode('');

        return '<table style="width:100%;font-size:.85rem"><tr><th></th><th>Variant</th><th>Source</th><th>Size</th><th>Status</th><th>Added</th></tr>'.$rows.'</table>';
    }

    public static function getPages(): array
    {
        return ['index' => ListPublications::route('/')];
    }
}
