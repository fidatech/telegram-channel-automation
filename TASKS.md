# Tasks

## Done
- [x] Laravel 13 + Filament 5 app, dark charcoal/gold admin theme, Vazirmatn font (Latin + Pashto + Dari)
- [x] Roles & permissions (9 roles), TOTP 2FA, audit log, local avatars (no outside requests)
- [x] Database schema: brands, languages, categories, content items/translations/prompts/versions/imports, bots,
      channels, slots, publications, attempts, image providers, media assets, settings
- [x] Content library admin: search (EN/PS/DA), filters, Telegram preview (RTL), edit with versions, approve/bulk approve
- [x] `content:import` (idempotent, protects approved text) + validator; `app:admin`
- [x] Content tool `cl.py` (plan, claim, topics, check, validate, rebuild, progress) and CONTENT_GENERATION.md
- [x] Batch 1: 50 bilingual posts + image prompts, validated and imported
- [x] Telegram HTML renderer with 20 templates; Bot API client (test bot, verify channel)
- [x] Logo (eye in a keyhole) + channel avatars
- [x] Deploy to automation.fida.af (GitHub Actions → cPanel), content-only fast path
- [x] Hourly content-generation scheduled task

- [x] Phase 3: `ContentScheduler` + `content:schedule` (hourly; 30 days; slot formats, time of day, category and
      format rotation, Pashto/Dari share a topic per slot, no repeats, moved posts keep their slot, cancelled topics
      aren't re-added)
- [x] Scheduled Posts page: summary cards, filters (date range, status, channel, language, category, image, text),
      preview, edit post, edit/copy prompt, upload/replace/download/approve/remove image, image history, reschedule,
      cancel; bulk approve text/images, export prompts, cancel
- [x] Prompt export (next 10/25/50/100, tomorrow, 7 days, date range; JSON/JSONL/CSV/TXT/ZIP; topics counted once)
- [x] Import images (files or ZIP ≤100, automatic matching, manual assignment, preview, ZIP safety checks)
- [x] Publishing calendar (month view, per-channel filter, click a day to open its posts)
- [x] One tag per book (`plan/books.json`), opening-word variety check

## Next (Phase 4 — image engine)
- [ ] Provider adapters: Cloudflare Workers AI first, then Together, fal.ai, OpenAI, Gemini, Replicate, HF, ComfyUI
- [ ] Generate image (single) and bulk campaigns ≤100 with progress, pause/resume/cancel/retry, provider switch
- [ ] Daily 03:00 Asia/Kabul run for the next 7 days, quotas, budgets, fallback rules, kill switch
- [ ] Branded PS/DA variants (headline, logo, watermark) and template images; media library page
- [ ] Native-speaker review queue per language

## Later
See ROADMAP.md phases 4–8. Artisan commands still to build: content:generate-topics, content:generate,
content:validate, content:export, content:review, content:replenish, content:schedule, content:publish-due,
images:*, publications:*, analytics:*, system:*.
