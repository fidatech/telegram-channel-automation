<?php

namespace App\Services\Images;

use RuntimeException;

/** $kind: quota (429/limits), auth (bad key), content (prompt refused), transient (5xx/timeout), invalid (bad response). */
class ProviderException extends RuntimeException
{
    public function __construct(string $message, public readonly string $kind = 'transient', public readonly ?int $status = null)
    {
        parent::__construct($message);
    }

    public static function fromResponse(\Illuminate\Http\Client\Response $res, string $provider): self
    {
        $status = $res->status();
        $body = mb_substr(trim(strip_tags($res->body())), 0, 300);
        $kind = match (true) {
            $status === 429, $status === 402 => 'quota',
            $status === 401, $status === 403 => 'auth',
            $status === 400, $status === 422 => 'content',
            default => 'transient',
        };

        return new self("$provider HTTP $status: $body", $kind, $status);
    }

    public function retryable(): bool
    {
        return in_array($this->kind, ['transient', 'quota'], true);
    }
}
