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

## Next (Phase 3)
- [ ] `ContentScheduler` service + `content:schedule` (30 days ahead, rotation rules, no repeats)
- [ ] Scheduled Posts page (columns, filters, summary cards, row actions from the spec)
- [ ] Publishing calendar
- [ ] Native-speaker review workflow per language (editor queues)

## Later
See ROADMAP.md phases 4–8. Artisan commands still to build: content:generate-topics, content:generate,
content:validate, content:export, content:review, content:replenish, content:schedule, content:publish-due,
images:*, publications:*, analytics:*, system:*.
