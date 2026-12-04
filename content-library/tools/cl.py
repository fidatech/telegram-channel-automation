#!/usr/bin/env python3
"""Content-library tool: plan, claim, validate and track batches of bilingual posts.

No third-party packages. Run from the repository root:

  python3 content-library/tools/cl.py status
  python3 content-library/tools/cl.py claim --size 100            # reserve the next batch + ids, print the brief
  python3 content-library/tools/cl.py claim --size 50 --spread    # one topic per category (first batch)
  python3 content-library/tools/cl.py topics <category-slug>...   # existing topics, to avoid repeats
  python3 content-library/tools/cl.py check "topic text"          # nearest existing topics
  python3 content-library/tools/cl.py validate 1                  # batches/batch-0001.jsonl → validated/ + rejected/
  python3 content-library/tools/cl.py rebuild                     # rebuild registry + progress from validated/
  python3 content-library/tools/cl.py touch 2                     # heartbeat while writing (protects against parallel runs)
  python3 content-library/tools/cl.py brief 2                     # slots of batch 2 still to write

Files:
  plan/categories.json          categories, subcategories and topic targets (sum = 10,000)
  checkpoints/claims/*.json     one per batch: id range, category plan, formats (claimed before writing)
  batches/batch-NNNN.jsonl      what the writer produced (one JSON object per line)
  validated/batch-NNNN.jsonl    items that passed every check (imported by `php artisan content:import`)
  rejected/batch-NNNN.jsonl     items that failed, with the reasons
  registry/topics.jsonl         every accepted topic (the duplicate-check registry)
  reports/batch-NNNN.md         validation report
  progress.json                 running totals
"""
import argparse
import datetime as dt
import glob
import hashlib
import json
import os
import random
import re
import sys
import unicodedata

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
P = lambda *a: os.path.join(ROOT, *a)

FORMATS = {  # weight in the overall mix
    "short_fact": 12, "educational_lesson": 12, "explanation": 10, "scenario": 8, "observation": 6,
    "warning": 6, "myth_fact": 6, "question_answer": 6, "observation_list": 6, "practical_lesson": 6,
    "self_protection": 6, "communication_technique": 4, "reflection": 4, "case_study": 2,
    "educational_story": 2, "hypothetical": 2, "research_summary": 2, "quiz": 2,
}
LENGTHS = {"micro": 10, "short": 45, "medium": 40, "detailed": 5}
WORDS = {"micro": (15, 70), "short": (40, 130), "medium": (85, 240), "detailed": (170, 440), "long": (380, 900)}
EVIDENCE = {"established_research", "mixed_evidence", "popular_concept", "practical_advice", "illustrative_scenario"}
SLOTS = {"morning", "midday", "afternoon", "evening", "night"}
PASHTO_ONLY = set("ټډړښږځڅګڼېۍ")
DARI_FORBIDDEN = set("ټډړښږځڅګڼېۍ")
LANG_KEYS = ("pashto", "dari")
CAPTION_LIMIT = 1024
MESSAGE_LIMIT = 4096
SIM_REJECT = 0.80
SIM_WARN = 0.60
STOP = set("the a an of and or to in on for with how why what when your you their our is are be being as by from into "
           "about at it its that this those these vs versus who whom".split())
FOLD = str.maketrans({"ي": "ی", "ى": "ی", "ئ": "ی", "ې": "ی", "ۍ": "ی", "ك": "ک", "ګ": "گ", "ة": "ه", "ۀ": "ه",
                      "أ": "ا", "إ": "ا", "آ": "ا", "ؤ": "و"})


# ---------- helpers ----------

def load_json(path, default=None):
    try:
        with open(path, encoding="utf-8") as f:
            return json.load(f)
    except FileNotFoundError:
        return default


def save_json(path, data):
    os.makedirs(os.path.dirname(path), exist_ok=True)
    tmp = path + ".tmp"
    with open(tmp, "w", encoding="utf-8") as f:
        json.dump(data, f, ensure_ascii=False, indent=1)
        f.write("\n")
    os.replace(tmp, path)


def read_jsonl(path):
    items, errors = [], []
    if not os.path.exists(path):
        return items, errors
    with open(path, encoding="utf-8") as f:
        for n, line in enumerate(f, 1):
            line = line.strip()
            if not line:
                continue
            try:
                items.append(json.loads(line))
            except json.JSONDecodeError as e:
                errors.append((n, str(e)))
    return items, errors


def write_jsonl(path, items):
    os.makedirs(os.path.dirname(path), exist_ok=True)
    with open(path, "w", encoding="utf-8") as f:
        for it in items:
            f.write(json.dumps(it, ensure_ascii=False) + "\n")


def normalize(text):
    text = unicodedata.normalize("NFKC", str(text or "")).lower().translate(FOLD)
    text = re.sub(r"[ً-ٰٟـ​-‏﻿]", "", text)
    text = re.sub(r"[^\w]+", " ", text, flags=re.UNICODE).replace("_", " ")
    return re.sub(r"\s+", " ", text).strip()


def stem(w):
    for suf in ("ing", "ed", "es", "s"):
        if len(w) > 4 and w.endswith(suf):
            return w[: -len(suf)]
    return w


def tokens(text):
    return {stem(w) for w in normalize(text).split() if len(w) > 2 and w not in STOP}


def jaccard(a, b):
    return len(a & b) / len(a | b) if a and b else 0.0


def words(text):
    n = normalize(text)
    return len(n.split()) if n else 0


def bnum(n):
    return f"{int(n):04d}"


def plan():
    return load_json(P("plan", "categories.json"))


def registry():
    items, _ = read_jsonl(P("registry", "topics.jsonl"))
    return items


def book_tags():
    """Canonical hashtag per book title (plan/books.json)."""
    data = load_json(P("plan", "books.json"), {"books": []})
    return {b["match"]: b["tag"] for b in data["books"]}


def terms():
    """Required terminology per language (plan/terms.json): {"pashto": {"avoid": "use"}, ...}."""
    return load_json(P("plan", "terms.json"), {})


def apply_terms(it, table):
    """Rewrites avoided terms in an item's localized text and hashtags. Returns the number of replacements."""
    n = 0
    for key in LANG_KEYS:
        loc = it.get(key)
        rules = table.get(key) or {}
        if not isinstance(loc, dict) or not rules:
            continue
        for field in ("title", "hook", "body", "takeaway", "call_to_action"):
            text = loc.get(field)
            if isinstance(text, str):
                for avoid, use in rules.items():
                    if avoid in text:
                        n += text.count(avoid)
                        text = text.replace(avoid, use)
                loc[field] = text
        if isinstance(loc.get("hashtags"), list):
            new = []
            for h in loc["hashtags"]:
                for avoid, use in rules.items():
                    if avoid.replace(" ", "_") in str(h):
                        n += 1
                        h = str(h).replace(avoid.replace(" ", "_"), use.replace(" ", "_"))
                new.append(h)
            loc["hashtags"] = new
    return n


def book_key(title):
    return re.sub(r"[^a-z0-9]+", " ", str(title).lower().split(":")[0]).strip()


def claims():
    out = []
    for f in sorted(glob.glob(P("checkpoints", "claims", "batch-*.json"))):
        out.append(load_json(f))
    return out


# ---------- status / progress ----------

def compute_progress():
    pl = plan()
    reg = registry()
    cl = claims()
    rejected = 0
    for f in glob.glob(P("rejected", "batch-*.jsonl")):
        rejected += len(read_jsonl(f)[0])
    validated_batches = sorted(int(re.findall(r"(\d+)", os.path.basename(f))[0]) for f in glob.glob(P("validated", "batch-*.jsonl")))
    generated = 0
    for f in glob.glob(P("batches", "batch-*.jsonl")):
        generated += len(read_jsonl(f)[0])
    imported = load_json(P("checkpoints", "imported.json"), {}).get("count", 0)
    by_cat = {}
    for r in reg:
        by_cat[r["category"]] = by_cat.get(r["category"], 0) + 1
    last_claim = max((c["batch"] for c in cl), default=0)
    return {
        "target_topics": pl["target"],
        "generated_topics": generated,
        "validated_topics": len(reg),
        "imported_topics": imported,
        "rejected_topics": rejected,
        "remaining_topics": max(pl["target"] - len(reg), 0),
        "last_successful_batch": validated_batches[-1] if validated_batches else None,
        "next_batch_number": last_claim + 1,
        "next_content_number": next_number(),
        "pashto_completed": sum(1 for r in reg if r.get("ps_title")),
        "dari_completed": sum(1 for r in reg if r.get("da_title")),
        "image_prompts_completed": sum(1 for r in reg if r.get("has_prompt")),
        "claimed_batches_pending": [c["batch"] for c in cl if c["batch"] not in validated_batches],
        "by_category": {c["slug"]: {"done": by_cat.get(c["slug"], 0), "target": c["target"]} for c in pl["categories"]},
        "updated_at": dt.datetime.now(dt.timezone.utc).strftime("%Y-%m-%dT%H:%M:%SZ"),
    }


def next_number():
    hi = 0
    for c in claims():
        hi = max(hi, c["last_number"])
    for r in registry():
        hi = max(hi, int(r["content_id"].split("-")[1]))
    return hi + 1


def write_progress():
    pr = compute_progress()
    save_json(P("progress.json"), pr)
    return pr


def cmd_status(_):
    pr = write_progress()
    keys = ["target_topics", "generated_topics", "validated_topics", "imported_topics", "rejected_topics",
            "remaining_topics", "last_successful_batch", "next_batch_number", "next_content_number",
            "pashto_completed", "dari_completed", "image_prompts_completed", "claimed_batches_pending"]
    for k in keys:
        print(f"{k:26} {pr[k]}")


# ---------- claim ----------

def cmd_claim(a):
    pl = plan()
    pr = compute_progress()
    pending = pr["claimed_batches_pending"]
    if pending and not a.force:
        c = load_json(P("checkpoints", "claims", f"batch-{bnum(pending[0])}.json"))
        last = dt.datetime.strptime(c.get("last_activity") or c["claimed_at"], "%Y-%m-%dT%H:%M:%SZ").replace(tzinfo=dt.timezone.utc)
        idle = (dt.datetime.now(dt.timezone.utc) - last).total_seconds() / 60
        if idle < a.active_minutes:
            print(f"ACTIVE: batch {pending[0]} was worked on {idle:.0f} min ago by another session. Stop; don't touch it.")
            sys.exit(3)
        print(f"RESUME: batch {pending[0]} is unfinished (idle {idle:.0f} min). Run `touch {pending[0]}`, then write only the "
              f"missing content_ids listed by `validate {pending[0]}` into batches/batch-{bnum(pending[0])}.jsonl.")
        sys.exit(4)
    batch = pr["next_batch_number"]
    first = pr["next_content_number"]
    size = a.size
    rng = random.Random(batch * 7919)
    done = {s: v["done"] for s, v in pr["by_category"].items()}
    cats = {c["slug"]: c for c in pl["categories"]}
    open_cats = [s for s in cats if done[s] < cats[s]["target"]]
    alloc = {}
    if a.spread:
        order = sorted(open_cats, key=lambda s: (done[s] / cats[s]["target"], cats[s]["sort"]))
        for s in order[:size]:
            alloc[s] = 1
        i = 0
        while sum(alloc.values()) < size and order:
            alloc[order[i % len(order)]] = alloc.get(order[i % len(order)], 0) + 1
            i += 1
    else:
        # A few categories per batch (so the writer only has to read their existing topics), lowest completion first.
        per = max(1, a.per_category)
        order = sorted(open_cats, key=lambda s: (done[s] / cats[s]["target"], rng.random()))
        for s in order:
            if sum(alloc.values()) >= size:
                break
            room = cats[s]["target"] - done[s]
            alloc[s] = min(per, room, size - sum(alloc.values()))
    total = sum(alloc.values())
    fmts = list(FORMATS)
    lens = list(LENGTHS)
    slots = []
    n = first
    for s, k in alloc.items():
        subs = cats[s]["subcategories"]
        for j in range(k):
            fmt = rng.choices(fmts, weights=[FORMATS[f] for f in fmts])[0]
            ln = rng.choices(lens, weights=[LENGTHS[x] for x in lens])[0]
            if fmt in ("short_fact", "myth_fact", "reflection", "quiz") and ln in ("detailed",):
                ln = "short"
            if fmt in ("case_study", "scenario", "educational_story", "hypothetical", "research_summary") and ln == "micro":
                ln = "medium"
            slots.append({"content_id": f"{pl['code_prefix']}-{n:06d}", "category": s,
                          "subcategory_hint": subs[(done[s] + j) % len(subs)], "format": fmt, "length": ln})
            n += 1
    now = dt.datetime.now(dt.timezone.utc).strftime("%Y-%m-%dT%H:%M:%SZ")
    claim = {"batch": batch, "first_number": first, "last_number": n - 1, "size": total,
             "claimed_at": now, "last_activity": now,
             "spread": bool(a.spread), "slots": slots}
    save_json(P("checkpoints", "claims", f"batch-{bnum(batch)}.json"), claim)
    write_progress()
    print(f"Claimed batch {batch}: {claim['first_number']}..{claim['last_number']} ({total} items)")
    print(f"Write to: content-library/batches/batch-{bnum(batch)}.jsonl")
    print("Categories: " + ", ".join(f"{s}×{k}" for s, k in alloc.items()))
    if a.brief:
        for sl in slots:
            print(f"  {sl['content_id']}  {sl['category']:32} {sl['format']:24} {sl['length']:8} {sl['subcategory_hint']}")


# ---------- lookups ----------

def cmd_topics(a):
    reg = registry()
    for slug in a.slugs:
        rows = [r for r in reg if r["category"] == slug]
        print(f"# {slug} ({len(rows)})")
        for r in rows:
            print(f"- {r['topic']}")


def cmd_check(a):
    t = tokens(a.text)
    scored = sorted(((jaccard(t, set(r["tokens"])), r) for r in registry()), key=lambda x: -x[0])[: a.top]
    for s, r in scored:
        print(f"{s:.2f}  {r['content_id']}  {r['topic']}")


# ---------- validation ----------

def script_ratio(text):
    letters = [c for c in text if c.isalpha()]
    if not letters:
        return 0.0, 0.0
    arabic = sum(1 for c in letters if "؀" <= c <= "ۿ" or "ݐ" <= c <= "ݿ" or "ﭐ" <= c <= "﻿")
    latin = sum(1 for c in letters if c.isascii())
    return arabic / len(letters), latin / len(letters)


def rendered_length(loc, refs):
    """Approximate the visible Telegram length (what the publisher sends; tags stripped)."""
    parts = [loc.get("title", ""), loc.get("hook", ""), loc.get("body", ""), loc.get("takeaway", ""),
             loc.get("call_to_action", ""), "— " + "x" * 16, " ".join("#" + h for h in loc.get("hashtags", [])),
             "📚 " + " ".join("#" + (r.get("tag") or "") for r in refs)]
    text = "\n\n".join(p for p in parts if p).replace("**", "")
    return len(text.encode("utf-16-le")) // 2 + 4


def check_item(it, slot, cats):
    err, warn = [], []
    req = ["content_id", "canonical_topic", "category", "subcategory", "format", "length", "tags",
           "editorial_objective", "internal_summary", "evidence_classification", "pashto", "dari", "media", "video", "publishing"]
    for k in req:
        if k not in it or it[k] in (None, "", []) and k not in ("tags",):
            err.append(f"missing {k}")
    if err:
        return err, warn
    if slot:
        for k in ("category", "format", "length"):
            if it[k] != slot[k]:
                warn.append(f"{k} {it[k]!r} differs from the claim ({slot[k]!r})")
    if it["category"] not in cats:
        err.append(f"unknown category {it['category']}")
    if it["format"] not in FORMATS and it["format"] not in ("poll", "explanation", "educational_lesson"):
        err.append(f"unknown format {it['format']}")
    if it["length"] not in WORDS:
        err.append(f"unknown length {it['length']}")
    if it["evidence_classification"] not in EVIDENCE:
        err.append(f"unknown evidence_classification {it['evidence_classification']}")
    if len(it["canonical_topic"]) > 300 or words(it["canonical_topic"]) < 3:
        err.append("canonical_topic must be 3+ words and under 300 characters")
    refs = it.get("references") or []
    if not isinstance(refs, list) or len(refs) > 3:
        err.append("references must be a list of up to 3 books")
        refs = []
    for r in refs:
        if not isinstance(r, dict) or not r.get("title") or not r.get("author") or not r.get("tag"):
            err.append("each reference needs title, author and tag")
        elif not re.fullmatch(r"[A-Za-z0-9_]+", r["tag"]):
            err.append(f"reference tag {r['tag']!r} must be letters, digits and underscores")
    if it["evidence_classification"] == "illustrative_scenario" and not it.get("is_fictional"):
        warn.append("illustrative_scenario without is_fictional=true")

    lo, hi = WORDS.get(it["length"], (1, 10000))
    for key in LANG_KEYS:
        loc = it[key]
        if not isinstance(loc, dict):
            err.append(f"{key} must be an object")
            continue
        for f in ("title", "body", "takeaway", "hashtags"):
            if not loc.get(f):
                err.append(f"{key}.{f} is empty")
        allt = "\n".join(str(loc.get(f) or "") for f in ("title", "hook", "body", "takeaway", "call_to_action"))
        if re.search(r"</?[A-Za-z][^>]*>", allt):
            err.append(f"{key}: HTML tags are not allowed")
        if re.search(r"https?://|www\.", allt):
            err.append(f"{key}: links are not allowed in the text")
        ar, la = script_ratio(allt)
        if ar < 0.9:
            err.append(f"{key}: only {ar:.0%} Arabic-script letters (Latin {la:.0%})")
        letters = set(allt)
        if key == "pashto" and not (letters & PASHTO_ONLY):
            err.append("pashto: no Pashto-specific letters found (ټ ډ ړ ښ ږ ځ څ ګ ڼ ې ۍ) — is this Dari/Farsi?")
        if key == "dari" and (letters & DARI_FORBIDDEN):
            bad = "".join(sorted(letters & DARI_FORBIDDEN))
            err.append(f"dari: contains Pashto-only letters {bad}")
        # Pashto uses ي (masculine ye) legitimately; Dari uses only ی. Neither uses Arabic ك.
        if "ك" in allt or (key == "dari" and "ي" in allt):
            warn.append(f"{key}: Arabic ك/ي used instead of ک/ی")
        n = words("\n".join(str(loc.get(f) or "") for f in ("hook", "body", "takeaway")))
        if not (lo <= n <= hi):
            (err if n < lo * 0.7 or n > hi * 1.3 else warn).append(f"{key}: {n} words, {it['length']} expects {lo}–{hi}")
        tags = loc.get("hashtags") or []
        if not (1 <= len(tags) <= 5):
            warn.append(f"{key}: use 2–5 hashtags")
        for h in tags:
            if not re.fullmatch(r"[\w؀-ۿ‌]+", str(h).lstrip("#")):
                err.append(f"{key}: bad hashtag {h!r}")
        size = rendered_length(loc, refs)
        if size > MESSAGE_LIMIT:
            err.append(f"{key}: {size} characters, over Telegram's {MESSAGE_LIMIT}")
        elif size > CAPTION_LIMIT and it["length"] in ("micro", "short", "medium"):
            warn.append(f"{key}: {size} characters, over the {CAPTION_LIMIT}-character photo caption")
        lines = [normalize(x) for x in re.split(r"[\n.!؟?]", loc.get("body", "")) if words(x) >= 4]
        if len(lines) != len(set(lines)):
            warn.append(f"{key}: repeated sentence in body")

    m = it["media"]
    if m.get("image_required", True):
        if words(m.get("image_prompt", "")) < 45:
            err.append("media.image_prompt is too short (45+ words)")
        if not m.get("negative_prompt"):
            err.append("media.negative_prompt is empty")
        if not m.get("alternative_text"):
            err.append("media.alternative_text is empty")
        if not m.get("visual_style"):
            err.append("media.visual_style is empty")
    if (it.get("publishing") or {}).get("recommended_time_slot") not in SLOTS:
        warn.append("publishing.recommended_time_slot should be one of " + ", ".join(sorted(SLOTS)))
    return err, warn


def cmd_validate(a):
    pl = plan()
    cats = {c["slug"] for c in pl["categories"]}
    n = bnum(a.batch)
    claim = load_json(P("checkpoints", "claims", f"batch-{n}.json"))
    if not claim:
        sys.exit(f"No claim for batch {a.batch}.")
    items, parse_errors = read_jsonl(P("batches", f"batch-{n}.jsonl"))
    slots = {s["content_id"]: s for s in claim["slots"]}
    reg = [r for r in registry() if r.get("batch") != a.batch]  # re-validation replaces this batch's entries
    seen_hash = {r["hash"]: r for r in reg}
    seen_ids = {r["content_id"] for r in reg}
    seen_titles = {}
    for r in reg:
        for k in ("ps_title", "da_title"):
            if r.get(k):
                seen_titles[normalize(r[k])] = r["content_id"]
    ok, bad, report = [], [], []
    batch_tokens = []
    canon = book_tags()
    term_table = terms()
    term_fixes = 0
    for it in items:
        term_fixes += apply_terms(it, term_table)
        for r in it.get("references") or []:
            if isinstance(r, dict) and book_key(r.get("title")) in canon:
                r["tag"] = canon[book_key(r["title"])]
        cid = it.get("content_id", "?")
        err, warn = check_item(it, slots.get(cid), cats)
        if cid not in slots:
            err.append("content_id is not part of this batch's claim")
        if cid in seen_ids:
            err.append("content_id already used")
        if not err:
            h = hashlib.sha256(normalize(it["canonical_topic"]).encode()).hexdigest()
            t = tokens(it["canonical_topic"])
            if h in seen_hash:
                err.append(f"exact duplicate of {seen_hash[h]['content_id']}")
            best = max(((jaccard(t, set(r["tokens"])), r["content_id"]) for r in reg), default=(0, None))
            inb = max(((jaccard(t, bt), bid) for bt, bid in batch_tokens), default=(0, None))
            for score, other in (best, inb):
                if score >= SIM_REJECT:
                    err.append(f"near-duplicate of {other} (similarity {score:.2f})")
                elif score >= SIM_WARN:
                    warn.append(f"similar to {other} (similarity {score:.2f})")
            for k, key in (("ps_title", "pashto"), ("da_title", "dari")):
                nt = normalize(it[key]["title"])
                if nt in seen_titles:
                    err.append(f"{key} title already used by {seen_titles[nt]}")
            if not err:
                seen_hash[h] = {"content_id": cid}
                batch_tokens.append((t, cid))
                seen_ids.add(cid)
                for key in ("pashto", "dari"):
                    seen_titles[normalize(it[key]["title"])] = cid
                it["_hash"] = h
                it["_tokens"] = sorted(t)
        (bad if err else ok).append(it)
        if err or warn:
            report.append((cid, err, warn))
        if err:
            it["_errors"] = err
    missing = sorted(set(slots) - {i.get("content_id") for i in items})
    batch_notes = []
    for key in LANG_KEYS:
        firsts = [normalize((i.get(key) or {}).get("hook", "")).split(" ")[0] for i in items if isinstance(i.get(key), dict)]
        firsts = [w for w in firsts if w]
        if len(firsts) >= 10:
            word, hits = max(((w, firsts.count(w)) for w in set(firsts)), key=lambda x: x[1])
            if hits / len(firsts) > 0.15:
                batch_notes.append(f"⚠️ {key}: {hits} of {len(firsts)} opening lines start with «{word}» — vary the openings")
    if term_fixes:
        batch_notes.append(f"ℹ️ {term_fixes} terminology fixes applied from plan/terms.json")
    new_books = sorted({r["title"] for i in ok for r in i.get("references") or [] if book_key(r["title"]) not in canon})
    if new_books:
        batch_notes.append("ℹ️ new books (check they are real, then add them to plan/books.json): " + "; ".join(new_books))

    # write outputs
    write_jsonl(P("validated", f"batch-{n}.jsonl"), [{k: v for k, v in i.items() if not k.startswith("_")} for i in ok])
    if bad:
        write_jsonl(P("rejected", f"batch-{n}.jsonl"), bad)
    elif os.path.exists(P("rejected", f"batch-{n}.jsonl")):
        os.remove(P("rejected", f"batch-{n}.jsonl"))
    new_reg = reg + [{
        "content_id": i["content_id"], "batch": a.batch, "category": i["category"], "subcategory": i["subcategory"],
        "format": i["format"], "topic": i["canonical_topic"], "hash": i["_hash"], "tokens": i["_tokens"],
        "ps_title": i["pashto"]["title"], "da_title": i["dari"]["title"], "has_prompt": bool(i["media"].get("image_prompt")),
    } for i in ok]
    new_reg.sort(key=lambda r: r["content_id"])
    write_jsonl(P("registry", "topics.jsonl"), new_reg)

    lines = [f"# Batch {a.batch} validation", "",
             f"- Items in file: {len(items)} (claimed {claim['size']})",
             f"- Accepted: {len(ok)}", f"- Rejected: {len(bad)}",
             f"- Not written yet: {len(missing)}" + (f" ({missing[0]}…{missing[-1]})" if missing else ""),
             f"- Unreadable lines: {len(parse_errors)}", ""] + batch_notes + ([""] if batch_notes else [])
    for ln, e in parse_errors:
        lines.append(f"- line {ln}: {e}")
    for cid, e, w in report:
        lines.append(f"## {cid}")
        lines += [f"- ❌ {x}" for x in e] + [f"- ⚠️ {x}" for x in w]
    os.makedirs(P("reports"), exist_ok=True)
    with open(P("reports", f"batch-{n}.md"), "w", encoding="utf-8") as f:
        f.write("\n".join(lines) + "\n")
    pr = write_progress()
    print("\n".join(lines[:7]))
    for note in batch_notes:
        print(note)
    errs = sum(1 for _, e, _ in report if e)
    warns = sum(len(w) for _, _, w in report)
    print(f"Errors in {errs} items, {warns} warnings → content-library/reports/batch-{n}.md")
    print(f"Library: {pr['validated_topics']}/{pr['target_topics']} validated")
    if missing and a.strict:
        sys.exit(2)


def cmd_touch(a):
    path = P("checkpoints", "claims", f"batch-{bnum(a.batch)}.json")
    c = load_json(path)
    if not c:
        sys.exit(f"No claim for batch {a.batch}.")
    c["last_activity"] = dt.datetime.now(dt.timezone.utc).strftime("%Y-%m-%dT%H:%M:%SZ")
    save_json(path, c)
    print(f"Batch {a.batch} marked active at {c['last_activity']}")


def cmd_brief(a):
    c = load_json(P("checkpoints", "claims", f"batch-{bnum(a.batch)}.json"))
    if not c:
        sys.exit(f"No claim for batch {a.batch}.")
    done = {i.get("content_id") for i in read_jsonl(P("batches", f"batch-{bnum(a.batch)}.jsonl"))[0]}
    todo = [s for s in c["slots"] if s["content_id"] not in done]
    print(f"Batch {a.batch}: {len(todo)} of {len(c['slots'])} still to write")
    for sl in todo:
        print(f"  {sl['content_id']}  {sl['category']:32} {sl['format']:24} {sl['length']:8} {sl['subcategory_hint']}")
    cats = sorted({s["category"] for s in todo})
    print("Categories: " + " ".join(cats))


def cmd_rebuild(_):
    open(P("registry", "topics.jsonl"), "w").close()
    for f in sorted(glob.glob(P("batches", "batch-*.jsonl"))):
        num = int(re.findall(r"(\d+)", os.path.basename(f))[0])
        cmd_validate(argparse.Namespace(batch=num, strict=False))


def main():
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    sub = ap.add_subparsers(dest="cmd", required=True)
    sub.add_parser("status").set_defaults(fn=cmd_status)
    c = sub.add_parser("claim")
    c.add_argument("--size", type=int, default=100)
    c.add_argument("--per-category", type=int, default=20)
    c.add_argument("--spread", action="store_true")
    c.add_argument("--force", action="store_true")
    c.add_argument("--brief", action="store_true", default=True)
    c.add_argument("--active-minutes", type=int, default=75, help="a pending batch touched more recently than this is treated as in progress")
    c.set_defaults(fn=cmd_claim)
    t = sub.add_parser("topics")
    t.add_argument("slugs", nargs="+")
    t.set_defaults(fn=cmd_topics)
    k = sub.add_parser("check")
    k.add_argument("text")
    k.add_argument("--top", type=int, default=8)
    k.set_defaults(fn=cmd_check)
    v = sub.add_parser("validate")
    v.add_argument("batch", type=int)
    v.add_argument("--strict", action="store_true")
    v.set_defaults(fn=cmd_validate)
    sub.add_parser("rebuild").set_defaults(fn=cmd_rebuild)
    tt = sub.add_parser("touch", help="mark a claimed batch as actively being written")
    tt.add_argument("batch", type=int)
    tt.set_defaults(fn=cmd_touch)
    br = sub.add_parser("brief", help="list the slots of a claimed batch that are still unwritten")
    br.add_argument("batch", type=int)
    br.set_defaults(fn=cmd_brief)
    a = ap.parse_args()
    a.fn(a)


if __name__ == "__main__":
    main()
