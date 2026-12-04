# Content generation guide

How the 10,000-topic library is written, checked and imported. Every generation session (manual or the hourly
scheduled task) follows this file. Read it fully before writing.

## Workflow (one batch)

```bash
git pull --rebase origin main
python3 content-library/tools/cl.py status
python3 content-library/tools/cl.py claim --size 100
#   exit 0 → new batch N claimed (ids + categories printed)
#   exit 3 "ACTIVE" → another session is writing a batch right now: stop, change nothing
#   exit 4 "RESUME" → an earlier session stopped mid-batch: continue that batch N (below), don't claim a new one
git add content-library && git commit -m "Claim content batch N" && git push   # claim before writing
python3 content-library/tools/cl.py brief N                # slots still to write + their categories
python3 content-library/tools/cl.py topics <slug> <slug>…  # existing topics in those categories — don't repeat them
python3 content-library/tools/cl.py check "candidate topic" # optional: nearest existing topics
```

Then repeat until the batch is complete or the session is running out of room:

1. Write the next 10 items and **append** them to `content-library/batches/batch-NNNN.jsonl`
   (one JSON object per line; writing them with a small Python script that `json.dumps(..., ensure_ascii=False)`
   avoids escaping mistakes).
2. `python3 content-library/tools/cl.py validate N` — fix every ❌ in `reports/batch-NNNN.md` (edit the line in
   the batch file and validate again); fix ⚠️ where sensible.
3. `python3 content-library/tools/cl.py touch N`
4. Every 20 items: `git add content-library && git commit -m "Content batch N: X/100" && git push`
   (on rejection: `git pull --rebase origin main`, then push again).

Rules:
- Each push deploys the new validated posts to the server automatically (content-only fast path).
- A batch counts as finished when `validate N` shows "Not written yet: 0" and 0 errors.
- Never edit `validated/`, `registry/` or another batch's files by hand; `validate` rebuilds them. Never reuse a `content_id`.
- After deploy, the server runs `php artisan content:import`, which loads new validated posts
  (idempotent; approved posts are never overwritten).

## Item format (one line of JSONL)

```json
{"content_id":"DP-000001","niche":"psychology","canonical_topic":"How guilt is used to pressure someone into agreeing",
 "category":"emotional-manipulation","subcategory":"Guilt-based pressure","format":"educational_lesson","length":"short",
 "tags":["guilt","pressure","boundaries"],"editorial_objective":"Help readers notice guilt used as leverage",
 "internal_summary":"Guilt tied to a request is a pressure signal; slow down and separate care from obligation.",
 "evidence_classification":"popular_concept","is_fictional":false,
 "references":[{"title":"Emotional Blackmail","author":"Susan Forward","tag":"Emotional_Blackmail"}],
 "pashto":{"title":"…","hook":"…","body":"…","takeaway":"…","call_to_action":"","hashtags":["ارواپوهنه","…"]},
 "dari":{"title":"…","hook":"…","body":"…","takeaway":"…","call_to_action":"","hashtags":["روانشناسی","…"]},
 "media":{"image_required":true,"image_prompt":"…","negative_prompt":"…","alternative_text":"…","visual_style":"…",
          "aspect_ratio":"1:1","recommended_resolution":"1080x1080"},
 "video":{"suitable_for_reels":true,"video_concept":"…","recommended_duration_seconds":30},
 "publishing":{"priority":"normal","evergreen":true,"recommended_time_slot":"evening"}}
```

Field rules:

- `category`: slug from `content-library/plan/categories.json`. `subcategory`: free text (start from the hint).
- `format` / `length`: use what the claim assigned. Word counts (hook + body + takeaway, per language):
  micro 15–70, short 40–130, medium 85–240, detailed 170–440.
- `evidence_classification`: `established_research` (well-replicated finding), `mixed_evidence`, `popular_concept`
  (popular idea, e.g. "dark psychology", "love bombing"), `practical_advice`, `illustrative_scenario`
  (made-up example → also set `is_fictional: true` and say so in the text, e.g. «فرض کړئ…» / «فرض کنید…»).
- `references`: 0–3 **real books you are certain exist**, with the correct author, that genuinely cover the topic.
  `tag` is a short Latin hashtag (`Thinking_Fast_and_Slow`). They are shown at the end as `📚 #Tag`. If unsure, leave
  the list empty. Never invent a book, study, statistic, quote, researcher or link. If the book is already in
  `content-library/plan/books.json`, its tag there is used automatically (one tag per book). A new book is listed
  in the validation report: if you are sure it is real, add it to `books.json` with a short tag.
- `body`: plain text. Paragraphs separated by a blank line (`\n\n`). Allowed markup only: `**bold**`, lines starting
  with `• ` or `1. `, and a line starting with `> ` for a quote. No HTML, no links, no emoji spam (0–2 emoji inside the body).
- `hashtags`: 2–4 per language, without `#`, words joined with `_` (`ورځنۍ_ارواپوهنه` is added by the channel signature;
  don't repeat the channel name).
- `call_to_action`: usually empty. Use one in roughly 1 of 5 posts, and vary it (share with someone, save the post,
  answer in your head, tell us in the comments if enabled). Never the same wording twice in a batch.

## Writing standards

**Purpose.** Awareness and self-protection. Explain how manipulation works so readers can recognise and resist it.
Never write instructions for manipulating, controlling, deceiving, stalking, harassing or exploiting anyone, even
"for fun" or "to win". If a topic can only be written as a how-to for harming people, reframe it as recognition
("signs that…", "how to respond when…") or skip it.

**Accuracy.**
- No absolutes about people: not "always", "every liar", "people who do X are narcissists". Use "often", "can",
  "sometimes", "one possible sign".
- Never diagnose. Traits like narcissism or psychopathy are spectra; a single behaviour proves nothing. Say so where relevant.
- Debunked claims are only written as myths (eye-direction lie detection, left/right brain, 10% of the brain,
  learning styles, venting reduces anger).
- Don't cite studies by name unless you are sure of them; prefer "research on X suggests…" for well-established ideas.
- Mental health: for anxiety, trauma, abuse, encourage professional or trusted help; never give treatment instructions.

**Pashto.** Natural, modern, standard written Pashto that readers in Kandahar, Kabul, Jalalabad, Peshawar and
Quetta all understand. Use Pashto letters correctly (ټ ډ ړ ښ ږ ځ څ ګ ڼ ې ۍ ئ). Prefer Pashto words over Arabic/Persian
loans where a common Pashto word exists (ارواپوهنه, چلند, پرېکړه, احساس is fine). Short sentences. Second person
singular («ته») for intimate advice, plural/polite («تاسو») for general lessons — be consistent within a post.

**Terminology.** "Dark psychology" in Pashto is always **«توره ارواپوهنه»** (oblique: «تورې ارواپوهنې»), never
«تیاره ارواپوهنه». This applies only to "dark psychology": keep «تیاره» everywhere else, e.g. «تیاره درېګونی»
(Dark Triad), «تیاره ځانګړنې» (dark traits) and literal darkness («په تیاره کې»). `content-library/plan/terms.json`
holds the required terms; `validate` applies them automatically — add new rules there when the owner corrects a term.

**Dari.** Afghan Dari, not Iranian Farsi: «شریک ساختن» not «به اشتراک گذاشتن», «تشناب» not «دستشویی», «بسیار/زیاد»,
«روان‌شناسی», «گپ» where natural, «پوهنتون» not «دانشگاه», «مکتب» not «مدرسه». Polite «شما». Use ZWNJ (‌) in
«می‌کنند»، «روان‌شناسی». Use ی/ک (never ي/ك).

**Both languages.** Same facts and lesson, written independently and naturally — not a literal translation of each
other or of English. Cultural examples should fit Afghan life (family gatherings, bazaar, office, university, relatives,
neighbours, WhatsApp/Facebook groups), without stereotypes, religion-based judgements, ethnic or political content.
No names of real private people. Fictional examples use common neutral names (احمد، مریم، نجیب، سارا).

**Engaging, not clickbait.** Strong first line (a question, a surprising but true observation, a recognisable
situation). Title promises only what the post delivers. One idea per post. End with a clear takeaway.

**Variety.** Rotate openings, structures and emoji. Don't start posts with the same word. Avoid stock phrases
repeated across posts (e.g. «ایا تاسو پوهېږئ چې…» more than once per batch). Hypothetical openers
(«فرض کړئ…» / «فرض کنید…») in at most 1 post in 10 — also use «د بېلګې په توګه»، «تصور وکړئ»، a direct question,
a short scene («ماښام دی…»), a surprising fact. `validate` warns when more than 15% of a batch's opening lines start
with the same word.

## Image prompts (English)

One prompt per canonical item, 60–130 words, specific to the topic: main subject, the psychological idea as a visual
metaphor, scene/environment, composition, lighting, camera or medium, colour palette, mood, aspect ratio, and space
left for branding (e.g. "clean negative space in the lower third"). End with "No text, no letters, no watermarks, no
logos." Brand palette: dark charcoal, black, muted gold, warm ivory, optional burgundy; cinematic, minimal, premium
editorial. Vary the medium (editorial photo, oil painting, ink illustration, paper-cut, 3D clay, surreal collage,
vintage engraving, flat geometric) and the metaphor — don't default to silhouettes, chess pieces or glowing brains.
People are anonymous (backs, hands, shadows, out-of-focus faces), modestly dressed, no violence, no blood, no weapons.

`negative_prompt`: text, letters, watermark, logo, distorted hands, extra fingers, gore, violence, nudity, low quality…
`alternative_text`: one English sentence describing the image. `visual_style`: short label ("cinematic editorial photo").

## Video concept

One English sentence for a 15–60 s vertical reel (hook → 2–3 scenes → takeaway). `suitable_for_reels` false for
polls, quizzes and very abstract posts.
