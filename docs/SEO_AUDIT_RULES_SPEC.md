# WP Pulse — Editorial SEO, Accessibility & Performance Audit Rules Specification

**Version:** 1.0.0 (`RULESET_VERSION = '1.0.0'`)  
**Owner:** Master SEO & SEM Strategist  
**Target Platform:** WordPress 6.9+ / 7.0+ (PHP 8.2+, `WP_HTML_Tag_Processor`, `parse_blocks()`)  
**Consumers:** Backend Engine (`AuditEngine`, `ScoreCalculator`, 6 `RuleInterface` implementations), Frontend UI (Gutenberg Sidebar & `wp-pulse/health-badge` Interactivity API block), QA Test Fixtures, WordPress Playground (`blueprint.json`).

---

## 1. Philosophy & Modern Standards Calibration

WP Pulse is calibrated to **2025–2026 Google Search Essentials, Core Web Vitals, and WCAG 2.1 Level AA** — deliberately avoiding legacy 2015 SEO plugin heuristics that produce noisy false positives or encourage content manipulation.

### Standards Enforced
- **WCAG 2.1 Level AA:** SC 1.1.1 (Non-text Content), SC 1.3.1 (Info & Relationships), SC 2.4.4 (Link Purpose in Context), SC 2.4.6 (Headings & Labels).
- **Google Search Essentials & SEO Starter Guide:** Accurate `<title>` and meta description/excerpt lengths, clean semantic heading outlines, descriptive anchor text, HTTPS trust, and Open Graph / Google Discover featured image readiness (`>= 1200px` wide).
- **Core Web Vitals:**
  - **LCP (`< 2.5s`):** Protect above-the-fold hero images from accidental `loading="lazy"`; flag excessive heavy third-party embeds.
  - **INP (`< 200ms`):** Bound total block count and DOM nesting depth to prevent expensive layout/style recalculation.
  - **CLS (`< 0.1`):** Require explicit `width` and `height` attributes on `<img>` elements to reserve layout space.

### Outdated Myths Explicitly Rejected
- **No keyword density percentages:** Google's ranking systems evaluate topical relevance and intent satisfaction, not exact-match repetition counts.
- **No arbitrary minimum word counts:** Concise changelog, FAQ, or announcement posts can rank #1 when they satisfy search intent.
- **No rigid Flesch-Kincaid Grade 6 gates:** Technical and specialist publications legitimately use domain terminology; WP Pulse audits **structural scannability** (paragraph length and subheading cadence) instead.
- **No `<meta name="keywords">` checks:** Ignored by Google Search since 2009.

---

## 2. Canonical Data Contracts

### 2.1 `AuditIssue` Value Object Schema
Every rule emits zero or more immutable `AuditIssue` objects:

| Field | Type | Description |
| :--- | :--- | :--- |
| `id` | `string` | Deterministic 12-char hex hash: `substr(hash('sha256', "{$rule}:{$checkCode}:{$blockIndex}:{$occurrence}"), 0, 12)`. |
| `rule` | `string` | Rule slug (`missing-image-alt`, `heading-hierarchy`, `meta-completeness`, `link-hygiene`, `block-payload-budget`, `readability-structure`). |
| `checkCode` | `string` | Machine-readable sub-check identifier (e.g., `generic_or_filename_alt`). |
| `category` | `'accessibility' \| 'seo' \| 'performance' \| 'editorial'` | Single primary scoring category (ensures 1:1 transparency when filtering UI by category). |
| `severity` | `'critical' \| 'warning' \| 'info'` | Issue impact severity. |
| `penalty` | `int` | Raw positive integer point deduction before sub-group and rule capping. |
| `capGroup` | `string \| null` | Optional sub-group cap key within a multi-faceted rule (e.g., `title`, `excerpt`, `featured_image`). |
| `message` | `string` | Concise, human-readable problem statement (plain text; UI escapes output). |
| `recommendation` | `string` | Specific, standards-based remediation instruction. |
| `blockIndex` | `int \| null` | Zero-based top-level block index from `parse_blocks()` when mappable, or `null` for post-level metadata. |
| `selector` | `string \| null` | Lightweight locator hint (e.g., `img[src*="hero.jpg"]`, `h4:nth-of-type(1)`, `a[href="http://..."]`, `post_excerpt`). |
| `fixable` | `bool` | `true` only if an allowlisted MVP fix handler exists in `POST /audit/{post_id}/fix`. |
| `fixAction` | `string \| null` | MVP fix handler key: `'update_image_alt'`, `'update_excerpt'`, `'add_link_noopener'`, or `null`. |
| `suggestType` | `string \| null` | WP 7.0 AI Client / deterministic fallback key: `'missing-image-alt'`, `'missing-excerpt'`, or `null`. |
| `context` | `array<string, scalar>` | Bounded diagnostic metadata (e.g., `['currentLength' => 12, 'min' => 25, 'max' => 65]`). Never includes secrets or full HTML dumps. |

### 2.2 Cache Fingerprint Specification
Audit reports stored in `_wp_pulse_audit_cache` MUST be keyed against a deterministic SHA-256 content hash:

```text
fingerprint = sha256( json_encode([
  'ruleset_version'       => '1.0.0',
  'post_title'            => $post->post_title,
  'post_excerpt'          => $post->post_excerpt,
  'post_content'          => $post->post_content,
  'thumbnail_id'          => (int) get_post_thumbnail_id( $post->ID ),
  'thumbnail_width'       => $thumbnail_width, // int (0 if unavailable)
]) )
```

This guarantees cache invalidation whenever post content, title, excerpt, featured image, or the ruleset version changes — with zero stale scores.

---

## 3. Detailed Audit Rule Specifications (6 Core Rules)

### Rule 1: `missing-image-alt`
- **Primary Category:** `accessibility` *(Secondary impact: Google Images SEO)*
- **Rule Penalty Cap:** `60` points (within `accessibility`)
- **Parser Strategy:** Traverse `parse_blocks()` to capture block name (`core/image`, `core/gallery`, `core/media-text`, `core/cover`, etc.), attachment `id`, caption, and `blockIndex`; scan rendered `<img>` elements via `WP_HTML_Tag_Processor`.

#### Decorative vs. Informative Classification
An `<img>` is classified as **intentionally decorative** (PASS, 0 issues) **only** when **all** of the following hold:
1. It is **not** the sole accessible content of an enclosing `<a>` link (an `<a>` with no visible text and no `aria-label`/`aria-labelledby` requires non-empty `alt` on its image).
2. Either:
   - `alt=""` is explicitly present **AND** at least one decorative signal exists:
     - `role="presentation"` or `role="none"` on the `<img>`
     - `aria-hidden="true"` on the `<img>`
     - CSS class contains `is-decorative` or `wp-pulse-decorative`
     - Image has class `wp-block-cover__image-background` inside a `core/cover` block containing non-empty inner text blocks
   - OR it is a tracking/spacer pixel (`width <= 1` and `height <= 1`).

> **Why empty `alt=""` without decorative ARIA is flagged:** Gutenberg inserts `alt=""` by default on new `core/image` blocks. Silently treating every empty `alt=""` as decorative would miss the majority of real-world WordPress accessibility failures. Requiring explicit decorative semantics (`role="presentation"`, `aria-hidden="true"`, or `is-decorative`) balances strict WCAG 1.1.1 accuracy with zero false positives for intentional ornaments.

#### Sub-Checks & Thresholds

| `checkCode` | Exact Detection Condition | Severity | Penalty | Fixable / AI Suggest |
| :--- | :--- | :---: | :---: | :--- |
| `missing_alt_attribute` | `<img>` has no `alt` attribute at all. | `critical` | `-20` | `fixable: true` / `update_image_alt` / `missing-image-alt` |
| `empty_alt_in_linked_image` | `<img>` inside `<a>` (where `<a>` has no visible text and no `aria-label`/`aria-labelledby`) has empty or whitespace-only `alt`. | `critical` | `-20` | `fixable: true` / `update_image_alt` / `missing-image-alt` |
| `empty_alt_on_content_image` | Non-decorative `<img>` has empty or whitespace-only `alt=""` without decorative ARIA/class. | `critical` | `-18` | `fixable: true` / `update_image_alt` / `missing-image-alt` |
| `generic_or_filename_alt` | Trimmed, lowercased `alt` matches any of:<br>1. Filename extension regex: `/\.(jpe?g\|png\|gif\|webp\|avif\|svg\|bmp\|tiff\|heic)$/i`<br>2. Camera/OS pattern: `/^(img\|dsc\|pxl\|mvimg\|screenshot\|screen[\s_-]?shot\|photo\|picture\|image\|untitled\|dcim\|whatsapp[\s_-]?image\|capture)[\s_-]*\d*$/i`<br>3. Generic single-word placeholder: `/^(image\|photo\|picture\|graphic\|icon\|banner\|logo\|placeholder\|untitled\|alt\|test\|hero\|thumbnail)$/i` | `warning` | `-12` | `fixable: true` / `update_image_alt` / `missing-image-alt` |
| `redundant_alt_prefix` | Trimmed `alt` begins with `/^(image\|picture\|photo\|photograph\|graphic)\s+of\s+/i` (screen readers already announce "graphic/image"). | `info` | `-4` | `fixable: false` |
| `excessive_alt_length` | `mb_strlen(trim($alt), 'UTF-8') > 150`. Long descriptions belong in `<figcaption>` or adjacent prose. | `info` | `-4` | `fixable: false` |

*(Checks for an individual `<img>` are mutually exclusive in priority order: `missing_alt_attribute` -> `empty_alt_in_linked_image` -> `empty_alt_on_content_image` -> `generic_or_filename_alt` -> `redundant_alt_prefix` / `excessive_alt_length`.)*

---

### Rule 2: `heading-hierarchy`
- **Primary Category:** `accessibility` *(Secondary impact: Google Search document outline)*
- **Rule Penalty Cap:** `40` points (within `accessibility`)
- **Parser Strategy:** Walk post content in document order using `WP_HTML_Tag_Processor` (cross-referenced with `parse_blocks()` for `core/heading` `blockIndex`). Escaped HTML examples inside `core/code` / `<pre>` are naturally ignored by `WP_HTML_Tag_Processor`.

#### Outline State Machine
WordPress block and classic themes render `post_title` as the page's sole `<h1>`. Therefore, post content begins with an **implicit parent heading level of `1` (`$previousLevel = 1`)**.

For each heading `<hN>` (`N ∈ {1..6}`) encountered in post content:
1. **Empty Heading Check:** Extract inner text (strip tags, decode HTML entities, trim Unicode whitespace). If empty AND heading does not contain an `<img>` with non-empty `alt`: emit `empty_heading` and continue without advancing `$previousLevel`.
2. **Body `<h1>` Check:** If `N === 1`: emit `h1_in_post_body` and set `$previousLevel = 1`.
3. **Skipped Level Check:** If `N > $previousLevel + 1`: emit `skipped_heading_level` (captures both an opening `<h3>`/`<h4>` skipping `<h2>`, and in-body jumps such as `<h2> -> <h4>`).
   - **Valid transitions (NEVER flagged):** Stepping down by 1 (`H1 -> H2`, `H2 -> H3`), repeating same level (`H2 -> H2`), or stepping back up any number of levels (`H4 -> H2`, `H3 -> H2`).
4. Set `$previousLevel = N`.

#### Sub-Checks & Thresholds

| `checkCode` | Exact Detection Condition | Severity | Penalty | Fixable |
| :--- | :--- | :---: | :---: | :--- |
| `h1_in_post_body` | Any `<h1>` element found inside `post_content` (competes with theme-rendered post title `<h1>`). | `warning` | `-15` | `false` *(editor adjusts level in Heading toolbar)* |
| `skipped_heading_level` | Heading level jumps downward by `>= 2` levels (`N > $previousLevel + 1`). | `warning` | `-12` | `false` |
| `empty_heading` | `<h1–h6>` contains no visible text or accessible image `alt` (creates confusing empty screen-reader landmark). | `warning` | `-10` | `false` |

---

### Rule 3: `meta-completeness`
- **Primary Category:** `seo`
- **Rule Penalty Cap:** `100` points (sole rule in `seo`, partitioned into 3 strictly capped sub-groups: `title: 35`, `excerpt: 40`, `featured_image: 25`)
- **Parser Strategy:** Inspect `$post->post_title` (`trim(html_entity_decode(wp_strip_all_tags(...), ENT_QUOTES, 'UTF-8'))`), manual `$post->post_excerpt` (never auto-generated fallback), and `get_post_thumbnail_id($post->ID)` + `wp_get_attachment_image_src($thumb_id, 'full')`. Measure string lengths with `mb_strlen($str, 'UTF-8')`.
- **Extensibility Hook:** Pass `$post->post_excerpt` through `apply_filters( 'wp_pulse_meta_description_value', $post->post_excerpt, $post )` so sites using third-party SEO plugins can optionally map custom meta descriptions without coupling core logic to vendor plugins.

#### Sub-Checks & Thresholds

| `checkCode` | `capGroup` (Cap) | Exact Detection Condition | Severity | Penalty | Fixable / AI Suggest |
| :--- | :--- | :--- | :---: | :---: | :--- |
| `missing_title` | `title` (`35`) | Normalized title length === `0` or case-insensitive `"auto draft"`. | `critical` | `-35` | `false` |
| `title_too_short` | `title` (`35`) | Title length `1–24` chars (`< 25`; insufficient topical/CTR context in SERPs). | `warning` | `-18` | `false` |
| `title_too_long` | `title` (`35`) | Title length `> 65` chars (likely truncated or rewritten by Google Search beyond ~580–600px). | `warning` | `-15` | `false` |
| `missing_excerpt` | `excerpt` (`40`) | Manual `post_excerpt` length === `0` (leaves social cards & SERP descriptions uncurated). | `warning` | `-30` | `fixable: true` / `update_excerpt` / `missing-excerpt` |
| `excerpt_too_short` | `excerpt` (`40`) | Manual `post_excerpt` length `1–109` chars (`< 110`; under-utilizes SERP snippet real estate). | `info` | `-12` | `fixable: true` / `update_excerpt` / `missing-excerpt` |
| `excerpt_too_long` | `excerpt` (`40`) | Manual `post_excerpt` length `> 160` chars (risks mid-sentence SERP/OG truncation). | `info` | `-10` | `fixable: true` / `update_excerpt` / `missing-excerpt` |
| `missing_featured_image` | `featured_image` (`25`) | No featured image attached (`! has_post_thumbnail($post->ID)`). Degrades Open Graph/X cards and disqualifies post from Google Discover. | `warning` | `-25` | `false` |
| `featured_image_low_res` | `featured_image` (`25`) | Featured image exists AND known pixel width is `> 0 && < 1200` (below Google Discover's `1200px` wide image guideline). | `info` | `-8` | `false` |

> **Sweet Spots:** Title **`25–65` chars** (`0` penalty); Excerpt/Meta Description **`110–160` chars** (`0` penalty); Featured Image **`>= 1200px` wide** (`0` penalty).

---

### Rule 4: `link-hygiene`
- **Primary Category:** `editorial` *(Secondary impact: SEO anchor signals & browser security)*
- **Rule Penalty Cap:** `55` points (within `editorial`)
- **Parser Strategy:** Scan all `<a>` elements via `WP_HTML_Tag_Processor` (plus anchor inner-text extraction). Compare parsed URL host against normalized `home_url()` host (case-insensitive, ignoring leading `www.`).

#### Link Exemptions
- Valid non-HTTP URI schemes (`mailto:`, `tel:`, `sms:`) are exempt from `insecure_http_link`.
- Local development hosts (`localhost`, `127.0.0.1`, `*.local`, `*.test`, `*.example`) are exempt from `insecure_http_link` (note: `example.com` is treated as a normal external host so demo/test fixtures work cleanly).
- Valid in-page fragment anchors (`#section-name`) are exempt from `empty_or_placeholder_href`; bare `#` is flagged.

#### Generic Anchor Denylist (Exact Match After Normalization)
Normalize visible anchor text by stripping tags, decoding entities, lowercasing, trimming whitespace, and stripping trailing punctuation (`[.!:?…→»]+`). Flag if it matches:

```text
click here | here | read more | learn more | more | more info | this link |
link | this page | this post | this article | website | go | check it out |
see more | view more | download
```

**Accessible-name exemption:** Do **not** flag `generic_anchor_text` if the `<a>` element has a non-generic `aria-label` of at least `8` characters (e.g., `<a href="..." aria-label="Read the WCAG 2.1 heading guide">Read more</a>`).

#### Sub-Checks & Thresholds

| `checkCode` | Exact Detection Condition | Severity | Penalty | Fixable |
| :--- | :--- | :---: | :---: | :--- |
| `empty_or_placeholder_href` | Missing `href` attribute, empty/whitespace `href=""`, bare `href="#"`, or `javascript:` URI. | `warning` | `-15` | `false` |
| `insecure_http_link` | External link using `http://` scheme (not in local dev exemptions). | `warning` | `-12` | `false` *(auto-upgrading without live HTTP verification can break HTTP-only destinations)* |
| `missing_noopener` | `target="_blank"` (case-insensitive) AND `rel` token list does not contain `noopener`. | `warning` | `-10` | `fixable: true` / `add_link_noopener` *(deterministically adds `noopener noreferrer` via `WP_HTML_Tag_Processor`)* |
| `generic_anchor_text` | Normalized visible anchor text matches denylist AND no descriptive `aria-label` (`>= 8` chars, non-generic) is present. | `info` | `-8` | `false` |

*(Multiple distinct issues may fire on a single link, e.g., an `http://` link with `target="_blank"`, no `noopener`, and anchor text `"read more"`.)*

---

### Rule 5: `block-payload-budget`
- **Primary Category:** `performance`
- **Rule Penalty Cap:** `100` points (sole rule in `performance`, partitioned into 3 sub-groups: `block_count: 30`, `nesting_depth: 30`, `media_embeds: 40`)
- **Parser Strategy:** Recursive traversal of `parse_blocks($post->post_content)` (ignoring whitespace-only freeform blocks where `blockName === null && trim($innerHTML) === ''`) combined with single-pass `WP_HTML_Tag_Processor` inspection of `<img>`, `<iframe>`, and `<video>` elements.

#### WordPress Core LCP & Lazy-Loading Calibration
- WordPress Core automatically adds `loading="lazy"` on frontend output via `wp_filter_content_tags()` for content images that carry a native `wp-image-{id}` class and dimensions — **except** for above-the-fold LCP candidates, where `fetchpriority="high"` (and NO lazy-loading) is optimal.
- Therefore, WP Pulse:
  1. **Never** asks editors to add `loading="lazy"` to the **first image** (`$imageIndex === 1`).
  2. **Explicitly warns** (`first_image_lazy_loaded`) if the first image (appearing within the first 2 top-level blocks) has `loading="lazy"` hardcoded in post markup, since lazy-loading the hero LCP image degrades LCP.
  3. Flags **below-the-fold images** (`$imageIndex >= 2`) only when they explicitly declare `loading="eager"` OR lack both `loading="lazy"` and WordPress's `wp-image-*` class (e.g., pasted external/raw HTML images that bypass WordPress's automatic lazy-loading filter).

#### Sub-Checks & Thresholds

| `checkCode` | `capGroup` (Cap) | Exact Detection Condition | Severity | Penalty | Fixable |
| :--- | :--- | :--- | :---: | :---: | :--- |
| `high_block_count` | `block_count` (`30`) | Total recursive non-empty block count is `61–100`. | `info` | `-15` | `false` |
| `excessive_block_count` | `block_count` (`30`) | Total recursive non-empty block count is `> 100`. | `warning` | `-30` | `false` |
| `deep_block_nesting` | `nesting_depth` (`30`) | Maximum block tree depth (top-level = `1`) is `6–7`. | `warning` | `-20` | `false` |
| `extreme_block_nesting` | `nesting_depth` (`30`) | Maximum block tree depth is `>= 8`. | `warning` | `-30` | `false` |
| `image_missing_dimensions` | `media_embeds` (`40`) | `<img>` (excluding `<= 1px` pixels and `.svg` URLs) is missing numeric `width` or `height` attribute (CLS hazard). | `warning` | `-8` | `false` |
| `below_fold_image_not_lazy` | `media_embeds` (`40`) | Image `$imageIndex >= 2` explicitly sets `loading="eager"`, OR lacks both `loading="lazy"` and a `wp-image-*` CSS class. | `info` | `-6` | `false` |
| `first_image_lazy_loaded` | `media_embeds` (`40`) | First image (`$imageIndex === 1`, within first 2 top-level blocks) explicitly sets `loading="lazy"` (LCP anti-pattern). | `info` | `-6` | `false` |
| `iframe_missing_lazy_loading` | `media_embeds` (`40`) | `<iframe>` does not have `loading="lazy"`. | `info` | `-8` | `false` |
| `excessive_heavy_embeds` | `media_embeds` (`40`) | Combined count of `core/embed`, `core/video`, `<iframe>`, and `<video>` elements `> 3`. | `warning` | `-15` | `false` |

---

### Rule 6: `readability-structure`
- **Primary Category:** `editorial` *(Secondary impact: SEO scannability & engagement)*
- **Rule Penalty Cap:** `45` points (within `editorial`, partitioned into 2 sub-groups: `long_paragraphs: 25`, `subheadings: 20`)
- **Parser Strategy:** Extract `<p>` elements and total prose text (excluding `<pre>` and `<code>` blocks so code snippets never distort word counts). Count words deterministically via Unicode whitespace splitting (`preg_split('/\s+/u', trim($cleanText), -1, PREG_SPLIT_NO_EMPTY)`), avoiding PHP's ASCII-only `str_word_count()`. Count post-body subheadings (`<h2>`–`<h6>`).

#### Sub-Checks & Thresholds

| `checkCode` | `capGroup` (Cap) | Exact Detection Condition | Severity | Penalty | Fixable |
| :--- | :--- | :--- | :---: | :---: | :--- |
| `wall_of_text_paragraph` | `long_paragraphs` (`25`) | Single `<p>` contains `> 150` words. | `info` | `-10` | `false` |
| `missing_subheadings_long_post` | `subheadings` (`20`) | Total post word count `> 400` AND count of `<h2>`–`<h6>` subheadings === `0`. | `warning` | `-20` | `false` |
| `sparse_subheadings_long_post` | `subheadings` (`20`) | Total post word count `> 900` AND subheading count `> 0` AND `($totalWords / $subheadingCount) > 450`. | `info` | `-10` | `false` |

---

## 4. Deterministic Scoring Formula (`ScoreCalculator`)

### 4.1 Category Mapping, Penalty Caps & Weights

Every rule maps cleanly to **one primary category**, and the rule penalty caps inside each category sum to **exactly `100`**. This guarantees:
1. No single noisy issue (e.g., 15 images in a photo gallery missing `alt`) can unfairly zero out an entire post.
2. Filtering the Gutenberg sidebar by a category displays the exact set of issues responsible for that category's sub-score.

| Category | Overall Weight | Assigned Rules | Rule Cap | Sub-Group Caps (if any) | Category Max Penalty |
| :--- | :---: | :--- | :---: | :--- | :---: |
| **Accessibility** | **30%** (`0.30`) | `missing-image-alt`<br>`heading-hierarchy` | `60`<br>`40` | —<br>— | `100` |
| **SEO** | **25%** (`0.25`) | `meta-completeness` | `100` | `title: 35`, `excerpt: 40`, `featured_image: 25` | `100` |
| **Performance** | **20%** (`0.20`) | `block-payload-budget` | `100` | `block_count: 30`, `nesting_depth: 30`, `media_embeds: 40` | `100` |
| **Editorial** | **25%** (`0.25`) | `link-hygiene`<br>`readability-structure` | `55`<br>`45` | —<br>`long_paragraphs: 25`, `subheadings: 20` | `100` |
| **Total** | **100%** (`1.00`) | **6 Rules** | — | — | — |

### 4.2 Step-by-Step Computation Algorithm

```text
1. Group all emitted AuditIssue objects by `rule`.
2. For each rule r:
   a. If r defines sub-group caps:
      - Group r's issues by `capGroup`.
      - For each group g: groupPenalty[g] = min( SUB_GROUP_CAP[r][g], sum(issue.penalty for issue in g) ).
      - rawRulePenalty[r] = sum(groupPenalty[g] for all g in r).
   b. Else:
      - rawRulePenalty[r] = sum(issue.penalty for issue in r).
   c. cappedRulePenalty[r] = min( RULE_CAP[r], rawRulePenalty[r] ).
3. For each category c in {accessibility, seo, performance, editorial}:
   categoryPenalty[c] = sum( cappedRulePenalty[r] for r assigned to c )
   subScore[c]        = max( 0, 100 - categoryPenalty[c] )   // integer 0..100
4. Compute weighted overall score:
   overall = (int) round(
       0.30 * subScore['accessibility']
     + 0.25 * subScore['seo']
     + 0.20 * subScore['performance']
     + 0.25 * subScore['editorial'],
     0,
     PHP_ROUND_HALF_UP
   )
   overall = max( 0, min( 100, overall ) )
```

### 4.3 Health Status Bands (WCAG-Safe Labels + UI Tokens)

| Overall Score | Status Key | UI Label | Meaning |
| :---: | :--- | :--- | :--- |
| `90–100` | `excellent` | **Healthy** | Ready to publish; meets modern accessibility, SEO, performance, and editorial standards. |
| `70–89` | `good` | **Needs Polish** | Solid baseline with minor optimization opportunities. |
| `50–69` | `needs_attention` | **At Risk** | Multiple actionable defects impacting search visibility, accessibility, or Core Web Vitals. |
| `0–49` | `critical` | **Action Required** | Severe cross-category defects; remediate before publishing. |

*(UI must never communicate status by color alone — always pair color tokens with the explicit status label and numeric score.)*

---

## 5. WordPress 7.0 AI Client & Deterministic Fallback Constraints

For the two `suggestType` workflows (`POST /wp-json/wp-pulse/v1/audit/{post_id}/suggest`), both the **WP 7.0 Core AI Client** (`wp_ai_client_prompt`) and the **Deterministic Fallback** MUST adhere to these rule-aligned constraints so applying a suggestion always resolves the underlying audit issue cleanly:

| `suggestType` | Output Constraints | Deterministic Fallback Strategy |
| :--- | :--- | :--- |
| `missing-excerpt` | Plain text only (no HTML/quotes), **`130–155` chars** (safely inside the `110–160` char sweet spot), sentence-terminated cleanly without mid-word ellipsis. | Strip blocks/tags from `post_content`, take opening sentence(s) truncated cleanly at word boundary within `130–155` chars; if body is shorter than `110` chars, prepend normalized `post_title` + `" — "`. |
| `missing-image-alt` | Plain text only, **`15–125` chars**, no redundant `"Image of "` / `"Photo of "` prefix, no raw file extensions or camera prefixes (`IMG_`, `DSC_`). | Use image `<figcaption>` if present and clean; otherwise humanize attachment title/filename (`architecture-diagram-v2.png` -> `"Architecture diagram"`), contextualized with the nearest preceding heading or post title, capped at `125` chars. |

---

## 6. WordPress Playground Seeded Demo Posts (`blueprint.json`)

The WordPress Playground `blueprint.json` MUST seed **3 realistic, published demo posts** (plus 1 local media attachment `>= 1200px` wide, e.g., `1600×900` PNG generated during blueprint setup) so reviewers immediately see:
- One **100/100** golden reference post (proving zero false positives and decorative-image exemption).
- One **Accessibility & SEO** showcase post with high-impact AI/fallback suggestable fixes (`56 -> 78` live score jump).
- One **Performance, Link Hygiene & Readability** showcase post demonstrating penalty capping, LCP lazy-load awareness, and one-click `noopener` auto-fixes (`55 -> 61` live jump).

### Demo Post 1 — Healthy Reference Post (`100 / 100`)
- **Post Title:** `Shipping Accessible WordPress Block Themes in 2026` *(50 chars — PASS)*
- **Slug:** `shipping-accessible-wordpress-block-themes`
- **Excerpt:** `Learn how semantic heading outlines, descriptive image alt text, and lean Gutenberg block structures improve Core Web Vitals and WCAG 2.1 AA compliance.` *(152 chars — PASS)*
- **Featured Image:** Seeded `1600×900` attachment *(>= 1200px — PASS)*
- **Content Blueprint (~460 words, ~15 blocks, max depth `2`):**
  - 7 scannable paragraphs (each `45–80` words).
  - Clean heading outline: `H2` -> `H3` -> `H2` -> `H3` -> `H2`.
  - Image 1 (`core/image`, `wp-image-{id}`, `width="1200" height="675"`, descriptive 108-char `alt`, no `loading="lazy"` on first image).
  - Image 2 (decorative divider: `alt="" role="presentation" width="800" height="24" loading="lazy"` — proves decorative exemption works).
  - 2 external HTTPS links with descriptive anchor text and `target="_blank" rel="noopener noreferrer"`.
  - Includes `<!-- wp:wp-pulse/health-badge {"showPublicly":true} /-->` block for frontend Interactivity API inspection.
- **Exact Expected Scores:**
  - `Accessibility: 100` | `SEO: 100` | `Performance: 100` | `Editorial: 100`
  - **Overall: `100` (`Healthy`)** — `0` issues.

---

### Demo Post 2 — Accessibility & SEO Audit Showcase (`56 -> 78` After Suggestions)
- **Post Title:** `Launch Recap` *(12 chars -> `title_too_short`, `-18` SEO)*
- **Slug:** `launch-recap`
- **Excerpt:** `""` *(empty -> `missing_excerpt`, `-30` SEO, fixable + AI/fallback suggestable)*
- **Featured Image:** None *(missing -> `missing_featured_image`, `-25` SEO)*
- **Content Blueprint (~440 words, ~14 blocks, max depth `2`):**
  - Body includes `<h1>Product Release Highlights</h1>` (`h1_in_post_body`, `-15` Accessibility).
  - Next heading jumps to `<h4>Key Customer Outcomes</h4>` (`skipped_heading_level`, `-12` Accessibility).
  - Contains an accidental empty heading `<h2></h2>` (`empty_heading`, `-10` Accessibility).
  - 3 images (all with valid `width="1200" height="675"` and proper lazy-loading so `Performance = 100`):
    1. Image 1: `<img src="..." width="1200" height="675">` (no `alt` attribute -> `missing_alt_attribute`, `-20` Accessibility, fixable + suggestable).
    2. Image 2: `<img src="..." alt="" width="1200" height="675" loading="lazy">` (empty `alt=""`, no decorative ARIA -> `empty_alt_on_content_image`, `-18` Accessibility, fixable + suggestable).
    3. Image 3: `<img src="..." alt="IMG_4821.jpg" width="1200" height="675" loading="lazy">` (filename alt -> `generic_or_filename_alt`, `-12` Accessibility, fixable + suggestable).
  - Clean paragraphs (`< 110` words each), 1 clean HTTPS link with `rel="noopener noreferrer"` (`Editorial = 100`).
  - Includes `<!-- wp:wp-pulse/health-badge {"showPublicly":true} /-->`.
- **Exact Expected Scores (Before Fixes):**
  - `Accessibility`: `100 - (50 [missing-image-alt] + 37 [heading-hierarchy])` = **`13`**
  - `SEO`: `100 - (18 + 30 + 25)` = **`27`**
  - `Performance`: **`100`**
  - `Editorial`: **`100`**
  - **Overall (Before):** `round(0.30*13 + 0.25*27 + 0.20*100 + 0.25*100) = round(55.65)` = **`56` (`At Risk`)** — `9` issues (`2` critical, `7` warning).
- **Expected Scores (After Reviewer Applies Suggested Excerpt + 3 Suggested Image Alts):**
  - `Accessibility`: `63` (`+50`) | `SEO`: `57` (`+30`) | `Performance`: `100` | `Editorial`: `100`
  - **Overall (After):** `round(0.30*63 + 0.25*57 + 20 + 25) = round(78.15)` = **`78` (`Needs Polish`, `+22` points)**!

---

### Demo Post 3 — Performance, Link Hygiene & Readability Showcase (`55 -> 61` After Auto-Fixes)
- **Post Title:** `The Complete Field Guide to Migrating Enterprise Multisite Content Pipelines Without Downtime or Regressions` *(108 chars -> `title_too_long`, `-15` SEO)*
- **Slug:** `enterprise-multisite-migration-guide`
- **Excerpt:** `Migration notes.` *(16 chars -> `excerpt_too_short`, `-12` SEO, fixable + AI/fallback suggestable)*
- **Featured Image:** Seeded `1600×900` attachment *(PASS — keeps SEO moderate so Performance & Editorial defects stand out)*
- **Content Blueprint (~540 words, `65` total non-empty blocks, max nesting depth `7`):**
  - **Readability defects (`readability-structure`, raw `40`, cap `45`):**
    - Zero `<h2>`–`<h6>` subheadings across `~540` words -> `missing_subheadings_long_post` (`-20` Editorial).
    - Two unbroken wall-of-text paragraphs (`~175` words and `~185` words) -> `2 × wall_of_text_paragraph` (`-20` Editorial).
  - **Link hygiene defects (`link-hygiene`, raw `63`, **capped at `55`**):**
    - `<a href="https://developer.wordpress.org/block-editor/" target="_blank">click here</a>` -> `missing_noopener` (`-10`, **one-click auto-fixable**) + `generic_anchor_text` (`-8`).
    - `<a href="http://example.com/legacy-docs" target="_blank">read more</a>` -> `insecure_http_link` (`-12`) + `missing_noopener` (`-10`, **one-click auto-fixable**) + `generic_anchor_text` (`-8`).
    - `<a href="#">Migration checklist PDF</a>` -> `empty_or_placeholder_href` (`-15`).
  - **Performance defects (`block-payload-budget`, raw `71`, cap `100`):**
    - `65` total non-empty blocks (using nested `core/group` containers + granular checklist paragraphs) -> `high_block_count` (`-15` Performance).
    - Nested `core/group` wrapper chain reaching **depth `7`** -> `deep_block_nesting` (`-20` Performance).
    - Image 1 (first image, within first 2 blocks, descriptive `alt`, missing `width`/`height`, hardcoded `loading="lazy"`) -> `image_missing_dimensions` (`-8`) + `first_image_lazy_loaded` (`-6`).
    - Image 2 (below the fold, descriptive `alt`, missing `width`/`height`, hardcoded `loading="eager"`) -> `image_missing_dimensions` (`-8`) + `below_fold_image_not_lazy` (`-6`).
    - 1 `<iframe>` embed (`https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ`, title set, missing `loading="lazy"`) -> `iframe_missing_lazy_loading` (`-8`).
  - All images have descriptive `alt` text and there are no invalid headings, so **`Accessibility = 100`**.
  - Includes `<!-- wp:wp-pulse/health-badge {"showPublicly":true} /-->`.
- **Exact Expected Scores (Before Fixes):**
  - `Accessibility`: **`100`**
  - `SEO`: `100 - (15 + 12)` = **`73`**
  - `Performance`: `100 - (15 + 20 + 36)` = **`29`**
  - `Editorial`: `100 - (55 [capped from 63] + 40)` = **`5`**
  - **Overall (Before):** `round(0.30*100 + 0.25*73 + 0.20*29 + 0.25*5) = round(55.30)` = **`55` (`At Risk`)** — `18` issues (`0` critical, `9` warning, `9` info).
- **Expected Scores (After Reviewer Clicks One-Click `add_link_noopener` ×2 + Excerpt Fix):**
  - `link-hygiene` raw drops `63 -> 43` (releasing cap by `12` pts -> `Editorial` rises `5 -> 17`).
  - `SEO` rises `73 -> 85`.
  - **Overall (After):** `round(30 + 21.25 + 5.8 + 4.25) = round(61.30)` = **`61` (`At Risk`, `+6` points)** with remaining structural/performance guidance clearly surfaced.

---

## 7. Mandatory QA & PHPUnit Verification Cases

Backend and QA test suites MUST cover these deterministic edge cases:

1. **Decorative vs. Linked Images:**
   - `<img src="x.png" alt="" role="presentation">` -> `0` issues.
   - `<a href="/about"><img src="x.png" alt=""></a>` -> `empty_alt_in_linked_image` (`critical`, `-20`).
   - `<img src="x.png" alt="Screenshot_20260412.png">` -> `generic_or_filename_alt` (`warning`, `-12`).
2. **Heading Outline Edge Cases:**
   - `<h2>A</h2><h3>B</h3><h2>C</h2>` -> `0` issues (stepping back up `H3 -> H2` is valid).
   - Opening `<h3>Sub</h3>` without a preceding `<h2>` -> `skipped_heading_level` (implicit `H1 -> H3`).
   - Escaped `<h1>Example</h1>` inside `core/code` (`&lt;h1&gt;`) -> `0` issues.
3. **Multibyte Title & Excerpt Boundaries:**
   - Exact boundaries: `25`-char title = PASS; `24`-char = `title_too_short`; `65`-char = PASS; `66`-char = `title_too_long`.
   - Exact boundaries: `110`-char excerpt = PASS; `109`-char = `excerpt_too_short`; `160`-char = PASS; `161`-char = `excerpt_too_long`.
   - UTF-8 multibyte strings (e.g., em-dashes `—`, accented characters) counted via `mb_strlen(..., 'UTF-8')`.
4. **Link Hygiene Nuances:**
   - `rel="noopener noreferrer"` passes `missing_noopener`; `rel="external"` fails.
   - `<a href="https://example.com" aria-label="Read the full security whitepaper">Read more</a>` passes `generic_anchor_text`.
   - `<a href="http://localhost:8888/test">Local preview</a>` passes `insecure_http_link`.
5. **LCP & Core Web Vitals Accuracy:**
   - First image (`$imageIndex === 1`) without `loading="lazy"` -> `0` lazy-load issues (protects LCP).
   - First image (`$imageIndex === 1`, block `0`) with `loading="lazy"` -> `first_image_lazy_loaded` (`info`, `-6`).
   - Native WordPress below-the-fold `<img class="wp-image-42" width="1200" height="800">` without explicit `loading` -> `0` issues (WP Core handles lazy-loading automatically).
6. **Penalty Capping Determinism:**
   - Post with `10` images missing `alt` attributes -> `missing-image-alt` capped at `60` (`Accessibility = 40`, `Overall = 82`, never `0`).
   - Empty new post (no title, no excerpt, no featured image, no body) -> `Accessibility = 100, SEO = 10, Performance = 100, Editorial = 100, Overall = 78`.
