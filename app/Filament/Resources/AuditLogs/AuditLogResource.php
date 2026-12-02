<?php

namespace App\Filament\Resources\AuditLogs;

use App\Filament\Concerns\GuardedByPermission;
use App\Filament\Resources\AuditLogs\Pages;
use App\Models\AuditLog;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class AuditLogResource extends Resource
{
    use GuardedByPermission;

    protected static string $viewPermission = 'users.manage';

    protected static ?string $editPermission = 'never';

    protected static ?string $model = AuditLog::class;

    protected static ?string $navigationLabel = 'Audit log';

    protected static string|UnitEnum|null $navigationGroup = 'System';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldExclamation;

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
        return $table->defaultSort('id', 'desc')->columns([
            TextColumn::make('created_at')->dateTime()->sortable(),
            TextColumn::make('user.name')->placeholder('system'),
            TextColumn::make('action')->badge()->searchable(),
            TextColumn::make('subject_type')->label('Subject')->formatStateUsing(fn ($state, $record) => class_basename($state).' #'.$record->subject_id)->placeholder('—'),
            TextColumn::make('ip')->toggleable(isToggledHiddenByDefault: true),
        ])->filters([
            SelectFilter::make('action')->options(fn () => AuditLog::query()->distinct()->pluck('action', 'action')),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListAuditLogs::route('/')];
    }
}
