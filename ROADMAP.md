# Roadmap

| Phase | Scope | Status |
|---|---|---|
| 1 | Core app: auth + 2FA, roles, dashboard, brands, languages, categories, channels, bots, content library, settings, audit log | ✅ done |
| 2 | Content factory: plan (60 categories → 10,000), claim/validate tool, registry, duplicate checks, import command, first 50 posts | ✅ done · library growing hourly |
| 3 | Smart scheduler (category/format rotation, 30-day horizon), Scheduled Posts table with filters and row actions, calendar, preview, reschedule, image upload, **prompt export and ZIP image import** | ✅ done |
| 4 | Image engine: provider adapters, single + bulk (≤100) generation, campaigns with pause/resume/retry/switch, daily 03:00 run, quotas, budgets, fallback, media library | ✅ done (live-tested with a provider key still to do) |
| 4b | Branded Pashto/Dari variants (headline, logo, watermark) and template images — needs proper Arabic-script shaping (headless browser or external renderer) | next, with Phase 5 |
| 5 ✅ | Telegram publishing: jobs, outbox, readiness checks, missing-image policies, uncertain-outcome reconciliation, downtime recovery, subscriber metrics, admin alerts | |
| 6 | Growth: subscriber analytics, weekly/monthly reports, experiments, AI growth analyst, recurring series | |
| 7 | Facebook, Instagram, YouTube adapters; reels studio (scripts, scenes, TTS interface, FFmpeg worker) | |
| 8 | Backups/restore, health page, notifications centre, security review, performance tests (20k+ records), final docs | |
