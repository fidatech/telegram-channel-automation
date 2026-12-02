<?php

namespace App\Services\Telegram;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Minimal Telegram Bot API client (official API only). Phase 1 uses it for connection checks;
 * the publishing adapter (Phase 5) builds on it.
 */
class TelegramClient
{
    public function __construct(private string $token) {}

    public function call(string $method, array $params = [], int $timeout = 20): array
    {
        if (! preg_match('/^\d+:[A-Za-z0-9_-]{30,}$/', $this->token)) {
            throw new RuntimeException('The bot token does not look like a Telegram token (123456:ABC…).');
        }
        try {
            $res = Http::timeout($timeout)->asJson()->post("https://api.telegram.org/bot{$this->token}/{$method}", $params);
        } catch (ConnectionException $e) {
            throw new RuntimeException('Could not reach Telegram: '.$e->getMessage());
        }
        $json = $res->json() ?? [];
        if (! ($json['ok'] ?? false)) {
            throw new RuntimeException('Telegram: '.($json['description'] ?? 'HTTP '.$res->status()));
        }

        return is_array($json['result']) ? $json['result'] : ['value' => $json['result']];
    }

    public function getMe(): array
    {
        return $this->call('getMe');
    }

    /** Checks the bot can post in the channel. Returns chat info + member status. */
    public function verifyChannel(string $chat): array
    {
        $info = $this->call('getChat', ['chat_id' => $chat]);
        $me = $this->getMe();
        $member = $this->call('getChatMember', ['chat_id' => $info['id'], 'user_id' => $me['id']]);
        $count = $this->call('getChatMemberCount', ['chat_id' => $info['id']])['value'] ?? null;

        return [
            'id' => (string) $info['id'],
            'title' => $info['title'] ?? null,
            'username' => $info['username'] ?? null,
            'status' => $member['status'] ?? null,
            'can_post' => ($member['status'] ?? '') === 'creator' || (bool) ($member['can_post_messages'] ?? false),
            'can_edit' => (bool) ($member['can_edit_messages'] ?? false),
            'can_delete' => (bool) ($member['can_delete_messages'] ?? false),
            'subscribers' => $count,
        ];
    }
}
