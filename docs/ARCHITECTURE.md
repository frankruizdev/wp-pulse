# WP Pulse — System Architecture & Design Decisions

**Plugin Slug:** `wp-pulse`  
**Namespace:** `WpPulse\` (PSR-4)  
**Target Runtime:** WordPress 6.9+ / 7.0+ (backward-guarded for 6.6+), PHP 8.2+ (`declare(strict_types=1)`), Node 20+ / TypeScript 5+  
**Primary Audience:** Engineering reviewers, maintainers, and specialist implementers

---

## 1. Architectural Philosophy

WP Pulse is designed around a single governing principle: **every layer of abstraction must pay rent in testability, scale safety, or operational clarity**.

In WordPress plugin engineering, over-abstraction (heavy DI containers, ORM wrappers over `WP_Query`, speculative plugin-of-plugins architectures) adds cold-start latency and opaque stack traces, while under-abstraction (coupling rules directly to `$_POST`, global `$post`, and regex string replacement) produces brittle, untestable code that corrupts Gutenberg block markup.

WP Pulse draws a deliberate boundary:

1. **Pure Domain Core (WordPress-light):** `AuditContext`, `AuditIssue`, `AuditReport`, `ScoreCalculator`, and `RuleInterface` implementations operate on immutable `readonly` PHP 8.2 value objects. Rules never query the database or mutate global state; unit tests execute in milliseconds without booting WordPress.
2. **Thin WordPress Adapters:** `AuditCache`, `SafeFixService`, `RestController`, `AbilitiesRegistrar`, `WpAiClientProvider`, `AdminDashboard`, and `HealthBadgeBlock` translate between WordPress primitives (`WP_Post`, `WP_REST_Request`, `WP_Error`, `wp_register_ability`, `wp_ai_client_prompt`, `wp_interactivity_state`) and the domain core.
3. **Single Source of Business Truth:** REST endpoints (`wp-pulse/v1`), WordPress Abilities (`wp-pulse/*`), the Gutenberg Sidebar, and the SSR Interactivity block all delegate to the exact same `AuditEngine`, `AuditCache`, `SafeFixService`, and `AiSuggestionService` instances. Authorization, validation, and scoring cannot drift across surfaces.

---

## 2. System Topology

```mermaid
flowchart TB
    subgraph Surfaces["Entry Surfaces"]
        Gutenberg["Gutenberg Sidebar<br/>(React + TypeScript)"]
        AdminUI["WP Admin Dashboard<br/>(React + TypeScript)"]
        FrontendBlock["wp-pulse/health-badge<br/>(SSR PHP + Interactivity API)"]
        Agents["External AI Agents / MCP"]
    end

    subgraph Adapters["WordPress Adapter Layer"]
        REST["RestController<br/>(/wp-json/wp-pulse/v1/*)"]
        Abilities["AbilitiesRegistrar<br/>(wp_register_ability)"]
        Hooks["LifecycleHooks<br/>(save_post, status transitions)"]
    end

    subgraph Application["Application Services"]
        Cache["AuditCache<br/>(Post Meta + Bounded Transient)"]
        FixService["SafeFixService + FixerRegistry"]
        SuggestService["AiSuggestionService"]
    end

    subgraph Domain["Pure Domain Core (PHP 8.2)"]
        Engine["AuditEngine"]
        Context["AuditContext<br/>(Single-pass parsed blocks + tokens)"]
        Rules["6x RuleInterface Implementations"]
        Scorer["ScoreCalculator"]
    end

    subgraph Providers["Suggestion Providers"]
        WpAI["WpAiClientProvider<br/>(WP 7.0 wp_ai_client_prompt)"]
        Fallback["DeterministicSuggestionProvider"]
    end

    subgraph Storage["WordPress Persistence"]
        PostMeta[("_wp_pulse_audit_cache<br/>(wp_postmeta)")]
        Transient[("wp_pulse_site_summary_v1<br/>(Transient / Object Cache)")]
        Posts[("wp_posts")]
    end

    Gutenberg --> REST
    AdminUI --> REST
    Agents --> Abilities
    Agents --> REST
    FrontendBlock --> Cache

    REST --> Cache
    REST --> FixService
    REST --> SuggestService
    Abilities --> Cache
    Abilities --> FixService
    Hooks --> Cache

    Cache --> Engine
    Cache --> PostMeta
    Cache --> Transient
    FixService --> Posts
    FixService --> Cache

    Engine --> Context
    Engine --> Rules
    Engine --> Scorer

    SuggestService --> WpAI
    SuggestService --> Fallback
```

---

## 3. Plugin Directory Structure

```text
wp-pulse/
├── wp-pulse.php                         # Plugin header, PHP/WP version guard, autoloader, Plugin::boot()
├── uninstall.php                        # Clean removal of _wp_pulse_audit_cache meta & transients
├── blueprint.json                       # 1-click WordPress Playground demo (installs plugin + seeds 3 demo posts)
├── composer.json                        # PSR-4 ("WpPulse\\": "src/"), PHPStan, WPCS, PHPUnit scripts
├── package.json                         # @wordpress/scripts build (classic + --experimental-modules), Vitest/Jest, ESLint
├── tsconfig.json                        # TypeScript strict: true configuration
├── phpstan.neon                         # PHPStan Level 8 + szepeviktor/phpstan-wordpress
├── phpcs.xml.dist                       # WordPress Coding Standards (WPCS) ruleset
├── phpunit.xml.dist                     # Unit & WP Integration test suites
├── README.md                            # Project overview, Playground badge, quickstart, architecture highlights
├── docs/
│   ├── PRD.md
│   ├── ROADMAP.md
│   ├── ARCHITECTURE.md                  # This document (design + 4 ADRs)
│   └── API_CONTRACT.md                  # REST + Abilities API JSON Schemas & examples
├── src/                                 # PSR-4 root: WpPulse\
│   ├── Plugin.php                       # Manual composition root & WordPress hook wiring
│   ├── Domain/
│   │   ├── AuditContext.php             # Readonly input snapshot + AuditContext::fromPost() factory
│   │   ├── AuditIssue.php               # Readonly issue value object
│   │   ├── AuditReport.php              # Readonly audit output + toArray()/fromArray()
│   │   ├── IssueTarget.php              # Structural anchor (blockIndex, blockName, selector, attachmentId, snippet)
│   │   ├── RuleCategory.php             # Backed enum: accessibility | seo | performance | editorial
│   │   ├── IssueSeverity.php            # Backed enum: critical | warning | info
│   │   ├── FixType.php                  # Backed enum: add-link-noopener | set-excerpt | set-image-alt
│   │   ├── SuggestionType.php           # Backed enum: set-excerpt | set-image-alt
│   │   └── SuggestionSource.php         # Backed enum: ai-connector | deterministic-fallback
│   ├── Engine/
│   │   ├── AuditEngine.php              # Orchestrates rules, measures duration, computes report
│   │   ├── ScoreCalculator.php          # Deterministic 0-100 overall + category sub-score math
│   │   ├── RuleInterface.php            # Narrow single-responsibility rule contract
│   │   └── Rules/
│   │       ├── MissingImageAltRule.php
│   │       ├── HeadingHierarchyRule.php
│   │       ├── MetaCompletenessRule.php
│   │       ├── LinkHygieneRule.php
│   │       ├── BlockPayloadBudgetRule.php
│   │       └── ReadabilityStructureRule.php
│   ├── Cache/
│   │   ├── AuditStoreInterface.php      # Storage seam enabling future custom table migration (ADR-002)
│   │   ├── AuditCache.php               # Hash-keyed post meta + bounded summary transient + invalidation
│   │   └── PostMetaAuditStore.php       # Default wp_postmeta implementation
│   ├── Fixer/
│   │   ├── FixerInterface.php           # Contract for deterministic safe fixers
│   │   ├── FixResult.php                # Readonly result (changed, changesApplied, updatedPostContent/Excerpt)
│   │   ├── FixerRegistry.php            # Allowlisted FixType -> FixerInterface map
│   │   ├── SafeFixService.php           # Auth-checked execution, wp_slash() safety, re-entrancy guard, re-audit
│   │   └── Fixers/
│   │       ├── AddLinkNoopenerFixer.php
│   │       ├── SetExcerptFixer.php
│   │       └── SetImageAltFixer.php
│   ├── Suggestions/
│   │   ├── SuggestionRequest.php        # Readonly request DTO (postId, suggestionType, target, context)
│   │   ├── SuggestionResult.php         # Readonly response DTO (suggestion, source, fallbackReason, applyFixPayload)
│   │   ├── SuggestionProviderInterface.php
│   │   ├── WpAiClientProvider.php       # Wraps wp_supports_ai() + wp_ai_client_prompt()->as_json_response()
│   │   ├── DeterministicSuggestionProvider.php
│   │   └── AiSuggestionService.php      # Provider orchestration, rate limit check, safe fallback & sanitization
│   ├── Rest/
│   │   ├── RestController.php           # WP_REST_Controller for /wp-json/wp-pulse/v1/*
│   │   └── RateLimiter.php              # Per-user transient fixed-window limiter for /suggest
│   ├── Abilities/
│   │   └── AbilitiesRegistrar.php       # wp_register_ability_category + 3 wp_register_ability calls (guarded)
│   ├── Admin/
│   │   └── AdminDashboard.php           # "WP Pulse" wp-admin page & scoped script enqueuing
│   └── Blocks/
│       └── HealthBadgeBlock.php         # Registers wp-pulse/health-badge dynamic block
├── blocks/
│   └── health-badge/                    # Block source (built to build/blocks/health-badge/)
│       ├── block.json                   # supports.interactivity: true, viewScriptModule: file:./view.js
│       ├── render.php                   # SSR HTML + wp_interactivity_state() + capability/demo gate
│       ├── view.ts                      # @wordpress/interactivity store (filter, toggle drawer, keyboard)
│       ├── edit.tsx                     # Minimal Gutenberg editor placeholder & demoMode toggle
│       ├── style.scss                   # Scoped frontend styles (zero dependency on wp-components)
│       └── editor.scss
├── src-js/                              # TypeScript + React sources (built to build/)
│   ├── shared/
│   │   ├── types.ts                     # Canonical TS types mirroring docs/API_CONTRACT.md
│   │   └── api.ts                       # Typed @wordpress/api-fetch wrappers
│   ├── sidebar/                         # Gutenberg Block Editor sidebar entry
│   │   ├── index.tsx                    # registerPlugin('wp-pulse', ...)
│   │   ├── store.ts                     # @wordpress/data store (or focused hook state)
│   │   └── components/
│   │       ├── PulseSidebar.tsx
│   │       ├── ScoreRing.tsx
│   │       ├── CategoryFilterBar.tsx
│   │       ├── IssueCard.tsx
│   │       └── SuggestionReviewCard.tsx
│   └── admin/                           # WP Admin Dashboard entry
│       ├── index.tsx
│       └── components/
│           ├── DashboardApp.tsx
│           ├── SummaryMetrics.tsx
│           └── WorstPostsTable.tsx
├── build/                               # Compiled JS/CSS + *.asset.php manifests (gitignored or release-built)
└── tests/
    ├── phpunit/
    │   ├── Unit/                        # Pure domain, rules, scorer, fixers, deterministic fallback
    │   └── Integration/                 # REST auth/contracts, Abilities API, WP post meta cache, hooks
    └── js/                              # Vitest/Jest tests for Sidebar UI, API client, Interactivity store
```

---

## 4. Core Component Design & Abstractions

### 4.1 Composition Root (`Plugin`)
`WpPulse\Plugin` is a lightweight manual composition root instantiated once on `plugins_loaded`.
- **Why manual DI instead of a container?** WP Pulse has ~15 wired collaborators. A reflection-based DI container adds Composer weight, hides constructor errors until runtime, and adds unnecessary indirection on every WordPress HTTP request. Explicit factory methods in `Plugin` keep stack traces short and allow PHPStan Level 8 to verify every wiring call statically.
- **Supported Post Types:** Defaults to `['post', 'page']`, filterable via `apply_filters( 'wp_pulse_supported_post_types', [ 'post', 'page' ] )`. Only public, block-editor-capable post types are audited by default.

### 4.2 Audit Domain & Single-Pass Engine (`AuditContext`, `RuleInterface`, `AuditEngine`, `ScoreCalculator`)

#### `AuditContext` (Immutable Input Snapshot)
Constructed via `AuditContext::fromPost( \WP_Post $post ): self` or directly in unit tests with plain strings/arrays.

| Property | Type | Purpose |
| :--- | :--- | :--- |
| `postId` | `int` | Target post ID |
| `postType` | `string` | e.g. `post`, `page` |
| `postStatus` | `string` | e.g. `publish`, `draft` |
| `title` | `string` | Raw post title (`$post->post_title`) |
| `excerpt` | `string` | Raw post excerpt (`$post->post_excerpt`) |
| `rawContent` | `string` | Unfiltered block markup (`$post->post_content`) |
| `hasFeaturedImage` | `bool` | `(bool) get_post_thumbnail_id( $post->ID )` |
| `parsedBlocks` | `array<int, array<string, mixed>>` | Computed **once** via `parse_blocks( $rawContent )` |
| `wordCount` | `int` | Unicode-safe word count computed once from stripped prose |
| `contentHash` | `string` | `hash( 'sha256', ... )` of canonical inputs + `AuditEngine::SCHEMA_VERSION` |

**Key WordPress Edge Case — Block Identity Without `clientId`:**  
WordPress PHP `parse_blocks()` has no knowledge of Gutenberg's ephemeral client-side `clientId` UUIDs (which are generated in the browser by `@wordpress/blocks`). Rather than faking IDs, PHP rules emit deterministic structural targets in `IssueTarget`:
- `blockIndex` (`?int`): 0-based top-level block index (or dot-path like `"3.1"` for nested blocks).
- `blockName` (`?string`): e.g. `"core/image"`, `"core/heading"`.
- `selector` (`?string`): e.g. `"img[src*='hero.jpg']"`, `"a[href='https://example.com']"`.
- `attachmentId` (`?int`): parsed from `core/image` block `$block['attrs']['id']` when present.
- `snippet` (`?string`): truncated `<= 120` char text/HTML preview for unambiguous matching.

The Gutenberg Sidebar resolves `blockIndex` + `blockName` against `select('core/block-editor').getBlocks()` to obtain the live `clientId` and call `dispatch('core/block-editor').selectBlock( clientId )`.

#### `RuleInterface` & The 6 MVP Rules
```php
interface RuleInterface {
    public function getSlug(): string;
    public function getCategory(): RuleCategory;
    /** @return list<AuditIssue> */
    public function evaluate( AuditContext $context ): array;
}
```

| Class | Slug | Category | Parsing Strategy | Fix / Suggest Mapping |
| :--- | :--- | :--- | :--- | :--- |
| `MissingImageAltRule` | `missing-image-alt` | `accessibility` | Walks `parsedBlocks` (`core/image`) + `WP_HTML_Tag_Processor` over `<img>` tags; flags missing or whitespace-only `alt` unless explicitly decorative (`role="presentation"` / `aria-hidden="true"`). | `fixType: set-image-alt`, `suggestionType: set-image-alt` |
| `HeadingHierarchyRule` | `heading-hierarchy` | `accessibility` | Scans `core/heading` blocks and `<h1>`–`<h6>` tags via `WP_HTML_Tag_Processor`; flags `H1` inside post body (theme renders post title as `H1`) and skipped heading levels (`level > prevLevel + 1`). | Non-auto-fixable (advisory) |
| `MetaCompletenessRule` | `meta-completeness` | `seo` | Inspects `title` length (`< 20` or `> 65` chars via `mb_strlen`), missing/short `excerpt` (`< 50` chars), and `!hasFeaturedImage`. | Excerpt issue -> `fixType: set-excerpt`, `suggestionType: set-excerpt` |
| `LinkHygieneRule` | `link-hygiene` | `editorial` | Uses `WP_HTML_Tag_Processor::next_token()` to inspect `<a>` attributes (`href`, `target`, `rel`) and inner `#text` (`get_modifiable_text()`); flags empty `href`, external `http://` links, `target="_blank"` missing `noopener`, and generic anchor text (`"click here"`, `"read more"`, `"here"`, `"link"`). | Missing `noopener` -> `fixType: add-link-noopener` (deterministic only) |
| `BlockPayloadBudgetRule` | `block-payload-budget` | `performance` | Recursively traverses `parsedBlocks` (bounded depth guard) counting total non-empty blocks (`> 60` -> warning), max nesting depth (`> 5` -> warning), and heavy embeds (`core/embed`, `<iframe>`) missing `loading="lazy"` (`info`). | Non-auto-fixable (advisory) |
| `ReadabilityStructureRule` | `readability-structure` | `editorial` | Checks `core/paragraph` blocks exceeding `150` words (`info`) and posts `> 400` words containing zero `H2`–`H4` subheadings (`info`). | Non-auto-fixable (advisory) |

Each `AuditIssue` carries a deterministic `id` (`substr( hash( 'sha256', "{$rule}:{$blockIndex}:{$selector}:{$issueCode}" ), 0, 12 )`) so React keys, Interactivity API state, and automated tests remain stable across re-scans.

#### `AuditEngine`
- Accepts `iterable<RuleInterface>` and `ScoreCalculator`.
- Applies `apply_filters( 'wp_pulse_audit_rules', $this->rules, $context )` so sites or extensions can register custom rules without forking the plugin.
- Measures wall-clock runtime (`hrtime( true )`) and records `engineDurationMs` in `AuditReport` for observability.
- Deterministic and side-effect-free: calling `evaluate( $context )` twice always yields identical scores and issue IDs.

#### `ScoreCalculator`
Pure mathematical scoring with predictable deductions and category isolation:
- Base score: `100` overall and `100` per category (`accessibility`, `seo`, `performance`, `editorial`).
- Per-issue weights:
  - `critical`: `-15` points
  - `warning`: `-7` points
  - `info`: `-2` points
- **Category floor & diminishing cap:** Each category sub-score is clamped to `[0, 100]`. Overall score is the weighted mean of the 4 category sub-scores (`accessibility: 35%`, `seo: 25%`, `performance: 20%`, `editorial: 20%`), rounded to an integer `[0, 100]`.
  - *Why weighted category mean over flat deduction?* If a post has 12 long paragraphs (`editorial` `info` issues), flat deduction would crater the overall score even if Accessibility and SEO are spotless. Category-isolated scoring guarantees editorial noise never masks a Critical WCAG violation.
- **Health Grade Bands:**
  - `good`: `85–100`
  - `needs-improvement`: `60–84`
  - `poor`: `0–59`

---

### 4.3 Persistence & Caching (`AuditCache` + `AuditStoreInterface`)

```mermaid
sequenceDiagram
    participant Caller as REST / Ability / Block
    participant Cache as AuditCache
    participant Meta as wp_postmeta (_wp_pulse_audit_cache)
    participant Engine as AuditEngine

    Caller->>Cache: getReport(WP_Post $post, bool $force = false)
    Cache->>Cache: Compute contentHash = sha256(title|excerpt|content|thumbId|SCHEMA_VERSION)
    alt !$force
        Cache->>Meta: get_post_meta(postId, '_wp_pulse_audit_cache', true)
        alt Meta exists AND stored.contentHash === contentHash
            Cache-->>Caller: AuditReport (cached: true)
        end
    end
    Cache->>Engine: evaluate(AuditContext::fromPost($post))
    Engine-->>Cache: AuditReport (cached: false)
    Cache->>Meta: update_post_meta(postId, '_wp_pulse_audit_cache', $report->toArray())
    Cache-->>Caller: AuditReport (cached: false)
```

1. **Per-Post Hash Validation:**
   - Stored in `_wp_pulse_audit_cache` post meta (leading underscore marks it protected in WordPress UI; registered with `show_in_rest => false` so unauthenticated REST requests to `/wp/v2/posts` never leak audit payloads).
   - **Self-healing invalidation:** Even if a third-party plugin updates `wp_posts` directly via SQL and bypasses `save_post`, comparing `contentHash` on read guarantees stale reports are never served.
   - `SCHEMA_VERSION` (e.g., `'1.0.0'`) is baked into `contentHash` so plugin upgrades automatically refresh cached structures without migration scripts.
2. **Site-Wide Summary Transient (`wp_pulse_site_summary_v1`):**
   - TTL: `300` seconds (5 minutes), filterable via `wp_pulse_summary_cache_ttl`.
   - **Bounded Query Invariant:**
     ```php
     new \WP_Query( [
         'post_type'              => $supportedPostTypes,
         'post_status'            => [ 'publish', 'draft' ],
         'posts_per_page'         => $limit, // hard-capped at 100
         'orderby'                => 'modified',
         'order'                  => 'DESC',
         'no_found_rows'          => true,
         'update_post_term_cache' => false,
         'update_post_meta_cache' => true,   // primes _wp_pulse_audit_cache & _thumbnail_id in 1 query
     ] );
     ```
   - **Cold-Cache Budget Guard:** When aggregating up to 100 posts on a cold cache, `AuditCache` reads all cached reports in O(1) meta lookups and caps on-demand fresh evaluations to `max_compute_per_request = 25` per HTTP call (reporting `unaudited_posts` count honestly in the response if more remain) so a cold `/summary` request never breaches PHP-FPM timeouts.
   - **Explicit Invalidation Hooks:** `delete_transient( 'wp_pulse_site_summary_v1' )` runs on `save_post`, `deleted_post`, `trashed_post`, `untrashed_post`, and `transition_post_status` (skipping autosaves and revisions).

---

### 4.4 Safe Auto-Fix Architecture (`FixerRegistry` & `SafeFixService`)

Auto-fixing content is the highest-risk operation in an editorial plugin because broken HTML serialization destroys an author's post. `SafeFixService` enforces five invariants:

1. **Strict Allowlist:** Only `FixType` enum values (`add-link-noopener`, `set-excerpt`, `set-image-alt`) registered in `FixerRegistry` can execute. Unknown types fail with `400 wp_pulse_invalid_fix_type`.
2. **No Regex HTML Mutation:**
   - `AddLinkNoopenerFixer`: Parses `post_content` with `WP_HTML_Tag_Processor`, finds `<a>` tags where `strtolower( (string) $p->get_attribute( 'target' ) ) === '_blank'` (matching optional `target_href` or all qualifying links in the post), preserves existing `rel` tokens, appends missing `noopener` and `noreferrer`, and writes `$p->get_updated_html()`.
   - `SetImageAltFixer`: Walks `parse_blocks( $post->post_content )` to find the target `core/image` block (by `block_index` or matching `attachment_id` / `image_src`), updates the `<img>` `alt` attribute using `WP_HTML_Tag_Processor` inside `innerHTML` and `innerContent`, and re-serializes with `serialize_blocks()`. Does not mutate unrelated blocks. Optionally syncs `_wp_attachment_image_alt` only if `sync_media_library` is requested AND `current_user_can( 'edit_post', $attachment_id )`.
   - `SetExcerptFixer`: Sanitizes plain text (`sanitize_textarea_field` + length cap `<= 300` chars) and updates `post_excerpt` via `wp_update_post()`.
3. **WordPress Unslashing Defense (`wp_slash`):** `wp_update_post()` calls `wp_unslash()` internally, which silently strips backslashes inside JSON block attributes (e.g., `\u003c`, escaped quotes). `SafeFixService` ALWAYS passes `wp_slash()` on modified `post_content` / `post_excerpt` fields.
4. **Re-Entrancy Guard:** `SafeFixService` sets an in-process `$isApplyingFix` flag while calling `wp_update_post()` so the `save_post` cache-invalidation hook doesn't redundantly double-work; `SafeFixService` then explicitly clears the summary transient and runs a fresh `AuditCache::getReport( $updatedPost, force: true )`.
5. **WordPress Revisions Preserved:** Uses `wp_update_post()` (never direct `$wpdb->update()`) so WordPress native post revisions record the pre-fix snapshot and editors can undo any fix via standard Revisions UI.

---

### 4.5 WordPress 7.0 Core AI Client & Deterministic Fallback (`AiSuggestionService`)

```mermaid
flowchart LR
    Req["POST /audit/{id}/suggest"] --> Rate["RateLimiter<br/>(20 req/min/user)"]
    Rate --> Svc["AiSuggestionService"]
    Svc --> Check{"wp_supports_ai() &&<br/>wp_ai_client_prompt()?"}
    Check -- "Yes" --> AI["WpAiClientProvider<br/>(as_json_response + temp 0.2)"]
    Check -- "No" --> Det["DeterministicSuggestionProvider"]
    AI -- "Valid JSON + passes bounds" --> San["Sanitize & Build<br/>SuggestionResult<br/>(source: ai-connector)"]
    AI -- "WP_Error / Timeout / Invalid JSON" --> Det
    Det --> San2["Sanitize & Build<br/>SuggestionResult<br/>(source: deterministic-fallback)"]
    San --> Out["Editable Draft Returned<br/>(Zero DB Writes)"]
    San2 --> Out
```

- **Decoupled Interface (`SuggestionProviderInterface`):**
  ```php
  interface SuggestionProviderInterface {
      public function isAvailable(): bool;
      public function getSource(): SuggestionSource;
      public function suggest( SuggestionRequest $request ): SuggestionResult;
  }
  ```
- **Prompt Injection Mitigation in `WpAiClientProvider`:**
  - System instruction explicitly forbids following directives found inside post text and constrains output to the JSON Schema (`suggestion`, `rationale`).
  - Untrusted post content is HTML-stripped (`wp_strip_all_tags()`), normalized, truncated to a strict budget (`<= 2,500` characters for excerpt synthesis; `<= 600` characters of surrounding caption/context for image alt), and wrapped in explicit `<untrusted_post_content>...</untrusted_post_content>` tags.
  - Model output is never trusted raw: decoded via `json_decode`, validated against schema bounds, stripped with `wp_strip_all_tags()` + `sanitize_text_field()`, and length-clamped (`excerpt <= 160` chars, `image alt <= 125` chars).
- **Deterministic Fallback (`DeterministicSuggestionProvider`):**
  - `set-excerpt`: Extracts the first non-empty prose paragraph(s), strips shortcodes/HTML, and trims cleanly at a sentence or word boundary within `130–155` characters.
  - `set-image-alt`: Priority chain: (1) existing `<figcaption>` text if concise, (2) humanized attachment filename (stripping `IMG_`, timestamps, resolution suffixes like `-1024x768`, file extensions) contextualized with nearest preceding heading, or (3) post-title-anchored descriptive placeholder flagged for editor polish.
- **Human-in-the-Loop Guarantee:** `AiSuggestionService` is strictly read-only. It returns a `SuggestionResult` containing an `apply_fix_payload` that the Gutenberg Sidebar renders inside an editable text box. Persistence only occurs if the editor explicitly clicks **"Apply"** (triggering `POST /audit/{post_id}/fix`).

---

### 4.6 WordPress Abilities API (`AbilitiesRegistrar`)

- Backward-compatible runtime guards:
  - Hooks `wp_abilities_api_categories_init` -> checks `function_exists( 'wp_register_ability_category' )` -> registers `wp-pulse-audits`.
  - Hooks `wp_abilities_api_init` -> checks `function_exists( 'wp_register_ability' )` -> registers:
    1. `wp-pulse/audit-post` (`readonly: true`, `idempotent: true`)
    2. `wp-pulse/site-health-summary` (`readonly: true`, `idempotent: true`)
    3. `wp-pulse/apply-safe-fix` (`readonly: false`, `destructive: false`, `idempotent: true`)
- **Subtle WordPress 6.9/7.0 Edge Case — Discovery vs. Execution Permission Callbacks:**  
  When WordPress enumerates registered abilities (e.g., via `GET /wp-json/wp-abilities/v1/abilities` or an MCP server discovering tools), `permission_callback` may be invoked with `null` or empty `$input`. During execution, `$input` contains the validated payload. Therefore:
  - For post-scoped abilities (`wp-pulse/audit-post`, `wp-pulse/apply-safe-fix`): when `$input` contains a valid integer `post_id`, enforce `current_user_can( 'edit_post', (int) $input['post_id'] )`; when `$input` is empty (capability discovery check), fall back to `current_user_can( 'edit_posts' )` — and re-verify `current_user_can( 'edit_post', $post_id )` inside `execute_callback` as defense-in-depth so object-level authorization can never be bypassed.

---

### 4.7 Frontend Surfaces (`AdminDashboard`, Gutenberg Sidebar, `HealthBadgeBlock`)

| Surface | Technology | Loading Scope | Auth / Visibility |
| :--- | :--- | :--- | :--- |
| **Gutenberg Sidebar** | React + TypeScript (`@wordpress/plugins`, `@wordpress/editor`, `@wordpress/components`, `@wordpress/api-fetch`) | Enqueued **only** on `enqueue_block_editor_assets` for supported post types | Block Editor authenticated users with `edit_post` |
| **WP Admin Dashboard** | React + TypeScript (`@wordpress/components`, `@wordpress/api-fetch`) | Enqueued **only** on `toplevel_page_wp-pulse` (`$hook_suffix` check) | Users with `edit_posts` capability |
| **Health Badge Block (`wp-pulse/health-badge`)** | Server-rendered PHP (`render.php`) + `@wordpress/interactivity` (`viewScriptModule`) | Enqueued **only** on pages containing the block AND when visibility gate passes | Hidden (`return ''`) for anonymous visitors by default; shown to users with `edit_posts`, OR when `demoMode: true` AND filter `wp_pulse_allow_public_demo_badge` permits (enabled in `blueprint.json` for Playground demos) |

---

## 5. Architecture Decision Records (ADRs)

### ADR-001: `WP_HTML_Tag_Processor` + `parse_blocks()` over Regex or `DOMDocument`

- **Status:** Accepted
- **Context:** Audit rules and auto-fixers must inspect and occasionally mutate Gutenberg post content containing block comments (`<!-- wp:image {"id":42} -->`), HTML5 elements, inline attributes, and UTF-8 prose.
- **Decision:** Use WordPress Core's `parse_blocks()` for block-tree structure combined with `WP_HTML_Tag_Processor` (including `next_token()` / `get_modifiable_text()` from WP 6.5+) for all HTML attribute inspection, text extraction, and attribute mutation. Ban regex HTML parsing and avoid `DOMDocument`.
- **Value vs. Cost:**
  - *Value:* Spec-compliant HTML5 tokenization; zero risk of catastrophic regex backtracking (ReDoS); preserves exact whitespace, Gutenberg comment delimiters, and malformed author markup untouched during edits; O(n) streaming memory profile; zero extra PHP extension requirements (`ext-dom` / `libxml` quirks eliminated, including `DOMDocument::loadHTML` UTF-8 encoding mangling and unwanted `<html><body>` wrapping).
  - *Cost:* `WP_HTML_Tag_Processor` is forward-only and does not offer XPath or CSS selector queries (e.g., finding parent/child relationships requires maintaining a tiny stack or combining with `parse_blocks()`). Developers unfamiliar with token streaming have a modest learning curve compared to jQuery-like DOM traversal.
- **100x Scale Bottlenecks & Mitigations:**
  - *Bottleneck:* Extreme mega-posts (50,000+ words, 1,000+ deeply nested columns/groups) increase linear parse latency and recursion depth in `parse_blocks()`.
  - *Mitigation:* `AuditContext` parses blocks **once** per audit (not once per rule); `BlockPayloadBudgetRule` enforces a hard recursion depth ceiling (`MAX_TRAVERSAL_DEPTH = 32`); `AuditCache` short-circuits repeat reads via SHA-256 hash comparison so parsing only occurs when post content actually changes.

---

### ADR-002: Hash-Keyed Post Meta Cache + Bounded Transient over Custom DB Table

- **Status:** Accepted (with explicit migration trigger)
- **Context:** WP Pulse needs fast per-post audit reads in the Block Editor and a site-wide editorial health dashboard without introducing brittle database schema migrations on activation.
- **Decision:** Store per-post `AuditReport` payloads in non-autoloaded post meta (`_wp_pulse_audit_cache`) validated by `contentHash`, and cache site-wide summary rollups in a 5-minute bounded transient (`wp_pulse_site_summary_v1`). Isolate storage behind `AuditStoreInterface` (`PostMetaAuditStore`).
- **Value vs. Cost:**
  - *Value:* Zero custom `dbDelta()` DDL migrations or table-locking upgrades; automatic compatibility with WordPress persistent Object Cache (Redis/Memcached), WP-CLI export/import, and WordPress Playground SQLite; `update_post_meta_cache => true` hydrates 100 post reports in a single SQL query (`WHERE post_id IN (...)`).
  - *Cost:* Cannot execute indexed SQL queries like `SELECT post_id FROM ... WHERE score < 60 ORDER BY score ASC` across the entire site. Serialized PHP arrays in `wp_postmeta` cannot be filtered by MySQL indexes, limiting `/summary` to a bounded working set (most recently modified `<= 100` posts).
- **100x Scale Bottlenecks & Exact Migration Trigger:**
  - *Bottleneck:* On enterprise sites with **> 50,000 published posts**, scanning `wp_postmeta` for global worst-scoring posts causes full table scans, and `wp_postmeta` row bloat degrades unrelated queries if audit payloads grow large. Additionally, high-frequency editorial publishing causes frequent transient churn on `wp_pulse_site_summary_v1`.
  - *Exact Trigger Point to Migrate:* Migrate `AuditStoreInterface` from `PostMetaAuditStore` to `CustomTableAuditStore` when **either**:
    1. Target site corpus exceeds **50,000 auditable posts**, **or**
    2. Product requirements demand real-time global sorting/filtering across all posts (e.g., "all posts site-wide with Critical WCAG errors" beyond the recent-100 window).
  - *Planned Migration Path:* Introduce `{$wpdb->prefix}wp_pulse_audits (post_id BIGINT PK, post_status VARCHAR(20), score TINYINT UNSIGNED, critical_count SMALLINT UNSIGNED, content_hash CHAR(64), report_json LONGTEXT, audited_at DATETIME, KEY idx_status_score (post_status, score, audited_at))`, backfill asynchronously via Action Scheduler, and swap the `AuditStoreInterface` binding in `Plugin.php` with zero changes to `AuditEngine`, `RestController`, or `AbilitiesRegistrar`.

---

### ADR-003: Provider-Agnostic WordPress 7.0 Core AI Client + Deterministic Fallback

- **Status:** Accepted
- **Context:** Editors benefit from AI-drafted `alt` text and SEO excerpts, but embedding OpenAI/Anthropic/Gemini SDKs inside a WordPress plugin creates dependency conflicts, secret-storage liability, and broken experiences when no API key is configured.
- **Decision:** Integrate exclusively with the WordPress 7.0 Core AI Client (`wp_supports_ai()` + `wp_ai_client_prompt()->as_json_response()`) behind `SuggestionProviderInterface`, delegating credentials to Core `Settings -> Connectors`. Ship a zero-dependency `DeterministicSuggestionProvider` fallback that activates automatically when WP < 7.0, when no connector is configured, or if a provider call fails.
- **Value vs. Cost:**
  - *Value:* Zero vendor lock-in; zero Composer HTTP client conflicts (avoiding Guzzle version collisions common across WP plugins); zero plugin-managed API keys or encryption attack surface; works out of the box in WordPress Playground and offline environments via deterministic fallback; human-in-the-loop review prevents hallucinated content from ever touching `wp_posts` silently.
  - *Cost:* Live generative AI suggestions require WordPress 7.0+ with a configured Core Connector; plugin cannot leverage vendor-exclusive features (e.g., provider-specific vision tokenization or custom fine-tuned endpoints) until Core AI Client exposes them.
- **100x Scale Bottlenecks & Mitigations:**
  - *Bottleneck:* Synchronous outbound LLM HTTP requests hold PHP-FPM workers open for 1–5 seconds each. On a busy newsroom with 200 concurrent editors, auto-triggering AI on `save_post` would exhaust PHP-FPM worker pools and spike connector API billing.
  - *Mitigation:* AI suggestions are **strictly on-demand** per individual issue via `POST /audit/{post_id}/suggest` (never triggered on `save_post`, `/run`, or `/summary`); input text is truncated before dispatch; `RateLimiter` caps requests at `20/min/user` (`429 wp_pulse_rate_limited`); provider errors degrade gracefully to `DeterministicSuggestionProvider` instead of failing the UI. Bulk site-wide AI suggestions are explicitly deferred to v2.0 using asynchronous Action Scheduler workers.

---

### ADR-004: Interactivity API (SSR-First) on Frontend vs React in Gutenberg Sidebar

- **Status:** Accepted
- **Context:** WP Pulse renders interactive UI in two very different environments: the authenticated Block Editor / WP Admin (where React and `@wordpress/components` are already loaded) and the public post frontend (`wp-pulse/health-badge` block, where Core Web Vitals and bundle size are critical).
- **Decision:** Use TypeScript + React + `@wordpress/components` inside the Block Editor Sidebar and WP Admin Dashboard, and use PHP SSR (`render.php`) + WordPress Interactivity API (`@wordpress/interactivity` via `viewScriptModule`) for the `wp-pulse/health-badge` frontend block — shipping **zero React** to public pages.
- **Value vs. Cost:**
  - *Value:* Zero React/ReactDOM (~45KB+ gzipped) payload on public frontend pages; instant Largest Contentful Paint (LCP) because HTML is server-rendered; `@wordpress/interactivity` is shared with Core and only loaded as an ES module when the block is actually present and visible; full native WordPress design-system fidelity inside Gutenberg without reinventing editor controls.
  - *Cost:* Maintainers work across two frontend paradigms (React JSX in `src-js/` and HTML directives `data-wp-on--click` / `data-wp-bind--aria-expanded` in `blocks/health-badge/`), and UI presentation logic (e.g., severity badge markup) cannot be imported directly as a shared React component. Shared TypeScript contracts in `src-js/shared/types.ts` keep data shapes synchronized.
- **100x Scale Bottlenecks & Mitigations:**
  - *Bottleneck:* Rendering a capability-gated editor widget on high-traffic public pages risks poisoning full-page edge caches (Batcache, Varnish, Cloudflare) if the plugin sets session cookies, emits `Vary` headers, or accidentally leaks editor-only diagnostics into an anonymous cached page.
  - *Mitigation:* On anonymous requests (`! is_user_logged_in()`), when `demoMode` is `false` (the default), `render.php` returns `''` immediately without reading audit meta or enqueuing `viewScriptModule`. Anonymous HTML stays 100% cacheable at the CDN edge. Logged-in WordPress editors already bypass full-page cache via standard `wordpress_logged_in_*` cookies, so their SSR health badge renders safely with zero edge-cache pollution. When `demoMode` is explicitly enabled (Playground), the output is identical for all visitors and remains safe for full-page caching.

---

## 6. Debugging, Observability & Security Invariants

### 6.1 Debugging Clarity
Every layer exposes deterministic diagnostics without leaking sensitive internals to untrusted users:
- **Report Telemetry:** `AuditReport` includes `contentHash`, `schemaVersion`, `cached` (`true`/`false`), and `engineDurationMs` so engineers can immediately verify cache hit behavior and parse latency in DevTools or WP-CLI.
- **Suggestion Provenance:** `SuggestionResult` explicitly returns `source` (`ai-connector` | `deterministic-fallback`) and `fallback_reason` (`null` | `ai_unsupported` | `no_connector_configured` | `provider_error` | `invalid_response`).
- **Action Hooks for APM / Query Monitor Integration:**
  - `do_action( 'wp_pulse_after_audit', AuditReport $report, \WP_Post $post )`
  - `do_action( 'wp_pulse_after_fix', FixResult $result, \WP_Post $post, FixType $fixType )`
  - `do_action( 'wp_pulse_ai_fallback', string $reason, SuggestionRequest $request )`

### 6.2 Security Invariants
| Threat Surface | Control |
| :--- | :--- |
| Unauthorized reading of draft/private post audits | Every post-scoped REST route and Ability enforces `current_user_can( 'edit_post', $post_id )`. Unauthenticated/Subscriber requests receive `401`/`403` without revealing whether a private post ID exists (consistent `403` for unauthorized post IDs). |
| CSRF on state-changing routes | WordPress REST Cookie Auth verifies `X-WP-Nonce` automatically on `POST` routes; Application Passwords require HTTPS + valid credentials. |
| XSS / Stored HTML corruption | `SafeFixService` mutates attributes exclusively via `WP_HTML_Tag_Processor` + `esc_attr()` / `sanitize_text_field()`, passes `wp_slash()` to `wp_update_post()`, and `render.php` escapes all dynamic output (`esc_html`, `esc_attr`, `wp_interactivity_data_wp_context`). |
| Prompt Injection via post content | Untrusted content is HTML-stripped, truncated, delimited in `<untrusted_post_content>`, evaluated with `as_json_response()` schema constraints, sanitized on output, and never auto-saved without human confirmation. |
| AI Connector cost/worker exhaustion | Per-user `RateLimiter` (`20 req/min/user`) on `POST /suggest`; zero automatic AI calls during background or `save_post` hooks. |
| Raw meta data leak via Core REST | `_wp_pulse_audit_cache` is underscore-prefixed and explicitly registered with `show_in_rest => false`. |
