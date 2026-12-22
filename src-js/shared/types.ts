/**
 * Canonical TypeScript interfaces mirroring docs/API_CONTRACT.md (v1.0.0).
 * All wire keys use snake_case to match WordPress REST & Abilities API payloads.
 */

export type RuleCategory = 'accessibility' | 'seo' | 'performance' | 'editorial';

export type IssueSeverity = 'critical' | 'warning' | 'info';

export type HealthGrade = 'good' | 'needs-improvement' | 'poor';

export type RuleSlug =
	| 'missing-image-alt'
	| 'heading-hierarchy'
	| 'meta-completeness'
	| 'link-hygiene'
	| 'block-payload-budget'
	| 'readability-structure';

/**
 * Strict kebab-case allowlist matching docs/API_CONTRACT.md Section 2.1.
 */
export type FixType = 'add-link-noopener' | 'set-excerpt' | 'set-image-alt';

/**
 * Strict kebab-case allowlist matching docs/API_CONTRACT.md Section 2.1.
 */
export type SuggestionType = 'set-excerpt' | 'set-image-alt';

export type SuggestionSource = 'ai-connector' | 'deterministic-fallback';

export type FallbackReason =
	| 'ai_unsupported'
	| 'no_connector_configured'
	| 'provider_error'
	| 'invalid_response';

export interface IssueTarget {
	block_index: number | null;
	block_name: string | null;
	selector: string | null;
	attachment_id: number | null;
	snippet: string | null;
}

export interface AuditIssue {
	id: string;
	rule: RuleSlug | string;
	category: RuleCategory;
	severity: IssueSeverity;
	message: string;
	recommendation: string;
	fixable: boolean;
	fix_type: FixType | null;
	suggestible: boolean;
	suggestion_type: SuggestionType | null;
	target: IssueTarget;
}

export interface CategoryScores {
	accessibility: number;
	seo: number;
	performance: number;
	editorial: number;
}

export interface IssueCounts {
	critical: number;
	warning: number;
	info: number;
	total: number;
}

export interface AuditReport {
	post_id: number;
	post_title: string;
	post_type: string;
	post_status: string;
	schema_version: string;
	content_hash: string;
	audited_at: string;
	cached: boolean;
	engine_duration_ms: number;
	score: number;
	grade: HealthGrade;
	category_scores: CategoryScores;
	issue_counts: IssueCounts;
	issues: AuditIssue[];
}

export interface AddLinkNoopenerPayload {
	target_href?: string;
}

export interface SetExcerptPayload {
	excerpt: string;
}

export interface SetImageAltPayload {
	alt: string;
	block_index?: number;
	attachment_id?: number;
	sync_media_library?: boolean;
}

export type FixRequest =
	| {
			fix_type: 'add-link-noopener';
			payload?: AddLinkNoopenerPayload;
	  }
	| {
			fix_type: 'set-excerpt';
			payload: SetExcerptPayload;
	  }
	| {
			fix_type: 'set-image-alt';
			payload: SetImageAltPayload;
	  };

export interface FixResponse {
	post_id: number;
	fix_type: FixType;
	changed: boolean;
	changes_applied: number;
	summary: string;
	report: AuditReport;
}

export interface SuggestTarget {
	block_index?: number;
	attachment_id?: number;
}

export interface SuggestRequest {
	suggestion_type: SuggestionType;
	target?: SuggestTarget;
}

export interface SuggestResponse {
	post_id: number;
	suggestion_type: SuggestionType;
	source: SuggestionSource;
	fallback_reason: FallbackReason | null;
	suggestion: string;
	rationale: string;
	character_count: number;
	requires_confirmation: boolean;
	apply_fix_payload: FixRequest;
}

export interface TopRuleStat {
	rule: RuleSlug | string;
	count: number;
	severity: IssueSeverity;
	critical_count?: number;
}

export interface WorstPostSummary {
	post_id: number;
	post_title: string;
	post_type: string;
	post_status: string;
	edit_url: string;
	score: number;
	grade: HealthGrade;
	issue_counts: IssueCounts;
	audited_at: string;
	top_rule?: string;
	categories?: RuleCategory[];
}

export interface SiteSummaryResponse {
	generated_at: string;
	cached: boolean;
	ai_connector_available: boolean;
	sample_limit: number;
	posts_evaluated: number;
	posts_unaudited: number;
	average_score: number;
	grade: HealthGrade;
	category_averages: CategoryScores;
	issue_totals: IssueCounts;
	top_rules: TopRuleStat[];
	worst_posts: WorstPostSummary[];
	healthy_posts_count?: number;
	published_count?: number;
	draft_count?: number;
	critical_posts_count?: number;
}

export interface SiteSummaryQueryParams {
	limit?: number;
	post_status?: 'any' | 'publish' | 'draft';
	worst_limit?: number;
	refresh?: boolean;
}

export interface WpRestError {
	code?: string;
	message?: string;
	data?: {
		status?: number;
	};
}

export interface WpPulseRuntimeConfig {
	restRoot: string;
	nonce: string;
	aiSupported: boolean;
	connectorsUrl: string | null;
	editPostBaseUrl: string;
	currentUserCanEditOthers: boolean;
	version: string;
}

declare global {
	interface Window {
		wpPulseConfig?: Partial<WpPulseRuntimeConfig>;
	}
}
