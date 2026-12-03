# Image generation

Text and images are independent. Every canonical item has one English image prompt (Phase 2 ✅). Images are made
later, one **shared base image per topic** (DP-000001-BASE.png) used by both Pashto and Dari; branded variants
(DP-000001-PS.png / -DA.png with headline, logo, watermark) are rendered by the app.

## Ways to get images

All of these work now except branded variants (Phase 4b).

1. **Single post** — "Generate image" on a scheduled post (choose provider, model, size, variations).
2. **Bulk, 1–100 posts** — next 10/25/50/100, tomorrow, next 7 days, missing images, filtered results.
3. **Daily at 03:00 Asia/Kabul** — the next 7 days of publications that miss an image (default 6/day).
4. **External tools** — export 1–100 prompts (JSON, JSONL, CSV, TXT, ZIP), generate anywhere you are allowed to,
   upload the images or a ZIP; files named `DP-000123-BASE.png` are matched automatically.
5. **Branded templates** — local renderer for text-on-brand cards when no image exists.
6. **Manual upload** on any post.

Safety rails: concurrency and rate limits per provider, daily/monthly quotas and budgets, never switch silently to a
paid provider, unknown price = needs approval, kill switch, no duplicate paid requests for the same prompt revision,
ZIP checks (path traversal, size/ratio limits, MIME sniffing), approved images never replaced without permission.

## Providers checked on 2 December 2026

Prices and free tiers change often; re-check before enabling. "Free" here means usable without paying.

| Provider | Free allowance | After that | Notes |
|---|---|---|---|
| **Cloudflare Workers AI** — FLUX.1 [schnell], FLUX.2 [klein] | 10,000 neurons per day, no card | $0.011 / 1,000 neurons | FLUX.1 schnell ≈ 58 neurons per 1024×1024 image at 4 steps → **≈170 free images/day**. Best free primary. Apache-2.0 model. |
| **Together AI** — `FLUX.1-schnell-Free` | Free endpoint (rate-limited) | Paid FLUX endpoints | Started as a promotion; may change. Good secondary free option. |
| **Hugging Face Inference Providers** | ≈ $0.10 credit per month | Pay as you go | Only for trying models. |
| **Pollinations** | No key, anonymous ≈ 1 request / 15 s | Free account removes watermark/limits | Check terms and image licence before production use. |
| **Stability AI** | 25 credits at sign-up (one time) | Paid credits | Trial only. |
| **Google Gemini API** (Imagen / Gemini image) | **No free API tier for image models** | Paid per image | Free in the Google AI Studio website → use export/import. |
| **OpenAI Images** | No free API tier | Paid per image | High quality, higher price. |
| **fal.ai** — FLUX.1 [schnell] | — | **$0.003 per megapixel** (rounded up), commercial use allowed | 1024×1024 ≈ $0.003. 180 images/month ≈ $0.55. FLUX.2 / Nano Banana cost more. |
| **Runpod** — FLUX schnell | — | $0.0024 per megapixel | Cheapest paid schnell found. |
| **Replicate** | — | Pay per run | Wide catalogue. |
| **Local ComfyUI** | Free | Your GPU | Needs a GPU machine or external worker. |

**Recommended setup:** Cloudflare Workers AI (free) as primary → Together free endpoint as second → fal.ai FLUX
with a small monthly budget (for example $2) as paid fallback → branded template as last resort. Generate at
1024×1024 and resize to 1080×1080 in the app (1080×1080 is 1.17 MP and would be billed as 2 MP on fal).

## External workflow (works today, no API needed)
1. Scheduled posts → **Export image prompts** → e.g. "Next 25 topics", "Only topics without an image", ZIP.
2. Generate each image anywhere you are allowed to (Google AI Studio, Bing, your subscription…). Save it with the
   name from the export, e.g. `DP-000123-BASE.png` (`dp_123.png` also works).
3. **Import images** → drop the files or a ZIP (≤100 images) → check the preview (matched / unmatched / duplicate /
   would replace an approved image) → type a post id for any unmatched file → Import.
On cPanel, raise "upload_max_filesize" and "post_max_size" (MultiPHP INI Editor) to e.g. 200M for big ZIPs.

## Setting up Cloudflare Workers AI (recommended free provider)
1. Create a free account at dash.cloudflare.com → **Workers AI** → "Use REST API": copy the **Account ID** and
   create an **API token** (template "Workers AI").
2. Admin → Media & AI → **Image AI providers → New**: name "Cloudflare", driver *Cloudflare Workers AI*, paste the
   token as API key and the Account ID, tick **Free tier**, daily quota **150**, priority **1**, **Enabled** → Save.
3. Press **Test** — one image appears in a few seconds.
4. Scheduled posts → **Generate images** → "Next 10 topics" to try it; then Settings → Images → turn on
   **Generate images automatically every day**.

## Controls and safety
- Campaigns (Media & AI → Image campaigns): progress per task, pause, resume, cancel, retry failed, switch provider.
- Every request passes the budget guard: emergency stop, provider enabled, paid providers only when allowed (the
  daily run and fallbacks never use a paid provider unless "Allow paid image generation" is on), unknown prices need
  explicit permission, daily/monthly quotas, provider/global/campaign budgets. Tasks blocked by quota or budget wait
  and are re-queued hourly.
- One worker slot per `max_concurrency` per provider; failures retry after 30 s, 2 min, 10 min; a task never sends a
  second request once it has an image.
