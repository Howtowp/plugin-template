<?php
/**
 * Global WordPress stand-ins for brand URL checks.
 *
 * @package HowToWP\PluginTemplate
 */

declare(strict_types=1);

if ( ! function_exists( 'esc_url_raw' ) ) {
	/**
	 * Keep public https URLs.
	 */
	function esc_url_raw( string $url ): string {
		return str_starts_with( $url, 'https://' ) ? $url : '';
	}
}

if ( ! function_exists( 'wp_parse_url' ) ) {
	/**
	 * parse_url stand-in.
	 *
	 * @return array<string, mixed>|string|null
	 */
	function wp_parse_url( string $url, int $component = -1 ): array|string|null {
		$parts = parse_url( $url );
		if ( ! is_array( $parts ) ) {
			return null;
		}
		if ( -1 === $component ) {
			return $parts;
		}
		$value = $parts[ $component ] ?? null;
		return is_string( $value ) ? $value : null;
	}
}

if ( ! function_exists( 'wp_http_validate_url' ) ) {
	/**
	 * Accept https URLs that are not local.
	 */
	function wp_http_validate_url( string $url ): string|false {
		$parts = parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return false;
		}
		$host = strtolower( (string) $parts['host'] );
		if ( 'localhost' === $host || str_ends_with( $host, '.local' ) ) {
			return false;
		}
		return str_starts_with( $url, 'https://' ) ? $url : false;
	}
}

if ( ! function_exists( 'add_filter' ) ) {
	/**
	 * Record hook names.
	 *
	 * @param mixed $callback Callback.
	 */
	function add_filter( string $hook, mixed $callback, int $priority = 10, int $args = 1 ): void {
		unset( $callback, $priority, $args );
		$GLOBALS['htw_test_filters'][] = $hook;
	}
}

if ( ! function_exists( 'esc_url' ) ) {
	/**
	 * Echo-safe URL for the plugin row test.
	 */
	function esc_url( string $url ): string {
		return $url;
	}
}

if ( ! function_exists( 'esc_html__' ) ) {
	/**
	 * Translation stand-in. Returns the English source.
	 */
	function esc_html__( string $text, string $domain ): string {
		unset( $domain );
		return $text;
	}
}
