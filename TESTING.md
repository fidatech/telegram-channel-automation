# Testing

```bash
php artisan test                                  # PHPUnit, SQLite in memory
python3 content-library/tools/cl.py validate N    # content checks for batch N
```

Current suite (18 tests, all passing on 2 Dec 2026): Telegram renderer (escaping, allowed tags, hashtags, UTF-16
length, template rotation), Unicode normalisation and similarity, content import (real batch 1, idempotency,
approved text protection with `--force` versioning, validator rules, failed lines), admin access (login, guests,
users without role, super admin on every page, Pashto editor blocked from settings/users/API keys, `app:admin`).

CI: `.github/workflows/tests.yml` on branches and pull requests; the deploy workflow runs the suite before every
full deploy to production. Tests never call real Telegram or AI APIs. Large-library performance tests (20,000+
localized records) are planned for Phase 8.
