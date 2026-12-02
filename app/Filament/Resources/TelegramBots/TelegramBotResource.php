<?php

namespace App\Filament\Resources\TelegramBots;

use App\Filament\Concerns\GuardedByPermission;
use App\Filament\Resources\TelegramBots\Pages;
use App\Models\AuditLog;
use App\Models\TelegramBot;
use App\Services\Telegram\TelegramClient;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Throwable;
use UnitEnum;

class TelegramBotResource extends Resource
{
    use GuardedByPermission;

    protected static string $viewPermission = 'channels.manage';

    protected static ?string $model = TelegramBot::class;

    protected static string|UnitEnum|null $navigationGroup = 'Publishing';

    protected static ?int $navigationSort = 3;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCpuChip;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required(),
            TextInput::make('token')->label('Bot token from @BotFather')->password()->revealable()
                ->required(fn (string $operation) => $operation === 'create')
                ->dehydrated(fn ($state) => filled($state))
                ->helperText('Stored encrypted. Leave empty to keep the current token.'),
            Toggle::make('is_active')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name'),
            TextColumn::make('username')->prefix('@')->placeholder('not checked yet'),
            TextColumn::make('verified_at')->label('Last check')->since()->placeholder('never'),
            IconColumn::make('is_active')->boolean(),
        ])->recordActions([
            Action::make('test')->label('Test')->icon(Heroicon::OutlinedSignal)->action(function (TelegramBot $bot) {
                try {
                    $me = (new TelegramClient($bot->token))->getMe();
                    $bot->update(['username' => $me['username'] ?? null, 'verified_at' => now()]);
                    AuditLog::record('telegram.bot_verified', $bot);
                    Notification::make()->title('Connected as @'.$me['username'])->success()->send();
                } catch (Throwable $e) {
                    Notification::make()->title('Connection failed')->body($e->getMessage())->danger()->send();
                }
            }),
            EditAction::make(),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListTelegramBots::route('/'),
            'create' => Pages\CreateTelegramBot::route('/create'),
            'edit' => Pages\EditTelegramBot::route('/{record}/edit'),
        ];
    }
}
