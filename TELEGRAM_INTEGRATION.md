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

## Publishing (Phase 5 — built)
- `content:publish-due` runs every minute: queues due posts on the `publishing` queue (its own worker, so image jobs
  never delay a post).
- **Readiness gate** before every send: emergency stop off, publishing not paused, channel active + verified +
  not paused with an active bot, text **approved**, image approved — or the channel's missing-image rule:
  *hold and notify* (default), *text only*, *move one day*, *template* (holds until branded templates exist).
- **Exactly once:** the row is claimed with a conditional update (scheduled/held → publishing) before sending.
- **How it looks:** fits 1,024 characters → photo with caption (the uploaded photo's `file_id` is reused, so the
  Dari channel doesn't upload the shared image again). Longer → one text message with the image as a large preview
  above it (up to 4,096). No image → text.
- **Errors:** 429 waits `retry_after`; network/5xx retried 3× (30 s, 2 min, 5 min); Telegram rejections fail with
  an alert; a **timeout after sending → "uncertain"**, never retried automatically: Scheduled posts →
  *It was published* (paste the link) or *It was not published — send again*. Sends interrupted for 10 minutes
  become uncertain too.
- **Downtime:** posts more than 30 minutes late (setting) are not sent in a burst; they become *missed* and their
  topics return to the library.
- **Controls:** Publish now (shows the readiness check first), Update on Telegram, Delete from Telegram (48 h
  limit), Pause all publishing, per-channel pause, Test message, links to every published post.
- **Admin alerts:** add your Telegram @username to your user, press **Start** in the bot once; within 5 minutes
  (`telegram:link-admins`) you get held/failed/uncertain alerts in Telegram as well as in the panel.

## Analytics
The Bot API gives subscriber counts (`getChatMemberCount`). Post views/reactions are not exposed to bots, so those
fields stay empty unless imported manually or from an authorised analytics source.
