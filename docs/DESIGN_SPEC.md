# WP Pulse — UI/UX Design Specification

**Version:** 1.0 (MVP Release 1)  
**Target Platform:** WordPress 6.9 / 7.0 (Gutenberg Block Editor + Interactivity API Frontend Block + WP Admin)  
**Design Standard:** Native WordPress Core / Automattic UI Harmony · WCAG 2.1 AA · Zero-Bloat Progressive Enhancement  

---

## 1. Design Philosophy & Visual Direction

**WP Pulse** is designed to feel like a first-party WordPress Core editorial feature—not a third-party marketing plugin bolted onto the admin interface.

1. **Core Visual Harmony:** Inherits WordPress Admin Color Schemes via `--wp-admin-theme-color`, uses `@wordpress/components` primitives inside Gutenberg, and extends `.wp-list-table` and WP Admin surface tokens on the Dashboard.
2. **Calm Editorial Precision:** High scannability inside tight constraints (`280px` Gutenberg sidebar width) with strict typographic hierarchy, tabular numerals for scores, and muted neutrals so severity indicators stand out immediately without visual noise.
3. **Human-in-the-Loop Transparency:** AI suggestions (WordPress 7.0 Core AI Client via `Settings → Connectors`) and deterministic fallbacks are clearly labeled with distinct provenance badges and presented as editable drafts—never silently applied.
4. **Accessible & Progressive by Default:** All status communication pairs color with iconography and explicit text labels. Every interactive control meets WCAG 2.1 AA contrast, keyboard navigation, ARIA live-region announcements, and `prefers-reduced-motion` expectations.

---

## 2. Design System & Tokens (`--wp-pulse-*`)

All three surfaces share a single token stylesheet (`src/styles/tokens.css`). WordPress core CSS variables are referenced first with hardened WCAG-compliant fallbacks so the plugin renders cleanly across Admin Color Schemes and frontend Block Themes.

### 2.1 CSS Custom Properties

```css
:root {
	/* Brand & Interactive Accent (inherits WP Admin Color Scheme) */
	--wp-pulse-accent: var(--wp-admin-theme-color, #3858e9);
	--wp-pulse-accent-hover: var(--wp-admin-theme-color-darker-10, #2145e6);
	--wp-pulse-accent-active: var(--wp-admin-theme-color-darker-20, #183ad6);
	--wp-pulse-accent-tint: color-mix(in srgb, var(--wp-pulse-accent) 8%, #ffffff);

	/* Surfaces & Borders (aligned with WordPress Core Gray Scale) */
	--wp-pulse-surface-base: #ffffff;
	--wp-pulse-surface-subtle: #f6f7f7;
	--wp-pulse-surface-sunken: #f0f0f1;
	--wp-pulse-border-subtle: #e0e0e0;
	--wp-pulse-border-card: #dcdcde;
	--wp-pulse-border-strong: #8c8f94; /* 3.28:1 on #fff (WCAG 1.4.11 UI boundary) */

	/* Text Hierarchy */
	--wp-pulse-text-primary: #1e1e1e;   /* 16.6:1 on #fff */
	--wp-pulse-text-secondary: #50575e; /* 7.34:1 on #fff, 6.44:1 on #f0f0f1 */
	--wp-pulse-text-inverse: #ffffff;

	/* Semantic: Healthy / Pass (Score 80–100) */
	--wp-pulse-healthy-text: #005a28;   /* 8.47:1 on #fff, 7.90:1 on #edfaef */
	--wp-pulse-healthy-stroke: #008a20; /* 4.51:1 on #fff */
	--wp-pulse-healthy-bg: #edfaef;
	--wp-pulse-healthy-border: #68de7c;

	/* Semantic: Warning / Needs Attention (Score 50–79) */
	--wp-pulse-warning-text: #7c4a03;   /* 7.39:1 on #fff, 7.00:1 on #fcf9e8 */
	--wp-pulse-warning-stroke: #996800; /* 4.84:1 on #fff (replaces low-contrast #dba617) */
	--wp-pulse-warning-bg: #fcf9e8;
	--wp-pulse-warning-border: #d9a426;

	/* Semantic: Critical / Action Required (Score 0–49) */
	--wp-pulse-critical-text: #8a181c;   /* 9.46:1 on #fff, 8.47:1 on #fcf0f1 */
	--wp-pulse-critical-stroke: #cc1818; /* 5.68:1 on #fff */
	--wp-pulse-critical-bg: #fcf0f1;
	--wp-pulse-critical-border: #e65054;

	/* Semantic: Info */
	--wp-pulse-info-text: #0a4b78;   /* 9.13:1 on #fff, 8.43:1 on #f0f6fc */
	--wp-pulse-info-stroke: #2271b1; /* 5.17:1 on #fff */
	--wp-pulse-info-bg: #f0f6fc;
	--wp-pulse-info-border: #72aee6;

	/* Provenance Badges (AI Connector vs Deterministic Fallback) */
	--wp-pulse-ai-text: #4b1d95;     /* 9.90:1 on #f5f0ff */
	--wp-pulse-ai-icon: #6d28d9;     /* 6.42:1 on #f5f0ff */
	--wp-pulse-ai-bg: #f5f0ff;
	--wp-pulse-ai-border: #c4b5fd;

	--wp-pulse-fallback-text: #3c434a; /* 9.90:1 on #f0f0f1 */
	--wp-pulse-fallback-icon: #50575e;
	--wp-pulse-fallback-bg: #f0f0f1;
	--wp-pulse-fallback-border: #c3c4c7;

	/* Typography */
	--wp-pulse-font-sans: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen-Sans, Ubuntu, Cantarell, "Helvetica Neue", sans-serif;
	--wp-pulse-font-mono: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, "Liberation Mono", "Courier New", monospace;

	--wp-pulse-text-2xl: 28px; /* Admin KPI numeric hero */
	--wp-pulse-text-xl: 23px;  /* Admin page H1 (.wrap h1) */
	--wp-pulse-text-lg: 20px;  /* Sidebar SVG ring numeric score */
	--wp-pulse-text-md: 15px;  /* Dashboard card heading */
	--wp-pulse-text-sm: 13px;  /* Gutenberg native body & issue title */
	--wp-pulse-text-xs: 12px;  /* Descriptions, captions, timestamps */
	--wp-pulse-text-2xs: 11px; /* Compact uppercase severity/provenance pills */

	/* Spacing (4px base grid) */
	--wp-pulse-space-1: 4px;
	--wp-pulse-space-2: 8px;
	--wp-pulse-space-3: 12px;
	--wp-pulse-space-4: 16px;
	--wp-pulse-space-5: 20px;
	--wp-pulse-space-6: 24px;
	--wp-pulse-space-8: 32px;

	/* Radii */
	--wp-pulse-radius-sm: 2px;      /* WP Core button/input default */
	--wp-pulse-radius-md: 4px;      /* Cards, inline alerts, draft boxes */
	--wp-pulse-radius-lg: 8px;      /* Frontend drawer, dashboard cards */
	--wp-pulse-radius-pill: 9999px; /* Severity badges, filter pills */

	/* Elevation & Focus */
	--wp-pulse-shadow-sm: 0 1px 2px rgba(0, 0, 0, 0.05);
	--wp-pulse-shadow-drawer: 0 4px 16px rgba(0, 0, 0, 0.08);
	--wp-pulse-focus-ring: 0 0 0 1.5px var(--wp-pulse-accent);
	--wp-pulse-focus-ring-offset: 0 0 0 2px #ffffff, 0 0 0 4px var(--wp-pulse-accent);

	/* Motion */
	--wp-pulse-duration-fast: 150ms;
	--wp-pulse-duration-normal: 250ms;
	--wp-pulse-ease: cubic-bezier(0.2, 0, 0, 1);
}

@media (prefers-reduced-motion: reduce) {
	:root {
		--wp-pulse-duration-fast: 0.01ms;
		--wp-pulse-duration-normal: 0.01ms;
	}
}
```

### 2.2 Score Band & Severity Mapping

| Score Band / Severity | Range / Level | Label | Stroke / Icon Token | Text Token | Surface Token | Icon (`@wordpress/icons` or 16px SVG) |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| **Healthy** | `80–100` | `Healthy` | `--wp-pulse-healthy-stroke` | `--wp-pulse-healthy-text` | `--wp-pulse-healthy-bg` | Circle Check |
| **Needs Attention** | `50–79` | `Needs Attention` | `--wp-pulse-warning-stroke` | `--wp-pulse-warning-text` | `--wp-pulse-warning-bg` | Triangle Alert |
| **Action Required** | `0–49` | `Action Required` | `--wp-pulse-critical-stroke` | `--wp-pulse-critical-text` | `--wp-pulse-critical-bg` | Octagon / Circle X |
| **Critical Issue** | `critical` | `Critical` | `--wp-pulse-critical-stroke` | `--wp-pulse-critical-text` | `--wp-pulse-critical-bg` | Filled Exclamation Circle |
| **Warning Issue** | `warning` | `Warning` | `--wp-pulse-warning-stroke` | `--wp-pulse-warning-text` | `--wp-pulse-warning-bg` | Warning Triangle |
| **Info Issue** | `info` | `Info` | `--wp-pulse-info-stroke` | `--wp-pulse-info-text` | `--wp-pulse-info-bg` | Info Circle |

### 2.3 Shared Typography Rules

- **Numeric Alignment:** Apply `font-variant-numeric: tabular-nums;` to all Health Scores, KPI totals, issue counts, and character counters so numbers never jitter during updates.
- **Line Lengths & Wrapping:** Inside the `280px` Gutenberg sidebar, enforce `overflow-wrap: anywhere` on selectors/URLs and never rely on horizontal scroll for critical content.

---

## 3. Surface 1: Gutenberg Block Editor Sidebar (`PluginSidebar`)

### 3.1 Registration & Spatial Constraints

- **Registration:** `@wordpress/editor` (with `@wordpress/edit-post` fallback if needed) `PluginSidebar` (`name="wp-pulse-sidebar"`, `title="WP Pulse"`, `icon={ PulseIcon }`) + `PluginSidebarMoreMenuItem`.
- **Width Budget:** Gutenberg's `.interface-complementary-area` is `280px` wide on desktop. With `16px` horizontal padding (`--wp-pulse-space-4`), usable content width is **`248px`**. Every sub-component is designed vertically for `248px` with zero horizontal overflow.

### 3.2 Layout Architecture (Top to Bottom)

```text
┌────────────────────────────────────┐  ← 280px Gutenberg Sidebar (248px inner)
│  WP Pulse                     [×]  │  ← Core PluginSidebar header
├────────────────────────────────────┤
│  ╭─────╮   Needs Attention         │  ← Score Header Block
│  │  72 │   1 Critical · 2 Warnings │
│  ╰─────╯   [↻ Re-scan]             │
│                                    │
│  A11y 65   SEO 80   Perf 90  Ed 75 │  ← 2×2 Compact Category Sub-score Strip
├────────────────────────────────────┤
│  [All (5)] [A11y (2)] [SEO (1)]    │  ← Wrapping Filter Pills (aria-pressed)
│  [Perf (1)] [Editorial (1)]        │
├────────────────────────────────────┤
│ ▌[● Critical] Accessibility     ▾ │  ← Expanded Issue Card (3px left accent)
│ ▌Image block is missing alt text   │
│ ▌                                  │
│ ▌Add concise descriptive alt text  │
│ ▌for screen readers.               │
│ ▌                                  │
│ ▌[⌖ Select block]                  │  ← Click-to-focus block button
│ ▌[✦ Suggest Fix]                   │  ← Triggers /suggest endpoint
│ ▌                                  │
│ ▌┌──────────────────────────────┐  │  ← Inline Editable Draft Card
│ ▌│ [✦ AI Connector]   74 / 125  │  │     (or [⚙ Deterministic Fallback])
│ ▌│ ┌──────────────────────────┐ │  │
│ ▌│ │ Editor reviewing layout  │ │  │  ← Editable TextareaControl
│ ▌│ │ wireframe on laptop...   │ │  │
│ ▌│ └──────────────────────────┘ │  │
│ ▌│ [Apply Fix] [↻]    [Dismiss] │  │  ← Explicit approval action
│ ▌└──────────────────────────────┘  │
├────────────────────────────────────┤
│ ▌[▲ Warning] Editorial          ▸ │  ← Collapsed Issue Card (deterministic fix)
│ ▌External link missing rel=noopener│
└────────────────────────────────────┘
```

### 3.3 Component Specifications

#### A. Health Score SVG Ring (`64×64px`)
- **Geometry:** `<svg viewBox="0 0 64 64" width="64" height="64" aria-hidden="true">`, center `(32, 32)`, `r="26"`, `stroke-width="6"`, circumference `C = 163.36`.
- **Track:** `stroke="#e0e0e0"`, `fill="none"`.
- **Progress Arc:** `transform="rotate(-90 32 32)"`, `stroke-linecap="round"`, `stroke-dasharray="163.36"`, `stroke-dashoffset={ 163.36 * (1 - score / 100) }`, stroke color mapped to score band (`--wp-pulse-healthy-stroke`, `--wp-pulse-warning-stroke`, or `--wp-pulse-critical-stroke`).
- **Animation:** `transition: stroke-dashoffset var(--wp-pulse-duration-normal) var(--wp-pulse-ease);` (disabled when `prefers-reduced-motion: reduce`).
- **Center Label:** Centered `<span>` (`20px`, `font-weight: 700`, `tabular-nums`, `--wp-pulse-text-primary`) displaying integer `0–100`.
- **Accessible Wrapper:** Parent container includes `<span className="screen-reader-text">Editorial health score: {score} out of 100, {bandLabel}</span>`.

#### B. Score Meta & Category Sub-Scores
- Right of SVG ring (`flex: 1; min-width: 0;`):
  - Band label (`13px`, `font-weight: 600`, semantic band text token).
  - Issue summary line (`12px`, `--wp-pulse-text-secondary`): e.g., `1 Critical · 2 Warnings · 1 Info`.
  - Compact `<Button variant="secondary" size="small" icon={ update }>Re-scan</Button>` (`margin-top: 6px`).
- Below ring (`margin-top: 12px`, `display: grid; grid-template-columns: 1fr 1fr; gap: 6px;`):
  - Four micro sub-score tiles (`Accessibility`, `SEO`, `Performance`, `Editorial`) on `--wp-pulse-surface-subtle` (`padding: 6px 8px`, `border-radius: 4px`): category name left (`11px`, secondary text), numeric score right (`12px`, `font-weight: 600`, `tabular-nums`) + thin `3px` bottom progress bar in the category's band stroke color.

#### C. Category Filter Bar
- Container: `<div role="group" aria-label="Filter issues by category" className="wp-pulse-filter-bar">` with `display: flex; flex-wrap: wrap; gap: 4px; padding: 12px 16px; border-bottom: 1px solid var(--wp-pulse-border-subtle);`.
- Pills: `All ({total})`, `Accessibility ({n})`, `SEO ({n})`, `Performance ({n})`, `Editorial ({n})`.
- Styling: `min-height: 28px`, `padding: 4px 8px`, `font-size: 12px`, `border-radius: var(--wp-pulse-radius-pill)`.
  - Default: `background: var(--wp-pulse-surface-base)`, `border: 1px solid var(--wp-pulse-border-card)`, `color: var(--wp-pulse-text-primary)`.
  - Active (`aria-pressed="true"`): `background: var(--wp-pulse-accent)`, `border-color: var(--wp-pulse-accent)`, `color: #ffffff`, `font-weight: 600`.
  - Hover (inactive): `background: var(--wp-pulse-surface-sunken)`.
  - Focus-visible: `box-shadow: var(--wp-pulse-focus-ring-offset)`.

#### D. Issue Card
- Container: `border: 1px solid var(--wp-pulse-border-card)`, `border-left: 3px solid {severity-stroke}`, `border-radius: var(--wp-pulse-radius-md)`, `background: var(--wp-pulse-surface-base)`, `margin-bottom: 8px`.
- **Header Trigger Button** (`width: 100%`, `padding: 10px 10px 10px 12px`, `text-align: left`, `aria-expanded`):
  - Meta row (`display: flex; align-items: center; justify-content: space-between; gap: 6px; margin-bottom: 4px;`):
    - Left: Severity badge pill (`11px`, icon + label, semantic bg/text) + Category label (`11px`, `--wp-pulse-text-secondary`).
    - Right: `chevronDown` / `chevronUp` (`16px`).
  - Title/Message (`13px`, `line-height: 1.4`, `font-weight: 500`, `--wp-pulse-text-primary`).
- **Expanded Body** (`padding: 0 10px 12px 12px`, `border-top: 1px solid var(--wp-pulse-border-subtle)`):
  - Recommendation copy (`12px`, `line-height: 1.5`, `--wp-pulse-text-secondary`, `margin: 8px 0`).
  - **Click-to-Focus Block Hint** (shown when `issue.blockClientId` is non-empty):
    - `<Button variant="link" size="small" className="wp-pulse-focus-block-btn">` with target/crosshair icon + `"Select block in editor"`.
    - Behavior: Calls `dispatch('core/block-editor').selectBlock(issue.blockClientId)` and smoothly scrolls the editor canvas to the selected block (respecting `prefers-reduced-motion`).
    - If `blockClientId` is null (e.g., post-level excerpt/title issue), omit the block button and show a subtle location cue (`"Applies to: Post Excerpt"`).
  - **Action Row** (`display: flex; flex-wrap: wrap; gap: 8px; margin-top: 10px;`):
    - **Deterministic Auto-Fixable Issue** (`link-hygiene`, etc.): `<Button variant="secondary" size="small">Apply Fix</Button>`.
    - **AI-Suggestible Issue** (`missing-image-alt`, `meta-completeness` missing excerpt): `<Button variant="secondary" size="small">Suggest Fix</Button>` with 14px sparkle icon.

#### E. "Suggest Fix" Editable Draft Card (Human-in-the-Loop)
- Appears inline beneath the issue's action row (`margin-top: 10px; padding: 10px; border-radius: var(--wp-pulse-radius-md); background: var(--wp-pulse-surface-subtle); border: 1px solid var(--wp-pulse-border-card);`).
- **Provenance Header** (`display: flex; align-items: center; justify-content: space-between; gap: 6px; margin-bottom: 8px;`):
  - **AI Connector Mode:** Pill `[✦ AI Connector]` (`--wp-pulse-ai-bg`, `--wp-pulse-ai-text`, `border: 1px solid var(--wp-pulse-ai-border)`).
  - **Deterministic Fallback Mode:** Pill `[⚙ Deterministic Fallback]` (`--wp-pulse-fallback-bg`, `--wp-pulse-fallback-text`, `border: 1px solid var(--wp-pulse-fallback-border)`).
  - **Live Character Counter:** Right-aligned `11px` `tabular-nums` (`142 / 155` for excerpt; `68 / 125` for `alt`). Colored `--wp-pulse-healthy-text` when within target bounds, `--wp-pulse-warning-text` if exceeding recommended max.
- **Fallback Educational Hint** (shown only when `source === 'fallback'`):
  - Compact `11px` helper text (`--wp-pulse-text-secondary`, `margin-bottom: 8px`):  
    `"Deterministic fallback. Connect an AI provider under Settings → Connectors for AI suggestions."` (links `Settings → Connectors` to `/wp-admin/options-connectors.php` or `options-general.php` opening in a new tab with `rel="noopener noreferrer"`).
- **Editable Field:** `@wordpress/components` `<TextareaControl>` (`rows={3}`, label `"Draft excerpt"` or `"Draft alt text"`, `__nextHasNoMarginBottom`), pre-populated with sanitized suggestion text so the editor can refine wording before committing.
- **Confirmation Actions** (`display: flex; align-items: center; gap: 6px; margin-top: 8px;`):
  - `<Button variant="primary" size="small" disabled={!draft.trim() || isApplying} isBusy={isApplying}>Apply Fix</Button>`
  - `<Button variant="tertiary" size="small" label="Regenerate suggestion" icon={ update } onClick={onRegenerate} />`
  - `<Button variant="tertiary" size="small" onClick={onDismiss}>Dismiss</Button>` (pushed right via `margin-left: auto`).

### 3.4 Sidebar Interactive & Edge States

| State | Visual Specification | Accessibility / Screen Reader Behavior |
| :--- | :--- | :--- |
| **Initial Loading** | Skeleton SVG ring + 3 stacked placeholder cards (`64px` height, `#f0f0f1` pulse shimmer; static fill under reduced motion). | Container `aria-busy="true"`; `speak('Running editorial health audit…', 'polite')`. |
| **Re-scanning (Warm)** | Previous score & cards remain visible at `opacity: 0.65` (zero layout shift); `Re-scan` button sets `isBusy={true}` and label `"Scanning…"`. | `aria-busy="true"` on report region; announces new score on completion. |
| **100% Healthy (Empty Issues)** | Green score ring (`100`), centered positive card: `32px` green circle-check icon, heading `"All checks passed"`, body `"No accessibility, SEO, performance, or editorial issues detected."`, muted `"Last audited"` timestamp. | Live announcement: `"Editorial health score updated: 100 out of 100. All checks passed."` |
| **Empty Filter Match** | Muted message inside issue list: `"No {Category} issues found."` + `<Button variant="link">Show all issues</Button>`. | Live announcement: `"Showing 0 Performance issues."` |
| **Dirty / Unsaved Post** | Subtle sticky or bottom-of-header bar (`--wp-pulse-surface-subtle`, `12px`): `"Post has unsaved changes. Save or Re-scan to refresh."` | Non-intrusive text (does not steal focus or fire live alerts while typing). |
| **AI Suggesting** | Draft container expands immediately with inline `<Spinner />` + `"Generating draft suggestion…"`; `Suggest Fix` button disabled. | `aria-live="polite"` status text inside draft box. |
| **Applying Fix** | `Apply Fix` button shows `isBusy={true}` + `"Applying…"`; textarea becomes `readOnly`. On success: draft closes, fresh audit renders, dismissible inline `<Notice status="success">` appears at top of sidebar (`"Fix applied. Score updated to 84."`). | `speak('Fix applied. Health score updated to 84 out of 100.', 'polite')`. Focus moves cleanly to the success notice or next issue card. |
| **Error (API / Network / 403)** | `<Notice status="error" isDismissible={false}>` displaying safe human-readable error copy + `"Retry"` button. | `role="alert"` (handled natively by WP `Notice` or `speak(..., 'assertive')`). |

---

## 4. Surface 2: Interactivity API Frontend Block (`wp-pulse/health-badge`)

### 4.1 Architectural & UX Principles

- **SSR-First, Zero React:** Rendered entirely in PHP (`render.php`) and hydrated solely via `@wordpress/interactivity` (`viewScriptModule`). Zero React or `@wordpress/components` code is shipped to the frontend.
- **Visibility & Demo Mode:**
  - By default, `render.php` returns an empty string for visitors lacking `edit_posts` capability so editorial diagnostics never leak publicly.
  - When the block's `demoMode` attribute is `true` (used in WordPress Playground), the block renders for all visitors and includes a subtle `"Demo"` badge pill inside the drawer header.
- **Theme Isolation:** Scoped cleanly under `.wp-block-wp-pulse-health-badge` with defensive typography, `box-sizing: border-box`, and explicit high-contrast `--wp-pulse-*` surfaces/inks so the widget remains readable on light, dark, or serif block themes (Twenty Twenty-Four, Twenty Twenty-Five, etc.).

### 4.2 Component Anatomy (Collapsed Pill → Expanded Inline Drawer)

An **inline expanding accordion drawer** is chosen over a fixed floating overlay so it never collides with theme sticky headers, cookie banners, or WordPress Playground toolbars, and remains naturally focusable in document tab order.

```text
COLLAPSED STATE (Compact Pill)
┌──────────────────────────────────────────────────────────┐
│ ●  WP Pulse  │  72/100  │  1 Critical · 2 Warnings    ▾  │
└──────────────────────────────────────────────────────────┘

EXPANDED STATE (Pill + Inline Drawer, max-width: 680px)
┌──────────────────────────────────────────────────────────┐
│ ●  WP Pulse  │  72/100  │  1 Critical · 2 Warnings    ▴  │
├──────────────────────────────────────────────────────────┤
│ Editorial Health Breakdown             [Demo]  2m ago    │
│ ┌────────────┐ ┌────────────┐ ┌────────────┐ ┌─────────┐ │
│ │ A11y   65  │ │ SEO    80  │ │ Perf   90  │ │ Ed  75  │ │
│ └────────────┘ └────────────┘ └────────────┘ └─────────┘ │
│                                                          │
│ Filter: [All (4)] [Critical (1)] [Warning (2)] [Info (1)]│
│                                                          │
│ ┌──────────────────────────────────────────────────────┐ │
│ │▌[● Critical] Accessibility                           │ │
│ │▌Image is missing descriptive alt text                │ │
│ │▌Add concise alt text describing the image content.   │ │
│ └──────────────────────────────────────────────────────┘ │
│ ┌──────────────────────────────────────────────────────┐ │
│ │▌[▲ Warning] Editorial                                │ │
│ │▌External link opens in new tab without rel=noopener  │ │
│ │▌Add rel="noopener noreferrer" to prevent tabnabbing. │ │
│ └──────────────────────────────────────────────────────┘ │
│                                                          │
│ [Edit post in Gutenberg →]                    [Close ×]  │
└──────────────────────────────────────────────────────────┘
```

### 4.3 Interactive Behavior & Interactivity API Directive Mapping

| UI Element | HTML Semantics | Interactivity API Directives (`data-wp-*`) | Visual / Responsive Spec |
| :--- | :--- | :--- | :--- |
| **Root Block Wrapper** | `<section class="wp-block-wp-pulse-health-badge" aria-label="Editorial health report">` | `data-wp-interactive="wp-pulse/health-badge"`, `data-wp-context='{...}'`, `data-wp-on--keydown="actions.handleKeydown"` | `max-width: 680px; font-family: var(--wp-pulse-font-sans);` |
| **Toggle Pill Button** | `<button type="button" class="wp-pulse-pill" aria-controls="wp-pulse-drawer-{id}">` | `data-wp-on--click="actions.toggleDrawer"`, `data-wp-bind--aria-expanded="context.isOpen"` | `min-height: 44px; padding: 8px 14px; border-radius: var(--wp-pulse-radius-pill);` (switches bottom radius to `0` or uses subtle gap when expanded), `1px solid var(--wp-pulse-border-strong)`, background `--wp-pulse-surface-base`. Score dot (`10×10px`) + `"WP Pulse"` (`13px` bold) + score badge (`72/100`) + severity tally (`12px`) + rotating `16px` chevron. |
| **Drawer Panel** | `<div id="wp-pulse-drawer-{id}" class="wp-pulse-drawer" role="region" aria-label="Editorial audit issues">` | `data-wp-bind--hidden="!context.isOpen"`, `data-wp-class--is-open="context.isOpen"` | `margin-top: 8px; padding: 16px; border-radius: var(--wp-pulse-radius-lg); border: 1px solid var(--wp-pulse-border-card); background: var(--wp-pulse-surface-base); box-shadow: var(--wp-pulse-shadow-drawer);` |
| **Severity Filter Pills** | `<div role="group" aria-label="Filter issues by severity">` containing `<button type="button">` (`all`, `critical`, `warning`, `info`) | `data-wp-on--click="actions.setFilter"`, `data-wp-bind--aria-pressed="state.isFilterActive"`, `data-wp-class--is-active="state.isFilterActive"` | `min-height: 36px` (`44px` on touch devices via `@media (pointer: coarse)`), `padding: 6px 12px`, `border-radius: var(--wp-pulse-radius-pill)`. Active pill fills with `--wp-pulse-text-primary` (`#1e1e1e`) + `#ffffff` text (high contrast regardless of frontend theme accent). |
| **Live Filter Status** | `<p class="wp-pulse-sr-only" aria-live="polite">` | `data-wp-text="state.filterStatusText"` | Visually hidden live region announcing e.g. `"Showing 1 critical issue."` |
| **Issue Items** | `<ul class="wp-pulse-issue-list">` / `<li class="wp-pulse-issue-item" data-severity="...">` | `data-wp-bind--hidden="!state.isIssueVisible"` | `border: 1px solid var(--wp-pulse-border-subtle); border-left: 3px solid {severity-stroke}; border-radius: 4px; padding: 12px; margin-bottom: 8px; background: var(--wp-pulse-surface-subtle);` |
| **Filtered Empty State** | `<p class="wp-pulse-empty-filter">` | `data-wp-bind--hidden="state.hasVisibleIssues"` | Centered subtle text: `"No issues match this severity filter."` |
| **Footer Actions** | `<div class="wp-pulse-drawer-footer">` | Close button: `data-wp-on--click="actions.closeDrawer"` | Left: `"Edit post in Gutenberg →"` link (only rendered in PHP if `current_user_can('edit_post', $post_id)`). Right: subtle `"Close"` button. Pressing `Escape` anywhere inside the block closes the drawer and returns focus to the Toggle Pill button. |

### 4.4 Frontend Block States

- **100% Healthy:** Pill shows green dot + `"100/100"` + `"All checks passed"`. Expanded drawer hides filter bar and displays a positive confirmation panel with the 4 category scores (`100` each).
- **No Cached Audit Available:** PHP computes a fresh lightweight audit on render (using the `< 50ms` deterministic engine) or, if disabled/unavailable, renders a neutral pill `"WP Pulse · Not yet audited"`.
- **Gutenberg Canvas Preview (`edit.tsx`):** Displays the compact pill preview with `<InspectorControls>` panel offering two clean toggles:
  1. `Show in public demo mode` (`ToggleControl` — helper text explaining default visibility is editors only).
  2. `Expanded by default` (`ToggleControl`).

---

## 5. Surface 3: WP Admin Site-Wide Dashboard (`WP Pulse`)

### 5.1 Navigation Placement & Container

- **Menu Placement:** Top-level WP Admin menu item **`WP Pulse`** (`slug: wp-pulse`, capability `edit_posts`, custom monochrome `20×20` SVG pulse dashicon, positioned just below `Tools` at menu position `76`). Keeps a single screen with zero submenu clutter while giving evaluators immediate visibility in WordPress Playground.
- **Container:** Standard `.wrap.wp-pulse-dashboard` (`max-width: 1200px`). Inherits WP Admin background (`#f0f0f1`), crisp white `.wp-pulse-card` surfaces (`#ffffff`, `1px solid #c3c4c7`, `border-radius: 4px`, `box-shadow: 0 1px 1px rgba(0, 0, 0, 0.04)`).

### 5.2 Layout Wireframe

```text
┌────────────────────────────────────────────────────────────────────────────┐
│ WP Pulse  [↻ Refresh Summary]          AI: Connected (or Fallback · Setup) │
│ Audited 24 posts · Last updated 2 mins ago                                 │
├────────────────────────────────────────────────────────────────────────────┤
│ ┌───────────────┐ ┌───────────────┐ ┌───────────────┐ ┌──────────────────┐ │
│ │ ╭───╮  78/100 │ │ 24            │ │ 5             │ │ 58%  (14 / 24)   │ │
│ │ │78 │  Needs  │ │ Posts Audited │ │ Critical      │ │ Healthy Posts    │ │
│ │ ╰───╯  Attn.  │ │ 18 Pub · 6 Dr │ │ Across 4 post │ │ Score 80 or above│ │
│ └───────────────┘ └───────────────┘ └───────────────┘ └──────────────────┘ │
├────────────────────────────────────────────────────────────────────────────┤
│ Category Health Breakdown                                                  │
│ Accessibility  [████████████░░░░░░░░]  71/100   9 issues (4 critical)      │
│ SEO            [███████████████░░░░░]  82/100   5 issues                   │
│ Performance    [██████████████████░░]  91/100   2 issues                   │
│ Editorial      [█████████████░░░░░░░]  76/100   6 issues                   │
├────────────────────────────────────────────────────────────────────────────┤
│ Posts Requiring Attention                                                  │
│ [All (24)] [Critical (3)] [Needs Attn (7)] [Healthy (14)]                  │
│ [Category: All ▾] [Status: All ▾]      [Search title...] [Sort: Lowest ▾]  │
│ ┌────────────────────────────────────────────────────────────────────────┐ │
│ │ Post Title                 │ Score  │ Issues             │ Audited│Act │ │
│ ├────────────────────────────┼────────┼────────────────────┼────────┼────┤ │
│ │ Launch Announcement  Draft │ ● 42   │ 2 Crit · 2 Warn    │ 4m ago │Edit│ │
│ │ Post                       │ ████░░ │ missing-image-alt  │        │    │ │
│ ├────────────────────────────┼────────┼────────────────────┼────────┼────┤ │
│ │ Q4 Performance Deep Dive   │ ▲ 64   │ 3 Warn · 1 Info    │ 1h ago │Edit│ │
│ │ Post                       │ ██████ │ heading-hierarchy  │        │    │ │
│ └────────────────────────────────────────────────────────────────────────┘ │
└────────────────────────────────────────────────────────────────────────────┘
```

### 5.3 Section Specifications

#### A. Header Bar & AI Status Indicator
- Left: Native `<h1 className="wp-heading-inline">WP Pulse</h1>` + `<button className="page-title-action">Refresh Summary</button>` (triggers fresh `GET /summary?refresh=1`).
- Right: Compact provenance status chip:
  - If `wp_supports_ai()` is true: `[✦ AI Connector Active]` (`--wp-pulse-ai-bg`, `--wp-pulse-ai-text`).
  - If unavailable: `[⚙ Deterministic Mode]` + link `"Configure Connectors"` → `Settings → Connectors`.
- Sub-line (`13px`, `--wp-pulse-text-secondary`): `"Audited {count} recent posts · Cached summary updated {relativeTime}."`

#### B. KPI Summary Strip (4-Card Grid)
- Grid: `display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 16px; margin: 16px 0 20px;`.
- Card Padding: `16px 20px`.
  1. **Average Site Health:** `52×52px` SVG ring + `28px` bold score (`78`) + `/100` muted suffix + band badge pill.
  2. **Posts Audited:** `28px` bold count + label `"Posts Audited"` + sub-line `"{published} Published · {draft} Drafts"`.
  3. **Critical Issues:** `28px` bold count colored `--wp-pulse-critical-text` (or `--wp-pulse-healthy-text` if `0`) + label `"Critical Issues"` + sub-line `"Across {affectedPosts} posts"`.
  4. **Healthy Posts (80+):** `28px` bold percentage (`58%`) + label `"Healthy Posts"` + sub-line `"{healthyCount} of {total} posts"`.

#### C. Category Breakdown Card
- Full-width `.wp-pulse-card` (`padding: 20px; margin-bottom: 20px;`).
- Heading: `<h2 className="wp-pulse-card-title">Category Health Breakdown</h2>` (`15px`, `font-weight: 600`).
- Four rows (`display: grid; grid-template-columns: 120px 1fr 72px 170px; align-items: center; gap: 16px; padding: 10px 0;`):
  1. Category name (`13px`, `font-weight: 600`, clickable button to filter table below by that category).
  2. Progress track (`height: 8px; border-radius: 9999px; background: var(--wp-pulse-surface-sunken); overflow: hidden;`) with fill bar colored by that category's score band (`role="progressbar" aria-valuenow={score} aria-valuemin="0" aria-valuemax="100" aria-label="{Category} average score"`).
  3. Numeric score (`13px`, `font-weight: 700`, `tabular-nums`, right-aligned: `71 / 100`).
  4. Issue count summary (`12px`, `--wp-pulse-text-secondary`, right-aligned: `"9 issues (4 critical)"`).

#### D. Filterable Worst-Scoring Posts Table
- Wrapped in `.wp-pulse-card` or native WP `.tablenav` + `<table className="wp-list-table widefat fixed striped wp-pulse-posts-table">`.
- **Filter Controls Row:**
  - Score Band Tabs (`role="group" aria-label="Filter posts by health score"`): `All ({n})`, `Critical (<50) ({n})`, `Needs Attention (50–79) ({n})`, `Healthy (80+) ({n})`.
  - Dropdowns: `Category` (`All categories`, `Accessibility`, `SEO`, `Performance`, `Editorial`) and `Post Status` (`All`, `Published`, `Draft`).
  - Search & Sort: `<input type="search" aria-label="Filter posts by title" placeholder="Search posts…">` + `<select aria-label="Sort posts">` (`Lowest score first` default, `Most critical issues`, `Highest score first`, `Recently audited`).
- **Columns:**
  1. **Post Title (`34%`):** Bold link to Gutenberg editor (`edit_url`), inline `.post-state` muted label (`— Draft`) if draft, post type caption (`Post` / `Page`) below.
  2. **Health Score (`14%`):** Inline severity icon + numeric score (`42 / 100`, `tabular-nums`, semantic color) + compact `56px × 4px` progress micro-bar underneath.
  3. **Issues (`24%`):** Inline compact chips (`2 Critical`, `2 Warning`, `1 Info`) + subtle monospace slug of highest-priority rule (`missing-image-alt`) underneath so editors know the top blocker at a glance.
  4. **Last Audited (`14%`):** Relative time (`4 mins ago`) with exact ISO timestamp in `title` / `<time dateTime="...">`.
  5. **Action (`14%`, right-aligned):** `<a href="{edit_url}" className="button button-secondary button-small">Edit in Gutenberg</a>` (minimum `32px` height desktop, `44px` on mobile).

### 5.4 Dashboard States

| State | Visual Specification |
| :--- | :--- |
| **Loading** | 4 KPI card skeletons + 4 bar skeletons + 5 table row skeletons (`aria-busy="true"`). |
| **Zero Posts on Site** | Centered empty state inside table card: `"No posts available to audit yet."` + primary WP button `"Create New Post"` (`post-new.php`). |
| **All Posts Healthy (100%)** | Subtle green `.notice.notice-success.inline` banner above table (`"Great work! All audited posts score 80 or higher."`) while keeping the table browsable. |
| **Empty Filter / Search Match** | Full-width table row (`colSpan={5}`): `"No posts match your current filters."` + `"Reset filters"` link button. |
| **API / Permission Error** | Native WP Admin `.notice.notice-error` above KPI strip with `"Retry"` button. |

---

## 6. Accessibility Architecture (WCAG 2.1 AA)

### 6.1 Verified Contrast Matrix

| Foreground | Background | Ratio | Requirement | Status |
| :--- | :--- | :--- | :--- | :--- |
| `#1e1e1e` (Primary Text) | `#ffffff` (Base Surface) | **16.67:1** | `>= 4.5:1` (Normal text) | Pass |
| `#50575e` (Secondary Text) | `#ffffff` / `#f0f0f1` | **7.34:1 / 6.44:1** | `>= 4.5:1` (Normal text) | Pass |
| `#3858e9` (WP Accent Fallback) | `#ffffff` | **5.60:1** | `>= 4.5:1` (Links / Text) | Pass |
| `#ffffff` (Active Pill Text) | `#3858e9` (Active Pill BG) | **5.60:1** | `>= 4.5:1` (Normal text) | Pass |
| `#8c8f94` (Strong UI Border) | `#ffffff` | **3.28:1** | `>= 3.0:1` (UI components) | Pass |
| `#005a28` (Healthy Text) | `#edfaef` (Healthy Pill BG) | **7.90:1** | `>= 4.5:1` (Badge text) | Pass |
| `#008a20` (Healthy Ring Stroke) | `#ffffff` | **4.51:1** | `>= 3.0:1` (Graphical UI) | Pass |
| `#7c4a03` (Warning Text) | `#fcf9e8` (Warning Pill BG) | **7.00:1** | `>= 4.5:1` (Badge text) | Pass |
| `#996800` (Warning Ring Stroke) | `#ffffff` | **4.84:1** | `>= 3.0:1` (Graphical UI) | Pass |
| `#8a181c` (Critical Text) | `#fcf0f1` (Critical Pill BG) | **8.47:1** | `>= 4.5:1` (Badge text) | Pass |
| `#cc1818` (Critical Ring Stroke) | `#ffffff` | **5.68:1** | `>= 3.0:1` (Graphical UI) | Pass |
| `#0a4b78` (Info Text) | `#f0f6fc` (Info Pill BG) | **8.43:1** | `>= 4.5:1` (Badge text) | Pass |
| `#4b1d95` (AI Connector Text) | `#f5f0ff` (AI Pill BG) | **9.90:1** | `>= 4.5:1` (Badge text) | Pass |

### 6.2 Keyboard Navigation & Focus Management

1. **Logical Tab Order:** Every surface follows natural DOM reading order: Header actions → Filter pills → Issue list / Table rows → Action controls.
2. **Activation & Dismissal:**
   - All filter pills, issue headers, and drawer toggles are native `<button type="button">` elements supporting `Enter` and `Space`.
   - Pressing `Escape` inside an open Interactivity API drawer closes it and programmatically returns focus to the `.wp-pulse-pill` trigger button.
   - Pressing `Dismiss` on an inline AI draft box in Gutenberg returns focus to the `"Suggest Fix"` button of that issue card.
3. **Focus Visibility:** Never remove `outline` without replacing it with `--wp-pulse-focus-ring-offset`. Support `@media (forced-colors: active)` by using `outline: 2px solid transparent` on buttons/pills and `border: 1px solid CanvasText` so Windows High Contrast mode preserves all boundaries.

### 6.3 ARIA Live Regions & Announcements

| Event | Mechanism | Announcement Text Example |
| :--- | :--- | :--- |
| Gutenberg audit completes / updates | `@wordpress/a11y` `speak(msg, 'polite')` | `"Editorial health score updated: 84 out of 100, Healthy. 2 issues remaining."` |
| Gutenberg category filter changed | `@wordpress/a11y` `speak(msg, 'polite')` | `"Showing 2 Accessibility issues."` |
| Fix applied successfully | `@wordpress/a11y` `speak(msg, 'polite')` | `"Fix applied. Re-scanning post…"` → `"Health score updated to 84 out of 100."` |
| API / Fix error | `<Notice status="error">` (`role="alert"`) | `"Unable to apply fix. Please try again."` |
| Frontend Interactivity filter changed | `<p class="wp-pulse-sr-only" aria-live="polite" data-wp-text="state.filterStatusText">` | `"Showing 1 critical issue."` |
| Dashboard filter / refresh completes | Dedicated `<div className="screen-reader-text" role="status" aria-live="polite">` | `"Showing 3 critical posts sorted by lowest score."` |

---

## 7. Responsive Breakpoints

Aligned strictly with WordPress Admin (`782px`) and Gutenberg responsive thresholds:

| Surface | Desktop (`>= 1024px`) | Tablet (`782px – 1023px`) | Mobile (`<= 781px`) |
| :--- | :--- | :--- | :--- |
| **Gutenberg Sidebar** | Fixed `280px` complementary panel (`248px` inner width); 2×2 sub-score grid; wrapping filter pills. | Fixed `280px` panel (same layout). | Gutenberg renders sidebar as full-viewport `100vw` sheet; sub-score strip expands to 4-col (`>= 480px`) or stays 2×2 (`< 480px`); buttons bump to `min-height: 40px`. |
| **Interactivity API Block** | Inline pill + `max-width: 680px` drawer; 4-column category score strip inside drawer. | Same `100%` fluid width up to `680px`. | `<= 480px`: Pill wraps severity summary onto a crisp 2nd line; category scores switch to 2×2 grid; filter pills wrap with `min-height: 44px` tap targets. |
| **WP Admin Dashboard** | 4-column KPI strip; 4-column category breakdown rows; full 5-column `.wp-list-table`. | 2×2 KPI strip; category breakdown rows tighten (`100px 1fr 64px 130px`); `Last Audited` column hides cleanly. | 1-column (or 2×2 `< 600px` KPI cards); category breakdown stacks label+score above bar; table rows stack vertically using WP Core `.wp-list-table` responsive card layout (`data-colname` labels + full-width `"Edit in Gutenberg"` button `min-height: 44px`). |

---

## 8. Iconography & Frontend Handoff Notes

### 8.1 Plugin Icon & Icon Sourcing

- **Zero External Icon Fonts:** Use `@wordpress/icons` inside Gutenberg/Admin React bundles and minimal inline `<svg aria-hidden="true" width="16" height="16">` elements in PHP `render.php` for the frontend block.
- **Custom WP Pulse Brand Mark (`20×20`, `1.5px` stroke, `currentColor`):** A clean circular ring interrupted by a single crisp ECG heartbeat pulse line (`M2 10h3.5l2-5 3 10 2-5H18` centered inside a subtle broken circle). Renders legibly at `16px` (Gutenberg toolbar), `20px` (WP Admin sidebar menu), and `24px` (empty states).

### 8.2 Implementation Contract for Frontend Engineer

1. **CSS Prefixing & Scoping:** Prefix all custom classes with `.wp-pulse-*` and all custom properties with `--wp-pulse-*`. Never leak global styles into Gutenberg or frontend themes.
2. **Component Reuse in Gutenberg:** Prefer `@wordpress/components` (`Button`, `Notice`, `Spinner`, `TextareaControl`, `ToggleControl`, `Tooltip`) so keyboard behavior, RTL support, and WP Admin Color Schemes work automatically.
3. **Interactivity API Hydration:** Keep `render.php` HTML 100% meaningful before JS loads (`hidden` attributes match initial `context.isOpen = false`). Use `wp_interactivity_state()` / `data-wp-context` strictly with sanitized scalar values—never embed raw HTML or private post content in `data-wp-context`.
4. **Deep Linking from Dashboard to Sidebar:** Append `&wp_pulse_open=1` (or hash `#wp-pulse`) to `"Edit in Gutenberg"` links so the sidebar can optionally auto-open on arrival via `dispatch('core/interface').enableComplementaryArea('core', 'wp-pulse/wp-pulse-sidebar')`.
5. **RTL Support:** Use CSS logical properties (`border-inline-start`, `margin-inline-start`, `padding-inline`) for severity accent bars and flex alignment so WordPress RTL locales work out of the box.
