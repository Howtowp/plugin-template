<?php
/**
 * The update client sanitizes the remote body and stays off without a server.
 *
 * @package HowToWP\PluginTemplate
 */

declare(strict_types=1);

namespace HowToWP\PluginTemplate\Tests\Unit;

use HowToWP\PluginTemplate\Support\UpdateChecker;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/posted-stubs.php';
require_once __DIR__ . '/brand-stubs.php';

if ( ! defined( 'HTW_PT_DIR' ) ) {
	define( 'HTW_PT_DIR', dirname( __DIR__, 2 ) . '/' );
}
if ( ! defined( 'HTW_PT_SLUG' ) ) {
	define( 'HTW_PT_SLUG', 'plugin-template' );
}
if ( ! defined( 'HTW_PT_VERSION' ) ) {
	define( 'HTW_PT_VERSION', '0.5.0' );
}
if ( ! defined( 'HTW_PT_FILE' ) ) {
	define( 'HTW_PT_FILE', dirname( __DIR__, 2 ) . '/plugin-template.php' );
}
if ( ! defined( 'HTW_PT_BASENAME' ) ) {
	define( 'HTW_PT_BASENAME', 'plugin-template/plugin-template.php' );
}

require_once dirname( __DIR__, 2 ) . '/src/Support/Brand.php';
require_once dirname( __DIR__, 2 ) . '/src/Support/UpdateChecker.php';

final class UpdateCheckerTest extends TestCase {

	public function test_normalize_runs_map_deep_and_keeps_https_only(): void {
		$source = (string) file_get_contents( dirname( __DIR__, 2 ) . '/src/Support/UpdateChecker.php' );
		$this->assertStringContainsString( "map_deep( \$payload, 'sanitize_text_field' )", $source );

		$clean = UpdateChecker::normalize(
			array(
				'version'  => '1.2.3',
				'package'  => 'https://wpland.org/plugin.zip',
				'url'      => 'https://wpland.org/plugins/plugin-template',
				'sections' => array( 'changelog' => ' <b>Fixed</b> ' ),
				'ignore'   => '<script>alert(1)</script>',
			)
		);

		$this->assertSame( '1.2.3', $clean['version'] );
		$this->assertSame( 'https://wpland.org/plugin.zip', $clean['package'] );
		$this->assertSame( 'Fixed', $clean['sections']['changelog'] );
		$this->assertArrayNotHasKey( 'ignore', $clean );

		$http = UpdateChecker::normalize(
			array(
				'version' => '1.2.3',
				'package' => 'http://example.test/plugin.zip',
			)
		);
		$this->assertSame( '', $http['package'] );

		$this->assertSame( array(), UpdateChecker::normalize( array( 'version' => 'soon' ) ) );
	}

	public function test_register_does_nothing_when_the_update_server_is_empty(): void {
		$GLOBALS['htw_test_filters'] = array();
		UpdateChecker::register();
		$this->assertSame( array(), $GLOBALS['htw_test_filters'] );
	}
}
