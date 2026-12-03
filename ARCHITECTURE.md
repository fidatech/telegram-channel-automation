# Architecture

## Principles
- **Canonical content, localized versions, platform variants.** One `content_items` row per topic (DP-000001);
  one `content_translations` row per language (DP-000001-PS, -DA, -EN); platform-specific rendering happens at
  publish time (Telegram HTML now, other platforms later) so the library is reusable everywhere.
- **Brand-scoped.** Every content item, category, channel and media asset belongs to a brand. New niches = new brand.
- **Independent pipelines.** Text generation, image generation and publishing are separate; the app works with
  no AI API at all (library is pre-written; images can be imported manually).
- **Untrusted AI output.** Content is stored as structured plain text; the renderer escapes everything and emits only
  `<b>`, `<i>`, `<blockquote>`. Nothing AI-generated is ever executed or rendered as raw HTML.
- **Thin controllers.** Filament resources call services in `app/Services`.

## Modules (by phase)

| Area | Phase | Where |
|---|---|---|
| Auth, 2FA (TOTP), roles & permissions | 1 ✅ | Filament auth, `spatie/laravel-permission`, `App\Support\Access` |
| Brands, languages, categories, settings | 1 ✅ | `app/Filament/Resources/*`, `Setting` model |
| Content library (search, filter, preview, edit, approve, revisions) | 1 ✅ | `ContentItemResource`, `ContentFormData` |
| Content factory: plan, claim, validate, registry, progress | 2 ✅ | `content-library/tools/cl.py` |
| Import (idempotent, protects approved text) | 2 ✅ | `ContentImporter`, `ContentValidator`, `content:import` |
| Telegram rendering (20 templates, RTL, length check) | 2 ✅ | `TelegramHtmlRenderer`, `config/post_templates.php` |
| Channels, slots, bots (verify via Bot API) | 1 ✅ | `ChannelResource`, `TelegramBotResource`, `TelegramClient` |
| Scheduler, Scheduled Posts, calendar, prompt export, image import | 3 ✅ | `ContentScheduler`, `UpcomingSelector`, `PublicationResource`, `PublishingCalendar`, `PromptExporter`, `ImageImporter`, `MediaStore` |
| Image engine: provider adapters, single/bulk (≤100) generation, daily run, media library, branded renderer | 4 | `image_providers`, `media_assets` ready |
| Telegram publishing jobs, outbox, reconciliation, metrics | 5 | `publications`, `publication_attempts` ready |
| Growth analytics, experiments, AI analyst | 6 | |
| Facebook / Instagram / YouTube adapters, reels | 7 | |
| Backups, health page, hardening | 8 | |

## Flow

```
Claude session → content-library/batches → cl.py validate → validated/*.jsonl → git push
   → GitHub Actions deploy → php artisan content:import → content_items + translations + image_prompts
   → editors review/approve in the panel → (Phase 3) scheduler → publications → (Phase 5) Telegram jobs
   → (Phase 4) images by API, export/import, or templates
```

## Planned interfaces (Phases 4–7)
`TextGenerationProviderInterface`, `EmbeddingProviderInterface`, `ImageGenerationProviderInterface`,
`SpeechGenerationProviderInterface`, `VideoGenerationProviderInterface`, `PlatformPublisherInterface`,
`PlatformFormatterInterface`, `PlatformAnalyticsInterface`, `PlatformCapabilitiesInterface`.
They are added together with their first real adapter, so no interface exists without a tested implementation.
