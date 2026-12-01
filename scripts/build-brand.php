<?php
/**
 * Build one branded copy of the plugin and zip it.
 *
 * PHP 8.1 CLI. Run from anywhere:
 *
 *   php scripts/build-brand.php --brand=wpland
 *   php scripts/build-brand.php --brand=howtowp --out=dist
 *
 * The script copies the shippable plugin into a temp tree and rewrites only
 * the header fields, readme contributors/title/download line, and brand.php
 * described by brands/<id>.json. It does not change option names, user meta,
 * the text domain, PHP namespaces, or anything under lib/bluwp.
 *
 * {slug} in a brand file is replaced with the slug from .release.yml.
 * The zip is dist/<slug>-<brand>-<version>.zip with the plugin folder at
 * the root of the archive. One JSON object is written to stdout.
 *
 * @package HowToWP\PluginTemplate
 */

declare(strict_types=1);

/**
 * Print one failure and stop.
 */
function htw_brand_fail( string $message ): void {
	fwrite( STDERR, 'build-brand: ' . $message . "\n" );
	exit( 1 );
}

/**
 * Read --brand and optional --out.
 *
 * @param array<int, string> $argv Script arguments.
 * @return array{brand: string, out: string}
 */
function htw_brand_args( array $argv ): array {
	$brand = '';
	$out   = '';
	foreach ( array_slice( $argv, 1 ) as $arg ) {
		if ( ! is_string( $arg ) ) {
			htw_brand_fail( 'Arguments must be strings.' );
		}
		if ( '--help' === $arg || '-h' === $arg ) {
			fwrite( STDOUT, "php scripts/build-brand.php --brand=<id> [--out=dist]\n" );
			exit( 0 );
		}
		if ( str_starts_with( $arg, '--brand=' ) ) {
			$brand = substr( $arg, strlen( '--brand=' ) );
			continue;
		}
		if ( str_starts_with( $arg, '--out=' ) ) {
			$out = substr( $arg, strlen( '--out=' ) );
			continue;
		}
		htw_brand_fail( 'Unknown argument ' . $arg );
	}
	if ( 1 !== preg_match( '/^[a-z][a-z0-9-]{0,32}$/', $brand ) ) {
		htw_brand_fail( 'Pass --brand=<id>, for example --brand=wpland.' );
	}
	return array(
		'brand' => $brand,
		'out'   => $out,
	);
}

/**
 * Read a top-level scalar from .release.yml (comments stripped).
 */
function htw_brand_release_value( string $text, string $key ): string {
	foreach ( preg_split( '/\R/', $text ) ?: array() as $line ) {
		$line = trim( (string) $line );
		if ( '' === $line || '#' === $line[0] ) {
			continue;
		}
		if ( 1 !== preg_match( '/^' . preg_quote( $key, '/' ) . ':\s*(.+)$/', $line, $match ) ) {
			continue;
		}
		$value = preg_replace( '/\s+#.*$/', '', $match[1] );
		return trim( (string) $value, " \t\"'" );
	}
	return '';
}

/**
 * Replace the {slug} token in every string.
 *
 * @param mixed $value JSON value.
 * @return mixed
 */
function htw_brand_apply_slug( mixed $value, string $slug ) {
	if ( is_string( $value ) ) {
		return str_replace( '{slug}', $slug, $value );
	}
	if ( ! is_array( $value ) ) {
		return $value;
	}
	foreach ( $value as $key => $item ) {
		$value[ $key ] = htw_brand_apply_slug( $item, $slug );
	}
	return $value;
}

/**
 * Load one brand file and substitute {slug}.
 *
 * @return array<string, mixed>
 */
function htw_brand_read_json( string $path, string $slug ): array {
	if ( ! is_file( $path ) ) {
		htw_brand_fail( 'Missing brand file ' . $path );
	}
	$decoded = json_decode( (string) file_get_contents( $path ), true );
	if ( ! is_array( $decoded ) ) {
		htw_brand_fail( 'Brand file is not a JSON object: ' . $path );
	}
	$applied = htw_brand_apply_slug( $decoded, $slug );
	if ( ! is_array( $applied ) ) {
		htw_brand_fail( 'Brand file is not a JSON object: ' . $path );
	}
	return $applied;
}

/**
 * Require a string field.
 *
 * @param array<string, mixed> $brand Brand config.
 */
function htw_brand_string( array $brand, string $key ): string {
	if ( ! isset( $brand[ $key ] ) || ! is_string( $brand[ $key ] ) ) {
		htw_brand_fail( 'Brand field ' . $key . ' must be a string.' );
	}
	if ( str_contains( $brand[ $key ], "\n" ) || str_contains( $brand[ $key ], '*/' ) ) {
		htw_brand_fail( 'Brand field ' . $key . ' cannot contain a newline or */.' );
	}
	return $brand[ $key ];
}

/**
 * Require an https URL, or an empty string when $allow_empty is true.
 *
 * @param array<string, mixed> $brand Brand config.
 */
function htw_brand_https( array $brand, string $key, bool $allow_empty ): string {
	$value = trim( htw_brand_string( $brand, $key ) );
	if ( '' === $value ) {
		if ( $allow_empty ) {
			return '';
		}
		htw_brand_fail( 'Brand field ' . $key . ' is empty.' );
	}
	if ( ! str_starts_with( $value, 'https://' ) || str_contains( $value, ' ' ) ) {
		htw_brand_fail( 'Brand field ' . $key . ' must be an https URL.' );
	}
	$parts = parse_url( $value );
	if ( ! is_array( $parts ) || empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
		htw_brand_fail( 'Brand field ' . $key . ' must be an https URL without a username.' );
	}
	return $value;
}

/**
 * Check the fields this script is allowed to rewrite.
 *
 * @param array<string, mixed> $brand Brand config.
 * @return array<string, string>
 */
function htw_brand_validate( array $brand, string $expected_id ): array {
	$id = htw_brand_string( $brand, 'id' );
	if ( $id !== $expected_id ) {
		htw_brand_fail( 'Brand id (' . $id . ') does not match --brand=' . $expected_id . '.' );
	}
	$display = $brand['display_name'] ?? null;
	if ( ! is_array( $display ) ) {
		htw_brand_fail( 'display_name must be an object with prefix and suffix.' );
	}
	$prefix = isset( $display['prefix'] ) && is_string( $display['prefix'] ) ? $display['prefix'] : null;
	$suffix = isset( $display['suffix'] ) && is_string( $display['suffix'] ) ? $display['suffix'] : null;
	if ( null === $prefix || null === $suffix ) {
		htw_brand_fail( 'display_name.prefix and display_name.suffix must be strings.' );
	}
	foreach ( array( 'prefix' => $prefix, 'suffix' => $suffix ) as $label => $piece ) {
		if ( strlen( $piece ) > 40 || str_contains( $piece, '*/' ) || str_contains( $piece, "\n" ) ) {
			htw_brand_fail( 'display_name.' . $label . ' is too long or contains */.' );
		}
	}
	$author = htw_brand_string( $brand, 'author' );
	if ( 1 !== preg_match( "/^[\\p{L}0-9 .,&'()-]{2,80}$/u", $author ) ) {
		htw_brand_fail( 'author must be plain text (TODO is allowed).' );
	}
	$locale = htw_brand_string( $brand, 'default_locale' );
	if ( 1 !== preg_match( '/^[a-z]{2,3}_[A-Z]{2}$/', $locale ) ) {
		htw_brand_fail( 'default_locale must look like fa_IR or en_US.' );
	}
	$contributors = htw_brand_string( $brand, 'contributors' );
	if ( 1 !== preg_match( '/^[a-z0-9][a-z0-9-]{0,40}$/', $contributors ) ) {
		htw_brand_fail( 'contributors must be a lowercase readme username.' );
	}
	$mirror = '';
	if ( isset( $brand['mirror'] ) && is_array( $brand['mirror'] ) && isset( $brand['mirror']['repo'] ) ) {
		if ( ! is_string( $brand['mirror']['repo'] ) ) {
			htw_brand_fail( 'mirror.repo must be a string.' );
		}
		$mirror = $brand['mirror']['repo'];
		if ( '' !== $mirror && 1 !== preg_match( '#^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$#', $mirror ) ) {
			htw_brand_fail( 'mirror.repo must look like org/name.' );
		}
	}
	return array(
		'id'                 => $id,
		'prefix'             => $prefix,
		'suffix'             => $suffix,
		'author'             => $author,
		'author_uri'         => htw_brand_https( $brand, 'author_uri', false ),
		'plugin_uri'         => htw_brand_https( $brand, 'plugin_uri', false ),
		'support_url'        => htw_brand_https( $brand, 'support_url', false ),
		'docs_url'           => htw_brand_https( $brand, 'docs_url', false ),
		'update_uri'         => htw_brand_https( $brand, 'update_uri', false ),
		'update_server_url'  => htw_brand_https( $brand, 'update_server_url', true ),
		'license_server_url' => htw_brand_https( $brand, 'license_server_url', true ),
		'default_locale'     => $locale,
		'contributors'       => $contributors,
		'mirror'             => $mirror,
	);
}

/**
 * Read one plugin header value.
 */
function htw_brand_header( string $source, string $name ): string {
	$pattern = '/^\s*\*\s*' . preg_quote( $name, '/' ) . ':\s*(.*)$/m';
	if ( 1 !== preg_match( $pattern, $source, $match ) ) {
		htw_brand_fail( 'Missing header ' . $name );
	}
	return trim( $match[1] );
}

/**
 * Replace one plugin header value. Spacing before the value is kept.
 */
function htw_brand_replace_header( string $source, string $name, string $value ): string {
	$pattern = '/^(\s*\*\s*' . preg_quote( $name, '/' ) . ':\s*).*$/m';
	$count   = 0;
	$updated = preg_replace( $pattern, '${1}' . $value, $source, 1, $count );
	if ( ! is_string( $updated ) || 1 !== $count ) {
		htw_brand_fail( 'Could not rewrite header ' . $name );
	}
	return $updated;
}

/**
 * Apply the target prefix and suffix to the current plugin name.
 *
 * The source brand's prefix and suffix are removed first so a second build
 * does not stack titles.
 *
 * @param array<string, string> $source Source brand.
 * @param array<string, string> $target Target brand.
 */
function htw_brand_display_name( string $current, array $source, array $target ): string {
	$base = $current;
	if ( '' !== $source['prefix'] && str_starts_with( $base, $source['prefix'] ) ) {
		$base = substr( $base, strlen( $source['prefix'] ) );
	}
	if ( '' !== $source['suffix'] && str_ends_with( $base, $source['suffix'] ) ) {
		$base = substr( $base, 0, -strlen( $source['suffix'] ) );
	}
	$base = trim( $base );
	$name = trim( $target['prefix'] . $base . $target['suffix'] );
	$latin = preg_match_all( '/[A-Za-z]/', $name );
	if ( '' === $name || false === $latin || $latin < 5 ) {
		htw_brand_fail( 'Plugin Name needs at least 5 Latin letters after the brand prefix and suffix.' );
	}
	return $name;
}

/**
 * True when a copied relative path must not ship.
 */
function htw_brand_excluded( string $relative ): bool {
	$relative = str_replace( '\\', '/', $relative );
	if ( '' === $relative ) {
		return false;
	}
	foreach ( explode( '/', $relative ) as $segment ) {
		if ( '' === $segment ) {
			continue;
		}
		if ( '.' === $segment[0] && '.htaccess' !== $segment ) {
			return true;
		}
	}
	$top = explode( '/', $relative, 2 )[0];
	$dirs = array( 'admin', 'tests', 'bin', 'development', 'node_modules', 'vendor' );
	if ( in_array( $top, $dirs, true ) ) {
		return true;
	}
	$files = array(
		'composer.json',
		'composer.lock',
		'package.json',
		'package-lock.json',
		'phpcs.xml.dist',
		'phpstan.neon.dist',
		'phpunit.xml.dist',
	);
	if ( in_array( $relative, $files, true ) ) {
		return true;
	}
	return fnmatch( '*.map', basename( $relative ) );
}

/**
 * Copy the shippable plugin. Dev files stay behind. Bluwp is copied unchanged.
 */
function htw_brand_copy( string $from, string $to ): void {
	$iterator = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $from, FilesystemIterator::SKIP_DOTS ),
		RecursiveIteratorIterator::SELF_FIRST
	);
	$prefix = rtrim( $from, '/\\' ) . DIRECTORY_SEPARATOR;
	foreach ( $iterator as $item ) {
		if ( ! $item instanceof SplFileInfo || $item->isLink() ) {
			continue;
		}
		$path = $item->getPathname();
		if ( ! str_starts_with( $path, $prefix ) ) {
			continue;
		}
		$relative = str_replace( '\\', '/', substr( $path, strlen( $prefix ) ) );
		if ( htw_brand_excluded( $relative ) ) {
			continue;
		}
		$dest = $to . '/' . $relative;
		if ( $item->isDir() ) {
			if ( ! is_dir( $dest ) && ! mkdir( $dest, 0755, true ) && ! is_dir( $dest ) ) {
				htw_brand_fail( 'Cannot create ' . $dest );
			}
			continue;
		}
		$dir = dirname( $dest );
		if ( ! is_dir( $dir ) && ! mkdir( $dir, 0755, true ) && ! is_dir( $dir ) ) {
			htw_brand_fail( 'Cannot create ' . $dir );
		}
		if ( ! copy( $path, $dest ) ) {
			htw_brand_fail( 'Cannot copy ' . $relative );
		}
	}
}

/**
 * Delete a directory tree the script created.
 */
function htw_brand_rrmdir( string $dir ): void {
	if ( ! is_dir( $dir ) ) {
		return;
	}
	$iterator = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ),
		RecursiveIteratorIterator::CHILD_FIRST
	);
	foreach ( $iterator as $item ) {
		if ( ! $item instanceof SplFileInfo ) {
			continue;
		}
		if ( $item->isDir() ) {
			rmdir( $item->getPathname() );
		} else {
			unlink( $item->getPathname() );
		}
	}
	rmdir( $dir );
}

/**
 * Escape a single-quoted PHP string.
 */
function htw_brand_php_escape( string $value ): string {
	return str_replace( array( '\\', "'" ), array( '\\\\', "\\'" ), $value );
}

/**
 * Render brand.php. Only brand fields are written.
 *
 * @param array<string, string> $fields Brand fields, without prefix, suffix, or mirror.
 */
function htw_brand_render( array $fields ): string {
	$order = array(
		'id',
		'display_name',
		'author',
		'author_uri',
		'plugin_uri',
		'support_url',
		'docs_url',
		'update_uri',
		'update_server_url',
		'license_server_url',
		'default_locale',
		'contributors',
	);
	$width = 0;
	foreach ( $order as $key ) {
		$width = max( $width, strlen( $key ) );
	}
	$lines = array(
		'<?php',
		'/**',
		' * Brand metadata for this build.',
		' *',
		' * This file is rewritten by scripts/build-brand.php from brands/<id>.json.',
		' * It does not change option names, the text domain, namespaces, or Bluwp.',
		' *',
		' * @package HowToWP\\PluginTemplate',
		' */',
		'',
		'declare(strict_types=1);',
		'',
		"defined( 'ABSPATH' ) || exit;",
		'',
		'return array(',
	);
	foreach ( $order as $key ) {
		$pad     = str_repeat( ' ', $width - strlen( $key ) );
		$lines[] = "\t'" . $key . "'" . $pad . " => '" . htw_brand_php_escape( $fields[ $key ] ) . "',";
	}
	$lines[] = ');';
	$lines[] = '';
	return implode( "\n", $lines );
}

/**
 * Zip the tree as <slug>/... inside the archive.
 */
function htw_brand_zip( string $tree, string $dest, string $slug ): void {
	if ( ! class_exists( ZipArchive::class ) ) {
		htw_brand_fail( 'PHP zip extension is required.' );
	}
	if ( is_file( $dest ) ) {
		unlink( $dest );
	}
	$zip = new ZipArchive();
	if ( true !== $zip->open( $dest, ZipArchive::CREATE ) ) {
		htw_brand_fail( 'Cannot create ' . $dest );
	}
	$iterator = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $tree, FilesystemIterator::SKIP_DOTS )
	);
	$prefix = rtrim( $tree, '/\\' ) . DIRECTORY_SEPARATOR;
	foreach ( $iterator as $item ) {
		if ( ! $item instanceof SplFileInfo || ! $item->isFile() ) {
			continue;
		}
		$path = $item->getPathname();
		if ( ! str_starts_with( $path, $prefix ) ) {
			continue;
		}
		$relative = str_replace( '\\', '/', substr( $path, strlen( $prefix ) ) );
		$zip->addFile( $path, $slug . '/' . $relative );
	}
	$zip->close();
}

/**
 * Run the build.
 *
 * @param array<int, string> $argv Script arguments.
 */
function htw_brand_main( array $argv ): int {
	$args = htw_brand_args( $argv );
	$root = dirname( __DIR__ );
	$release = (string) file_get_contents( $root . '/.release.yml' );
	$slug    = htw_brand_release_value( $release, 'slug' );
	$dir     = htw_brand_release_value( $release, 'plugin_dir' );
	$main    = htw_brand_release_value( $release, 'main' );
	if ( '' === $slug || '' === $dir || '' === $main ) {
		htw_brand_fail( '.release.yml needs slug, plugin_dir, and main.' );
	}
	$plugin = $root . '/' . $dir;
	$main_path = $plugin . '/' . $main;
	if ( ! is_file( $main_path ) ) {
		htw_brand_fail( 'Main file not found: ' . $dir . '/' . $main );
	}
	$original = (string) file_get_contents( $main_path );
	$version  = htw_brand_header( $original, 'Version' );
	if ( 1 !== preg_match( '/^\d+\.\d+\.\d+(?:[-+][0-9A-Za-z.]+)?$/', $version ) ) {
		htw_brand_fail( 'Version header is not a version.' );
	}

	$source_path = $root . '/brands/howtowp.json';
	$target_path = $root . '/brands/' . $args['brand'] . '.json';
	$source      = htw_brand_validate( htw_brand_read_json( $source_path, $slug ), 'howtowp' );
	$target      = htw_brand_validate( htw_brand_read_json( $target_path, $slug ), $args['brand'] );
	$current     = htw_brand_header( $original, 'Plugin Name' );
	$name        = htw_brand_display_name( $current, $source, $target );

	$out = '' !== $args['out'] ? $args['out'] : $root . '/dist';
	if ( ! str_starts_with( $out, '/' ) ) {
		$out = getcwd() . '/' . $out;
	}
	if ( ! is_dir( $out ) && ! mkdir( $out, 0755, true ) && ! is_dir( $out ) ) {
		htw_brand_fail( 'Cannot create ' . $out );
	}
	$out_real    = realpath( $out );
	$plugin_real = realpath( $plugin );
	$inside = is_string( $out_real ) && is_string( $plugin_real ) && str_starts_with( $out_real . '/', $plugin_real . '/' );
	if ( $inside ) {
		htw_brand_fail( 'Refusing to write the brand build inside the plugin directory.' );
	}

	$tree = $out . '/' . $slug . '-' . $target['id'];
	htw_brand_rrmdir( $tree );
	if ( ! mkdir( $tree, 0755, true ) && ! is_dir( $tree ) ) {
		htw_brand_fail( 'Cannot create ' . $tree );
	}
	htw_brand_copy( $plugin, $tree );

	$updated = $original;
	$updated = htw_brand_replace_header( $updated, 'Plugin Name', $name );
	$updated = htw_brand_replace_header( $updated, 'Plugin URI', $target['plugin_uri'] );
	$updated = htw_brand_replace_header( $updated, 'Author', $target['author'] );
	$updated = htw_brand_replace_header( $updated, 'Author URI', $target['author_uri'] );
	$updated = htw_brand_replace_header( $updated, 'Update URI', $target['update_uri'] );
	$kept = array( 'Text Domain', 'Domain Path', 'Version', 'Requires PHP', 'Requires at least', 'License' );
	foreach ( $kept as $keep ) {
		if ( htw_brand_header( $updated, $keep ) !== htw_brand_header( $original, $keep ) ) {
			htw_brand_fail( 'Refusing to change header ' . $keep );
		}
	}
	foreach ( array( 'BluwpBridgeV1::consume', 'lib/bluwp/bridge.php', 'HowToWP\\PluginTemplate' ) as $needle ) {
		if ( ! str_contains( $updated, $needle ) ) {
			htw_brand_fail( 'Rewrite dropped ' . $needle );
		}
	}
	if ( 1 !== preg_match( "/define\\(\\s*'HTW_[A-Z0-9]+_SLUG'\\s*,\\s*'([^']+)'\\s*\\)/", $original, $slug_match ) ) {
		htw_brand_fail( 'Main file has no slug constant.' );
	}
	if ( ! str_contains( $updated, $slug_match[0] ) || $slug_match[1] !== $slug ) {
		htw_brand_fail( 'Refusing to change the slug constant.' );
	}
	if ( 1 === preg_match( "/define\\(\\s*'HTW_[A-Z0-9]+_VERSION'\\s*,\\s*'[^']+'\\s*\\)/", $original, $version_match )
		&& ! str_contains( $updated, $version_match[0] ) ) {
		htw_brand_fail( 'Refusing to change the version constant.' );
	}

	$built_main = $tree . '/' . $main;
	if ( false === file_put_contents( $built_main, $updated ) ) {
		htw_brand_fail( 'Cannot write ' . $built_main );
	}

	$readme_path = $tree . '/readme.txt';
	$readme      = (string) file_get_contents( $readme_path );
	$contributors_count = 0;
	$title_count        = 0;
	$faq_count          = 0;
	$readme             = preg_replace(
		'/^Contributors:\s*.+$/m',
		'Contributors: ' . $target['contributors'],
		$readme,
		1,
		$contributors_count
	);
	if ( is_string( $readme ) ) {
		$readme = preg_replace( '/^=== .+ ===$/m', '=== ' . $name . ' ===', $readme, 1, $title_count );
	}
	$download = '' !== $target['author_uri'] ? $target['author_uri'] : $target['plugin_uri'];
	if ( '' !== $target['update_server_url'] ) {
		$answer = 'Yes. Dashboard updates come from ' . $target['update_server_url']
			. ' when that server offers a newer version.';
	} else {
		$answer = 'No. Download new versions from ' . $download . ' and upload them.';
	}
	if ( is_string( $readme ) ) {
		$readme = preg_replace(
			'/^No\. Download new versions from \S+ and upload them\.$/m',
			$answer,
			$readme,
			1,
			$faq_count
		);
	}
	if ( ! is_string( $readme ) || 1 !== $contributors_count || 1 !== $title_count || 1 !== $faq_count ) {
		htw_brand_fail( 'readme.txt is missing Contributors, the title, or the download FAQ line.' );
	}
	if ( false === file_put_contents( $readme_path, $readme ) ) {
		htw_brand_fail( 'Cannot write readme.txt' );
	}

	$fields = array(
		'id'                 => $target['id'],
		'display_name'       => $name,
		'author'             => $target['author'],
		'author_uri'         => $target['author_uri'],
		'plugin_uri'         => $target['plugin_uri'],
		'support_url'        => $target['support_url'],
		'docs_url'           => $target['docs_url'],
		'update_uri'         => $target['update_uri'],
		'update_server_url'  => $target['update_server_url'],
		'license_server_url' => $target['license_server_url'],
		'default_locale'     => $target['default_locale'],
		'contributors'       => $target['contributors'],
	);
	if ( false === file_put_contents( $tree . '/brand.php', htw_brand_render( $fields ) ) ) {
		htw_brand_fail( 'Cannot write brand.php' );
	}

	$zip = $out . '/' . $slug . '-' . $target['id'] . '-' . $version . '.zip';
	htw_brand_zip( $tree, $zip, $slug );

	fwrite(
		STDOUT,
		json_encode(
			array(
				'ok'      => true,
				'brand'   => $target['id'],
				'slug'    => $slug,
				'version' => $version,
				'tree'    => $tree,
				'zip'     => $zip,
				'mirror'  => $target['mirror'],
			),
			JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
		) . "\n"
	);
	return 0;
}

if ( PHP_SAPI === 'cli' && isset( $argv[0] ) && false !== realpath( (string) $argv[0] ) && realpath( (string) $argv[0] ) === realpath( __FILE__ ) ) {
	exit( htw_brand_main( $argv ) );
}
