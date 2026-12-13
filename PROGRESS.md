# Progress

_Updated 13 December 2026._

| | Status |
|---|---|
| Phase 1 — core app | ✅ Built and tested (18 tests pass). Panel: dashboard, content library, categories, imports, channels (+ daily slots), Telegram bots, image providers, brands, languages, users, audit log, settings. |
| Phase 2 — content factory | ✅ Tooling done. **Batch 1: 50 topics / 50 Pashto / 50 Dari / 50 image prompts**, all validated and imported. Hourly scheduled generation started (target 100 per run). Live numbers: `content-library/progress.json` and the dashboard. |
| Deployment | ✅ Workflow ready. Waits for the SSH secrets on this repository (see DEPLOYMENT.md). |
| Logo | ✅ `public/brand/` — mark, avatar, Pashto and Dari cards. |
| Phase 3 — scheduling | ✅ Scheduler, Scheduled Posts page, calendar, image upload, prompt export, ZIP image import. 30 tests pass. |
| Phase 4 — image engine | ✅ Built; 45 tests pass; tested in the browser with the offline test provider. Real providers are tested with mocked APIs only until a key is added. |
| Deployment | ✅ Live at https://automation.fida.af since 4 Dec 2026 (3,890 posts imported, 366 scheduled). |
| Phase 5 — Telegram publishing | ✅ Built; 54 tests pass (Telegram simulated). First real post after approving content. |
| Content library | ✅ 10,000 / 10,000 topics written, validated and imported (batches 1–101). |
| Approved posts first | ✅ 13 Dec: approved posts move into the earliest upcoming slots (hourly and on approval). 57 tests pass. |
| Free image providers | ✅ 13 Dec: AI Horde adapter (no key needed) and presets for AI Horde (on) and Cloudflare Workers AI (needs a free key). 61 tests pass. |
| Phase 6 — growth analytics | Next. |

## Known limitations
- **Nothing has been published yet (checked 13 Dec 2026):** both channels are switched off (Channels → Active), so all
  106 due posts since 4 Dec were missed with "Channel is not active". No image provider or image exists yet, so with the
  default missing-image policy (notify and hold) posts would still be held: use "Text only" until images exist.
- Analytics are not built yet (Phase 6).
- Only **approved** posts are published; everything imported starts as "waiting for review".
- AI Horde (free) is untested against the live service: anonymous requests are slow and 576 px (enlarged to 1080).
- No real image API has been called yet: adapters follow each provider's documented API and are tested against mocked responses. Use the provider's **Test** button after adding a key.
- Branded Pashto/Dari text on images is not built yet (Phase 4b).
- The calendar is filled with posts still waiting for review (setting "Schedule posts still waiting for review"), so reviewers can work in publishing order; only approved posts will ever be published.
- Posts are written by Claude and need native-speaker review before publishing.
- The kill switch already stops image generation; publishing will obey it in Phase 5.
