<?php
/**
 * Read-only brand metadata.
 *
 * The howtowp copy in this repository ships brand.php. scripts/build-brand.php
 * rewrites that file, and the plugin header, for another store. Callers use
 * these methods instead of hardcoding a store URL.
 *
 * @package HowToWP\PluginTemplate
 */

declare(strict_types=1);

namespace HowToWP\PluginTemplate\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Sanitized view of brand.php.
 */
final class Brand {

	/**
	 * Loaded fields.
	 *
	 * @var array<string, string>|null
	 */
	private static ?array $data = null;

	/**
	 * Plugin row links for support and documentation.
	 */
	public static function register(): void {
		add_filter( 'plugin_row_meta', array( self::class, 'row_meta' ), 10, 2 );
	}

	/**
	 * Brand id, such as howtowp or wpland.
	 */
	public static function id(): string {
		return self::field( 'id' );
	}

	/**
	 * Locale this build is aimed at. The site locale still wins for translations.
	 */
	public static function locale(): string {
		return self::field( 'default_locale' );
	}

	/**
	 * One sanitized text field from brand.php.
	 *
	 * @param string $key Field name.
	 */
	public static function field( string $key ): string {
		$data = self::data();
		return $data[ $key ] ?? '';
	}

	/**
	 * One https URL, or an empty string when the field is unset or invalid.
	 *
	 * @param string $key URL field name.
	 */
	public static function url( string $key ): string {
		if ( ! in_array( $key, self::url_keys(), true ) ) {
			return '';
		}
		return self::https_url( self::field( $key ) );
	}

	/**
	 * Public https URL, or an empty string.
	 *
	 * @param string $url Candidate URL.
	 */
	public static function https_url( string $url ): string {
		$url = trim( $url );
		if ( '' === $url || ! str_starts_with( strtolower( $url ), 'https://' ) ) {
			return '';
		}
		if ( function_exists( 'esc_url_raw' ) ) {
			$url = esc_url_raw( $url );
		}
		if ( ! is_string( $url ) || ! str_starts_with( $url, 'https://' ) ) {
			return '';
		}
		if ( ! function_exists( 'wp_parse_url' ) ) {
			return '';
		}
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return '';
		}
		if ( function_exists( 'wp_http_validate_url' ) && ! wp_http_validate_url( $url ) ) {
			return '';
		}
		return $url;
	}

	/**
	 * Append support and documentation links on this plugin's row.
	 *
	 * WordPress already links the Plugin URI. A brand URL that repeats it is skipped.
	 *
	 * @param array<int|string, string> $links Existing links.
	 * @param string                    $file  Plugin basename.
	 * @return array<int|string, string>
	 */
	public static function row_meta( array $links, string $file ): array {
		if ( ! defined( 'HTW_PT_BASENAME' ) || HTW_PT_BASENAME !== $file ) {
			return $links;
		}
		$seen = array();
		$home = self::url( 'plugin_uri' );
		if ( '' !== $home ) {
			$seen[ $home ] = true;
		}
		$support = self::url( 'support_url' );
		if ( '' !== $support && ! isset( $seen[ $support ] ) ) {
			$links[]          = '<a href="' . esc_url( $support ) . '">'
				. esc_html__( 'Support', 'plugin-template' )
				. '</a>';
			$seen[ $support ] = true;
		}
		$docs = self::url( 'docs_url' );
		if ( '' !== $docs && ! isset( $seen[ $docs ] ) ) {
			$links[] = '<a href="' . esc_url( $docs ) . '">'
				. esc_html__( 'Documentation', 'plugin-template' )
				. '</a>';
		}
		return $links;
	}

	/**
	 * URL fields stored in brand.php.
	 *
	 * @return array<int, string>
	 */
	private static function url_keys(): array {
		return array(
			'author_uri',
			'plugin_uri',
			'support_url',
			'docs_url',
			'update_uri',
			'update_server_url',
			'license_server_url',
		);
	}

	/**
	 * Load and sanitize brand.php once.
	 *
	 * @return array<string, string>
	 */
	private static function data(): array {
		if ( null !== self::$data ) {
			return self::$data;
		}
		$path = HTW_PT_DIR . 'brand.php';
		if ( ! is_readable( $path ) ) {
			self::$data = array();
			return self::$data;
		}
		$loaded = require $path;
		$raw    = is_array( $loaded ) ? $loaded : array();
		$clean  = array();
		foreach ( $raw as $key => $value ) {
			if ( ! is_string( $key ) || ! is_string( $value ) ) {
				continue;
			}
			$name = self::token( $key );
			if ( '' === $name ) {
				continue;
			}
			$clean[ $name ] = sanitize_text_field( $value );
		}
		self::$data = $clean;
		return self::$data;
	}

	/**
	 * Lowercase field name made of letters, digits, and underscores.
	 *
	 * @param string $key Raw field name.
	 */
	private static function token( string $key ): string {
		$key = strtolower( $key );
		if ( 1 !== preg_match( '/^[a-z][a-z0-9_]{0,40}$/', $key ) ) {
			return '';
		}
		return $key;
	}
}
