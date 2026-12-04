<?php

namespace App\Filament\Resources\Channels;

use App\Filament\Concerns\GuardedByPermission;
use App\Filament\Resources\Channels\Pages;
use App\Filament\Resources\Channels\RelationManagers\SlotsRelationManager;
use App\Models\AuditLog;
use App\Models\Brand;
use App\Models\Channel;
use App\Models\TelegramBot;
use App\Services\Telegram\TelegramClient;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Throwable;
use UnitEnum;

class ChannelResource extends Resource
{
    use GuardedByPermission;

    protected static string $viewPermission = 'channels.manage';

    protected static ?string $model = Channel::class;

    protected static string|UnitEnum|null $navigationGroup = 'Publishing';

    protected static ?int $navigationSort = 2;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Channel')->columns(2)->schema([
                Select::make('brand_id')->relationship('brand', 'name')->required()->default(fn () => Brand::value('id')),
                Select::make('platform')->options(['telegram' => 'Telegram', 'facebook' => 'Facebook (future)', 'instagram' => 'Instagram (future)', 'youtube' => 'YouTube (future)'])
                    ->default('telegram')->required()->disableOptionWhen(fn ($value) => $value !== 'telegram'),
                TextInput::make('name')->required()->extraInputAttributes(['dir' => 'auto']),
                Select::make('language_id')->relationship('language', 'name')->required(),
                TextInput::make('handle')->label('Channel username')->prefix('@')->placeholder('your_channel')
                    ->helperText('Public channels: the @username. Private channels: leave empty and set the chat ID.'),
                TextInput::make('external_id')->label('Chat ID')->placeholder('-100…')->helperText('Filled automatically by Verify.'),
                Select::make('telegram_bot_id')->label('Bot')->relationship('bot', 'name'),
                Select::make('timezone')->options(collect(timezone_identifiers_list())->mapWithKeys(fn ($t) => [$t => $t]))->searchable()->default('Asia/Kabul'),
                TextInput::make('signature')->extraInputAttributes(['dir' => 'auto'])->helperText('Shown at the end of every post, e.g. — ورځنۍ ارواپوهنه'),
                Select::make('missing_image_policy')->label('If the image is missing at publishing time')->options([
                    'notify_and_hold' => 'Hold the post and notify me',
                    'template' => 'Use a branded template image',
                    'text_only' => 'Publish as text only',
                    'reschedule' => 'Move to the next free slot',
                ])->default('notify_and_hold'),
            ]),
            Section::make('Status')->columns(2)->schema([
                Toggle::make('is_active')->label('Active')->helperText('Publishing starts in Phase 5, after the bot is verified.'),
                Toggle::make('is_paused')->label('Paused'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->extraAttributes(['dir' => 'auto'])->description(fn (Channel $record) => $record->handle ? '@'.$record->handle : null),
            TextColumn::make('platform')->badge(),
            TextColumn::make('language.name'),
            TextColumn::make('slots_count')->counts('slots')->label('Daily slots'),
            TextColumn::make('settings.subscribers')->label('Subscribers')->placeholder('—'),
            TextColumn::make('verified_at')->label('Verified')->since()->placeholder('not yet'),
            IconColumn::make('is_active')->boolean(),
            IconColumn::make('is_paused')->boolean()->label('Paused'),
        ])->recordActions([
            Action::make('verify')->icon(Heroicon::OutlinedShieldCheck)
                ->visible(fn (Channel $record) => $record->platform === 'telegram')
                ->action(function (Channel $channel) {
                    try {
                        if (! $channel->bot) {
                            // One active bot is the normal setup: use it instead of making the admin pick it on every channel.
                            $bots = TelegramBot::where('is_active', true)->get();
                            throw_unless($bots->count() === 1, \RuntimeException::class, $bots->isEmpty()
                                ? 'Add the bot first: Publishing → Telegram bots → New, paste the token from @BotFather, then press Test.'
                                : 'Several bots exist: edit this channel and choose its bot.');
                            $channel->update(['telegram_bot_id' => $bots->first()->id]);
                            $channel->load('bot');
                        }
                        throw_unless($channel->handle || $channel->external_id, \RuntimeException::class, 'Enter the channel @username or chat ID first.');
                        $chat = $channel->external_id ?: '@'.ltrim($channel->handle, '@');
                        $info = (new TelegramClient($channel->bot->token))->verifyChannel($chat);
                        $channel->update([
                            'external_id' => $info['id'],
                            'handle' => $info['username'] ?? $channel->handle,
                            'verified_at' => $info['can_post'] ? now() : null,
                            'settings' => array_merge($channel->settings ?? [], ['subscribers' => $info['subscribers'], 'bot_status' => $info['status']]),
                        ]);
                        AuditLog::record('telegram.channel_verified', $channel, $info);
                        $info['can_post']
                            ? Notification::make()->title('The bot can post in '.$info['title'])->body('Subscribers: '.$info['subscribers'])->success()->send()
                            : Notification::make()->title('The bot is not an admin with "Post messages"')->body('Add it as an administrator in the channel settings.')->warning()->send();
                    } catch (Throwable $e) {
                        Notification::make()->title('Verification failed')->body($e->getMessage())->danger()->send();
                    }
                }),
            Action::make('testMessage')->label('Test message')->icon(Heroicon::OutlinedChatBubbleLeftEllipsis)
                ->visible(fn (Channel $record) => $record->platform === 'telegram' && $record->verified_at && $record->bot)
                ->requiresConfirmation()
                ->modalDescription('Posts a short visible test message in the channel. You can delete it in Telegram afterwards.')
                ->action(function (Channel $record) {
                    try {
                        $r = (new TelegramClient($record->bot->token))->sendMessage($record->external_id, '🧪 Test — Mind Studio is connected. This message can be deleted.', ['disable_notification' => true]);
                        AuditLog::record('telegram.test_message', $record, ['message_id' => $r['message_id'] ?? null]);
                        Notification::make()->title('Test message sent')->success()->send();
                    } catch (Throwable $e) {
                        Notification::make()->title('Not sent')->body($e->getMessage())->danger()->send();
                    }
                }),
            EditAction::make(),
        ]);
    }

    public static function getRelations(): array
    {
        return [SlotsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListChannels::route('/'),
            'create' => Pages\CreateChannel::route('/create'),
            'edit' => Pages\EditChannel::route('/{record}/edit'),
        ];
    }
}
