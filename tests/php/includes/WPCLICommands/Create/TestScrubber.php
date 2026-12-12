<?php
/**
 * Tests for the Scrubber class.
 *
 * @package TenUp\Snapshots
 */

namespace TenUp\Snapshots\Tests\WPCLICommands\Create;

use TenUp\Snapshots\Log\LoggerInterface;
use TenUp\Snapshots\SnapshotsDirectory;
use TenUp\Snapshots\Tests\Fixtures\WPCLIMocking;
use TenUp\Snapshots\WPCLICommands\Create\Scrubber;
use Yoast\WPTestUtils\WPIntegration\TestCase;

/**
 * Class TestScrubber
 *
 * @package TenUp\Snapshots\Tests\WPCLICommands\Create
 *
 * @coversDefaultClass \TenUp\Snapshots\WPCLICommands\Create\Scrubber
 */
class TestScrubber extends TestCase {

	use WPCLIMocking;

	/**
	 * Test setup.
	 */
	public function set_up() {
		parent::set_up();

		$this->set_up_wp_cli_mock();
	}

	/**
	 * Test teardown.
	 */
	public function tear_down() {
		remove_all_filters( 'wp_scrubber_allowed_email_domains' );

		parent::tear_down();

		$this->tear_down_wp_cli_mock();
	}

	/**
	 * Scrub passes the fueled.com domain to the user scrubber.
	 *
	 * @covers ::scrub
	 */
	public function test_scrub_allows_fueled_domain() {
		$allowed_domains = null;

		add_filter(
			'wp_scrubber_allowed_email_domains',
			function( $domains ) use ( &$allowed_domains ) {
				$allowed_domains = $domains;
				return $domains;
			}
		);

		$snapshot_files = $this->createMock( SnapshotsDirectory::class );
		$snapshot_files->method( 'get_file_path' )->willReturn( '/dev/null' );
		$snapshot_files->method( 'get_file_contents' )->willReturn( '' );

		$scrubber = new Scrubber( $snapshot_files, $this->createMock( LoggerInterface::class ) );
		$scrubber->scrub( 'test-id' );

		$this->assertContains( 'fueled.com', $allowed_domains );
		$this->assertContains( '10up.com', $allowed_domains );
		$this->assertContains( 'get10up.com', $allowed_domains );
	}
}
