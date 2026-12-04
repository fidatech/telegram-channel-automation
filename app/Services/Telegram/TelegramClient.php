<?php

namespace App\Services\Telegram;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/** Telegram Bot API client (official API only). */
class TelegramClient
{
    public function __construct(private string $token) {}

    /** @param  array<string, string>  $files  field name => local file path (multipart upload) */
    public function call(string $method, array $params = [], int $timeout = 30, array $files = []): array
    {
        if (! preg_match('/^\d+:[A-Za-z0-9_-]{30,}$/', $this->token)) {
            throw new TelegramException('The bot token does not look like a Telegram token (123456:ABC…).', 'rejected');
        }
        $url = "https://api.telegram.org/bot{$this->token}/{$method}";
        try {
            $http = Http::timeout($timeout)->connectTimeout(10);
            if ($files) {
                $http = $http->asMultipart();
                foreach ($files as $field => $path) {
                    $http = $http->attach($field, fopen($path, 'r'), basename($path));
                }
                $res = $http->post($url, collect($params)->map(fn ($v) => is_array($v) ? json_encode($v) : (string) $v)->all());
            } else {
                $res = $http->asJson()->post($url, $params);
            }
        } catch (ConnectionException $e) {
            // cURL 28 = timeout: the request may already have been delivered.
            $timedOut = str_contains($e->getMessage(), 'cURL error 28') || stripos($e->getMessage(), 'timed out') !== false;
            $connectPhase = stripos($e->getMessage(), 'Connection timed out after') !== false || str_contains($e->getMessage(), 'Resolving timed out');
            throw new TelegramException('Telegram connection: '.$this->redact($e->getMessage()), $timedOut && ! $connectPhase ? 'uncertain' : 'not_sent');
        }

        return $this->parse($res);
    }

    private function parse(Response $res): array
    {
        $json = $res->json() ?? [];
        if ($json['ok'] ?? false) {
            return is_array($json['result']) ? $json['result'] : ['value' => $json['result']];
        }
        $desc = $json['description'] ?? 'HTTP '.$res->status();
        if ($res->status() === 429) {
            throw new TelegramException('Telegram: '.$desc, 'rate_limit', 429, (int) ($json['parameters']['retry_after'] ?? 30));
        }

        throw new TelegramException('Telegram: '.$desc, $res->status() >= 500 ? 'server' : 'rejected', $res->status());
    }

    private function redact(string $text): string
    {
        return str_replace($this->token, 'bot***', $text);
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

    public function sendMessage(string $chat, string $html, array $extra = []): array
    {
        return $this->call('sendMessage', ['chat_id' => $chat, 'text' => $html, 'parse_mode' => 'HTML'] + $extra);
    }

    /** $photo: a local file path (uploaded) or a Telegram file_id. */
    public function sendPhoto(string $chat, string $photo, string $captionHtml, array $extra = []): array
    {
        $params = ['chat_id' => $chat, 'caption' => $captionHtml, 'parse_mode' => 'HTML'] + $extra;
        if (is_file($photo)) {
            return $this->call('sendPhoto', $params, 60, ['photo' => $photo]);
        }

        return $this->call('sendPhoto', $params + ['photo' => $photo]);
    }

    public function editMessageText(string $chat, int $messageId, string $html, array $extra = []): array
    {
        return $this->call('editMessageText', ['chat_id' => $chat, 'message_id' => $messageId, 'text' => $html, 'parse_mode' => 'HTML'] + $extra);
    }

    public function editMessageCaption(string $chat, int $messageId, string $html): array
    {
        return $this->call('editMessageCaption', ['chat_id' => $chat, 'message_id' => $messageId, 'caption' => $html, 'parse_mode' => 'HTML']);
    }

    public function deleteMessage(string $chat, int $messageId): array
    {
        return $this->call('deleteMessage', ['chat_id' => $chat, 'message_id' => $messageId]);
    }

    public function getUpdates(int $offset = 0): array
    {
        return $this->call('getUpdates', ['offset' => $offset, 'timeout' => 0, 'allowed_updates' => ['message']]);
    }

    public function getChatMemberCount(string $chat): ?int
    {
        return $this->call('getChatMemberCount', ['chat_id' => $chat])['value'] ?? null;
    }
}
