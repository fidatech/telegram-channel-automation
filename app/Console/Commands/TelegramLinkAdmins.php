<?php

namespace App\Console\Commands;

use App\Models\Setting;
use App\Models\TelegramBot;
use App\Models\User;
use App\Services\Telegram\TelegramClient;
use Illuminate\Console\Command;
use Throwable;

/**
 * Reads new private messages to the bot. When a user whose Telegram @username is saved in the panel
 * presses Start, their chat id is stored so they receive admin alerts. Other people get a polite reply.
 */
class TelegramLinkAdmins extends Command
{
    protected $signature = 'telegram:link-admins';

    protected $description = 'Link admins who pressed Start in the bot, for Telegram alerts';

    public function handle(): int
    {
        foreach (TelegramBot::where('is_active', true)->get() as $bot) {
            $client = new TelegramClient($bot->token);
            $offsetKey = 'telegram_update_offset_'.$bot->id;
            try {
                $updates = $client->getUpdates((int) Setting::get($offsetKey, 0));
            } catch (Throwable $e) {
                $this->warn($bot->name.': '.$e->getMessage());

                continue;
            }
            $last = null;
            foreach ($updates as $u) {
                $last = $u['update_id'] ?? $last;
                $msg = $u['message'] ?? null;
                if (! $msg || ($msg['chat']['type'] ?? '') !== 'private') {
                    continue;
                }
                $username = strtolower($msg['from']['username'] ?? '');
                $user = $username ? User::whereRaw('lower(telegram_username) = ?', [$username])->where('is_active', true)->first() : null;
                try {
                    if ($user) {
                        $user->update(['telegram_chat_id' => (string) $msg['chat']['id'], 'telegram_alerts' => true]);
                        $client->sendMessage((string) $msg['chat']['id'], '✅ '.e($user->name).' — you will receive Mind Studio alerts here.');
                        $this->info("Linked {$user->email} (@$username)");
                    } else {
                        $client->sendMessage((string) $msg['chat']['id'], 'This bot publishes «ورځنۍ ارواپوهنه» @arwapohana_af and «روان‌شناسی روزمره» @rawanshenasi_af 🧠');
                    }
                } catch (Throwable) {
                }
            }
            if ($last !== null) {
                Setting::put($offsetKey, $last + 1, 'system');
            }
        }

        return self::SUCCESS;
    }
}
