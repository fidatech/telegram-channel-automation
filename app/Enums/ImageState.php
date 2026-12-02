<?php

namespace App\Enums;

/** Image readiness of a canonical item, derived from its prompt and media assets. */
enum ImageState: string
{
    case NotRequired = 'not_required';
    case PromptReady = 'prompt_ready';
    case Generating = 'generating';
    case PendingApproval = 'pending_approval';
    case Approved = 'approved';
    case Failed = 'failed';
    case Missing = 'missing';

    public function label(): string
    {
        return str($this->value)->replace('_', ' ')->ucfirst()->toString();
    }

    public function color(): string
    {
        return match ($this) {
            self::Approved => 'success',
            self::PendingApproval, self::Generating => 'warning',
            self::Failed, self::Missing => 'danger',
            default => 'gray',
        };
    }
}
