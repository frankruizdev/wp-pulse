# WP Pulse — API & Abilities Contract

**REST Namespace:** `/wp-json/wp-pulse/v1`  
**Abilities Category:** `wp-pulse-audits`  
**Contract Version:** `1.0.0`  
**Serialization Convention:** All JSON payloads (REST and Abilities API) use `snake_case` keys to match WordPress Core REST (`/wp/v2/*`) and Abilities API (`/wp-abilities/v1/*`) conventions.

This document is the authoritative contract shared across PHP backend services, TypeScript frontend clients (`src-js/shared/types.ts`), automated tests, and external AI/MCP consumers.

---

## 1. Conventions, Authentication & Error Handling

### 1.1 Authentication & Authorization
Every endpoint and ability enforces strict WordPress authentication and object-level capability checks. No endpoint uses `__return_true`.

- **Browser / Gutenberg / WP Admin:** Standard WordPress Cookie Authentication + `X-WP-Nonce: <wp_rest nonce>` header (handled automatically by `@wordpress/api-fetch`).
- **Headless / CLI / AI Agents:** WordPress Application Passwords (`Authorization: Basic <base64(user:app_password)>` over HTTPS) or authenticated MCP server session.
- **Unauthorized Enumeration Protection:** When a caller lacks `edit_post` for `{post_id}` (including when the post is private, belongs to another author, or does not exist for an unprivileged user), the API returns `401` (unauthenticated) or `403` (authenticated without capability) before disclosing post existence. `404` is returned only to users with `edit_posts` when the post ID does not exist or is in `trash`.

### 1.2 Standard Error Envelope (`WP_Error`)
All non-2xx responses use the native WordPress REST error format:

```json
{
  "code": "wp_pulse_invalid_fix_type",
  "message": "Unsupported fix_type. Allowed values: add-link-noopener, set-excerpt, set-image-alt.",
  "data": {
    "status": 400
  }
}
```

| Error Code | HTTP Status | Condition |
| :--- | :---: | :--- |
| `rest_not_logged_in` | `401` | Request is unauthenticated. |
| `wp_pulse_forbidden` | `403` | Authenticated user lacks `edit_post` (for `{post_id}`) or `edit_posts` (for `/summary`). |
| `wp_pulse_post_not_found` | `404` | Post ID does not exist or is trashed (only returned after baseline `edit_posts` check). |
| `wp_pulse_unsupported_post_type` | `400` | Post belongs to a post type not in `wp_pulse_supported_post_types` (default: `post`, `page`). |
| `rest_invalid_param` | `400` | Request parameter fails WordPress JSON Schema validation. |
| `wp_pulse_invalid_fix_type` | `400` | `fix_type` is not in the strict allowlist. |
| `wp_pulse_fix_target_not_found` | `422` | Requested target (e.g., `block_index`, `attachment_id`, or qualifying `target="_blank"` link) was not found in post content. |
| `wp_pulse_fix_failed` | `500` | `wp_update_post()` returned a `WP_Error` during safe mutation. |
| `wp_pulse_invalid_suggestion_type` | `400` | `suggestion_type` is not in the strict allowlist. |
| `wp_pulse_rate_limited` | `429` | Caller exceeded `POST /suggest` throttle (`10` requests / `60` seconds and `50` requests / `3,600` seconds per user). Includes `Retry-After` header. |

---

## 2. Canonical Allowlists & Shared Object Schemas

### 2.1 Enumerations & Strict Allowlists

| Enum | Allowed Values | Notes |
| :--- | :--- | :--- |
| `category` | `"accessibility"`, `"seo"`, `"performance"`, `"editorial"` | Maps 1:1 to `WpPulse\Domain\RuleCategory`. |
| `severity` | `"critical"`, `"warning"`, `"info"` | Maps 1:1 to `WpPulse\Domain\IssueSeverity`. |
| `grade` | `"good"`, `"needs-improvement"`, `"poor"` | `good`: 80–100, `needs-improvement`: 50–79, `poor`: 0–49. |
| `fix_type` | `"add-link-noopener"`, `"set-excerpt"`, `"set-image-alt"` | **Strict allowlist** for `POST /fix` and `wp-pulse/apply-safe-fix`. |
| `suggestion_type` | `"set-excerpt"`, `"set-image-alt"` | **Strict allowlist** for `POST /suggest`. Intentionally shares exact slugs with `fix_type` so approved drafts pipe directly into `/fix`. (`add-link-noopener` is deterministic-only and never requires AI.) |
| `source` | `"ai-connector"`, `"deterministic-fallback"` | Provenance of a suggestion from `POST /suggest`. |
| `fallback_reason` | `null`, `"ai_unsupported"`, `"no_connector_configured"`, `"provider_error"`, `"invalid_response"` | Non-null only when `source === "deterministic-fallback"`. |

### 2.2 Shared `AuditReport` Schema

```json
{
  "$schema": "https://json-schema.org/draft/2020-12/schema",
  "type": "object",
  "additionalProperties": false,
  "required": [
    "post_id",
    "post_title",
    "post_type",
    "post_status",
    "schema_version",
    "content_hash",
    "audited_at",
    "cached",
    "engine_duration_ms",
    "score",
    "grade",
    "category_scores",
    "issue_counts",
    "issues"
  ],
  "properties": {
    "post_id": { "type": "integer", "minimum": 1 },
    "post_title": { "type": "string" },
    "post_type": { "type": "string" },
    "post_status": { "type": "string" },
    "schema_version": { "type": "string", "example": "1.0.0" },
    "content_hash": { "type": "string", "minLength": 64, "maxLength": 64 },
    "audited_at": { "type": "string", "format": "date-time" },
    "cached": { "type": "boolean" },
    "engine_duration_ms": { "type": "number", "minimum": 0 },
    "score": { "type": "integer", "minimum": 0, "maximum": 100 },
    "grade": { "type": "string", "enum": ["good", "needs-improvement", "poor"] },
    "category_scores": {
      "type": "object",
      "additionalProperties": false,
      "required": ["accessibility", "seo", "performance", "editorial"],
      "properties": {
        "accessibility": { "type": "integer", "minimum": 0, "maximum": 100 },
        "seo": { "type": "integer", "minimum": 0, "maximum": 100 },
        "performance": { "type": "integer", "minimum": 0, "maximum": 100 },
        "editorial": { "type": "integer", "minimum": 0, "maximum": 100 }
      }
    },
    "issue_counts": {
      "type": "object",
      "additionalProperties": false,
      "required": ["critical", "warning", "info", "total"],
      "properties": {
        "critical": { "type": "integer", "minimum": 0 },
        "warning": { "type": "integer", "minimum": 0 },
        "info": { "type": "integer", "minimum": 0 },
        "total": { "type": "integer", "minimum": 0 }
      }
    },
    "issues": {
      "type": "array",
      "items": {
        "type": "object",
        "additionalProperties": false,
        "required": [
          "id",
          "rule",
          "category",
          "severity",
          "message",
          "recommendation",
          "fixable",
          "fix_type",
          "suggestible",
          "suggestion_type",
          "target"
        ],
        "properties": {
          "id": { "type": "string", "minLength": 8, "maxLength": 32 },
          "rule": {
            "type": "string",
            "enum": [
              "missing-image-alt",
              "heading-hierarchy",
              "meta-completeness",
              "link-hygiene",
              "block-payload-budget",
              "readability-structure"
            ]
          },
          "category": { "type": "string", "enum": ["accessibility", "seo", "performance", "editorial"] },
          "severity": { "type": "string", "enum": ["critical", "warning", "info"] },
          "message": { "type": "string" },
          "recommendation": { "type": "string" },
          "fixable": { "type": "boolean" },
          "fix_type": {
            "type": ["string", "null"],
            "enum": ["add-link-noopener", "set-excerpt", "set-image-alt", null]
          },
          "suggestible": { "type": "boolean" },
          "suggestion_type": {
            "type": ["string", "null"],
            "enum": ["set-excerpt", "set-image-alt", null]
          },
          "target": {
            "type": "object",
            "additionalProperties": false,
            "properties": {
              "block_index": { "type": ["integer", "null"], "minimum": 0 },
              "block_name": { "type": ["string", "null"] },
              "selector": { "type": ["string", "null"] },
              "attachment_id": { "type": ["integer", "null"], "minimum": 1 },
              "snippet": { "type": ["string", "null"], "maxLength": 160 }
            }
          }
        }
      }
    }
  }
}
```

---

## 3. REST API Endpoints (`/wp-json/wp-pulse/v1`)

### 3.1 `GET /wp-json/wp-pulse/v1/audit/{post_id}`
Returns the cached `AuditReport` for `{post_id}` if `content_hash` matches current post state, or computes, caches, and returns a fresh report.

- **Capability Required:** `current_user_can( 'edit_post', $post_id )`
- **Path Parameters:**
  - `post_id` (`integer`, required, `minimum: 1`)
- **Status Codes:** `200 OK`, `400`, `401`, `403`, `404`

**Example Response (`200 OK`):**
```json
{
  "post_id": 42,
  "post_title": "Launching Our New Design System",
  "post_type": "post",
  "post_status": "draft",
  "schema_version": "1.0.0",
  "content_hash": "a3f5d9c01e4b8762c91a453f8b2e7a10d5c89f21a04b6e78c1d3e9f0a2b4c6d8",
  "audited_at": "2026-04-15T14:22:10+00:00",
  "cached": true,
  "engine_duration_ms": 4.18,
  "score": 81,
  "grade": "needs-improvement",
  "category_scores": {
    "accessibility": 78,
    "seo": 86,
    "performance": 100,
    "editorial": 93
  },
  "issue_counts": {
    "critical": 1,
    "warning": 3,
    "info": 0,
    "total": 4
  },
  "issues": [
    {
      "id": "9f1c2e7b4a10",
      "rule": "missing-image-alt",
      "category": "accessibility",
      "severity": "critical",
      "message": "Image in block #2 is missing descriptive alt text.",
      "recommendation": "Add concise alt text (<= 125 characters) describing the image's meaning in context.",
      "fixable": true,
      "fix_type": "set-image-alt",
      "suggestible": true,
      "suggestion_type": "set-image-alt",
      "target": {
        "block_index": 2,
        "block_name": "core/image",
        "selector": "img[src*='design-tokens-chart.png']",
        "attachment_id": 108,
        "snippet": "<img src=\".../design-tokens-chart.png\" alt=\"\" />"
      }
    },
    {
      "id": "3c8a19d0e52f",
      "rule": "heading-hierarchy",
      "category": "accessibility",
      "severity": "warning",
      "message": "Heading level skipped from H2 to H4.",
      "recommendation": "Change this heading to H3 to preserve a logical document outline.",
      "fixable": false,
      "fix_type": null,
      "suggestible": false,
      "suggestion_type": null,
      "target": {
        "block_index": 5,
        "block_name": "core/heading",
        "selector": "h4",
        "attachment_id": null,
        "snippet": "<h4>Color Token Architecture</h4>"
      }
    },
    {
      "id": "7d4b22f8a91c",
      "rule": "meta-completeness",
      "category": "seo",
      "severity": "warning",
      "message": "Post excerpt is missing.",
      "recommendation": "Write a 130–155 character excerpt summarizing the post for search results and feeds.",
      "fixable": true,
      "fix_type": "set-excerpt",
      "suggestible": true,
      "suggestion_type": "set-excerpt",
      "target": {
        "block_index": null,
        "block_name": null,
        "selector": null,
        "attachment_id": null,
        "snippet": null
      }
    },
    {
      "id": "e104b9c23f6a",
      "rule": "link-hygiene",
      "category": "editorial",
      "severity": "warning",
      "message": "External link opens in a new tab without rel=\"noopener\".",
      "recommendation": "Add rel=\"noopener noreferrer\" to prevent reverse tabnabbing.",
      "fixable": true,
      "fix_type": "add-link-noopener",
      "suggestible": false,
      "suggestion_type": null,
      "target": {
        "block_index": 4,
        "block_name": "core/paragraph",
        "selector": "a[href='https://developer.wordpress.org/']",
        "attachment_id": null,
        "snippet": "<a href=\"https://developer.wordpress.org/\" target=\"_blank\">WordPress Docs</a>"
      }
    }
  ]
}
```

---

### 3.2 `POST /wp-json/wp-pulse/v1/audit/{post_id}/run`
Forces a fresh evaluation of `AuditEngine`, bypasses any cached post meta, updates `_wp_pulse_audit_cache`, clears the site-wide summary transient, and returns the fresh `AuditReport` (`cached: false`).

- **Capability Required:** `current_user_can( 'edit_post', $post_id )` + valid REST auth / nonce
- **Path Parameters:** `post_id` (`integer`, required, `minimum: 1`)
- **Request Body:** Empty (`{}` optional)
- **Status Codes:** `200 OK`, `400`, `401`, `403`, `404`
- **Response Schema:** Identical to `AuditReport` (`cached` is guaranteed `false`).

---

### 3.3 `POST /wp-json/wp-pulse/v1/audit/{post_id}/fix`
Applies a single allowlisted, deterministic, non-destructive fix to the post via `SafeFixService`, preserves WordPress post revisions, invalidates caches, re-audits the post, and returns the mutation summary plus the refreshed `AuditReport`.

- **Capability Required:** `current_user_can( 'edit_post', $post_id )` + valid REST auth / nonce
- **Path Parameters:** `post_id` (`integer`, required, `minimum: 1`)
- **Request Body Schema:**

| Field | Type | Required | Constraints |
| :--- | :--- | :---: | :--- |
| `fix_type` | `string` | Yes | Enum: `"add-link-noopener"`, `"set-excerpt"`, `"set-image-alt"` |
| `payload` | `object` | Conditional | Shape depends on `fix_type` (see below). |

**`payload` Variants by `fix_type`:**

1. **`add-link-noopener`** (`payload` optional):
   ```json
   {
     "fix_type": "add-link-noopener",
     "payload": {
       "target_href": "https://developer.wordpress.org/"
     }
   }
   ```
   - `target_href` (`string`, optional, valid URL): If omitted, safely upgrades all `target="_blank"` anchors in the post missing `noopener`.

2. **`set-excerpt`** (`payload.excerpt` required):
   ```json
   {
     "fix_type": "set-excerpt",
     "payload": {
       "excerpt": "Learn how our new design system unifies color tokens, typography, and accessible Gutenberg components across every editorial workflow."
     }
   }
   ```
   - `excerpt` (`string`, required, `minLength: 10`, `maxLength: 300`, sanitized plain text).

3. **`set-image-alt`** (`payload.alt` required + at least one target locator):
   ```json
   {
     "fix_type": "set-image-alt",
     "payload": {
       "alt": "Diagram comparing primitive, semantic, and component design tokens.",
       "block_index": 2,
       "attachment_id": 108,
       "sync_media_library": false
     }
   }
   ```
   - `alt` (`string`, required, `minLength: 1`, `maxLength: 125`, sanitized plain text).
   - `block_index` (`integer`, optional, `minimum: 0`): Preferred structural target from `AuditIssue.target.block_index`.
   - `attachment_id` (`integer`, optional, `minimum: 1`): Fallback/verification target from `AuditIssue.target.attachment_id`.
   - `sync_media_library` (`boolean`, optional, default `false`): If `true` and user has `edit_post` on `attachment_id`, also updates `_wp_attachment_image_alt`.

- **Status Codes:** `200 OK`, `400`, `401`, `403`, `404`, `422`, `500`

**Example Response (`200 OK`):**
```json
{
  "post_id": 42,
  "fix_type": "add-link-noopener",
  "changed": true,
  "changes_applied": 1,
  "summary": "Added rel=\"noopener noreferrer\" to 1 external link opening in a new tab.",
  "report": {
    "post_id": 42,
    "post_title": "Launching Our New Design System",
    "post_type": "post",
    "post_status": "draft",
    "schema_version": "1.0.0",
    "content_hash": "b7c2e14f9a88d3104c5e9a1b2d3f4a5b6c7d8e9f0a1b2c3d4e5f6a7b8c9d0e1f",
    "audited_at": "2026-04-15T14:25:03+00:00",
    "cached": false,
    "engine_duration_ms": 3.92,
    "score": 83,
    "grade": "needs-improvement",
    "category_scores": {
      "accessibility": 78,
      "seo": 86,
      "performance": 100,
      "editorial": 100
    },
    "issue_counts": {
      "critical": 1,
      "warning": 2,
      "info": 0,
      "total": 3
    },
    "issues": []
  }
}
```

---

### 3.4 `POST /wp-json/wp-pulse/v1/audit/{post_id}/suggest`
Generates an editable draft suggestion for an editorial or accessibility issue using the WordPress 7.0 Core AI Client (`wp_ai_client_prompt()->as_json_response()`), gracefully falling back to `DeterministicSuggestionProvider` when no AI connector is configured or available. **Strictly read-only — never mutates post data.**

- **Capability Required:** `current_user_can( 'edit_post', $post_id )` + valid REST auth / nonce
- **Rate Limit:** `10` requests / `60` seconds and `50` requests / `3,600` seconds per authenticated user (`429 wp_pulse_rate_limited` with `Retry-After` header when exceeded)
- **Path Parameters:** `post_id` (`integer`, required, `minimum: 1`)
- **Request Body Schema:**

| Field | Type | Required | Constraints |
| :--- | :--- | :---: | :--- |
| `suggestion_type` | `string` | Yes | Enum: `"set-excerpt"`, `"set-image-alt"` |
| `target` | `object` | Conditional | Required for `set-image-alt` (`block_index` and/or `attachment_id`). Omitted or `{}` for `set-excerpt`. |

**Example Request (`set-image-alt`):**
```json
{
  "suggestion_type": "set-image-alt",
  "target": {
    "block_index": 2,
    "attachment_id": 108
  }
}
```

- **Status Codes:** `200 OK`, `400`, `401`, `403`, `404`, `422`, `429`

**Response Schema & Deterministic Provenance Contract:**
- `source` is ALWAYS strictly `"ai-connector"` or `"deterministic-fallback"`.
- `fallback_reason` is `null` when `source === "ai-connector"`, and one of `"ai_unsupported" | "no_connector_configured" | "provider_error" | "invalid_response"` when `source === "deterministic-fallback"`.
- `requires_confirmation` is ALWAYS `true`.
- `apply_fix_payload` matches the exact request shape accepted by `POST /audit/{post_id}/fix` after editor review/editing.

**Example Response (`200 OK` — WordPress 7.0 Core AI Connector active):**
```json
{
  "post_id": 42,
  "suggestion_type": "set-image-alt",
  "source": "ai-connector",
  "fallback_reason": null,
  "suggestion": "Layered architecture diagram of primitive, semantic, and component design tokens.",
  "rationale": "Summarizes the visual hierarchy referenced in the surrounding Design Tokens section within 125 characters.",
  "character_count": 81,
  "requires_confirmation": true,
  "apply_fix_payload": {
    "fix_type": "set-image-alt",
    "payload": {
      "alt": "Layered architecture diagram of primitive, semantic, and component design tokens.",
      "block_index": 2,
      "attachment_id": 108,
      "sync_media_library": false
    }
  }
}
```

**Example Response (`200 OK` — Deterministic Fallback on WP 6.9 or Playground without Connector):**
```json
{
  "post_id": 42,
  "suggestion_type": "set-excerpt",
  "source": "deterministic-fallback",
  "fallback_reason": "no_connector_configured",
  "suggestion": "Our new design system unifies color tokens, typography, and accessible Gutenberg blocks so editorial teams can publish faster with fewer regressions.",
  "rationale": "Extracted deterministically from the opening paragraph (connect an AI provider under Settings -> Connectors for AI-generated drafts).",
  "character_count": 149,
  "requires_confirmation": true,
  "apply_fix_payload": {
    "fix_type": "set-excerpt",
    "payload": {
      "excerpt": "Our new design system unifies color tokens, typography, and accessible Gutenberg blocks so editorial teams can publish faster with fewer regressions."
    }
  }
}
```

---

### 3.5 `GET /wp-json/wp-pulse/v1/summary`
Returns bounded site-wide editorial health metrics and prioritized worst-scoring posts backed by the `wp_pulse_site_summary_v1` transient cache.

- **Capability Required:** `current_user_can( 'edit_posts' )`
- **Query Parameters:**

| Param | Type | Default | Constraints |
| :--- | :--- | :---: | :--- |
| `limit` | `integer` | `50` | `minimum: 1`, `maximum: 100` (hard scale cap) |
| `post_status` | `string` | `"any"` | Enum: `"any"` (`publish` + `draft`), `"publish"`, `"draft"` |
| `worst_limit` | `integer` | `10` | `minimum: 1`, `maximum: 25` (number of entries in `worst_posts`) |
| `refresh` | `boolean` | `false` | When `true`, bypasses the permission-scoped summary transient cache |

- **Status Codes:** `200 OK`, `400`, `401`, `403`

**Example Response (`200 OK`):**
```json
{
  "generated_at": "2026-04-15T14:20:00+00:00",
  "cached": true,
  "ai_connector_available": false,
  "sample_limit": 50,
  "posts_evaluated": 18,
  "posts_unaudited": 0,
  "healthy_posts_count": 9,
  "published_count": 14,
  "draft_count": 4,
  "critical_posts_count": 4,
  "average_score": 79.4,
  "grade": "needs-improvement",
  "category_averages": {
    "accessibility": 74.2,
    "seo": 81.5,
    "performance": 92.0,
    "editorial": 78.8
  },
  "issue_totals": {
    "critical": 6,
    "warning": 21,
    "info": 14,
    "total": 41
  },
  "top_rules": [
    { "rule": "missing-image-alt", "count": 6, "critical_count": 6, "severity": "critical" },
    { "rule": "meta-completeness", "count": 11, "critical_count": 0, "severity": "warning" },
    { "rule": "link-hygiene", "count": 7, "critical_count": 0, "severity": "warning" }
  ],
  "worst_posts": [
    {
      "post_id": 19,
      "post_title": "Spring Product Launch Recap",
      "post_type": "post",
      "post_status": "publish",
      "edit_url": "https://example.com/wp-admin/post.php?post=19&action=edit",
      "score": 52,
      "grade": "poor",
      "issue_counts": {
        "critical": 3,
        "warning": 4,
        "info": 1,
        "total": 8
      },
      "audited_at": "2026-04-15T14:19:58+00:00"
    }
  ]
}
```

---

## 4. WordPress Abilities API Contracts (WordPress 6.9+ / 7.0+)

All Abilities API registrations are guarded with `function_exists( 'wp_register_ability_category' )` and `function_exists( 'wp_register_ability' )` so the plugin degrades cleanly without fatal errors on WordPress 6.6–6.8.

### 4.1 Category Registration (`wp_abilities_api_categories_init`)

- **Slug:** `wp-pulse-audits`
- **Label:** `WP Pulse Editorial Audits`
- **Description:** `Inspect post accessibility, SEO, performance, and editorial quality, retrieve site-wide health rollups, and apply allowlisted safe fixes.`

---

### 4.2 Ability 1: `wp-pulse/audit-post`

- **Category:** `wp-pulse-audits`
- **Label:** `Audit WordPress Post`
- **Description:** `Runs or retrieves a deterministic WP Pulse editorial, accessibility, SEO, and performance audit report for a single post.`
- **Meta:**
  ```json
  {
    "show_in_rest": true,
    "annotations": {
      "readonly": true,
      "destructive": false,
      "idempotent": true
    }
  }
  ```
- **Permission Callback:**
  ```php
  static function ( $input = null ): bool {
      if ( is_array( $input ) && isset( $input['post_id'] ) ) {
          return current_user_can( 'edit_post', (int) $input['post_id'] );
      }
      return current_user_can( 'edit_posts' );
  }
  ```
  *(Re-verified inside `execute_callback` with `current_user_can( 'edit_post', $post_id )` before reading the post.)*

**`input_schema`:**
```json
{
  "type": "object",
  "additionalProperties": false,
  "required": ["post_id"],
  "properties": {
    "post_id": {
      "type": "integer",
      "minimum": 1,
      "description": "The ID of the WordPress post or page to audit."
    },
    "force_refresh": {
      "type": "boolean",
      "default": false,
      "description": "When true, bypasses the post-meta cache and forces fresh rule evaluation."
    }
  }
}
```

**`output_schema`:** Identical to the Shared `AuditReport` Schema in Section 2.2.

---

### 4.3 Ability 2: `wp-pulse/site-health-summary`

- **Category:** `wp-pulse-audits`
- **Label:** `Site Editorial Health Summary`
- **Description:** `Returns bounded site-wide editorial health averages, top failing rules, and lowest-scoring posts.`
- **Meta:**
  ```json
  {
    "show_in_rest": true,
    "annotations": {
      "readonly": true,
      "destructive": false,
      "idempotent": true
    }
  }
  ```
- **Permission Callback:**
  ```php
  static function (): bool {
      return current_user_can( 'edit_posts' );
  }
  ```

**`input_schema`:**
```json
{
  "type": "object",
  "additionalProperties": false,
  "properties": {
    "limit": {
      "type": "integer",
      "minimum": 1,
      "maximum": 100,
      "default": 50,
      "description": "Maximum number of recently modified posts to include in the summary."
    },
    "post_status": {
      "type": "string",
      "enum": ["any", "publish", "draft"],
      "default": "any",
      "description": "Filter evaluated posts by status."
    },
    "worst_limit": {
      "type": "integer",
      "minimum": 1,
      "maximum": 25,
      "default": 10,
      "description": "Maximum number of lowest-scoring posts to return."
    }
  }
}
```

**`output_schema`:**
```json
{
  "type": "object",
  "additionalProperties": false,
  "required": [
    "generated_at",
    "cached",
    "ai_connector_available",
    "sample_limit",
    "posts_evaluated",
    "posts_unaudited",
    "healthy_posts_count",
    "published_count",
    "draft_count",
    "critical_posts_count",
    "average_score",
    "grade",
    "category_averages",
    "issue_totals",
    "top_rules",
    "worst_posts"
  ],
  "properties": {
    "generated_at": { "type": "string", "format": "date-time" },
    "cached": { "type": "boolean" },
    "ai_connector_available": { "type": "boolean" },
    "sample_limit": { "type": "integer", "minimum": 1, "maximum": 100 },
    "posts_evaluated": { "type": "integer", "minimum": 0 },
    "posts_unaudited": { "type": "integer", "minimum": 0 },
    "healthy_posts_count": { "type": "integer", "minimum": 0 },
    "published_count": { "type": "integer", "minimum": 0 },
    "draft_count": { "type": "integer", "minimum": 0 },
    "critical_posts_count": { "type": "integer", "minimum": 0 },
    "average_score": { "type": "number", "minimum": 0, "maximum": 100 },
    "grade": { "type": "string", "enum": ["good", "needs-improvement", "poor"] },
    "category_averages": {
      "type": "object",
      "additionalProperties": false,
      "required": ["accessibility", "seo", "performance", "editorial"],
      "properties": {
        "accessibility": { "type": "number", "minimum": 0, "maximum": 100 },
        "seo": { "type": "number", "minimum": 0, "maximum": 100 },
        "performance": { "type": "number", "minimum": 0, "maximum": 100 },
        "editorial": { "type": "number", "minimum": 0, "maximum": 100 }
      }
    },
    "issue_totals": {
      "type": "object",
      "additionalProperties": false,
      "required": ["critical", "warning", "info", "total"],
      "properties": {
        "critical": { "type": "integer", "minimum": 0 },
        "warning": { "type": "integer", "minimum": 0 },
        "info": { "type": "integer", "minimum": 0 },
        "total": { "type": "integer", "minimum": 0 }
      }
    },
    "top_rules": {
      "type": "array",
      "items": {
        "type": "object",
        "additionalProperties": false,
        "required": ["rule", "count", "critical_count", "severity"],
        "properties": {
          "rule": { "type": "string" },
          "count": { "type": "integer", "minimum": 0 },
          "critical_count": { "type": "integer", "minimum": 0 },
          "severity": { "type": "string", "enum": ["critical", "warning", "info"] }
        }
      }
    },
    "worst_posts": {
      "type": "array",
      "items": {
        "type": "object",
        "additionalProperties": false,
        "required": ["post_id", "post_title", "post_type", "post_status", "edit_url", "score", "grade", "issue_counts", "audited_at"],
        "properties": {
          "post_id": { "type": "integer", "minimum": 1 },
          "post_title": { "type": "string" },
          "post_type": { "type": "string" },
          "post_status": { "type": "string" },
          "edit_url": { "type": "string", "format": "uri" },
          "score": { "type": "integer", "minimum": 0, "maximum": 100 },
          "grade": { "type": "string", "enum": ["good", "needs-improvement", "poor"] },
          "issue_counts": {
            "type": "object",
            "additionalProperties": false,
            "required": ["critical", "warning", "info", "total"],
            "properties": {
              "critical": { "type": "integer", "minimum": 0 },
              "warning": { "type": "integer", "minimum": 0 },
              "info": { "type": "integer", "minimum": 0 },
              "total": { "type": "integer", "minimum": 0 }
            }
          },
          "audited_at": { "type": "string", "format": "date-time" }
        }
      }
    }
  }
}
```

---

### 4.4 Ability 3: `wp-pulse/apply-safe-fix`

- **Category:** `wp-pulse-audits`
- **Label:** `Apply Safe Editorial Fix`
- **Description:** `Applies an allowlisted, non-destructive editorial fix (add-link-noopener, set-excerpt, or set-image-alt) to a post and returns the refreshed audit report.`
- **Meta:**
  ```json
  {
    "show_in_rest": true,
    "annotations": {
      "readonly": false,
      "destructive": false,
      "idempotent": true
    }
  }
  ```
- **Permission Callback:**
  ```php
  static function ( $input = null ): bool {
      if ( is_array( $input ) && isset( $input['post_id'] ) ) {
          return current_user_can( 'edit_post', (int) $input['post_id'] );
      }
      return current_user_can( 'edit_posts' );
  }
  ```
  *(Re-verified inside `execute_callback` with `current_user_can( 'edit_post', $post_id )` prior to calling `SafeFixService::apply()`.)*

**`input_schema`:**
```json
{
  "type": "object",
  "additionalProperties": false,
  "required": ["post_id", "fix_type"],
  "properties": {
    "post_id": {
      "type": "integer",
      "minimum": 1,
      "description": "The ID of the post to update."
    },
    "fix_type": {
      "type": "string",
      "enum": ["add-link-noopener", "set-excerpt", "set-image-alt"],
      "description": "Strict allowlisted fix operation."
    },
    "payload": {
      "type": "object",
      "additionalProperties": false,
      "description": "Fix-specific parameters validated according to fix_type.",
      "properties": {
        "target_href": { "type": "string", "format": "uri" },
        "excerpt": { "type": "string", "minLength": 10, "maxLength": 300 },
        "alt": { "type": "string", "minLength": 1, "maxLength": 125 },
        "block_index": { "type": "integer", "minimum": 0 },
        "attachment_id": { "type": "integer", "minimum": 1 },
        "sync_media_library": { "type": "boolean", "default": false }
      }
    }
  }
}
```

**`output_schema`:**
```json
{
  "type": "object",
  "additionalProperties": false,
  "required": ["post_id", "fix_type", "changed", "changes_applied", "summary", "report"],
  "properties": {
    "post_id": { "type": "integer", "minimum": 1 },
    "fix_type": {
      "type": "string",
      "enum": ["add-link-noopener", "set-excerpt", "set-image-alt"]
    },
    "changed": { "type": "boolean" },
    "changes_applied": { "type": "integer", "minimum": 0 },
    "summary": { "type": "string" },
    "report": {
      "type": "object",
      "description": "Refreshed AuditReport object matching Section 2.2."
    }
  }
}
```

---

## 5. Parallel Implementation Handoff (`frontend-engineer` & `qa-engineer`)

- **TypeScript Mirror:** `src-js/shared/types.ts` must define exact interfaces `AuditReport`, `AuditIssue`, `IssueTarget`, `FixRequest`, `FixResponse`, `SuggestRequest`, `SuggestResponse`, and `SiteSummaryResponse` matching Sections 2 and 3 verbatim (`snake_case` keys).
- **Interactivity API Context (`wp-pulse/health-badge`):** `render.php` passes a minimal subset of `AuditReport` (`post_id`, `score`, `grade`, `issue_counts`, `issues`) into `wp_interactivity_data_wp_context()` with `activeSeverity: "all"` and `isExpanded: false` — never exposing non-public post content or private URLs.
- **Contract Test Matrix for QA:**
  1. Unauthenticated & Subscriber calls to all 5 REST routes -> `401` / `403`.
  2. Author A attempting to audit/fix/suggest Author B's draft -> `403` (`wp_pulse_forbidden`).
  3. Invalid `fix_type` / `suggestion_type` -> `400` (`rest_invalid_param` / `wp_pulse_invalid_fix_type`).
  4. `POST /fix` with `set-image-alt` on a post containing JSON escapes in Gutenberg attributes -> preserves all unrelated blocks and valid JSON attributes (`wp_slash()` check).
  5. `POST /suggest` with AI Client unavailable -> `200 OK` with `source: "deterministic-fallback"`, `requires_confirmation: true`, and zero DB writes.
  6. `POST /suggest` > 10 calls/min (or > 50 calls/hr) -> `429` (`wp_pulse_rate_limited`) + `Retry-After` header.
  7. Abilities API registration check on WP 6.9+ and graceful no-op check when `wp_register_ability` is absent.
