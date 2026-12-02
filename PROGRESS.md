# Progress

_Updated 2 December 2026._

| | Status |
|---|---|
| Phase 1 — core app | ✅ Built and tested (18 tests pass). Panel: dashboard, content library, categories, imports, channels (+ daily slots), Telegram bots, image providers, brands, languages, users, audit log, settings. |
| Phase 2 — content factory | ✅ Tooling done. **Batch 1: 50 topics / 50 Pashto / 50 Dari / 50 image prompts**, all validated and imported. Hourly scheduled generation started (target 100 per run). Live numbers: `content-library/progress.json` and the dashboard. |
| Deployment | ✅ Workflow ready. Waits for the SSH secrets on this repository (see DEPLOYMENT.md). |
| Logo | ✅ `public/brand/` — mark, avatar, Pashto and Dari cards. |
| Phase 3 — scheduler + Scheduled Posts | Next. |

## Known limitations
- Publishing, image generation and analytics are not built yet (Phases 3–6); channels stay inactive until then.
- Posts are written by Claude and need native-speaker review before publishing.
- The kill switch setting exists; jobs that must obey it arrive with Phases 4–5.
