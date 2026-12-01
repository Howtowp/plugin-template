<?php
/**
 * Optional dashboard updates for a branded build.
 *
 * WordPress calls update_plugins_{hostname} from the Update URI header
 * (5.8 and newer). The client registers that hook only when brand.php
 * sets update_server_url. An empty URL leaves this copy with no updater.
 *
 * The remote JSON is passed through map_deep() and sanitize_text_field()
 * before a field is read. Package URLs must be public https URLs.
 *
 * @package HowToWP\PluginTemplate
 */

declare(strict_types=1);

namespace HowToWP\PluginTemplate\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Licensed update lookup. Disabled when the brand update server is empty.
 */
final class UpdateChecker {

	/**
	 * Transient that remembers the last sanitized payload.
	 */
	private const TRANSIENT = 'htw_pt_brand_update';

	/**
	 * Sanitized payload from the last request in this process.
	 *
	 * @var array<string, mixed>|null
	 */
	private static ?array $memory = null;

	/**
	 * Register the core update hook when this brand has a server URL.
	 */
	public static function register(): void {
		$server = Brand::url( 'update_server_url' );
		if ( '' === $server ) {
			return;
		}
		$host = self::host();
		if ( '' === $host ) {
			return;
		}
		add_filter( 'update_plugins_' . $host, array( self::class, 'on_update' ), 10, 4 );
		add_filter( 'plugins_api', array( self::class, 'on_information' ), 10, 3 );
	}

	/**
	 * Whitelist a remote update body.
	 *
	 * The map_deep() call runs before any field is read. An empty package means
	 * there is no zip to install.
	 *
	 * @param array<mixed> $payload Decoded JSON object.
	 * @return array<string, mixed>
	 */
	public static function normalize( array $payload ): array {
		$clean = map_deep( $payload, 'sanitize_text_field' );
		if ( ! is_array( $clean ) ) {
			return array();
		}
		$version = isset( $clean['version'] ) && is_string( $clean['version'] ) ? $clean['version'] : '';
		if ( 1 !== preg_match( '/^[0-9]+(?:\.[0-9]+){1,2}(?:[-+][0-9A-Za-z.]+)?$/', $version ) ) {
			return array();
		}
		$package = isset( $clean['package'] ) && is_string( $clean['package'] ) ? $clean['package'] : '';
		$info    = isset( $clean['url'] ) && is_string( $clean['url'] ) ? $clean['url'] : '';
		$out     = array(
			'slug'    => HTW_PT_SLUG,
			'version' => $version,
			'url'     => Brand::https_url( $info ),
			'package' => Brand::https_url( $package ),
		);
		foreach ( array( 'tested', 'requires', 'requires_php' ) as $key ) {
			if ( ! isset( $clean[ $key ] ) || ! is_string( $clean[ $key ] ) ) {
				continue;
			}
			if ( 1 === preg_match( '/^[0-9]+(?:\.[0-9]+){1,2}$/', $clean[ $key ] ) ) {
				$out[ $key ] = $clean[ $key ];
			}
		}
		$sections = array();
		if ( isset( $clean['sections'] ) && is_array( $clean['sections'] ) ) {
			foreach ( array( 'description', 'changelog' ) as $name ) {
				if ( ! isset( $clean['sections'][ $name ] ) || ! is_string( $clean['sections'][ $name ] ) ) {
					continue;
				}
				$text = $clean['sections'][ $name ];
				if ( strlen( $text ) > 5000 ) {
					$text = substr( $text, 0, 5000 );
				}
				$sections[ $name ] = $text;
			}
		}
		if ( array() !== $sections ) {
			$out['sections'] = $sections;
		}
		return $out;
	}

	/**
	 * Offer an update for this plugin file only.
	 *
	 * @param mixed                $update      Value from an earlier callback.
	 * @param array<string, mixed> $plugin_data Plugin headers.
	 * @param string               $plugin_file Plugin basename.
	 * @param array<int, string>   $locales     Locales core is checking.
	 * @return array<string, string>|false
	 */
	public static function on_update( mixed $update, array $plugin_data, string $plugin_file, array $locales ) {
		if ( HTW_PT_BASENAME !== $plugin_file ) {
			return is_array( $update ) ? $update : false;
		}
		$locale  = self::locale_from( $locales );
		$payload = self::fetch( $locale );
		if ( '' === ( $payload['package'] ?? '' ) || ! is_string( $payload['version'] ?? null ) ) {
			return false;
		}
		$current  = HTW_PT_VERSION;
		$reported = $plugin_data['Version'] ?? '';
		if ( is_string( $reported ) && '' !== $reported ) {
			$current = $reported;
		}
		if ( ! version_compare( $payload['version'], $current, '>' ) ) {
			return false;
		}
		$offer = array(
			'slug'    => HTW_PT_SLUG,
			'version' => $payload['version'],
			'package' => (string) $payload['package'],
		);
		if ( is_string( $payload['url'] ?? null ) && '' !== $payload['url'] ) {
			$offer['url'] = $payload['url'];
		}
		foreach ( array( 'tested', 'requires', 'requires_php' ) as $key ) {
			if ( isset( $payload[ $key ] ) && is_string( $payload[ $key ] ) ) {
				$offer[ $key ] = $payload[ $key ];
			}
		}
		return $offer;
	}

	/**
	 * Details modal for this slug, using the last sanitized payload.
	 *
	 * @param mixed  $result Existing answer.
	 * @param string $action Requested information type.
	 * @param mixed  $args   Request arguments.
	 * @return mixed
	 */
	public static function on_information( mixed $result, string $action, mixed $args ) {
		if ( 'plugin_information' !== $action || HTW_PT_SLUG !== self::slug_from( $args ) ) {
			return $result;
		}
		$payload = self::remembered();
		if ( '' === ( $payload['package'] ?? '' ) || ! is_string( $payload['version'] ?? null ) ) {
			return $result;
		}
		$homepage = $payload['url'] ?? '';
		$sections = $payload['sections'] ?? array();
		$info     = new \stdClass();

		$info->name          = Brand::field( 'display_name' );
		$info->slug          = HTW_PT_SLUG;
		$info->version       = $payload['version'];
		$info->download_link = (string) $payload['package'];
		$info->homepage      = is_string( $homepage ) ? $homepage : '';
		$info->author        = Brand::field( 'author' );
		$info->sections      = is_array( $sections ) ? $sections : array();
		return $info;
	}

	/**
	 * Hostname core will pass to update_plugins_{hostname}.
	 */
	private static function host(): string {
		$update_uri = Brand::url( 'update_uri' );
		if ( function_exists( 'get_file_data' ) ) {
			$headers = get_file_data( HTW_PT_FILE, array( 'UpdateURI' => 'Update URI' ) );
			$header  = $headers['UpdateURI'] ?? '';
			if ( is_string( $header ) && '' !== $header ) {
				$update_uri = $header;
			}
		}
		$parts = wp_parse_url( $update_uri );
		if ( ! is_array( $parts ) || ! isset( $parts['host'] ) || ! is_string( $parts['host'] ) ) {
			return '';
		}
		if ( 1 !== preg_match( '/^[A-Za-z0-9.-]+$/', $parts['host'] ) ) {
			return '';
		}
		return $parts['host'];
	}

	/**
	 * First locale core asked about, then the site locale, then the brand default.
	 *
	 * @param array<int, string> $locales Locales from core.
	 */
	private static function locale_from( array $locales ): string {
		if ( isset( $locales[0] ) && is_string( $locales[0] ) ) {
			$locale = sanitize_text_field( $locales[0] );
			if ( 1 === preg_match( '/^[a-zA-Z_]{2,20}$/', $locale ) ) {
				return $locale;
			}
		}
		if ( function_exists( 'get_locale' ) ) {
			$site = get_locale();
			if ( is_string( $site ) && 1 === preg_match( '/^[a-zA-Z_]{2,20}$/', $site ) ) {
				return $site;
			}
		}
		return Brand::locale();
	}

	/**
	 * Slug from a plugins_api request.
	 *
	 * @param mixed $args Request arguments.
	 */
	private static function slug_from( mixed $args ): string {
		if ( is_object( $args ) && isset( $args->slug ) && is_string( $args->slug ) ) {
			return $args->slug;
		}
		if ( is_array( $args ) && isset( $args['slug'] ) && is_string( $args['slug'] ) ) {
			return $args['slug'];
		}
		return '';
	}

	/**
	 * Last good payload, without calling the network.
	 *
	 * @return array<string, mixed>
	 */
	private static function remembered(): array {
		if ( null !== self::$memory ) {
			return self::$memory;
		}
		$stored = get_site_transient( self::TRANSIENT );
		if ( ! is_array( $stored ) ) {
			return array();
		}
		$clean = self::normalize( $stored );
		if ( '' === ( $clean['package'] ?? '' ) ) {
			return array();
		}
		self::$memory = $clean;
		return $clean;
	}

	/**
	 * Fetch and sanitize the brand update endpoint.
	 *
	 * @param string $locale Locale sent to the update server.
	 * @return array<string, mixed>
	 */
	private static function fetch( string $locale ): array {
		if ( null !== self::$memory ) {
			return self::$memory;
		}
		$server = Brand::url( 'update_server_url' );
		if ( '' === $server ) {
			return array();
		}
		$args = array( 'version' => HTW_PT_VERSION );
		if ( 1 === preg_match( '/^[a-zA-Z_]{2,20}$/', $locale ) ) {
			$args['locale'] = $locale;
		}
		$url = add_query_arg(
			$args,
			trailingslashit( $server ) . 'wp-json/htw-brand/v1/updates/' . rawurlencode( HTW_PT_SLUG )
		);
		/**
		 * Replace the update request URL.
		 *
		 * Return an https URL. Any other value is ignored and no update is offered.
		 *
		 * @param string $url    Request URL, including version and locale.
		 * @param string $server Brand update server URL.
		 */
		$filtered = apply_filters( 'htw_pt_update_request_url', $url, $server );
		if ( ! is_string( $filtered ) ) {
			return array();
		}
		$safe = Brand::https_url( $filtered );
		if ( '' === $safe ) {
			return array();
		}
		$headers = array( 'Accept' => 'application/json' );
		/**
		 * License key for the update request.
		 *
		 * Empty skips the header. The value is not stored by this template.
		 *
		 * @param string $license License key, or an empty string.
		 */
		$license = apply_filters( 'htw_pt_update_license', '' );
		if ( is_string( $license ) ) {
			$license = sanitize_text_field( $license );
			if ( 1 === preg_match( '/^[A-Za-z0-9_-]{8,128}$/', $license ) ) {
				$headers['X-HTW-License'] = $license;
			}
		}
		$response = wp_safe_remote_get(
			$safe,
			array(
				'timeout'     => 5,
				'redirection' => 3,
				'headers'     => $headers,
				'user-agent'  => 'WordPress/' . HTW_PT_VERSION . '; ' . HTW_PT_SLUG,
			)
		);
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return array();
		}
		$body = (string) wp_remote_retrieve_body( $response );
		if ( strlen( $body ) > 100000 ) {
			return array();
		}
		$decoded = json_decode( $body, true );
		$clean   = self::normalize( is_array( $decoded ) ? $decoded : array() );
		if ( '' === ( $clean['package'] ?? '' ) ) {
			return array();
		}
		set_site_transient( self::TRANSIENT, $clean, 12 * HOUR_IN_SECONDS );
		self::$memory = $clean;
		return $clean;
	}
}
