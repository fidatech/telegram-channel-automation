# Security

In place (Phase 1):
- Filament authentication with login throttling, password reset, **TOTP two-factor authentication** with recovery
  codes (Profile → Two-factor authentication). Turn it on for every admin.
- Role-based access (9 roles, 15 permissions in `App\Support\Access`); super administrators bypass via `Gate::before`.
  Only super administrators can change roles.
- Secrets (bot tokens, API keys, 2FA secrets) encrypted with `APP_KEY`; never shown again after saving; never in Git.
- CSRF, escaped Blade output, Eloquent query binding.
- AI/generated content is data: stored as plain text, rendered through a whitelist renderer; no AI output is executed.
- Audit log for approvals, channel/bot verification and sensitive setting changes.
- Production `.env` has `APP_DEBUG=false`, secure cookies, mode 600; created on the server, never uploaded.
- Emergency **kill switch** setting (Settings → Automation). It will be enforced by every publishing and paid-AI job
  as they arrive (Phases 4–5).

Planned: upload/ZIP hardening (Phase 4), SSRF-safe outbound HTTP allow-list for providers, webhook signatures,
log redaction, `composer audit` in CI, backup encryption (Phase 8).

The GitHub repository is currently **public**. Nothing secret is committed, but the content library and code are
visible to everyone. Make it private in GitHub → Settings → General if you prefer.
