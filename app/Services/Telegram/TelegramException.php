<?php

namespace App\Services\Telegram;

use RuntimeException;

/**
 * $kind:
 *   not_sent   — the request never reached Telegram (DNS/connect error): safe to retry
 *   uncertain  — timed out after sending: Telegram may have posted it; never retry blindly
 *   rate_limit — 429; $retryAfter seconds
 *   rejected   — Telegram answered with an error (bad request, chat not found, no rights…)
 *   server     — Telegram 5xx: not posted, retry later
 */
class TelegramException extends RuntimeException
{
    public function __construct(string $message, public readonly string $kind, public readonly ?int $httpStatus = null, public readonly ?int $retryAfter = null)
    {
        parent::__construct($message);
    }
}
