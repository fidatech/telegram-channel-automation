# Future platforms (Phase 7)

The library is platform-neutral: canonical item → localized translation → platform rendering at publish time.
`channels.platform` already supports `facebook`, `instagram`, `youtube` (disabled in the form until adapters exist).

- **Facebook Pages** (Meta Graph API): text, photo, multi-photo, video, reels, scheduled posts, insights.
  Needs a Meta app, Page access token, `pages_manage_posts` and app review.
- **Instagram professional accounts** (Graph API): image, carousel, reels, stories where supported.
- **YouTube Shorts** (YouTube Data API v3, OAuth): uploads, titles, descriptions.
- **Reels studio:** script → scenes → scene prompts → narration (Pashto/Dari TTS only after voice-quality tests, or
  uploaded narration) → SRT/ASS RTL subtitles → FFmpeg render (1080×1920, H.264/AAC) on a VPS or external worker.
  Every post already carries a reel concept and duration.

Each adapter gets its own credentials, formatting rules, media limits, schedules, capability flags and analytics.
Nothing is enabled until credentials and permissions are verified. No unofficial browser automation.
