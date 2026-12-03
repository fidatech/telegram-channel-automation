# Progress

_Updated 3 December 2026._

| | Status |
|---|---|
| Phase 1 — core app | ✅ Built and tested (18 tests pass). Panel: dashboard, content library, categories, imports, channels (+ daily slots), Telegram bots, image providers, brands, languages, users, audit log, settings. |
| Phase 2 — content factory | ✅ Tooling done. **Batch 1: 50 topics / 50 Pashto / 50 Dari / 50 image prompts**, all validated and imported. Hourly scheduled generation started (target 100 per run). Live numbers: `content-library/progress.json` and the dashboard. |
| Deployment | ✅ Workflow ready. Waits for the SSH secrets on this repository (see DEPLOYMENT.md). |
| Logo | ✅ `public/brand/` — mark, avatar, Pashto and Dari cards. |
| Phase 3 — scheduling | ✅ Scheduler, Scheduled Posts page, calendar, image upload, prompt export, ZIP image import. 30 tests pass. |
| Phase 4 — image engine | Next. |

## Known limitations
- Publishing, AI image generation and analytics are not built yet (Phases 4–6); channels stay inactive until then.
- The calendar is filled with posts still waiting for review (setting "Schedule posts still waiting for review"), so reviewers can work in publishing order; only approved posts will ever be published.
- Posts are written by Claude and need native-speaker review before publishing.
- The kill switch setting exists; jobs that must obey it arrive with Phases 4–5.
