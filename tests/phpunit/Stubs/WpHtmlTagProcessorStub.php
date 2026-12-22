<?php
/**
 * Lightweight spec-aligned WP_HTML_Tag_Processor test stub for standalone PHPUnit runs.
 *
 * Preserves HTML comments (including Gutenberg block JSON delimiters) byte-for-byte
 * and supports forward token/tag iteration and safe attribute mutation.
 *
 * @package WpPulse\Tests\Stubs
 */

declare(strict_types=1);

if ( ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
	/**
	 * Minimal compatible WP_HTML_Tag_Processor for unit & integration tests outside full WP core.
	 */
	class WP_HTML_Tag_Processor {
		/** @var string */
		private string $html;

		/** @var list<array{type: string, start: int, end: int, raw: string, tag?: string, closer?: bool, attrs?: array<string, array{raw_name: string, value: string|bool}>, modified?: bool}> */
		private array $tokens = [];

		/** @var int */
		private int $cursor = -1;

		/**
		 * Constructor.
		 *
		 * @param string $html Input HTML markup.
		 */
		public function __construct( string $html ) {
			$this->html   = $html;
			$this->tokens = $this->tokenize( $html );
		}

		/**
		 * Advances to the next HTML token (#tag, #text, or #comment).
		 *
		 * @return bool
		 */
		public function next_token(): bool {
			++$this->cursor;

			return isset( $this->tokens[ $this->cursor ] );
		}

		/**
		 * Advances to the next opening tag matching the optional tag query.
		 *
		 * @param array<string, mixed>|string|null $query Tag name or query array.
		 * @return bool
		 */
		public function next_tag( array|string|null $query = null ): bool {
			$wantedTag = null;
			if ( is_string( $query ) ) {
				$wantedTag = strtoupper( $query );
			} elseif ( is_array( $query ) && isset( $query['tag_name'] ) && is_string( $query['tag_name'] ) ) {
				$wantedTag = strtoupper( $query['tag_name'] );
			}

			while ( $this->next_token() ) {
				$tok = $this->tokens[ $this->cursor ];
				if ( '#tag' !== $tok['type'] || ( $tok['closer'] ?? false ) ) {
					continue;
				}
				if ( null === $wantedTag || ( $tok['tag'] ?? '' ) === $wantedTag ) {
					return true;
				}
			}

			return false;
		}

		/**
		 * Returns current token type ('#tag', '#text', '#comment') or null.
		 *
		 * @return string|null
		 */
		public function get_token_type(): ?string {
			return $this->tokens[ $this->cursor ]['type'] ?? null;
		}

		/**
		 * Returns uppercase tag name if positioned on a #tag token.
		 *
		 * @return string|null
		 */
		public function get_tag(): ?string {
			if ( '#tag' !== $this->get_token_type() ) {
				return null;
			}

			return $this->tokens[ $this->cursor ]['tag'] ?? null;
		}

		/**
		 * Whether the current #tag token is a closing tag.
		 *
		 * @return bool
		 */
		public function is_tag_closer(): bool {
			return (bool) ( $this->tokens[ $this->cursor ]['closer'] ?? false );
		}

		/**
		 * Returns decoded modifiable text when positioned on a #text token.
		 *
		 * @return string
		 */
		public function get_modifiable_text(): string {
			if ( '#text' !== $this->get_token_type() ) {
				return '';
			}

			return html_entity_decode( $this->tokens[ $this->cursor ]['raw'], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		}

		/**
		 * Reads an attribute value (case-insensitive) from the current opening #tag token.
		 *
		 * @param string $name Attribute name.
		 * @return string|bool|null
		 */
		public function get_attribute( string $name ): string|bool|null {
			if ( '#tag' !== $this->get_token_type() || $this->is_tag_closer() ) {
				return null;
			}

			$lower = strtolower( $name );
			$attrs = $this->tokens[ $this->cursor ]['attrs'] ?? [];

			if ( ! array_key_exists( $lower, $attrs ) ) {
				return null;
			}

			return $attrs[ $lower ]['value'];
		}

		/**
		 * Sets or updates an attribute on the current opening #tag token.
		 *
		 * @param string      $name  Attribute name.
		 * @param string|bool $value Attribute value.
		 * @return bool
		 */
		public function set_attribute( string $name, string|bool $value ): bool {
			if ( '#tag' !== $this->get_token_type() || $this->is_tag_closer() ) {
				return false;
			}

			$lower = strtolower( $name );
			if ( ! isset( $this->tokens[ $this->cursor ]['attrs'] ) ) {
				$this->tokens[ $this->cursor ]['attrs'] = [];
			}

			$this->tokens[ $this->cursor ]['attrs'][ $lower ] = [
				'raw_name' => $name,
				'value'    => $value,
			];
			$this->tokens[ $this->cursor ]['modified'] = true;

			return true;
		}

		/**
		 * Removes an attribute from the current opening #tag token.
		 *
		 * @param string $name Attribute name.
		 * @return bool
		 */
		public function remove_attribute( string $name ): bool {
			if ( '#tag' !== $this->get_token_type() || $this->is_tag_closer() ) {
				return false;
			}

			$lower = strtolower( $name );
			if ( isset( $this->tokens[ $this->cursor ]['attrs'][ $lower ] ) ) {
				unset( $this->tokens[ $this->cursor ]['attrs'][ $lower ] );
				$this->tokens[ $this->cursor ]['modified'] = true;
			}

			return true;
		}

		/**
		 * Reconstructs HTML applying only modified tags while keeping all untouched regions byte-for-byte identical.
		 *
		 * @return string
		 */
		public function get_updated_html(): string {
			$out = '';

			foreach ( $this->tokens as $tok ) {
				if ( empty( $tok['modified'] ) ) {
					$out .= $tok['raw'];
					continue;
				}

				$raw         = $tok['raw'];
				$selfClosing = str_ends_with( rtrim( $raw ), '/>' );
				$tagLower    = strtolower( (string) ( $tok['tag'] ?? '' ) );
				$parts       = [ '<' . $tagLower ];

				foreach ( $tok['attrs'] ?? [] as $attr ) {
					$attrName = $attr['raw_name'];
					$val      = $attr['value'];
					if ( true === $val ) {
						$parts[] = $attrName;
					} elseif ( is_string( $val ) ) {
						$escaped = htmlspecialchars( $val, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
						$parts[] = sprintf( '%s="%s"', $attrName, $escaped );
					}
				}

				$out .= implode( ' ', $parts ) . ( $selfClosing ? ' />' : '>' );
			}

			return $out;
		}

		/**
		 * Tokenizes HTML into comments, tags, and text runs without altering original slices.
		 *
		 * @param string $html Input HTML.
		 * @return list<array{type: string, start: int, end: int, raw: string, tag?: string, closer?: bool, attrs?: array<string, array{raw_name: string, value: string|bool}>, modified?: bool}>
		 */
		private function tokenize( string $html ): array {
			$tokens = [];
			$len    = strlen( $html );
			$offset = 0;

			while ( $offset < $len ) {
				$ltPos = strpos( $html, '<', $offset );

				if ( false === $ltPos ) {
					$tokens[] = [
						'type'  => '#text',
						'start' => $offset,
						'end'   => $len,
						'raw'   => substr( $html, $offset ),
					];
					break;
				}

				if ( $ltPos > $offset ) {
					$tokens[] = [
						'type'  => '#text',
						'start' => $offset,
						'end'   => $ltPos,
						'raw'   => substr( $html, $offset, $ltPos - $offset ),
					];
				}

				// HTML Comment (including Gutenberg block delimiters).
				if ( str_starts_with( substr( $html, $ltPos, 4 ), '<!--' ) ) {
					$endComment = strpos( $html, '-->', $ltPos + 4 );
					$end        = false === $endComment ? $len : $endComment + 3;
					$tokens[]   = [
						'type'  => '#comment',
						'start' => $ltPos,
						'end'   => $end,
						'raw'   => substr( $html, $ltPos, $end - $ltPos ),
					];
					$offset = $end;
					continue;
				}

				// Opening or closing tag.
				$tagEnd = $this->findTagEnd( $html, $ltPos );
				if ( false === $tagEnd ) {
					$tokens[] = [
						'type'  => '#text',
						'start' => $ltPos,
						'end'   => $len,
						'raw'   => substr( $html, $ltPos ),
					];
					break;
				}

				$rawTag = substr( $html, $ltPos, $tagEnd - $ltPos + 1 );

				if ( 1 === preg_match( '/^<\s*(\/?)\s*([a-zA-Z][a-zA-Z0-9:-]*)(.*?)\s*\/?>$/s', $rawTag, $m ) ) {
					$isCloser = '/' === $m[1];
					$tagName  = strtoupper( $m[2] );
					$attrs    = $isCloser ? [] : $this->parseAttributes( $m[3] );

					$tokens[] = [
						'type'   => '#tag',
						'start'  => $ltPos,
						'end'    => $tagEnd + 1,
						'raw'    => $rawTag,
						'tag'    => $tagName,
						'closer' => $isCloser,
						'attrs'  => $attrs,
					];
				} else {
					$tokens[] = [
						'type'  => '#text',
						'start' => $ltPos,
						'end'   => $tagEnd + 1,
						'raw'   => $rawTag,
					];
				}

				$offset = $tagEnd + 1;
			}

			return $tokens;
		}

		/**
		 * Finds the closing '>' of a tag respecting quoted attribute strings.
		 *
		 * @param string $html  Input HTML.
		 * @param int    $start Position of '<'.
		 * @return int|false
		 */
		private function findTagEnd( string $html, int $start ): int|false {
			$len   = strlen( $html );
			$quote = null;

			for ( $i = $start + 1; $i < $len; ++$i ) {
				$ch = $html[ $i ];
				if ( null !== $quote ) {
					if ( $ch === $quote ) {
						$quote = null;
					}
					continue;
				}
				if ( '"' === $ch || "'" === $ch ) {
					$quote = $ch;
					continue;
				}
				if ( '>' === $ch ) {
					return $i;
				}
			}

			return false;
		}

		/**
		 * Parses HTML attributes from the inner portion of a start tag.
		 *
		 * @param string $attrStr Raw attribute string.
		 * @return array<string, array{raw_name: string, value: string|bool}>
		 */
		private function parseAttributes( string $attrStr ): array {
			$attrs = [];
			$pattern = '/([a-zA-Z_:][a-zA-Z0-9_.:-]*)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'=<>`]+)))?/';

			if ( preg_match_all( $pattern, $attrStr, $matches, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL ) ) {
				foreach ( $matches as $match ) {
					$rawName = (string) $match[1];
					$lower   = strtolower( $rawName );
					if ( null !== $match[2] ) {
						$val = html_entity_decode( $match[2], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
					} elseif ( null !== $match[3] ) {
						$val = html_entity_decode( $match[3], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
					} elseif ( null !== $match[4] ) {
						$val = html_entity_decode( $match[4], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
					} else {
						$val = true;
					}

					if ( ! array_key_exists( $lower, $attrs ) ) {
						$attrs[ $lower ] = [
							'raw_name' => $rawName,
							'value'    => $val,
						];
					}
				}
			}

			return $attrs;
		}
	}
}
