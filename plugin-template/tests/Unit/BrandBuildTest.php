<?php
/**
 * The brand build rewrites store metadata and leaves the plugin identity alone.
 *
 * @package HowToWP\PluginTemplate
 */

declare(strict_types=1);

namespace HowToWP\PluginTemplate\Tests\Unit;

use PHPUnit\Framework\TestCase;
use ZipArchive;

final class BrandBuildTest extends TestCase {

	private string $out = '';

	protected function tearDown(): void {
		if ( '' !== $this->out && is_dir( $this->out ) ) {
			$this->remove_tree( $this->out );
		}
		parent::tearDown();
	}

	public function test_howtowp_build_matches_the_committed_tree(): void {
		$result = $this->build( 'howtowp' );
		$tree   = $result['tree'];
		$plugin = dirname( __DIR__, 2 );
		$this->assertSame(
			(string) file_get_contents( $plugin . '/plugin-template.php' ),
			(string) file_get_contents( $tree . '/plugin-template.php' )
		);
		$this->assertSame(
			(string) file_get_contents( $plugin . '/readme.txt' ),
			(string) file_get_contents( $tree . '/readme.txt' )
		);
		$this->assertSame(
			(string) file_get_contents( $plugin . '/brand.php' ),
			(string) file_get_contents( $tree . '/brand.php' )
		);
		$brand = $this->brand( $tree );
		$this->assertSame( 'howtowp', $brand['id'] );
		$this->assertSame( 'fa_IR', $brand['default_locale'] );
		$this->assertSame( '', $brand['update_server_url'] );
	}

	public function test_wpland_build_rewrites_only_brand_metadata(): void {
		$plugin = dirname( __DIR__, 2 );
		$before = hash_file( 'sha256', $plugin . '/plugin-template.php' );
		$result = $this->build( 'wpland' );
		$this->assertSame( $before, hash_file( 'sha256', $plugin . '/plugin-template.php' ) );

		$tree = $result['tree'];
		$this->assertSame( 'wpland/plugin-template', $result['mirror'] );
		$this->assertFileExists( $result['zip'] );

		$main = (string) file_get_contents( $tree . '/plugin-template.php' );
		$this->assertMatchesRegularExpression( '/^\s*\*\s*Author:\s*TODO\s*$/m', $main );
		$this->assertMatchesRegularExpression( '/Update URI:\s*https:\/\/wpland\.org\s*$/m', $main );
		$this->assertMatchesRegularExpression( '/Text Domain:\s*plugin-template\s*$/m', $main );
		$this->assertStringContainsString( "define( 'HTW_PT_SLUG', 'plugin-template' )", $main );
		$this->assertStringContainsString( "define( 'HTW_PT_VERSION', '0.5.0' )", $main );
		$this->assertStringContainsString( 'HowToWP\\PluginTemplate', $main );
		$this->assertStringContainsString( 'BluwpBridgeV1::consume', $main );
		$this->assertDoesNotMatchRegularExpression( '/namespace\s+Wpland/', $main );

		$brand = $this->brand( $tree );
		$this->assertSame( 'wpland', $brand['id'] );
		$this->assertSame( 'en_US', $brand['default_locale'] );
		$this->assertSame( 'https://wpland.org', $brand['update_uri'] );
		$this->assertSame( '', $brand['update_server_url'] );
		$this->assertSame( 'TODO', $brand['author'] );

		$readme = (string) file_get_contents( $tree . '/readme.txt' );
		$this->assertStringContainsString( 'Contributors: wpland', $readme );
		$this->assertStringContainsString( 'https://wpland.org', $readme );
		$this->assertStringNotContainsString( 'https://howtowp.ir', $readme );

		$this->assertSame(
			hash_file( 'sha256', $plugin . '/lib/bluwp/bridge.php' ),
			hash_file( 'sha256', $tree . '/lib/bluwp/bridge.php' )
		);
		$this->assertSame(
			hash_file( 'sha256', $plugin . '/src/Text.php' ),
			hash_file( 'sha256', $tree . '/src/Text.php' )
		);
		$this->assertSame(
			hash_file( 'sha256', $plugin . '/uninstall.php' ),
			hash_file( 'sha256', $tree . '/uninstall.php' )
		);
		$this->assertFileExists( $tree . '/assets/admin/manifest.json' );
		$this->assertFileDoesNotExist( $tree . '/admin/src/index.php' );
		$this->assertFileExists( $tree . '/crons/.htaccess' );

		$zip = new ZipArchive();
		$this->assertTrue( $zip->open( $result['zip'] ) );
		$this->assertNotFalse( $zip->locateName( 'plugin-template/brand.php' ) );
		$this->assertNotFalse( $zip->locateName( 'plugin-template/lib/bluwp/bridge.php' ) );
		$this->assertFalse( $zip->locateName( 'plugin-template/tests/bootstrap.php' ) );
		$zip->close();
	}

	public function test_unknown_brand_fails(): void {
		$script = dirname( __DIR__, 3 ) . '/scripts/build-brand.php';
		$lines  = array();
		$code   = 0;
		exec(
			escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $script ) . ' --brand=missing 2>/dev/null',
			$lines,
			$code
		);
		$this->assertSame( 1, $code );
	}

	/**
	 * @return array<string, string>
	 */
	private function build( string $brand ): array {
		$this->out = sys_get_temp_dir() . '/htw-brand-test-' . bin2hex( random_bytes( 4 ) );
		$script    = dirname( __DIR__, 3 ) . '/scripts/build-brand.php';
		$lines     = array();
		$code      = 1;
		exec(
			escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $script )
			. ' --brand=' . escapeshellarg( $brand )
			. ' --out=' . escapeshellarg( $this->out ),
			$lines,
			$code
		);
		$this->assertSame( 0, $code, implode( "\n", $lines ) );
		$decoded = json_decode( implode( "\n", $lines ), true );
		$this->assertIsArray( $decoded );
		return $decoded;
	}

	/**
	 * @return array<string, string>
	 */
	private function brand( string $tree ): array {
		$loaded = require $tree . '/brand.php';
		$this->assertIsArray( $loaded );
		return $loaded;
	}

	private function remove_tree( string $dir ): void {
		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ),
			\RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ( $iterator as $item ) {
			if ( $item->isDir() ) {
				rmdir( $item->getPathname() );
			} else {
				unlink( $item->getPathname() );
			}
		}
		rmdir( $dir );
	}
}
