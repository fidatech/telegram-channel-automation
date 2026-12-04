# Mind Studio

AI-assisted multilingual content library and social-media automation platform. First brand: two psychology
Telegram channels — **ورځنۍ ارواپوهنه** (Pashto, [@arwapohana_af](https://t.me/arwapohana_af)) and **روان‌شناسی روزمره** (Dari, [@rawanshenasi_af](https://t.me/rawanshenasi_af)), published by @EverydayPsychologyPublisherBot.

- **Admin panel:** https://automation.fida.af/admin
- **Stack:** Laravel 13, PHP 8.3+, Filament 5 (Livewire, Alpine, Tailwind), MySQL/MariaDB, database or Redis queue.
- **Status:** see [PROGRESS.md](PROGRESS.md) and [ROADMAP.md](ROADMAP.md).

## Quick start (local)

```bash
composer install && npm install && npm run build
cp .env.example .env && php artisan key:generate
touch database/database.sqlite && php artisan migrate --seed
php artisan content:import                          # loads content-library/validated/*.jsonl
php artisan app:admin you@example.com --name=YOU    # prints a password
php artisan serve                                   # http://127.0.0.1:8000/admin
```

## Documents

| File | What it covers |
|---|---|
| [ARCHITECTURE.md](ARCHITECTURE.md) | Modules, services, data flow, platform adapters |
| [DATABASE.md](DATABASE.md) | Tables and relationships |
| [CONTENT_GENERATION.md](CONTENT_GENERATION.md) | How the 10,000-topic library is written, validated and imported |
| [CONTENT_STRATEGY.md](CONTENT_STRATEGY.md) | Editorial and growth strategy |
| [IMAGE_GENERATION.md](IMAGE_GENERATION.md) | Image providers, export/import, daily generation |
| [TELEGRAM_INTEGRATION.md](TELEGRAM_INTEGRATION.md) | Bots, channels, publishing |
| [FUTURE_SOCIAL_PLATFORMS.md](FUTURE_SOCIAL_PLATFORMS.md) | Facebook, Instagram, YouTube, reels |
| [DEPLOYMENT.md](DEPLOYMENT.md) | cPanel (automatic), VPS, cron, workers |
| [SECURITY.md](SECURITY.md) | Security measures and kill switch |
| [TESTING.md](TESTING.md) | Test suite |
| [ROADMAP.md](ROADMAP.md) · [TASKS.md](TASKS.md) · [PROGRESS.md](PROGRESS.md) · [DECISIONS.md](DECISIONS.md) | Planning |

## Artisan commands (available now)

| Command | Purpose |
|---|---|
| `content:import [path] [--force] [--dry-run]` | Import validated batches idempotently; approved text is protected |
| `app:admin {email} [--name] [--password] [--telegram]` | Create/update a super administrator |
| `content:schedule [--days=30] [--channel=] [--dry-run]` | Fill every channel's empty slots (runs hourly; idempotent) |
| `images:generate-upcoming [--days=7] [--max=42] [--force]` | Daily run (03:00 Asia/Kabul when enabled): images for upcoming posts that have none |
| `images:resume [--failed]` | Re-queue image tasks that waited for quota/budget (hourly) |
| `content:publish-due` | Every minute: send due posts, mark missed ones, flag interrupted sends |
| `telegram:link-admins` | Every 5 minutes: link admins who pressed Start in the bot (for alerts) |

The remaining commands from the specification (`analytics:*`, `system:*`) arrive with their
phases; see TASKS.md.

## Content tool

```bash
python3 content-library/tools/cl.py status
python3 content-library/tools/cl.py claim --size 100
python3 content-library/tools/cl.py validate 2
```
