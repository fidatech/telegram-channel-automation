# Database

All timestamps are UTC. Money uses `decimal`. Secrets (`telegram_bots.token`, `image_providers.api_key`,
2FA secrets) use Laravel encrypted casts.

| Table | Purpose |
|---|---|
| `users`, `roles`, `permissions`, `model_has_roles`… | Accounts, TOTP 2FA, Telegram alert settings, RBAC |
| `brands` | A media business/niche (prefix DP → DP-000001), colours, editorial and image rules |
| `languages`, `brand_language` | ps / fa-AF / en; per-brand display name, signature, default hashtags |
| `categories` | Main categories (parent_id null) and subcategories; topic targets |
| `tags` | Brand tags (topic tags are stored as JSON on items for now) |
| `content_items` | Canonical topic: code, category, format, length, evidence class, book references, status, batch |
| `content_translations` | Localized post: title, hook, body, takeaway, CTA, hashtags, status, hash, word count |
| `image_prompts` | One English prompt per item + negative prompt, alt text, style, ratio, resolution, revision |
| `content_versions` | Polymorphic revision history (translations, items, prompts) |
| `content_imports` | Each imported file + checksum + counts + error report |
| `telegram_bots` | Bot name/username + encrypted token |
| `channels` | Platform channel per brand+language: handle, chat id, bot, time zone, signature, missing-image policy |
| `publishing_slots` | Daily times (channel local time), preferred formats, weekdays |
| `publications` | One scheduled post: channel, item, translation, UTC time, status, idempotency key, external id |
| `publication_attempts` | Outbox log: success / failed / uncertain with responses |
| `image_providers` | Driver, model, encrypted key, free/paid, quotas, budgets, priority |
| `media_assets` | Images: variant (BASE/PS/DA), file, size, sha256, perceptual hash, provider, cost, approval |
| `system_settings` | Admin-editable settings (defaults in `config/automation.php`) |
| `audit_logs` | Sensitive actions (approvals, verifications, setting changes) |
| `jobs`, `job_batches`, `failed_jobs`, `notifications`, `cache`, `sessions` | Laravel infrastructure |

Key constraints: `content_items(brand_id, topic_hash)` unique (exact duplicates impossible);
`content_translations(content_item_id, language_id)` unique; `publications(channel_id, content_item_id)` unique
(the same post can't be scheduled twice on a channel); `publications.idempotency_key` unique.

Tables for later phases (image campaigns/tasks/attempts, exports/imports, metrics, experiments, referral links,
video projects/scenes/assets/templates/render jobs, AI providers/models/prompts/usage) are created with the phase
that uses them.
