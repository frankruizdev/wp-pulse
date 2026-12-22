<?php
/**
 * Single-responsibility audit rule interface.
 *
 * @package WpPulse\Engine
 */

declare(strict_types=1);

namespace WpPulse\Engine;

use WpPulse\Domain\AuditContext;
use WpPulse\Domain\AuditIssue;
use WpPulse\Domain\RuleCategory;

defined( 'ABSPATH' ) || exit;

/**
 * Contract implemented by every deterministic WP Pulse audit rule.
 */
interface RuleInterface {
	/**
	 * Returns the canonical kebab-case rule slug.
	 *
	 * @return string
	 */
	public function getSlug(): string;

	/**
	 * Returns the single primary scoring category for this rule.
	 *
	 * @return RuleCategory
	 */
	public function getCategory(): RuleCategory;

	/**
	 * Evaluates the immutable post context without mutating state or querying the database.
	 *
	 * @param AuditContext $context Parsed post input snapshot.
	 * @return list<AuditIssue>
	 */
	public function evaluate( AuditContext $context ): array;
}
