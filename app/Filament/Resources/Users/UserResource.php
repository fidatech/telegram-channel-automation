<?php

namespace App\Filament\Resources\Users;

use App\Filament\Concerns\GuardedByPermission;
use App\Filament\Resources\Users\Pages;
use App\Models\User;
use App\Support\Access;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class UserResource extends Resource
{
    use GuardedByPermission;

    protected static string $viewPermission = 'users.manage';

    protected static ?string $model = User::class;

    protected static string|UnitEnum|null $navigationGroup = 'System';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(2)->schema([
                TextInput::make('name')->required(),
                TextInput::make('email')->email()->required()->unique(ignoreRecord: true),
                TextInput::make('password')->password()->revealable()->minLength(10)
                    ->required(fn (string $operation) => $operation === 'create')
                    ->dehydrated(fn ($state) => filled($state)),
                Select::make('roles')->relationship('roles', 'name')->multiple()->preload()
                    ->getOptionLabelFromRecordUsing(fn ($record) => Access::ROLES[$record->name][0] ?? $record->name)
                    ->disabled(fn () => ! auth()->user()->hasRole('super_admin'))
                    ->helperText('Only a super administrator can change roles.'),
                TextInput::make('telegram_username')->prefix('@')->label('Telegram username'),
                TextInput::make('telegram_chat_id')->label('Telegram chat ID')->helperText('Filled when the admin presses Start in the alert bot.'),
                Toggle::make('telegram_alerts')->label('Send alerts to Telegram'),
                Toggle::make('is_active')->default(true),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->searchable(),
            TextColumn::make('email')->searchable(),
            TextColumn::make('roles.name')->badge()->formatStateUsing(fn ($state) => Access::ROLES[$state][0] ?? $state),
            TextColumn::make('telegram_username')->prefix('@')->placeholder('—'),
            IconColumn::make('app_authentication_secret')->label('2FA')->boolean()->state(fn (User $record) => filled($record->app_authentication_secret)),
            IconColumn::make('is_active')->boolean(),
        ])->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListUsers::route('/'),
            'create' => Pages\CreateUser::route('/create'),
            'edit' => Pages\EditUser::route('/{record}/edit'),
        ];
    }
}
