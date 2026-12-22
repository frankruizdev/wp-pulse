<?php
/**
 * Lightweight WordPress Core function & class stubs for standalone PHPUnit runs.
 *
 * Guarded with class_exists() / function_exists() so tests also execute cleanly
 * when WordPress Core is booted in WP-ENV or integration CI.
 *
 * @package WpPulse\Tests\Stubs
 */

declare(strict_types=1);

use WpPulse\Tests\Stubs\TestState;

if ( ! class_exists( 'WP_Post' ) ) {
	class WP_Post {
		public int $ID = 0;
		public string $post_author = '1';
		public string $post_title = '';
		public string $post_excerpt = '';
		public string $post_content = '';
		public string $post_status = 'publish';
		public string $post_type = 'post';
		public string $post_password = '';
		public string $post_modified = '';

		/**
		 * @param array<string, mixed> $data Post properties.
		 */
		public function __construct( array $data = [] ) {
			foreach ( $data as $key => $val ) {
				if ( property_exists( $this, $key ) ) {
					$this->$key = 'ID' === $key ? (int) $val : (string) $val;
				}
			}
		}
	}
}

if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		private string $code;
		private string $message;
		private mixed $data;

		public function __construct( string $code = '', string $message = '', mixed $data = '' ) {
			$this->code    = $code;
			$this->message = $message;
			$this->data    = $data;
		}

		public function get_error_code(): string {
			return $this->code;
		}

		public function get_error_message(): string {
			return $this->message;
		}

		public function get_error_data(): mixed {
			return $this->data;
		}
	}
}

if ( ! class_exists( 'WP_REST_Server' ) ) {
	class WP_REST_Server {
		public const READABLE  = 'GET';
		public const CREATABLE = 'POST';
	}
}

if ( ! class_exists( 'WP_REST_Request' ) ) {
	/**
	 * @template T of array
	 */
	class WP_REST_Request {
		private string $method;
		private string $route;

		/** @var array<string, mixed> */
		private array $params = [];

		public function __construct( string $method = 'GET', string $route = '' ) {
			$this->method = $method;
			$this->route  = $route;
		}

		public function set_param( string $key, mixed $value ): void {
			$this->params[ $key ] = $value;
		}

		public function get_param( string $key ): mixed {
			return $this->params[ $key ] ?? null;
		}

		public function has_param( string $key ): bool {
			return array_key_exists( $key, $this->params );
		}

		public function get_method(): string {
			return $this->method;
		}

		public function get_route(): string {
			return $this->route;
		}
	}
}

if ( ! class_exists( 'WP_REST_Response' ) ) {
	class WP_REST_Response {
		private mixed $data;
		private int $status;

		/** @var array<string, string> */
		private array $headers = [];

		public function __construct( mixed $data = null, int $status = 200 ) {
			$this->data   = $data;
			$this->status = $status;
		}

		public function get_data(): mixed {
			return $this->data;
		}

		public function get_status(): int {
			return $this->status;
		}

		public function header( string $key, string $value ): void {
			$this->headers[ $key ] = $value;
		}

		/**
		 * @return array<string, string>
		 */
		public function get_headers(): array {
			return $this->headers;
		}
	}
}

if ( ! class_exists( 'WP_REST_Controller' ) ) {
	abstract class WP_REST_Controller {
		protected string $namespace = '';
		protected string $rest_base = '';
	}
}

if ( ! class_exists( 'WP_Block' ) ) {
	class WP_Block {
		/** @var array<string, mixed> */
		public array $context = [];

		/**
		 * @param array<string, mixed> $context Block context.
		 */
		public function __construct( array $context = [] ) {
			$this->context = $context;
		}
	}
}

if ( ! class_exists( 'WP_Query' ) ) {
	class WP_Query {
		/** @var list<WP_Post> */
		public array $posts = [];

		/**
		 * @param array<string, mixed> $args Query arguments.
		 */
		public function __construct( array $args = [] ) {
			$postTypes = isset( $args['post_type'] ) ? (array) $args['post_type'] : [ 'post' ];
			$statuses  = isset( $args['post_status'] ) ? (array) $args['post_status'] : [ 'publish' ];
			$author    = isset( $args['author'] ) ? (int) $args['author'] : null;
			$limit     = isset( $args['posts_per_page'] ) ? (int) $args['posts_per_page'] : 50;

			$matched = [];
			foreach ( TestState::$posts as $post ) {
				if ( ! in_array( $post->post_type, $postTypes, true ) ) {
					continue;
				}
				if ( ! in_array( $post->post_status, $statuses, true ) ) {
					continue;
				}
				if ( null !== $author && (int) $post->post_author !== $author ) {
					continue;
				}
				$matched[] = $post;
			}

			usort(
				$matched,
				static fn ( WP_Post $a, WP_Post $b ): int => strcmp( $b->post_modified, $a->post_modified )
			);

			$this->posts = $limit > 0 ? array_slice( $matched, 0, $limit ) : $matched;
		}
	}
}

if ( ! function_exists( 'is_wp_error' ) ) {
	function is_wp_error( mixed $thing ): bool {
		return $thing instanceof WP_Error;
	}
}

if ( ! function_exists( '__' ) ) {
	function __( string $text, string $domain = 'default' ): string {
		return $text;
	}
}

if ( ! function_exists( 'esc_html__' ) ) {
	function esc_html__( string $text, string $domain = 'default' ): string {
		return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'esc_attr__' ) ) {
	function esc_attr__( string $text, string $domain = 'default' ): string {
		return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( '_n' ) ) {
	function _n( string $single, string $plural, int $number, string $domain = 'default' ): string {
		return 1 === $number ? $single : $plural;
	}
}

if ( ! function_exists( 'esc_html' ) ) {
	function esc_html( string $text ): string {
		return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'esc_attr' ) ) {
	function esc_attr( string $text ): string {
		return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'esc_url' ) ) {
	function esc_url( string $url ): string {
		return filter_var( $url, FILTER_SANITIZE_URL ) ?: '';
	}
}

if ( ! function_exists( 'esc_url_raw' ) ) {
	function esc_url_raw( string $url ): string {
		return filter_var( $url, FILTER_SANITIZE_URL ) ?: '';
	}
}

if ( ! function_exists( 'absint' ) ) {
	function absint( mixed $maybeint ): int {
		return abs( (int) $maybeint );
	}
}

if ( ! function_exists( 'number_format_i18n' ) ) {
	function number_format_i18n( float $number, int $decimals = 0 ): string {
		return number_format( $number, $decimals );
	}
}

if ( ! function_exists( 'wp_json_encode' ) ) {
	function wp_json_encode( mixed $data, int $flags = 0, int $depth = 512 ): string|false {
		return json_encode( $data, $flags, $depth );
	}
}

if ( ! function_exists( 'wp_parse_url' ) ) {
	function wp_parse_url( string $url, int $component = -1 ): mixed {
		return parse_url( $url, $component );
	}
}

if ( ! function_exists( 'wp_strip_all_tags' ) ) {
	function wp_strip_all_tags( string $text, bool $remove_breaks = false ): string {
		$text = (string) preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', $text );
		$text = strip_tags( $text );
		if ( $remove_breaks ) {
			$text = (string) preg_replace( '/[\r\n\t ]+/', ' ', $text );
		}

		return trim( $text );
	}
}

if ( ! function_exists( 'strip_shortcodes' ) ) {
	function strip_shortcodes( string $content ): string {
		return (string) preg_replace( '/\[\/?[a-zA-Z0-9_-]+[^\]]*\]/', '', $content );
	}
}

if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( string $str ): string {
		$filtered = wp_strip_all_tags( $str, true );

		return trim( (string) preg_replace( '/[\r\n\t]+/', ' ', $filtered ) );
	}
}

if ( ! function_exists( 'sanitize_textarea_field' ) ) {
	function sanitize_textarea_field( string $str ): string {
		return trim( wp_strip_all_tags( $str, false ) );
	}
}

if ( ! function_exists( 'sanitize_key' ) ) {
	function sanitize_key( string $key ): string {
		return (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $key ) );
	}
}

if ( ! function_exists( 'wp_slash' ) ) {
	function wp_slash( string|array $value ): string|array {
		if ( is_array( $value ) ) {
			return array_map( 'wp_slash', $value );
		}

		return addslashes( $value );
	}
}

if ( ! function_exists( 'wp_unslash' ) ) {
	function wp_unslash( string|array $value ): string|array {
		if ( is_array( $value ) ) {
			return array_map( 'wp_unslash', $value );
		}

		return stripslashes( $value );
	}
}

if ( ! function_exists( 'wp_kses_post' ) ) {
	function wp_kses_post( string $data ): string {
		$data = (string) preg_replace( '@<(script|iframe|object|embed|style)[^>]*?>.*?</\\1>@si', '', $data );
		$data = (string) preg_replace( '/\son[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\')/i', '', $data );

		return $data;
	}
}

if ( ! function_exists( 'home_url' ) ) {
	function home_url( string $path = '' ): string {
		return rtrim( TestState::$homeUrl, '/' ) . '/' . ltrim( $path, '/' );
	}
}

if ( ! function_exists( 'admin_url' ) ) {
	function admin_url( string $path = '' ): string {
		return rtrim( TestState::$homeUrl, '/' ) . '/wp-admin/' . ltrim( $path, '/' );
	}
}

if ( ! function_exists( 'rest_url' ) ) {
	function rest_url( string $path = '' ): string {
		return rtrim( TestState::$homeUrl, '/' ) . '/wp-json/' . ltrim( $path, '/' );
	}
}

if ( ! function_exists( 'wp_create_nonce' ) ) {
	function wp_create_nonce( string $action = '-1' ): string {
		return substr( hash( 'sha256', 'nonce:' . $action . ':' . TestState::$currentUserId ), 0, 10 );
	}
}

if ( ! function_exists( 'is_user_logged_in' ) ) {
	function is_user_logged_in(): bool {
		return TestState::$currentUserId > 0;
	}
}

if ( ! function_exists( 'get_current_user_id' ) ) {
	function get_current_user_id(): int {
		return TestState::$currentUserId;
	}
}

if ( ! function_exists( 'current_user_can' ) ) {
	function current_user_can( string $capability, mixed ...$args ): bool {
		if ( TestState::$currentUserId <= 0 ) {
			return false;
		}

		$role = TestState::$userRoles[ TestState::$currentUserId ] ?? 'subscriber';

		if ( 'administrator' === $role ) {
			return true;
		}

		if ( 'editor' === $role ) {
			return in_array(
				$capability,
				[
					'read',
					'edit_posts',
					'edit_others_posts',
					'edit_published_posts',
					'edit_private_posts',
					'read_private_posts',
					'publish_posts',
					'unfiltered_html',
					'edit_post',
				],
				true
			);
		}

		if ( 'author' === $role ) {
			if ( 'edit_post' === $capability ) {
				$postId = isset( $args[0] ) ? (int) $args[0] : 0;
				$post   = TestState::$posts[ $postId ] ?? null;
				return $post instanceof WP_Post && (int) $post->post_author === TestState::$currentUserId;
			}
			if ( 'read_post' === $capability ) {
				$postId = isset( $args[0] ) ? (int) $args[0] : 0;
				$post   = TestState::$posts[ $postId ] ?? null;
				return $post instanceof WP_Post
					&& ( 'publish' === $post->post_status || (int) $post->post_author === TestState::$currentUserId );
			}

			return in_array( $capability, [ 'read', 'edit_posts', 'edit_published_posts', 'publish_posts' ], true );
		}

		if ( 'contributor' === $role ) {
			if ( 'edit_post' === $capability ) {
				$postId = isset( $args[0] ) ? (int) $args[0] : 0;
				$post   = TestState::$posts[ $postId ] ?? null;
				return $post instanceof WP_Post
					&& (int) $post->post_author === TestState::$currentUserId
					&& in_array( $post->post_status, [ 'draft', 'pending', 'auto-draft' ], true );
			}
			if ( 'read_post' === $capability ) {
				$postId = isset( $args[0] ) ? (int) $args[0] : 0;
				$post   = TestState::$posts[ $postId ] ?? null;
				return $post instanceof WP_Post
					&& ( 'publish' === $post->post_status || (int) $post->post_author === TestState::$currentUserId );
			}

			return in_array( $capability, [ 'read', 'edit_posts' ], true );
		}

		return 'read' === $capability;
	}
}

if ( ! function_exists( 'get_post' ) ) {
	function get_post( int|WP_Post|null $post = null ): ?WP_Post {
		if ( $post instanceof WP_Post ) {
			return $post;
		}

		return TestState::$posts[ (int) $post ] ?? null;
	}
}

if ( ! function_exists( 'get_post_type' ) ) {
	function get_post_type( int|WP_Post|null $post = null ): string|false {
		$obj = get_post( $post );

		return $obj instanceof WP_Post ? $obj->post_type : false;
	}
}

if ( ! function_exists( 'get_post_status' ) ) {
	function get_post_status( int|WP_Post|null $post = null ): string|false {
		$obj = get_post( $post );

		return $obj instanceof WP_Post ? $obj->post_status : false;
	}
}

if ( ! function_exists( 'get_the_ID' ) ) {
	function get_the_ID(): int|false {
		return TestState::$currentPostId > 0 ? TestState::$currentPostId : false;
	}
}

if ( ! function_exists( 'post_password_required' ) ) {
	function post_password_required( int|WP_Post|null $post = null ): bool {
		$obj = get_post( $post );

		return $obj instanceof WP_Post && '' !== $obj->post_password;
	}
}

if ( ! function_exists( 'is_post_publicly_viewable' ) ) {
	function is_post_publicly_viewable( int|WP_Post|null $post = null ): bool {
		$obj = get_post( $post );

		return $obj instanceof WP_Post
			&& 'publish' === $obj->post_status
			&& in_array( $obj->post_type, [ 'post', 'page' ], true );
	}
}

if ( ! function_exists( 'get_block_wrapper_attributes' ) ) {
	/**
	 * @param array<string, string> $extra_attributes Extra HTML attributes.
	 */
	function get_block_wrapper_attributes( array $extra_attributes = [] ): string {
		$parts = [];
		foreach ( $extra_attributes as $k => $v ) {
			$parts[] = sprintf( '%s="%s"', esc_attr( $k ), esc_attr( $v ) );
		}

		return implode( ' ', $parts );
	}
}

if ( ! function_exists( 'wp_unique_id' ) ) {
	function wp_unique_id( string $prefix = '' ): string {
		static $counter = 0;
		++$counter;

		return $prefix . $counter;
	}
}

if ( ! function_exists( 'add_query_arg' ) ) {
	function add_query_arg( string $key, string $value, string $url ): string {
		$sep = str_contains( $url, '?' ) ? '&' : '?';

		return $url . $sep . rawurlencode( $key ) . '=' . rawurlencode( $value );
	}
}

if ( ! function_exists( 'wp_interactivity_data_wp_context' ) ) {
	/**
	 * @param array<string, mixed> $context Context array.
	 */
	function wp_interactivity_data_wp_context( array $context ): string {
		return "data-wp-context='" . esc_attr( (string) wp_json_encode( $context ) ) . "'";
	}
}

if ( ! function_exists( 'wp_enqueue_script' ) ) {
	/**
	 * @param list<string> $deps Dependencies.
	 */
	function wp_enqueue_script( string $handle, string $src = '', array $deps = [], string|bool|null $ver = false, bool $in_footer = false ): void {
		unset( $in_footer );
		TestState::$enqueuedScripts[ $handle ] = [
			'src'  => $src,
			'deps' => $deps,
			'ver'  => $ver,
		];
	}
}

if ( ! function_exists( 'wp_enqueue_style' ) ) {
	/**
	 * @param list<string> $deps Dependencies.
	 */
	function wp_enqueue_style( string $handle, string $src = '', array $deps = [], string|bool|null $ver = false ): void {
		TestState::$enqueuedStyles[ $handle ] = [
			'src'  => $src,
			'deps' => $deps,
			'ver'  => $ver,
		];
	}
}

if ( ! function_exists( 'wp_add_inline_script' ) ) {
	function wp_add_inline_script( string $handle, string $data, string $position = 'after' ): bool {
		unset( $position );
		TestState::$inlineScripts[ $handle ][] = $data;

		return true;
	}
}

if ( ! function_exists( 'get_edit_post_link' ) ) {
	function get_edit_post_link( int $id = 0, string $context = 'display' ): ?string {
		if ( ! isset( TestState::$posts[ $id ] ) ) {
			return null;
		}

		return admin_url( sprintf( 'post.php?post=%d&action=edit', $id ) );
	}
}

if ( ! function_exists( 'wp_update_post' ) ) {
	/**
	 * @param array<string, mixed> $postarr Post fields (slashed per WordPress Core convention).
	 * @param bool                 $wp_error Whether to return WP_Error on failure.
	 * @return int|WP_Error
	 */
	function wp_update_post( array $postarr, bool $wp_error = false ): int|WP_Error {
		$id   = isset( $postarr['ID'] ) ? (int) $postarr['ID'] : 0;
		$post = TestState::$posts[ $id ] ?? null;
		if ( ! $post instanceof WP_Post ) {
			return $wp_error ? new WP_Error( 'invalid_post', 'Post not found.' ) : 0;
		}

		++TestState::$updatePostCount;

		if ( isset( $postarr['post_content'] ) && is_string( $postarr['post_content'] ) ) {
			$unslashed = (string) wp_unslash( $postarr['post_content'] );
			if ( ! current_user_can( 'unfiltered_html' ) ) {
				$unslashed = wp_kses_post( $unslashed );
			}
			$post->post_content = $unslashed;
		}

		if ( isset( $postarr['post_excerpt'] ) && is_string( $postarr['post_excerpt'] ) ) {
			$unslashed = (string) wp_unslash( $postarr['post_excerpt'] );
			if ( ! current_user_can( 'unfiltered_html' ) ) {
				$unslashed = wp_kses_post( $unslashed );
			}
			$post->post_excerpt = $unslashed;
		}

		if ( isset( $postarr['post_title'] ) && is_string( $postarr['post_title'] ) ) {
			$post->post_title = (string) wp_unslash( $postarr['post_title'] );
		}

		++TestState::$savePostCount;
		do_action( 'save_post', $id, $post, true );

		return $id;
	}
}

if ( ! function_exists( 'get_post_meta' ) ) {
	function get_post_meta( int $post_id, string $key = '', bool $single = false ): mixed {
		if ( '' === $key ) {
			return TestState::$postMeta[ $post_id ] ?? [];
		}

		if ( ! isset( TestState::$postMeta[ $post_id ] ) || ! array_key_exists( $key, TestState::$postMeta[ $post_id ] ) ) {
			return $single ? '' : [];
		}

		$val = TestState::$postMeta[ $post_id ][ $key ];

		return $single ? $val : [ $val ];
	}
}

if ( ! function_exists( 'update_post_meta' ) ) {
	function update_post_meta( int $post_id, string $meta_key, mixed $meta_value ): bool {
		if ( is_string( $meta_value ) ) {
			$meta_value = wp_unslash( $meta_value );
		}
		$existed                                     = isset( TestState::$postMeta[ $post_id ] ) && array_key_exists( $meta_key, TestState::$postMeta[ $post_id ] );
		TestState::$postMeta[ $post_id ][ $meta_key ] = $meta_value;

		do_action( $existed ? 'updated_post_meta' : 'added_post_meta', 1, $post_id, $meta_key, $meta_value );

		return true;
	}
}

if ( ! function_exists( 'delete_post_meta' ) ) {
	function delete_post_meta( int $post_id, string $meta_key ): bool {
		unset( TestState::$postMeta[ $post_id ][ $meta_key ] );
		do_action( 'deleted_post_meta', [ 1 ], $post_id, $meta_key, '' );

		return true;
	}
}

if ( ! function_exists( 'register_post_meta' ) ) {
	/**
	 * @param string               $post_type Post type.
	 * @param string               $meta_key  Meta key.
	 * @param array<string, mixed> $args      Registration args.
	 */
	function register_post_meta( string $post_type, string $meta_key, array $args ): bool {
		TestState::$registeredPostMeta[ $post_type . ':' . $meta_key ] = $args;

		return true;
	}
}

if ( ! function_exists( 'get_post_thumbnail_id' ) ) {
	function get_post_thumbnail_id( int $post_id ): int {
		$val = get_post_meta( $post_id, '_thumbnail_id', true );

		return is_numeric( $val ) ? (int) $val : 0;
	}
}

if ( ! function_exists( 'wp_get_attachment_image_src' ) ) {
	/**
	 * @return array{0: string, 1: int, 2: int, 3: bool}|false
	 */
	function wp_get_attachment_image_src( int $attachment_id, string $size = 'thumbnail' ): array|false {
		return TestState::$attachmentImages[ $attachment_id ] ?? false;
	}
}

if ( ! function_exists( 'get_option' ) ) {
	function get_option( string $option, mixed $default = false ): mixed {
		return array_key_exists( $option, TestState::$options ) ? TestState::$options[ $option ] : $default;
	}
}

if ( ! function_exists( 'update_option' ) ) {
	function update_option( string $option, mixed $value, bool|string|null $autoload = null ): bool {
		TestState::$options[ $option ] = $value;

		return true;
	}
}

if ( ! function_exists( 'get_transient' ) ) {
	function get_transient( string $transient ): mixed {
		if ( ! isset( TestState::$transients[ $transient ] ) ) {
			return false;
		}
		$entry = TestState::$transients[ $transient ];
		if ( $entry['expires'] > 0 && $entry['expires'] < time() ) {
			unset( TestState::$transients[ $transient ] );
			return false;
		}

		return $entry['value'];
	}
}

if ( ! function_exists( 'set_transient' ) ) {
	function set_transient( string $transient, mixed $value, int $expiration = 0 ): bool {
		TestState::$transients[ $transient ] = [
			'value'   => $value,
			'expires' => $expiration > 0 ? time() + $expiration : 0,
		];

		return true;
	}
}

if ( ! function_exists( 'delete_transient' ) ) {
	function delete_transient( string $transient ): bool {
		unset( TestState::$transients[ $transient ] );

		return true;
	}
}

if ( ! function_exists( 'wp_using_ext_object_cache' ) ) {
	function wp_using_ext_object_cache(): bool {
		return TestState::$useExtObjectCache;
	}
}

if ( ! function_exists( 'wp_cache_get' ) ) {
	function wp_cache_get( string $key, string $group = '' ): mixed {
		return TestState::$objectCache[ $group ][ $key ] ?? false;
	}
}

if ( ! function_exists( 'wp_cache_set' ) ) {
	function wp_cache_set( string $key, mixed $data, string $group = '', int $expire = 0 ): bool {
		TestState::$objectCache[ $group ][ $key ] = $data;

		return true;
	}
}

if ( ! function_exists( 'wp_cache_add' ) ) {
	function wp_cache_add( string $key, mixed $data, string $group = '', int $expire = 0 ): bool {
		if ( isset( TestState::$objectCache[ $group ][ $key ] ) ) {
			return false;
		}
		TestState::$objectCache[ $group ][ $key ] = $data;

		return true;
	}
}

if ( ! function_exists( 'wp_cache_incr' ) ) {
	function wp_cache_incr( string $key, int $offset = 1, string $group = '' ): int|false {
		if ( ! isset( TestState::$objectCache[ $group ][ $key ] ) || ! is_numeric( TestState::$objectCache[ $group ][ $key ] ) ) {
			return false;
		}
		TestState::$objectCache[ $group ][ $key ] = (int) TestState::$objectCache[ $group ][ $key ] + $offset;

		return (int) TestState::$objectCache[ $group ][ $key ];
	}
}

if ( ! function_exists( 'add_action' ) ) {
	function add_action( string $hook_name, callable $callback, int $priority = 10, int $accepted_args = 1 ): bool {
		TestState::$actions[ $hook_name ][] = [
			'priority' => $priority,
			'callback' => $callback,
		];

		return true;
	}
}

if ( ! function_exists( 'do_action' ) ) {
	function do_action( string $hook_name, mixed ...$args ): void {
		$hooks = TestState::$actions[ $hook_name ] ?? [];
		usort( $hooks, static fn ( array $a, array $b ): int => $a['priority'] <=> $b['priority'] );
		foreach ( $hooks as $entry ) {
			( $entry['callback'] )( ...$args );
		}
	}
}

if ( ! function_exists( 'add_filter' ) ) {
	function add_filter( string $hook_name, callable $callback, int $priority = 10, int $accepted_args = 1 ): bool {
		TestState::$filters[ $hook_name ][] = [
			'priority' => $priority,
			'callback' => $callback,
		];

		return true;
	}
}

if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( string $hook_name, mixed $value, mixed ...$args ): mixed {
		$hooks = TestState::$filters[ $hook_name ] ?? [];
		usort( $hooks, static fn ( array $a, array $b ): int => $a['priority'] <=> $b['priority'] );
		foreach ( $hooks as $entry ) {
			$value = ( $entry['callback'] )( $value, ...$args );
		}

		return $value;
	}
}

if ( ! function_exists( 'register_rest_route' ) ) {
	/**
	 * @param string               $namespace Namespace.
	 * @param string               $route     Route regex.
	 * @param array<string, mixed> $args      Route config.
	 */
	function register_rest_route( string $namespace, string $route, array $args ): bool {
		TestState::$restRoutes[ $namespace . $route ] = $args;

		return true;
	}
}

if ( ! function_exists( 'wp_is_post_revision' ) ) {
	function wp_is_post_revision( int $post_id ): int|false {
		$post = TestState::$posts[ $post_id ] ?? null;

		return $post instanceof WP_Post && 'revision' === $post->post_type ? $post_id : false;
	}
}

if ( ! function_exists( 'wp_is_post_autosave' ) ) {
	function wp_is_post_autosave( int $post_id ): int|false {
		return false;
	}
}

if ( ! function_exists( 'parse_blocks' ) ) {
	/**
	 * Spec-compatible recursive Gutenberg block parser for standalone PHPUnit runs.
	 *
	 * @param string $content Post content.
	 * @return list<array<string, mixed>>
	 */
	function parse_blocks( string $content ): array {
		if ( '' === $content ) {
			return [];
		}

		$pattern = '/<!--\s+(?P<closer>\/)?wp:(?P<namespace>[a-z][a-z0-9_-]*\/)?(?P<name>[a-z][a-z0-9_-]*)\s+(?P<attrs>\{(?:(?:[^}]+|}+(?=})|(?!}\s+\/?-->).)*+)?\}\s+)?(?P<void>\/)?-->/s';
		$offset  = 0;
		$len     = strlen( $content );
		$stack   = [];
		$output  = [];

		while ( $offset < $len && 1 === preg_match( $pattern, $content, $m, PREG_OFFSET_CAPTURE, $offset ) ) {
			$matchStart = (int) $m[0][1];
			$matchLen   = strlen( $m[0][0] );

			if ( $matchStart > $offset ) {
				$chunk = substr( $content, $offset, $matchStart - $offset );
				if ( [] === $stack ) {
					$output[] = [
						'blockName'    => null,
						'attrs'        => [],
						'innerBlocks'  => [],
						'innerHTML'    => $chunk,
						'innerContent' => [ $chunk ],
					];
				} else {
					$topIndex                               = count( $stack ) - 1;
					$stack[ $topIndex ]['innerHTML']       .= $chunk;
					$stack[ $topIndex ]['innerContent'][]   = $chunk;
				}
			}

			$isCloser  = isset( $m['closer'][0] ) && '' !== $m['closer'][0];
			$isVoid    = isset( $m['void'][0] ) && '' !== $m['void'][0];
			$namespace = isset( $m['namespace'][0] ) && '' !== $m['namespace'][0] ? $m['namespace'][0] : 'core/';
			$blockName = $namespace . $m['name'][0];
			$attrsRaw  = isset( $m['attrs'][0] ) ? trim( $m['attrs'][0] ) : '';
			$attrs     = '' !== $attrsRaw ? ( json_decode( $attrsRaw, true ) ?: [] ) : [];

			if ( $isVoid ) {
				$voidBlock = [
					'blockName'    => $blockName,
					'attrs'        => is_array( $attrs ) ? $attrs : [],
					'innerBlocks'  => [],
					'innerHTML'    => '',
					'innerContent' => [],
				];
				if ( [] === $stack ) {
					$output[] = $voidBlock;
				} else {
					$topIndex                               = count( $stack ) - 1;
					$stack[ $topIndex ]['innerBlocks'][]    = $voidBlock;
					$stack[ $topIndex ]['innerContent'][]   = null;
				}
			} elseif ( ! $isCloser ) {
				$stack[] = [
					'blockName'    => $blockName,
					'attrs'        => is_array( $attrs ) ? $attrs : [],
					'innerBlocks'  => [],
					'innerHTML'    => '',
					'innerContent' => [],
				];
			} elseif ( [] !== $stack ) {
				$completed = array_pop( $stack );
				if ( [] === $stack ) {
					$output[] = $completed;
				} else {
					$topIndex                               = count( $stack ) - 1;
					$stack[ $topIndex ]['innerBlocks'][]    = $completed;
					$stack[ $topIndex ]['innerContent'][]   = null;
				}
			}

			$offset = $matchStart + $matchLen;
		}

		if ( $offset < $len ) {
			$trailing = substr( $content, $offset );
			if ( [] === $stack ) {
				$output[] = [
					'blockName'    => null,
					'attrs'        => [],
					'innerBlocks'  => [],
					'innerHTML'    => $trailing,
					'innerContent' => [ $trailing ],
				];
			} else {
				$topIndex                               = count( $stack ) - 1;
				$stack[ $topIndex ]['innerHTML']       .= $trailing;
				$stack[ $topIndex ]['innerContent'][]   = $trailing;
			}
		}

		while ( [] !== $stack ) {
			$unclosed = array_pop( $stack );
			if ( [] === $stack ) {
				$output[] = $unclosed;
			} else {
				$topIndex                             = count( $stack ) - 1;
				$stack[ $topIndex ]['innerBlocks'][]  = $unclosed;
				$stack[ $topIndex ]['innerContent'][] = null;
			}
		}

		return $output;
	}
}
