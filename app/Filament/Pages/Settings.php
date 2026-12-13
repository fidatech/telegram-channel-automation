<?php

namespace App\Filament\Pages;

use App\Models\AuditLog;
use App\Models\Setting;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/** System settings (stored in system_settings; defaults in config/automation.php). */
class Settings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string|UnitEnum|null $navigationGroup = 'System';

    protected static ?int $navigationSort = 1;

    public ?array $data = [];

    private const SENSITIVE = ['kill_switch', 'operating_mode', 'automatic_paid_generation', 'automatic_image_generation', 'image_daily_budget', 'image_monthly_budget', 'default_image_provider_id'];

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can('settings.manage');
    }

    public function mount(): void
    {
        $this->form->fill(collect(config('automation.defaults'))->mapWithKeys(fn ($v, $k) => [$k => Setting::get($k, $v)])->all());
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make('Automation')->columns(3)->schema([
                Select::make('operating_mode')->options([
                    'manual' => 'Manual — everything needs approval',
                    'semi_automatic' => 'Semi-automatic — approved content is scheduled automatically',
                    'fully_automatic' => 'Fully automatic',
                ])->required(),
                Toggle::make('kill_switch')->label('Emergency stop')->helperText('Stops publishing and every paid AI request. Data is kept.')->inline(false),
                Toggle::make('automatic_paid_generation')->label('Allow paid image generation')->inline(false),
                Select::make('timezone')->options(collect(timezone_identifiers_list())->mapWithKeys(fn ($t) => [$t => $t]))->searchable(),
            ]),
            Section::make('Content')->columns(3)->schema([
                TextInput::make('canonical_target')->numeric()->minValue(1)->label('Topic target'),
                TextInput::make('duplicate_threshold')->numeric()->minValue(0.3)->maxValue(1)->step(0.05)->label('Near-duplicate threshold'),
            ]),
            Section::make('Publishing')->columns(3)->schema([
                TextInput::make('posts_per_channel_daily')->numeric()->minValue(1)->maxValue(48),
                TextInput::make('publishing_horizon_days')->numeric()->label('Schedule this many days ahead'),
                Toggle::make('schedule_unreviewed')->label('Schedule posts still waiting for review')->inline(false)
                    ->helperText('Reviewers then see upcoming posts first. Only approved posts are published.'),
                Toggle::make('promote_approved')->label('Approved posts go first')->inline(false)
                    ->helperText('Approved posts take the earliest upcoming slots from posts still waiting for review.'),
                TextInput::make('min_minutes_between_posts')->numeric(),
                TextInput::make('telegram_caption_limit')->numeric(),
                TextInput::make('telegram_message_limit')->numeric(),
            ]),
            Section::make('Images')->columns(3)->schema([
                Toggle::make('automatic_image_generation')->label('Generate images automatically every day')->inline(false),
                Select::make('default_image_provider_id')->label('Default provider')
                    ->options(fn () => \App\Models\ImageProvider::where('enabled', true)->orderBy('priority')->pluck('name', 'id'))
                    ->placeholder('Highest priority enabled provider'),
                Toggle::make('image_auto_approve')->label('Approve generated images automatically')->inline(false),
                Toggle::make('image_fallback_enabled')->label('Allow fallback to the next provider')->inline(false),
                TextInput::make('daily_image_max')->numeric()->minValue(1)->maxValue(100)->label('Most images per daily run'),
                TextInput::make('image_daily_budget')->numeric()->prefix('$')->label('Daily budget, all providers'),
                TextInput::make('image_monthly_budget')->numeric()->prefix('$')->label('Monthly budget, all providers'),
                TimePicker::make('daily_image_time')->seconds(false),
                TextInput::make('daily_image_count')->numeric(),
                TextInput::make('image_horizon_days')->numeric()->label('Prepare images this many days ahead'),
                TextInput::make('max_manual_image_batch')->numeric()->maxValue(100),
                Toggle::make('shared_bilingual_images')->label('One shared image for Pashto and Dari')->inline(false),
                Select::make('default_aspect_ratio')->options(['1:1' => '1:1', '4:5' => '4:5', '16:9' => '16:9', '9:16' => '9:16']),
                TextInput::make('default_image_size'),
            ]),
            Section::make('Notifications')->columns(2)->schema([
                TextInput::make('notification_email')->email(),
                TagsInput::make('admin_telegram_usernames')->label('Admin Telegram usernames (without @)'),
            ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([Actions::make([Action::make('save')->label('Save settings')->submit('save')])]),
        ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();
        foreach ($data as $key => $value) {
            $old = Setting::get($key);
            if ($old != $value) {
                Setting::put($key, $value);
                if (in_array($key, self::SENSITIVE, true)) {
                    AuditLog::record('settings.changed', null, ['key' => $key, 'from' => $old, 'to' => $value]);
                }
            }
        }
        Notification::make()->title('Settings saved')->success()->send();
    }
}
