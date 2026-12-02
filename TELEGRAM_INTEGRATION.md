# Telegram integration

Official Bot API only. No user-account automation, scraping, unsolicited messages or posting in other groups.

## Set up (when the channel names are final)
1. In Telegram, open **@BotFather** → `/newbot` → choose a name and a username ending in `bot` → copy the token.
   One bot can post to both channels.
2. Create the two channels (or rename the existing ones) and set their public @usernames.
3. In each channel: **Settings → Administrators → Add administrator →** your bot. Allow *Post messages*,
   *Edit messages of others* and *Delete messages of others*.
4. Admin panel → **Publishing → Telegram Bots → New**: paste the token → **Test** (shows @username).
5. **Publishing → Channels**: open each channel, pick the bot, enter the @username → **Verify**. The chat ID and
   subscriber count are filled in automatically; the channel is marked verified only if the bot can post.
6. Admin alerts go to the admins listed in Settings (default `@mastaankhan`); each admin must press **Start** in the
   alert bot once so the bot is allowed to message them.

## Formatting
`App\Services\Publishing\TelegramHtmlRenderer` turns a post into Telegram HTML with 20 rotating templates
(`config/post_templates.php`): emoji + bold title, opening line, body (bullets, numbers, `**bold**`, `> quote`),
takeaway (quote / italic / 📌), optional call to action, signature, hashtags, and book hashtags (`📚 #Influence`).
All text is escaped; only `<b>`, `<i>`, `<blockquote>` are produced. Lengths are counted the way Telegram counts
them (UTF-16, tags excluded). Posts over the 1,024-character photo caption limit are sent as photo + text.

## Publishing (Phase 5)
Outbox with a unique idempotency key per publication; a separate `publishing` queue so image jobs never delay posts;
retries respect `retry_after`; a timeout after the request may have reached Telegram marks the post **uncertain**
instead of retrying blindly; after downtime, missed posts are rescheduled by priority with minimum spacing.

## Analytics
The Bot API gives subscriber counts (`getChatMemberCount`). Post views/reactions are not exposed to bots, so those
fields stay empty unless imported manually or from an authorised analytics source.
