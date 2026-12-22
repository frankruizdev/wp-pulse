# WP Pulse — Product Requirements Document (PRD)

**Product Name:** WP Pulse (`wp-pulse`)  
**Type:** Open-Source WordPress Plugin (WordPress 6.9+ / PHP 8.2+ / TypeScript + React + Interactivity API + Abilities API)  
**Purpose:** Production-grade editorial health, accessibility, and performance audit plugin engineered to showcase full-stack systems depth for an Automattic Experienced Software Engineer application.

---

## 1. Problem Statement

WordPress editors and engineering teams frequently publish posts with broken links, missing image `alt` text, skipped heading levels, missing excerpts/meta descriptions, or heavy media/block payloads that hurt SEO, accessibility (WCAG 2.1 AA), and Core Web Vitals. Existing audit plugins are often bloated, ship heavy client-side JS bundles to the frontend, lack structured machine-readable APIs for AI agents, and do not expose transparent performance/engineering trade-offs.

**WP Pulse** solves this with a lean, zero-bloat architecture:
- **Deterministic PHP Audit Engine** with modular, extensible rules and cached per-post reports.
- **Native Gutenberg Sidebar UI** (TypeScript + React + `@wordpress/components` / `@wordpress/data`) giving editors real-time scores, severity filters, and one-click fixes inside the Block Editor.
- **Interactivity API Frontend Drawer / Shortcode Block** allowing logged-in editors (or demo visitors on Playground) to inspect live audit diagnostics with SSR-first rendering and minimal JS overhead.
- **WordPress Abilities API Integration** (`wp_register_ability`) exposing read and audit capabilities with strict JSON Schema validation and permission callbacks so external AI agents and MCP servers can safely inspect and fix content quality.
- **WordPress 7.0 Core AI Client Integration (`wp_ai_client_prompt`):** Optional, provider-agnostic "AI Suggest" workflow for generating draft image `alt` text and SEO excerpts via `Settings -> Connectors` (OpenAI, Anthropic, or Gemini configured by the site owner), with human-in-the-loop approval and automatic deterministic fallback when no AI connector is configured.
- **One-Click WordPress Playground Demo** (`blueprint.json`) pre-populated with realistic sample posts containing deliberate issues so any reviewer can test the entire experience in 5 seconds in a browser.

---

## 2. Target Personas

1. **Primary Evaluator — Automattic Hiring Engineer:** Reviews code structure, git history, Architecture Decision Records (ADRs), PHP/TS typing, security hygiene, test coverage, and live Playground demo UX in 5–10 minutes.
2. **Primary End User — WordPress Editor / Content Strategist:** Wants instant, actionable pre-publish feedback inside the Gutenberg Block Editor without slowing down editing.
3. **Secondary User — AI Agent / Developer (via REST & Abilities API):** Programmatically audits site-wide post health, retrieves prioritized issues, and applies safe automated fixes via standardized WordPress Abilities / MCP.

---

## 3. MVP Feature Scope (Release 1)

### 3.1 Core Audit Rules Engine (PHP 8.2+, Extensible Rule Interface)
Every rule implements `RuleInterface` and returns structured `AuditIssue` value objects (`id`, `rule`, `severity`: `critical | warning | info`, `message`, `blockClientId` / `selector`, `fixable`, `recommendation`).

| Rule Slug | Category | Severity | What It Checks |
| :--- | :--- | :--- | :--- |
| `missing-image-alt` | Accessibility | Critical | `<img>` tags or `core/image` blocks missing meaningful `alt` attributes |
| `heading-hierarchy` | Accessibility / SEO | Warning | Skipped heading levels (e.g., `H2` directly to `H4`) or multiple `H1`s in post body |
| `meta-completeness` | SEO | Warning | Missing/short post excerpt, overly long/short title (`<20` or `>65` chars), missing featured image |
| `link-hygiene` | Editorial / Security | Warning | Empty links, insecure `http://` external links, `target="_blank"` missing `rel="noopener"`, or generic anchor text ("click here") |
| `block-payload-budget` | Performance | Info / Warning | High block count (`>60`), deeply nested blocks (`>5` levels), or non-lazy-loaded above/below-the-fold heavy embeds |
| `readability-structure` | Editorial | Info | Wall-of-text paragraphs (`>150` words) and missing subheadings in long-form posts (`>400` words) |

### 3.2 Scoring, Persistence & Caching
- Computes a normalized **Health Score (0–100)** with category sub-scores (Accessibility, SEO, Performance, Editorial).
- Caches audit snapshots in post meta (`_wp_pulse_audit_cache`) invalidated deterministically via `save_post` hash comparison (content + title + excerpt hash) to avoid redundant re-computation at scale.
- Provides a lightweight site-wide summary aggregation endpoint backed by a transient cache with explicit invalidation on post updates.

### 3.3 REST API (`/wp-json/wp-pulse/v1/`)
- `GET /audit/{post_id}` — Returns cached or fresh audit report for a post (requires `edit_post` capability).
- `POST /audit/{post_id}/run` — Forces fresh audit computation and updates cache (requires `edit_post` + valid WP REST nonce).
- `POST /audit/{post_id}/fix` — Applies safe deterministic auto-fixes (e.g., adding `rel="noopener noreferrer"` to `target="_blank"` links, saving an approved excerpt or image `alt` text) with strict validation.
- `POST /audit/{post_id}/suggest` — Generates a draft suggestion for `missing-excerpt` or `missing-image-alt` using the WordPress 7.0 Core AI Client (`wp_ai_client_prompt` + structured JSON schema when `wp_supports_ai()` is true), gracefully falling back to deterministic extraction when no AI connector is active. Never auto-mutates post content without explicit editor confirmation.
- `GET /summary` — Returns site-wide health metrics across published/draft posts (requires `edit_posts`, paginated/bounded query for scale safety).

### 3.4 WordPress Abilities API Integration (WordPress 6.9+ / 7.0+)
- Gracefully guards with `function_exists( 'wp_register_ability' )` so the plugin works on WP 6.6–7.x without fatal errors.
- Registers category `wp-pulse-audits` on `wp_abilities_api_categories_init`.
- Registers three structured abilities on `wp_abilities_api_init`:
  1. `wp-pulse/audit-post` — Audits a single post by ID and returns structured JSON Schema output.
  2. `wp-pulse/site-health-summary` — Returns prioritized site-wide editorial health metrics and worst-scoring posts.
  3. `wp-pulse/apply-safe-fix` — Applies an allowlisted, non-destructive fix to a post (strict `edit_post` permission callback).

### 3.5 WordPress 7.0 Core AI Client Suggestions (`Settings -> Connectors`)
- Wraps `wp_supports_ai()` and `wp_ai_client_prompt()` behind a testable `AiSuggestionService` interface (`SuggestionProviderInterface`) so business logic stays decoupled from any vendor SDK.
- Requests structured JSON output (`->as_json_response( $schema )`, `->using_temperature( 0.2 )`) with strict system instructions and untrusted-content delimiting to mitigate prompt injection.
- Supports two high-value editorial suggestion types:
  1. **SEO Excerpt Draft:** Synthesizes a 130–155 character excerpt from the post title and stripped text content.
  2. **Accessible Image `alt` Draft:** Proposes concise (`<= 125` char) descriptive `alt` text using surrounding block context, image caption, and cleaned filename.
- **Graceful Fallback:** When `wp_supports_ai()` is unavailable or returns `false` (e.g., WP 6.9 or WordPress Playground without a configured connector), falls back cleanly to deterministic extraction and labels the UI badge `"Deterministic fallback (connect an AI provider under Settings -> Connectors for AI suggestions)"`.
- **Human-in-the-Loop:** Suggestions are returned as editable drafts for the editor to review and explicitly click **"Apply"** — never silently written to the database.

### 3.6 Gutenberg Block Editor Sidebar (TypeScript + React)
- Registered via `@wordpress/plugins` (`PluginSidebar` + `PluginSidebarMoreMenuItem`) and `@wordpress/edit-post` / `@wordpress/editor`.
- Displays live Health Score ring/badge, category filter pills, expandable issue cards, click-to-highlight block navigation where applicable, **"AI Suggest"** editable preview cards for missing `alt`/excerpt issues, and one-click **"Apply Fix"** for fixable issues.
- Re-runs audit cleanly on save or manual "Re-scan" button without janking typing performance.

### 3.7 Interactivity API Block (`wp-pulse/health-badge`)
- Dynamic Gutenberg block rendered server-side in PHP (`render.php`) and hydrated with the **WordPress Interactivity API** (`@wordpress/interactivity`).
- Shows a compact, accessible editorial health summary widget with interactive severity filtering and issue drawer — zero React shipped to the public frontend.
- Visibility restricted by default to users with `edit_posts` capability (with an explicit opt-in block attribute for public demo mode used in WordPress Playground).

### 3.8 WordPress Playground One-Click Demo (`blueprint.json`)
- Ships a working `blueprint.json` that installs and activates WP Pulse, seeds 3 realistic demo posts (one healthy, one with accessibility/SEO issues, one with performance/link hygiene issues), and lands the reviewer directly on the WP Pulse Dashboard or Block Editor.

---

## 4. User Stories & Acceptance Criteria

### Story 1: Editor Pre-Publish Audit in Gutenberg
- **Given** an authenticated user with `edit_post` permission opens a post containing an image without `alt` text and a skipped heading (`H2` -> `H4`)
- **When** they open the **WP Pulse** sidebar in the Block Editor
- **Then** they see a Health Score `< 100`, the `missing-image-alt` Critical issue and `heading-hierarchy` Warning issue listed clearly, and clicking an issue reveals exact remediation guidance.

### Story 2: One-Click Safe Auto-Fix
- **Given** a post contains an external link with `target="_blank"` missing `rel="noopener"`
- **When** the editor clicks **"Apply Fix"** on the `link-hygiene` issue
- **Then** the plugin sends an authenticated `POST /wp-json/wp-pulse/v1/audit/{post_id}/fix` request, updates the link safely without corrupting block markup, invalidates the cache, and refreshes the score immediately.

### Story 3: Interactivity API Frontend Widget
- **Given** the `wp-pulse/health-badge` block is placed on a post and viewed by an authorized editor (or demo mode enabled)
- **When** the user filters issues by "Critical" or toggles the issue drawer
- **Then** the UI updates instantaneously via `@wordpress/interactivity` directives with zero page reload, full keyboard navigation, and valid ARIA states (`aria-expanded`, `aria-live`).

### Story 4: AI Agent / MCP Execution via Abilities API
- **Given** WordPress 6.9+ with the Abilities API active
- **When** an authorized caller invokes `wp-pulse/audit-post` with `{ "post_id": 123 }`
- **Then** the ability validates input against its JSON Schema, verifies `current_user_can( 'edit_post', 123 )`, and returns a schema-compliant audit payload (or `WP_Error` if unauthorized/not found).

### Story 5: AI-Assisted Draft Suggestion with Human-in-the-Loop & Graceful Fallback
- **Given** a post is missing an excerpt or has an image without `alt` text
- **When** an editor with `edit_post` clicks **"Suggest Fix"** in the Gutenberg sidebar
- **Then** the plugin invokes `POST /wp-json/wp-pulse/v1/audit/{post_id}/suggest`, returns a sanitized draft suggestion using the WordPress 7.0 Core AI Client (or deterministic fallback if no connector is configured), shows its source badge (`AI Connector` vs `Deterministic Fallback`), and lets the editor edit and explicitly approve before applying.

### Story 6: Unauthorized Access Blocked
- **Given** an unauthenticated visitor or Subscriber user
- **When** they call `GET /wp-json/wp-pulse/v1/audit/{post_id}`, `POST .../fix`, or `GET /summary`
- **Then** WordPress rejects the request with `401` / `403` and leaks zero private post data or internal stack traces.

---

## 5. Non-Functional Requirements

- **Code Quality & Typing:** PHP 8.2+ `declare(strict_types=1);`, PSR-4 autoloading via Composer, PHPStan Level 8, WordPress Coding Standards (WPCS), TypeScript `strict: true`, ESLint (`@wordpress/eslint-plugin`).
- **Performance & Scale:**
  - Single-post audit completes in `< 50ms` for a 5,000-word post using single-pass `WP_HTML_Tag_Processor` / `parse_blocks()` (no brittle regex HTML parsing, no N+1 DB queries).
  - Site-wide summary uses bounded queries (`posts_per_page <= 100`, `no_found_rows`, `update_post_meta_cache`) + transient caching.
  - Zero frontend JS enqueued on pages that do not render the `wp-pulse/health-badge` block.
- **Security:** Strict capability checks (`edit_post` / `edit_posts`), REST nonces, input schema validation, output escaping (`esc_html`, `esc_attr`, `wp_kses`), and zero SQL string interpolation.
- **Accessibility:** WCAG 2.1 AA contrast, full keyboard operability, screen-reader live regions for score updates and filter changes.
- **Documentation & Engineering Craft:** Comprehensive `README.md`, `docs/ARCHITECTURE.md` with Architecture Decision Records (ADRs) explicitly analyzing abstraction value vs. cost, and clean CI pipelines.

---

## 6. Explicit Out-of-Scope (for MVP)

- External live HTTP crawling of broken URLs on page load (would introduce latency/SSRF risk; planned for async WP-Cron / Action Scheduler in v1.1).
- Bundling vendor-specific LLM API keys or paid provider SDKs inside the plugin (AI uses WordPress 7.0 Core `Settings -> Connectors` + deterministic fallback only).
- Multisite network-wide aggregation dashboard (planned for v2.0).
