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

- [x] Phase 4: adapters for Cloudflare Workers AI, Together, fal.ai, OpenAI (+ compatible), Gemini, Replicate,
      Hugging Face, Stability; offline test provider; provider Test button
- [x] Generate image (single, with variations) and Generate images (presets or selection, ≤100) with live estimate
- [x] Image campaigns: progress, pause/resume/cancel, retry failed, switch provider; per-task attempts log
- [x] Budget guard: kill switch, disabled, paid-not-allowed for automatic runs, unknown price, quotas, provider/global/
      campaign budgets; fallback never moves to a paid provider unless automatic paid generation is on
- [x] Per-provider concurrency, back-off retries, duplicate-request protection, crop/resize to 1080 sizes
- [x] Daily 03:00 run (`images:generate-upcoming`), hourly `images:resume`; media library (grid, approve, restore, ZIP)

- [x] Approved posts go first: `ContentScheduler::promoteApproved()` (in `content:schedule` and after approving)
- [x] AI Horde adapter (free, works without a key) + free provider presets (AI Horde, Cloudflare Workers AI)

## Next
- [x] Phase 5: Telegram publishing (readiness gate, exactly-once claim, photo/preview/text, retries, uncertain
      reconciliation, missed after downtime, edit/delete, pause, test message, admin alerts in Telegram)
- [ ] Phase 6: subscriber analytics, reports, experiments
- [ ] Phase 4b: branded Pashto/Dari image variants with correct Arabic-script shaping
- [ ] Live test of Cloudflare Workers AI once the account is added
- [ ] Native-speaker review queue per language
- [ ] ComfyUI adapter (needs a GPU machine)

## Later
See ROADMAP.md phases 4–8. Artisan commands still to build: content:generate-topics, content:generate,
content:validate, content:export, content:review, content:replenish, content:schedule, content:publish-due,
images:*, publications:*, analytics:*, system:*.
