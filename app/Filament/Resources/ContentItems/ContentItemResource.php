<?php

namespace App\Filament\Resources\ContentItems;

use App\Enums\ContentFormat;
use App\Enums\ContentStatus;
use App\Enums\EvidenceClass;
use App\Filament\Concerns\GuardedByPermission;
use App\Filament\Resources\ContentItems\Pages\CreateContentItem;
use App\Filament\Resources\ContentItems\Pages\EditContentItem;
use App\Filament\Resources\ContentItems\Pages\ListContentItems;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\ContentItem;
use App\Services\Publishing\TelegramHtmlRenderer;
use App\Services\Scheduling\ContentScheduler;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\HtmlString;
use UnitEnum;

class ContentItemResource extends Resource
{
    use GuardedByPermission;

    protected static string $viewPermission = 'content.view';

    protected static ?string $editPermission = 'content.edit';

    protected static ?string $model = ContentItem::class;

    protected static ?string $navigationLabel = 'Content library';

    protected static ?string $modelLabel = 'post';

    protected static string|UnitEnum|null $navigationGroup = 'Content';

    protected static ?int $navigationSort = 1;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static ?string $recordTitleAttribute = 'code';

    public static function getNavigationBadge(): ?string
    {
        $n = ContentItem::where('status', ContentStatus::PendingReview)->count();

        return $n ? (string) $n : null;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Tabs::make()->columnSpanFull()->persistTabInQueryString()->tabs([
                Tab::make('Topic')->icon(Heroicon::OutlinedLightBulb)->schema([
                    Grid::make(3)->schema([
                        TextInput::make('code')->label('Canonical ID')->disabled()->dehydrated(false)
                            ->placeholder('assigned automatically'),
                        Select::make('status')->options(ContentStatus::options())->required()->default('pending_review'),
                        Select::make('category_id')->label('Category')->required()->searchable()->preload()
                            ->options(fn () => Category::whereNull('parent_id')->orderBy('sort')->pluck('name', 'id')),
                    ]),
                    TextInput::make('topic')->label('Internal topic (English)')->required()->maxLength(300),
                    Grid::make(3)->schema([
                        Select::make('format')->options(ContentFormat::options())->required(),
                        Select::make('length')->options(['micro' => 'Micro (20–50 words)', 'short' => 'Short (50–100)', 'medium' => 'Medium (100–200)', 'detailed' => 'Detailed (200–400)', 'long' => 'Long-form (400+)'])->required()->default('short'),
                        Select::make('evidence_class')->label('Evidence')->options(EvidenceClass::options())->required(),
                    ]),
                    Textarea::make('editorial_objective')->rows(2),
                    Textarea::make('internal_summary')->rows(2),
                    Grid::make(2)->schema([
                        TagsInput::make('tags'),
                        Toggle::make('is_fictional')->label('Contains a fictional / hypothetical example')->inline(false),
                    ]),
                    Repeater::make('references')->label('Books (shown as hashtags)')
                        ->schema([
                            TextInput::make('title')->required(),
                            TextInput::make('author')->required(),
                            TextInput::make('tag')->required()->regex('/^[A-Za-z0-9_]+$/')->helperText('Latin letters, digits, _'),
                        ])->columns(3)->maxItems(3)->defaultItems(0)->collapsible(),
                ]),
                self::languageTab('PS', 'Pashto'),
                self::languageTab('DA', 'Dari'),
                Tab::make('Image prompt')->icon(Heroicon::OutlinedPhoto)->schema([
                    Textarea::make('img_prompt')->label('Prompt (English)')->rows(6),
                    Textarea::make('img_negative')->label('Negative prompt')->rows(2),
                    Grid::make(3)->schema([
                        TextInput::make('img_style')->label('Visual style'),
                        Select::make('img_ratio')->label('Aspect ratio')->options(['1:1' => '1:1', '4:5' => '4:5', '16:9' => '16:9', '9:16' => '9:16'])->default('1:1'),
                        TextInput::make('img_resolution')->label('Resolution')->default('1080x1080'),
                    ]),
                    TextInput::make('img_alt')->label('Alternative text'),
                ]),
            ]),
        ]);
    }

    private static function languageTab(string $suffix, string $label): Tab
    {
        $p = strtolower($suffix).'_';

        return Tab::make($label)->icon(Heroicon::OutlinedLanguage)->extraAttributes(['class' => 'ms-rtl'])->schema([
            Grid::make(3)->schema([
                TextInput::make($p.'code')->label('ID')->disabled()->dehydrated(false),
                Select::make($p.'status')->label('Status')->options(ContentStatus::options())->default('pending_review'),
                TextInput::make($p.'words')->label('Words')->disabled()->dehydrated(false),
            ]),
            TextInput::make($p.'title')->label('Title')->maxLength(255),
            Textarea::make($p.'hook')->label('Opening line')->rows(2),
            Textarea::make($p.'body')->label('Body')->rows(12)
                ->helperText('Plain text. **bold**, lines starting with • or 1., and > for a quote. No HTML.'),
            Textarea::make($p.'takeaway')->label('Takeaway')->rows(2),
            Textarea::make($p.'call_to_action')->label('Call to action (optional)')->rows(1),
            TagsInput::make($p.'hashtags')->label('Hashtags (without #)'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['category', 'translations.language', 'imagePrompt', 'baseImage']))
            ->defaultSort('code')
            ->striped()
            ->columns([
                TextColumn::make('code')->label('ID')->searchable()->sortable()->fontFamily('mono')->copyable(),
                TextColumn::make('ps_title')->label('Title (Pashto)')
                    ->state(fn (ContentItem $record) => $record->translation('PS')?->title)
                    ->description(fn (ContentItem $record) => str($record->topic)->limit(70))
                    ->extraAttributes(['class' => 'ms-rtl'])->wrap()
                    ->searchable(query: fn (Builder $query, string $search) => $query->where(fn ($w) => $w->where('topic', 'like', "%$search%")
                        ->orWhereHas('translations', fn ($t) => $t->where('title', 'like', "%$search%")->orWhere('body', 'like', "%$search%")))),
                TextColumn::make('category.name')->label('Category')->sortable()->toggleable(),
                TextColumn::make('format')->badge()->color('gray')->formatStateUsing(fn ($state) => str($state)->replace('_', ' '))->toggleable(),
                TextColumn::make('length')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('ps_status')->label('PS')->badge()
                    ->state(fn (ContentItem $record) => $record->translation('PS')?->status?->label() ?? 'Missing')
                    ->color(fn (ContentItem $record) => $record->translation('PS')?->status?->color() ?? 'danger'),
                TextColumn::make('da_status')->label('DA')->badge()
                    ->state(fn (ContentItem $record) => $record->translation('DA')?->status?->label() ?? 'Missing')
                    ->color(fn (ContentItem $record) => $record->translation('DA')?->status?->color() ?? 'danger'),
                TextColumn::make('image')->label('Image')->badge()
                    ->state(fn (ContentItem $record) => $record->imageState()->label())
                    ->color(fn (ContentItem $record) => $record->imageState()->color()),
                TextColumn::make('evidence_class')->label('Evidence')->toggleable(isToggledHiddenByDefault: true)
                    ->formatStateUsing(fn ($state) => str($state)->replace('_', ' ')),
                TextColumn::make('source_batch')->label('Batch')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')->since()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('category_id')->label('Category')->searchable()->preload()
                    ->options(fn () => Category::whereNull('parent_id')->orderBy('sort')->pluck('name', 'id')),
                SelectFilter::make('format')->options(ContentFormat::options()),
                SelectFilter::make('status')->options(ContentStatus::options()),
                SelectFilter::make('evidence_class')->label('Evidence')->options(EvidenceClass::options()),
                SelectFilter::make('lang_pending')->label('Needs review in')
                    ->options(['PS' => 'Pashto', 'DA' => 'Dari'])
                    ->query(fn (Builder $query, array $data) => $data['value']
                        ? $query->whereHas('translations', fn ($t) => $t->where('status', ContentStatus::PendingReview)
                            ->whereHas('language', fn ($l) => $l->where('suffix', $data['value'])))
                        : $query),
                TernaryFilter::make('has_image')->label('Base image')
                    ->queries(
                        true: fn (Builder $query) => $query->whereHas('media', fn ($m) => $m->where('variant', 'BASE')),
                        false: fn (Builder $query) => $query->whereDoesntHave('media', fn ($m) => $m->where('variant', 'BASE')),
                    ),
                SelectFilter::make('source_batch')->label('Batch')
                    ->options(fn () => ContentItem::query()->whereNotNull('source_batch')->distinct()->orderBy('source_batch')->pluck('source_batch', 'source_batch')),
            ])
            ->recordActions([
                self::previewAction(),
                EditAction::make()->iconButton(),
                Action::make('approve')->icon(Heroicon::OutlinedCheckCircle)->color('success')->iconButton()
                    ->tooltip('Approve topic, Pashto and Dari')
                    ->visible(fn (ContentItem $record) => $record->status !== ContentStatus::Approved && auth()->user()->can('content.approve'))
                    ->action(fn (ContentItem $record) => self::approve(new Collection([$record]))),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('approve')->label('Approve selected')->icon(Heroicon::OutlinedCheckCircle)->color('success')
                        ->requiresConfirmation()
                        ->visible(fn () => auth()->user()->can('content.approve'))
                        ->action(fn (Collection $records) => self::approve($records))
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('review')->label('Send back to review')->icon(Heroicon::OutlinedArrowUturnLeft)
                        ->visible(fn () => auth()->user()->can('content.approve'))
                        ->action(function (Collection $records) {
                            foreach ($records as $record) {
                                $record->update(['status' => ContentStatus::PendingReview]);
                                $record->translations()->update(['status' => ContentStatus::PendingReview->value, 'approved_at' => null, 'approved_by' => null]);
                            }
                            Notification::make()->title($records->count().' posts sent back to review')->success()->send();
                        })->deselectRecordsAfterCompletion(),
                ]),
            ]);
    }

    public static function previewAction(): Action
    {
        return Action::make('preview')->icon(Heroicon::OutlinedEye)->iconButton()->tooltip('Preview as Telegram post')
            ->modalHeading(fn (ContentItem $record) => $record->code.' — '.$record->topic)
            ->modalWidth('5xl')->modalSubmitAction(false)->modalCancelActionLabel('Close')
            ->schema(fn (ContentItem $record) => self::previewSchema($record));
    }

    public static function previewSchema(ContentItem $record): array
    {
        return [
                Grid::make(2)->schema(collect(['PS' => 'Pashto', 'DA' => 'Dari'])->map(function ($label, $suffix) use ($record) {
                    $t = $record->translation($suffix);
                    if (! $t) {
                        return Section::make($label)->schema([Html::make(new HtmlString('<em>Missing</em>'))]);
                    }
                    $renderer = app(TelegramHtmlRenderer::class);
                    $signature = $record->brand?->languages->firstWhere('suffix', $suffix)?->pivot?->signature;
                    $html = $renderer->render($t, $signature);
                    $len = $renderer->visibleLength($html);

                    return Section::make($label)->description("$t->code · {$len} characters".($len > 1024 ? ' · longer than a photo caption: sent as photo + text' : ''))
                        ->schema([Html::make(new HtmlString('<div class="ms-post">'.$html.'</div>'))]);
                })->values()->all()),
                Section::make('Image prompt')->collapsed()->schema([
                    Html::make(new HtmlString('<p style="white-space:pre-wrap">'.e($record->imagePrompt?->prompt ?? 'No prompt').'</p>')),
                ]),
        ];
    }

    public static function approve(Collection $records): void
    {
        $n = 0;
        foreach ($records as $record) {
            $record->update(['status' => ContentStatus::Approved]);
            $record->translations()->update(['status' => ContentStatus::Approved->value, 'approved_at' => now(), 'approved_by' => auth()->id()]);
            AuditLog::record('content.approved', $record);
            $n++;
        }
        $moved = array_sum(app(ContentScheduler::class)->promoteApproved());
        Notification::make()->title("$n posts approved")->body($moved ? "$moved moved into the earliest upcoming slots." : null)->success()->send();
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['code', 'topic'];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListContentItems::route('/'),
            'create' => CreateContentItem::route('/create'),
            'edit' => EditContentItem::route('/{record}/edit'),
        ];
    }
}
