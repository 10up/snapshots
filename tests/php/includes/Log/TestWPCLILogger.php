<?php
/**
 * Tests for the WPCLILogger class.
 *
 * @package TenUp\Snapshots
 */

namespace TenUp\Snapshots\Tests\Log;

use TenUp\Snapshots\Log\WPCLILogger;
use TenUp\Snapshots\Tests\Fixtures\{PrivateAccess, WPCLIMocking};
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * Class WPCLILoggerTest
 *
 * @package TenUp\Snapshots\Tests\Log
 *
 * @coversDefaultClass \TenUp\Snapshots\Log\WPCLILogger
 */
class TestWPCLILogger extends TestCase {

	use PrivateAccess;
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
		parent::tear_down();
		$this->tear_down_wp_cli_mock();
	}

	/** @covers ::log */
	public function test_log() {
		$logger = new WPCLILogger();
		$logger->log( 'error test', 'error' );
		$logger->log( 'warning test', 'warning' );
		$logger->log( 'success test', 'success' );
		$logger->log( 'info test', 'info' );

		$this->get_wp_cli_mock()->assertMethodCalled(
			'line',
			4,
			[
				[ 'error test' ],
				[ 'warning test' ],
				[ 'success test' ],
				[ 'info test' ],
			]
		);
	}

	/** @covers ::use_stderr
	 * @covers ::log
	 */
	public function test_log_to_stream() {
		$stream = fopen( 'php://memory', 'w+' );
		$logger = new WPCLILogger();
		$logger->use_stderr();

		$this->set_private_property( $logger, 'stream', $stream );

		$logger->log( 'warning test', 'warning' );
		$logger->log( 'info test' );

		rewind( $stream );

		$this->assertSame( 'warning test' . PHP_EOL . 'info test' . PHP_EOL, stream_get_contents( $stream ) );
		$this->assertEmpty( $this->get_wp_cli_mock()->get_wpcli_mock_calls( 'line' ) );
	}

	/** @covers ::use_stderr */
	public function test_use_stderr() {
		$logger = new WPCLILogger();

		$this->assertNull( $this->get_private_property( $logger, 'stream' ) );

		$logger->use_stderr();

		$this->assertSame( STDERR, $this->get_private_property( $logger, 'stream' ) );
	}
}
