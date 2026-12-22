# WP Pulse — Product Roadmap & Prioritization

## Prioritization Framework: MoSCoW

| Priority | Meaning | Target Release |
| :--- | :--- | :--- |
| **Must Have** | Core showcase required for the Automattic application | **MVP (Release 1)** |
| **Should Have** | High-value polish if time permits before submission | **v1.1 Fast Follows** |
| **Could Have** | Scale & ecosystem expansion post-submission | **v2.0 Growth** |
| **Won't Have (Now)** | Deliberately excluded to keep MVP sharp and bloat-free | Deferred |

---

## Release 1 — MVP (Application-Ready Showcase)

**Goal:** Ship a public GitHub repository with clean CI, high test coverage, Architecture Decision Records, and a 1-click WordPress Playground live demo that proves full-stack PHP + TypeScript/React + WordPress modern-API mastery.

- **[Must]** PSR-4 PHP 8.2+ plugin architecture with `RuleInterface`, `AuditEngine`, `ScoreCalculator`, and 6 deterministic audit rules using `WP_HTML_Tag_Processor` & `parse_blocks()`.
- **[Must]** Hash-based post-meta caching + bounded site-wide summary transient with deterministic cache invalidation.
- **[Must]** REST API (`wp-pulse/v1`) with strict JSON Schema validation, capability checks, and safe deterministic auto-fix endpoint.
- **[Must]** WordPress Abilities API (`wp_register_ability` + `wp_register_ability_category`) with backward-compatible guards for MCP/agent discoverability.
- **[Must]** WordPress 7.0 Core AI Client (`wp_supports_ai()` + `wp_ai_client_prompt()` with JSON schema) for human-in-the-loop excerpt and `alt`-text suggestions, with automatic deterministic fallback when no AI connector is configured.
- **[Must]** Gutenberg Block Editor sidebar (`PluginSidebar`) built in TypeScript + React using `@wordpress/components` and `@wordpress/data`.
- **[Must]** Server-rendered `wp-pulse/health-badge` block powered by `@wordpress/interactivity` (zero React on frontend).
- **[Must]** WP Admin Dashboard page ("WP Pulse") showing site-wide editorial health overview + worst-scoring posts.
- **[Must]** Automated test suite (PHPUnit unit/integration tests + Jest/Vitest frontend tests) + GitHub Actions CI (PHPStan, WPCS, ESLint, TS typecheck, build, release zip).
- **[Must]** WordPress Playground `blueprint.json` with seeded demo content + one-click launch badge in `README.md`.
- **[Must]** `docs/ARCHITECTURE.md` with ADRs documenting abstraction choices, trade-offs, and 100x scale bottlenecks.

---

## v1.1 — Fast Follows (Post-MVP / Interview Prep)

- **[Should]** Async background link checker powered by WP-Cron / Action Scheduler with SSRF protection (blocking private IP ranges) and exponential backoff.
- **[Should]** Playwright E2E test suite running against `@wordpress/env` (or WordPress Playground CLI) in GitHub Actions.
- **[Should]** Custom WP-CLI commands (`wp pulse audit --all`, `wp pulse summary --format=json`) for headless/enterprise WordPress VIP workflows.
- **[Should]** Benchmark script & flamegraph report documenting audit throughput across 1,000+ posts.

---

## v2.0 — Growth (Ecosystem Scale)

- **[Could]** Expanded WordPress 7.0 Core AI Client workflows (bulk site-wide suggestion queue with editorial review inbox and tone/readability rewrite proposals).
- **[Could]** Multisite network-wide editorial health rollups and configurable per-site rule severity policies.
- **[Could]** Pre-publish checklist gate (`PluginPrePublishPanel`) blocking publication on Critical accessibility violations for editorial teams.
- **[Could]** WordPress.org Plugin Directory submission (`readme.txt`, assets, SVN deploy workflow).
