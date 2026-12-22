=== WP Pulse ===
Contributors: wppulse
Tags: accessibility, seo, performance, gutenberg, interactivity-api
Requires at least: 6.6
Tested up to: 7.0
Requires PHP: 8.2
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Lean editorial health, WCAG 2.1 AA accessibility, SEO, and Core Web Vitals audits inside Gutenberg, powered by modern WordPress Core APIs.

== Description ==

**WP Pulse** gives WordPress editors and engineering teams fast, deterministic pre-publish diagnostics without bloating the frontend or locking you into external SaaS platforms.

Built natively on modern WordPress Core APIs (`WP_HTML_Tag_Processor`, Interactivity API, Abilities API, and the WordPress 7.0 Core AI Client), WP Pulse inspects posts in single-pass PHP and surfaces actionable fixes where editors work.

= Key Features =

* **Deterministic 6-Rule Audit Engine:** Checks image `alt` text (with WCAG decorative-image awareness), semantic heading outlines, title/excerpt/featured-image completeness, link hygiene (`rel="noopener"`, insecure `http://`, generic anchors), block payload & Core Web Vitals budgets (LCP hero lazy-load warnings, image dimensions, nesting depth), and paragraph scannability.
* **Native Gutenberg Block Editor Sidebar:** Real-time Health Score ring, category filters, click-to-select block navigation, and one-click safe auto-fixes that preserve Gutenberg block comments and WordPress revisions.
* **WordPress 7.0 Core AI Client + Deterministic Fallback:** Optional human-in-the-loop draft suggestions for missing excerpts and image `alt` text powered by `wp_ai_client_prompt()` via `Settings -> Connectors` — with zero bundled vendor SDKs, zero plugin-stored API keys, and automatic deterministic extraction when no connector is configured.
* **Zero-React Frontend Health Badge (`wp-pulse/health-badge`):** Server-rendered dynamic block hydrated exclusively with the WordPress Interactivity API (`@wordpress/interactivity`). Hidden from anonymous visitors by default so editorial diagnostics never leak and full-page edge caching stays intact.
* **WordPress Abilities API Integration:** Registers three schema-validated, capability-gated abilities (`wp-pulse/audit-post`, `wp-pulse/site-health-summary`, `wp-pulse/apply-safe-fix`) for AI agents and MCP servers, backward-guarded for WordPress 6.6–6.8.
* **Site-Wide Editorial Dashboard:** Bounded, permission-scoped overview of site health averages, category breakdowns, and lowest-scoring posts under **WP Admin -> WP Pulse**.

= Privacy & External Services =

WP Pulse performs all auditing and deterministic suggestions locally inside your WordPress installation and transmits **zero telemetry** to external servers. If you configure an AI provider under WordPress 7.0 **Settings -> Connectors**, on-demand suggestion requests are routed solely through WordPress Core's AI Client to your chosen connector.

== Installation ==

1. Upload the `wp-pulse` plugin ZIP via **Plugins -> Add New -> Upload Plugin**, or extract it into `/wp-content/plugins/wp-pulse/`.
2. Activate **WP Pulse** in **Plugins -> Installed Plugins**.
3. Open **WP Admin -> WP Pulse** to view your site-wide editorial health summary, or open any post in the Block Editor and click the **WP Pulse** sidebar icon.
4. *(Optional, WordPress 7.0+)* Configure an AI provider under **Settings -> Connectors** to upgrade draft excerpt and `alt`-text suggestions from deterministic extraction to AI-generated drafts.

== Frequently Asked Questions ==

= Does WP Pulse require WordPress 7.0 or an AI API key? =

No. WP Pulse runs on WordPress 6.6+ and PHP 8.2+ with zero external API keys. Abilities API registration is guarded for WordPress 6.9+, and AI suggestions automatically use WordPress 7.0's Core AI Client when available or fall back cleanly to local deterministic extraction.

= Does WP Pulse load React or heavy JavaScript on my public site? =

No. The Gutenberg sidebar and Admin Dashboard load only inside wp-admin. The optional `wp-pulse/health-badge` block is server-rendered in PHP and uses only WordPress Core's lightweight Interactivity API module, and returns empty output for anonymous visitors unless `demoMode` is explicitly enabled on a public post.

= Are auto-fixes safe for Gutenberg block markup? =

Yes. All HTML mutations use WordPress Core's `WP_HTML_Tag_Processor` (never brittle regex replacement) and pass `wp_slash()` to `wp_update_post()`, preserving block JSON comments and creating standard WordPress revisions so any change can be undone.

= Does WP Pulse clean up after itself on uninstall? =

Yes. Uninstalling WP Pulse removes `_wp_pulse_audit_cache` post meta, the `wp_pulse_summary_epoch` option, and `wp_pulse_*` transients cleanly via `uninstall.php`.

== Screenshots ==

1. WP Pulse site-wide editorial health dashboard showing KPI totals, category averages, and prioritized posts requiring attention.
2. Gutenberg Block Editor sidebar displaying the live Health Score ring, category filters, and expandable issue cards.
3. Human-in-the-loop Suggest Fix card with AI Connector / Deterministic Fallback provenance badge and editable draft preview.
4. Frontend Interactivity API Health Badge block (`wp-pulse/health-badge`) showing interactive severity filtering with zero React payload.

== Changelog ==

= 1.0.0 =
* Initial release.
* Deterministic 6-rule PHP 8.2+ editorial audit engine with hash-validated post-meta caching and bounded summary rollups.
* Native Gutenberg Block Editor sidebar (`PluginSidebar`) and WP Admin site-wide dashboard.
* Server-rendered `wp-pulse/health-badge` dynamic block powered by the WordPress Interactivity API.
* WordPress 6.9+ Abilities API integration (`wp-pulse/audit-post`, `wp-pulse/site-health-summary`, `wp-pulse/apply-safe-fix`).
* WordPress 7.0 Core AI Client (`wp_ai_client_prompt`) integration with rate limiting, prompt-injection delimiting, and deterministic fallback.

== Upgrade Notice ==

= 1.0.0 =
Initial release of WP Pulse. Requires PHP 8.2+ and WordPress 6.6+ (WordPress 6.9+ recommended for Abilities API; 7.0+ for Core AI Connectors).
