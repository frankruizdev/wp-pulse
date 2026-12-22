<?php
/**
 * Strict allowlist registry mapping FixType slugs to FixerInterface implementations.
 *
 * @package WpPulse\Fixer
 */

declare(strict_types=1);

namespace WpPulse\Fixer;

use WpPulse\Domain\FixType;

defined( 'ABSPATH' ) || exit;

/**
 * Holds the closed set of allowlisted deterministic safe fixers.
 */
final class FixerRegistry {
	/**
	 * Map of FixType value => FixerInterface.
	 *
	 * @var array<string, FixerInterface>
	 */
	private array $fixers = [];

	/**
	 * Constructor.
	 *
	 * @param iterable<FixerInterface> $fixers Allowlisted fixers.
	 */
	public function __construct( iterable $fixers ) {
		foreach ( $fixers as $fixer ) {
			$this->fixers[ $fixer->getFixType()->value ] = $fixer;
		}
	}

	/**
	 * Looks up a fixer by FixType enum.
	 *
	 * @param FixType $type Allowlisted fix type.
	 * @return FixerInterface|null
	 */
	public function get( FixType $type ): ?FixerInterface {
		return $this->fixers[ $type->value ] ?? null;
	}
}
