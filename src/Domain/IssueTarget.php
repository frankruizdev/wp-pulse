<?php
/**
 * Structural locator anchor for an audit issue.
 *
 * @package WpPulse\Domain
 */

declare(strict_types=1);

namespace WpPulse\Domain;

defined( 'ABSPATH' ) || exit;

/**
 * Immutable structural anchor identifying where an issue occurred in a post.
 */
final readonly class IssueTarget {
	/**
	 * Maximum snippet preview length matching API_CONTRACT.md.
	 */
	public const MAX_SNIPPET_LENGTH = 160;

	/**
	 * Normalized truncated snippet.
	 *
	 * @var string|null
	 */
	public ?string $snippet;

	/**
	 * Constructor.
	 *
	 * @param int|null    $blockIndex   Zero-based top-level block index from parse_blocks().
	 * @param string|null $blockName    Gutenberg block name (e.g. core/image).
	 * @param string|null $selector     Lightweight CSS-like selector hint.
	 * @param int|null    $attachmentId WordPress media attachment ID when applicable.
	 * @param string|null $snippet      Short preview snippet (clamped to <= 160 chars).
	 */
	public function __construct(
		public ?int $blockIndex = null,
		public ?string $blockName = null,
		public ?string $selector = null,
		public ?int $attachmentId = null,
		?string $snippet = null
	) {
		if ( null !== $snippet && mb_strlen( $snippet, 'UTF-8' ) > self::MAX_SNIPPET_LENGTH ) {
			$this->snippet = mb_substr( $snippet, 0, self::MAX_SNIPPET_LENGTH - 3, 'UTF-8' ) . '...';
		} else {
			$this->snippet = $snippet;
		}
	}

	/**
	 * Serializes the target into the API contract shape.
	 *
	 * @return array{
	 *     block_index: int|null,
	 *     block_name: string|null,
	 *     selector: string|null,
	 *     attachment_id: int|null,
	 *     snippet: string|null
	 * }
	 */
	public function toArray(): array {
		return [
			'block_index'   => $this->blockIndex,
			'block_name'    => $this->blockName,
			'selector'      => $this->selector,
			'attachment_id' => $this->attachmentId,
			'snippet'       => $this->snippet,
		];
	}

	/**
	 * Rehydrates an IssueTarget from an associative array.
	 *
	 * @param array<string, mixed> $data Raw target array.
	 * @return self
	 */
	public static function fromArray( array $data ): self {
		$blockIndex   = isset( $data['block_index'] ) && is_int( $data['block_index'] ) && $data['block_index'] >= 0
			? $data['block_index']
			: null;
		$blockName    = isset( $data['block_name'] ) && is_string( $data['block_name'] )
			? $data['block_name']
			: null;
		$selector     = isset( $data['selector'] ) && is_string( $data['selector'] )
			? $data['selector']
			: null;
		$attachmentId = isset( $data['attachment_id'] ) && is_int( $data['attachment_id'] ) && $data['attachment_id'] >= 1
			? $data['attachment_id']
			: null;
		$snippet      = isset( $data['snippet'] ) && is_string( $data['snippet'] )
			? $data['snippet']
			: null;

		return new self(
			blockIndex: $blockIndex,
			blockName: $blockName,
			selector: $selector,
			attachmentId: $attachmentId,
			snippet: $snippet
		);
	}
}
