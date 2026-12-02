<?php

namespace App\Enums;

enum PublicationStatus: string
{
    case Scheduled = 'scheduled';
    case Held = 'held';
    case Publishing = 'publishing';
    case Published = 'published';
    case Uncertain = 'uncertain';
    case Failed = 'failed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function color(): string
    {
        return match ($this) {
            self::Published => 'success',
            self::Failed => 'danger',
            self::Uncertain, self::Held => 'warning',
            self::Cancelled => 'gray',
            default => 'info',
        };
    }

    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
