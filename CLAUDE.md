# Mind Studio — telegram-channel-automation

Laravel 13 + Filament 5 platform that stores a bilingual (Pashto/Dari) psychology content library and will
schedule and publish it to Telegram (later Facebook/Instagram/YouTube). Owner: MASTAAN (coderxboy@gmail.com).

## Rules for every session
- Commit and push straight to `main`. Every push to `main` deploys to https://automation.fida.af
  (see DEPLOYMENT.md). Pushes that only touch `content-library/` take a fast path (upload + import, no downtime).
- Never commit secrets. API keys and bot tokens live encrypted in the database, entered in the admin panel.
- Run `php artisan test` before pushing code changes. Don't claim tests passed unless they ran.
- Content generation sessions: follow CONTENT_GENERATION.md exactly; only touch `content-library/`.
- Never overwrite approved content; `content:import` already protects it.
- Keep PROGRESS.md and TASKS.md current when a phase advances. Record non-obvious choices in DECISIONS.md.
- Don't fake numbers: dashboards read the database; unavailable metrics are null.

## Layout
- `app/Services/Content` import + validation · `app/Services/Publishing` Telegram HTML renderer
- `app/Services/Telegram` Bot API client · `app/Filament` admin panel · `config/automation.php` defaults
- `content-library/` the generated library (plan, batches, validated, registry, progress) + `tools/cl.py`
- `deploy/` server-side release script
