<?php

namespace App\Filament\Concerns;

use Illuminate\Database\Eloquent\Model;

/**
 * Resource access by permission name. Define:
 *   protected static string $viewPermission = 'content.view';
 *   protected static ?string $editPermission = 'content.edit';
 */
trait GuardedByPermission
{
    protected static function allowed(?string $permission): bool
    {
        $user = auth()->user();

        return $user && $permission && $user->can($permission);
    }

    public static function canViewAny(): bool
    {
        return static::allowed(static::$viewPermission);
    }

    public static function canView(Model $record): bool
    {
        return static::allowed(static::$viewPermission);
    }

    public static function canCreate(): bool
    {
        return static::allowed(static::$editPermission ?? static::$viewPermission);
    }

    public static function canEdit(Model $record): bool
    {
        return static::allowed(static::$editPermission ?? static::$viewPermission);
    }

    public static function canDelete(Model $record): bool
    {
        return static::allowed(static::$editPermission ?? static::$viewPermission);
    }

    public static function canDeleteAny(): bool
    {
        return static::allowed(static::$editPermission ?? static::$viewPermission);
    }
}
