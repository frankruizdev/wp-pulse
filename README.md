# WP Pulse

**Lean editorial health, WCAG 2.1 AA accessibility, SEO, and Core Web Vitals diagnostics for WordPress — built natively on WordPress 6.9 / 7.0 Core APIs with zero frontend React bloat.**

[![CI](https://github.com/frankruizdev/wp-pulse/actions/workflows/ci.yml/badge.svg)](https://github.com/frankruizdev/wp-pulse/actions/workflows/ci.yml)
[![WordPress 6.6–7.0](https://img.shields.io/badge/WordPress-6.6%20--%207.0-21759b?logo=wordpress&logoColor=white)](https://wordpress.org/)
[![PHP 8.2+](https://img.shields.io/badge/PHP-8.2%2B-777bb4?logo=php&logoColor=white)](https://www.php.net/)
[![License: GPL-2.0-or-later](https://img.shields.io/badge/License-GPL--2.0--or--later-blue.svg)](./LICENSE)

---

## Launch Live in WordPress Playground (5 Seconds, Zero Setup)

[![Open in WordPress Playground](https://img.shields.io/badge/Open%20in-WordPress%20Playground-3858e9?style=for-the-badge&logo=wordpress&logoColor=white)](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/frankruizdev/wp-pulse/main/blueprint.json)

> **How the 1-click browser demo works:**  
> Pushing a release tag (e.g., `git tag v1.0.0 && git push origin v1.0.0`) automatically builds and attaches `wp-pulse.zip` to the GitHub Release via [`.github/workflows/release.yml`](./.github/workflows/release.yml) so WordPress Playground installs the production package cleanly.
>
> **Run locally in seconds with WordPress Playground CLI:**
> ```bash
> npm ci && npm run build
> composer install --no-dev --optimize-autoloader
> npx @wp-playground/cli server --auto-mount --blueprint=./blueprint.json
> ```

---

## 30-Second Reviewer Overview

**WP Pulse** solves a real editorial publishing problem: teams routinely ship missing image `alt` text, broken heading outlines, uncurated excerpts, unsafe `target="_blank"` links, and heavy block trees that regress WCAG 2.1 AA and Core Web Vitals. Existing audit plugins frequently ship heavy frontend JavaScript, rely on brittle regex HTML rewriting, or bundle vendor-specific LLM SDKs.

WP Pulse takes a **WordPress-native, systems-first** approach:

- **Pure PHP 8.2+ Domain Core:** 6 deterministic `RuleInterface` implementations powered by single-pass `parse_blocks()` + `WP_HTML_Tag_Processor` (`< 50ms` per post, zero regex HTML parsing, PHPStan Level 8, WPCS).
- **Native Gutenberg Sidebar + WP Admin Dashboard:** TypeScript (`strict: true`) + React + `@wordpress/components` with live Health Score ring, click-to-select block focus, one-click deterministic auto-fixes, and human-in-the-loop draft suggestions.
- **Zero-React Public Frontend:** Server-rendered `wp-pulse/health-badge` dynamic block hydrated solely via the **WordPress Interactivity API** (`@wordpress/interactivity`), hidden from anonymous visitors by default to prevent data leakage and preserve CDN edge caching.
- **Agent-Ready & Future-Proof:** Exposes schema-validated **WordPress Abilities API** capabilities (`wp_register_ability`) for MCP/AI agents and integrates with the **WordPress 7.0 Core AI Client** (`wp_ai_client_prompt`) with automatic deterministic fallback when no connector is configured.

### What You See Immediately in Playground

Launching [`blueprint.json`](./blueprint.json) logs you into **WP Admin → WP Pulse** with 3 calibrated demo posts and offline-generated local PNG media:

| Seeded Demo Post | Target Score | What It Demonstrates |
| :--- | :---: | :--- |
| **Shipping Accessible WordPress Block Themes in 2026** | **100 / 100** | Golden reference post proving zero false positives, LCP-safe hero image handling, and WCAG decorative-image exemption (`alt="" role="presentation"`). |
| **Launch Recap** | **~56 → ~78** | Accessibility & SEO showcase (`H1` in body, `H1→H4` skip, empty heading, missing excerpt, short title, missing featured image, 3 `alt` defects). Test **"Suggest Fix"** (AI Connector or deterministic fallback) + **"Apply Fix"** live. |
| **The Complete Enterprise WordPress Multisite Migration Guide for High-Traffic Publishers and Global Editorial Teams** | **~55 → ~61** | Performance, Link Hygiene & Readability showcase (`65` blocks, depth-7 `core/group` nesting, unlazy `<iframe>`, hero `loading="lazy"`, missing `width`/`height`, `target="_blank"` missing `noopener`, `>150`-word paragraphs, `0` headings). Test one-click `add-link-noopener` auto-fix. |

---

## WordPress 6.9 / 7.0 Modern Core API Showcase

| WordPress Core API | How WP Pulse Uses It | Backward Compatibility |
| :--- | :--- | :--- |
| **Abilities API** (`wp_register_ability`, `wp_register_ability_category`) | Registers category `wp-pulse-audits` and 3 JSON-Schema-validated, capability-gated abilities (`wp-pulse/audit-post`, `wp-pulse/site-health-summary`, `wp-pulse/apply-safe-fix`) with explicit MCP `readonly`/`destructive`/`idempotent` annotations. | Guarded with `function_exists()` — degrades cleanly on WP 6.6–6.8. |
| **WP 7.0 Core AI Client** (`wp_supports_ai()`, `wp_ai_client_prompt()`) | Provider-agnostic `WpAiClientProvider` behind `SuggestionProviderInterface` using `->as_json_response()` and `->using_temperature(0.2)` via `Settings → Connectors`. Zero bundled LLM SDKs or stored API keys. | Automatically falls back to `DeterministicSuggestionProvider` on WP < 7.0 or when no connector is configured. |
| **Interactivity API** (`@wordpress/interactivity`, `viewScriptModule`) | `wp-pulse/health-badge` renders SSR HTML in `render.php` with `wp_interactivity_state()` / `wp_interactivity_data_wp_context()` and hydrates interactive severity filtering & keyboard-accessible drawer (`Escape` to close) with zero React. | Enqueued only when block is present and capability/demo gate passes. |
| **HTML API** (`WP_HTML_Tag_Processor`) + `parse_blocks()` | Single-pass HTML5 inspection across rules and non-destructive attribute mutation in `SafeFixService` (`rel="noopener noreferrer"`, `alt`) without touching Gutenberg block comment delimiters (`<!-- wp:... -->`). | Native to WordPress Core (WP 6.5+ `next_token()`). |

---

## Architectural Highlights & Design Decisions (ADRs)

WP Pulse is organized around a strict boundary: a **pure, WordPress-light PHP domain core** (`AuditContext`, `AuditEngine`, `ScoreCalculator`, 6 `RuleInterface` classes) wrapped by **thin WordPress adapters** (`RestController`, `AbilitiesRegistrar`, `AuditCache`, `SafeFixService`, `AiSuggestionService`, `HealthBadgeBlock`). Every entry surface (Gutenberg Sidebar, WP Admin Dashboard, REST API, Abilities API, and Frontend Block) shares the exact same business services and authorization gates.

Read the full architecture and explicit trade-off / 100× scale analyses in [**`docs/ARCHITECTURE.md`**](./docs/ARCHITECTURE.md):

| ADR | Decision | Key Trade-Off & 100× Scale Strategy |
| :--- | :--- | :--- |
| [**ADR-001**](./docs/ARCHITECTURE.md#adr-001-wp_html_tag_processor--parse_blocks-over-regex-or-domdocument) | `WP_HTML_Tag_Processor` + `parse_blocks()` over Regex or `DOMDocument` | Spec-compliant HTML5 parsing, zero ReDoS, preserves Gutenberg block comments; single-pass `AuditContext` parsing + recursion ceiling prevents mega-post bottlenecks. |
| [**ADR-002**](./docs/ARCHITECTURE.md#adr-002-hash-keyed-post-meta-cache--bounded-transient-over-custom-db-table) | Hash-keyed `_wp_pulse_audit_cache` post meta + bounded transient behind `AuditStoreInterface` | Zero `dbDelta()` DDL lock risk and native Redis/SQLite compatibility; explicit migration trigger at **> 50,000 auditable posts** to swap to an indexed custom table without touching domain/REST code. |
| [**ADR-003**](./docs/ARCHITECTURE.md#adr-003-provider-agnostic-wordpress-70-core-ai-client--deterministic-fallback) | Provider-agnostic WP 7.0 Core AI Client + Deterministic Fallback | Zero vendor SDK dependency conflicts or API key storage liability; strictly on-demand (never on `save_post`) + per-user rate limiter to protect PHP-FPM workers and connector quota. |
| [**ADR-004**](./docs/ARCHITECTURE.md#adr-004-interactivity-api-ssr-first-on-frontend-vs-react-in-gutenberg-sidebar) | Interactivity API (SSR-first) on public frontend vs. React in Gutenberg | Zero React payload on public pages; default-deny anonymous render (`return ''`) preserves full-page CDN/Batcache edge caching. |

### Complete Engineering Documentation Suite

- [**Product Requirements (`docs/PRD.md`)**](./docs/PRD.md) — Personas, MVP scope, acceptance criteria, non-functional requirements.
- [**System Architecture & ADRs (`docs/ARCHITECTURE.md`)**](./docs/ARCHITECTURE.md) — Topology, component boundaries, caching sequence, 4 ADRs.
- [**REST & Abilities API Contract (`docs/API_CONTRACT.md`)**](./docs/API_CONTRACT.md) — Canonical JSON Schemas, endpoints, error envelopes, MCP annotations.
- [**Audit Rules & Scoring Spec (`docs/SEO_AUDIT_RULES_SPEC.md`)**](./docs/SEO_AUDIT_RULES_SPEC.md) — WCAG 2.1 AA / Core Web Vitals calibration, exact caps, deterministic scoring formula.
- [**UI/UX Design Spec (`docs/DESIGN_SPEC.md`)**](./docs/DESIGN_SPEC.md) — Design tokens (`--wp-pulse-*`), verified WCAG contrast matrix, ARIA live-region contract.
- [**Security Threat Model (`docs/THREAT_MODEL.md`)**](./docs/THREAT_MODEL.md) — STRIDE analysis, 5 binding security invariants, 18-case verification matrix.

---

## Audit Rules & Deterministic Scoring

Each rule maps to one primary category with explicit penalty caps so no single noisy pattern can unfairly zero out a post:

| Rule Slug | Category (Weight) | Cap | What It Checks | Safe Auto-Fix / Suggest |
| :--- | :--- | :---: | :--- | :--- |
| `missing-image-alt` | Accessibility (`30%`) | `60` | Missing `alt`, empty `alt=""` on non-decorative or linked `<img>`, filename/generic placeholders, redundant prefixes, `>150` chars. | `set-image-alt` (Fix + AI/Fallback Suggest) |
| `heading-hierarchy` | Accessibility (`30%`) | `40` | Body `<h1>`, skipped heading levels (`H1→H3`, `H2→H4`), empty headings. | Advisory |
| `meta-completeness` | SEO (`25%`) | `100` | Title length (`25–65` sweet spot), manual excerpt (`110–160`), featured image presence & `>= 1200px` Discover readiness. | `set-excerpt` (Fix + AI/Fallback Suggest) |
| `block-payload-budget` | Performance (`20%`) | `100` | Block count (`>60`), nesting depth (`>5`), missing `<img>` `width`/`height` (CLS), hero `loading="lazy"` (LCP), unlazy `<iframe>`, heavy embeds. | Advisory |
| `link-hygiene` | Editorial (`25%`) | `55` | Empty/`#`/`javascript:` hrefs, external `http://`, `target="_blank"` missing `noopener`, generic anchor text (respecting `aria-label`). | `add-link-noopener` (Deterministic One-Click Fix) |
| `readability-structure` | Editorial (`25%`) | `45` | Wall-of-text paragraphs (`>150` words) and missing/sparse subheadings in long-form posts (`>400` / `>900` words). | Advisory |

---

## Security & Scale Engineering

Engineered against the 5 binding invariants in [**`docs/THREAT_MODEL.md`**](./docs/THREAT_MODEL.md):

1. **Zero IDOR / Scoped Authorization:** Every post-scoped REST route and Ability enforces `is_user_logged_in()`, baseline `edit_posts` (anti-enumeration before `get_post()`), post-type allowlist, and `current_user_can( 'edit_post', $post_id )`. Site summaries scope `WP_Query` and transient keys by caller privileges (Contributors/Authors never see Admin drafts or cached Admin rollups).
2. **Safe Content Mutation:** Allowlisted `FixType` enum only; HTML edited exclusively via `WP_HTML_Tag_Processor`; `wp_slash()` passed to `wp_update_post()` to preserve Gutenberg JSON block comments; WordPress KSES (`unfiltered_html`) stays fully intact; revisions remain enabled for one-click undo.
3. **AI Prompt & Cost Safety:** Untrusted post text is stripped, truncated, and wrapped in `<untrusted_post_data>` delimiters; LLM JSON output is zero-trust validated, tag-stripped, and length-clamped; per-user rate limiter guards `POST /suggest` (`429` + `Retry-After`); suggestions are strictly human-in-the-loop (never auto-saved).
4. **Default-Deny Frontend Gate:** `wp-pulse/health-badge` defaults `demoMode` to `false` and emits `''` for anonymous visitors on non-demo/private/password-protected posts; zero nonces or private metadata in frontend state; safe text sinks (`data-wp-text`, `esc_html`, `wp_interactivity_data_wp_context`).
5. **Bounded Execution at Scale:** Summary queries hard-cap `posts_per_page <= 100` with `no_found_rows => true` and primed meta cache; `AuditEngine` caps input inspection (`512 KB`) and recursion depth; `_wp_pulse_audit_cache` stores primitive JSON only (`show_in_rest => false`, zero PHP object serialization); `save_post` only invalidates cache with a `try/finally` re-entrancy guard.

---

## Quickstart & Development

### Prerequisites
- **PHP 8.2+** & **Composer 2**
- **Node.js 20+** & **npm**

### Install & Build
```bash
git clone https://github.com/frankruizdev/wp-pulse.git
cd wp-pulse

composer install
npm ci
npm run build
```

### Quality Gates & Automated Tests (Mirrors GitHub Actions CI)

```bash
# PHP quality & tests
composer validate --strict
composer run phpstan      # PHPStan Level 8
composer run phpcs        # WordPress Coding Standards (WPCS)
composer run test         # PHPUnit unit & contract suite
composer audit            # Dependency vulnerability check

# JS/TS quality, tests & production build
npm run typecheck         # TypeScript strict: true
npm run lint:js           # @wordpress/eslint-plugin
npm run test:js           # Frontend unit tests
npm run build             # Classic + Interactivity API module bundles
npm audit --audit-level=high
```

### Local WordPress Playground Testing
```bash
npx @wp-playground/cli server --auto-mount
```

### CI/CD & Release Packaging
- **Continuous Integration ([`.github/workflows/ci.yml`](./.github/workflows/ci.yml)):** Runs PHP 8.2 & 8.3 quality/test matrix, Node 20 TS/ESLint/Jest/build checks, dependency security audits, and `blueprint.json` structural + embedded `php -l` validation on every push to `main` and pull request.
- **Release Packaging ([`.github/workflows/release.yml`](./.github/workflows/release.yml)):** Triggered on `v*` tags (or manual `workflow_dispatch`), builds production assets + `--no-dev --optimize-autoloader` Composer autoloader, packages a clean `wp-pulse.zip` honoring [`.distignore`](./.distignore), generates a SHA-256 checksum, verifies exclusions, and publishes to GitHub Releases.

---

## Project Structure

```text
wp-pulse/
├── wp-pulse.php                     # Plugin bootstrap, version guards, autoloader, Plugin::boot()
├── uninstall.php                    # Clean removal of _wp_pulse_audit_cache meta, options & transients
├── blueprint.json                   # 1-click WordPress Playground demo with 3 calibrated posts
├── README.md / readme.txt / LICENSE # Documentation & GPL-2.0-or-later license
├── .distignore / .gitignore         # Clean release packaging & git hygiene
├── .github/workflows/
│   ├── ci.yml                       # PHP 8.2/8.3 + Node 20 + Blueprint validation CI
│   └── release.yml                  # Production build, .distignore ZIP & GitHub Release publisher
├── docs/                            # PRD, Architecture + 4 ADRs, API Contract, Rules, Design, Threat Model
├── src/                             # PSR-4 PHP 8.2+ backend (Domain, Engine, Cache, Fixer, Suggestions, Rest, Abilities, Admin, Blocks)
├── src-js/                          # TypeScript + React sources (Gutenberg Sidebar, WP Admin Dashboard, shared types/API)
├── blocks/health-badge/             # SSR PHP + @wordpress/interactivity frontend block
└── tests/                           # PHPUnit (Unit & Integration) + JS/TS unit tests
```

---

## License

WP Pulse is free software released under the [**GNU General Public License v2.0 or later**](./LICENSE).
