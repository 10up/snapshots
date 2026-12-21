<?php
/**
 * Tests for WPCLIDBExport.
 *
 * @package TenUp\Snapshots
 */

namespace TenUp\Snapshots\Tests\WPCLICommands\Create;

use PHPUnit\Framework\MockObject\MockObject;
use TenUp\Snapshots\Exceptions\SnapshotsException;
use TenUp\Snapshots\Log\LoggerInterface;
use TenUp\Snapshots\Snapshots;
use TenUp\Snapshots\Tests\Fixtures\DirectoryFiltering;
use TenUp\Snapshots\Tests\Fixtures\PrivateAccess;
use TenUp\Snapshots\Tests\Fixtures\WPCLIMocking;
use TenUp\Snapshots\WPCLICommands\Create\Scrubber;
use TenUp\Snapshots\WPCLICommands\Create\Trimmer;
use TenUp\Snapshots\WPCLICommands\Create\WPCLIDBExport;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * Class TestWPCLIDBExport
 *
 * @package TenUp\Snapshots\Tests\WPCLICommands\Create
 *
 * @coversDefaultClass \TenUp\Snapshots\WPCLICommands\Create\WPCLIDBExport
 */
class TestWPCLIDBExport extends TestCase {

	use WPCLIMocking;
	use PrivateAccess;
	use DirectoryFiltering;

	/**
	 * WPCLIDBExport instance.
	 *
	 * @var WPCLIDBExport
	 */
	protected $wpcli_dumper;

	/**
	 * Set up.
	 */
	public function set_up() {
		parent::set_up();

		$this->set_up_wp_cli_mock();
		$this->set_up_directory_filtering();

		$this->wpcli_dumper = ( new Snapshots() )->get_instance( WPCLIDBExport::class );
	}

	/**
	 * Tear down.
	 */
	public function tear_down() {
		parent::tear_down();

		$this->tear_down_wp_cli_mock();
		$this->tear_down_directory_filtering();
	}

	/** @covers ::__construct */
	public function test_constructor() {
		$this->assertInstanceOf( WPCLIDBExport::class, $this->wpcli_dumper );
	}


	/**
	 * @covers ::dump
	 * @covers ::run_command
	 * @covers ::scrub
	 */
	public function test_dump() {
		if ( is_multisite() ) {
			$this->markTestSkipped( 'Single site only.' );
		}

		/**
		 * Trimmer mock object
		 *
		 * @var MockObject $trimmer
		 */
		$trimmer = $this->createMock( Trimmer::class );

		/**
		 * Scrubber mock object
		 *
		 * @var MockObject $scrubber
		 */
		$scrubber = $this->createMock( Scrubber::class );

		$this->set_private_property( $this->wpcli_dumper, 'trimmer', $trimmer );
		$this->set_private_property( $this->wpcli_dumper, 'scrubber', $scrubber );

		$test_id   = 'test-id';
		$test_args = [
			'small' => true,
		];

		$trimmer->expects( $this->once() )
			->method( 'trim' )
			->with( null );

		$scrubber->expects( $this->once() )
			->method( 'scrub' )
			->with( $test_id );

		// Create test data.sql file.
		$file_path = $this->get_directory_path() . '/test-id/data.sql';
		$this->create_file( $file_path );

		$this->wpcli_dumper->dump( $test_id, $test_args );

		// Confirm the command ran.
		$this->get_wp_cli_mock()->assertMethodCalled(
			'runcommand',
			1,
			[
				[
					'db export ' . $this->get_directory_path() . '/test-id/data.sql --tables=wp_links,wp_options,wp_postmeta,wp_posts,wp_term_relationships,wp_term_taxonomy,wp_termmeta,wp_terms,',
					[
						'launch'     => true,
						'return'     => 'all',
						'exit_error' => false,
					],
				],
			]
		);

		// Confirm the file was deleted.
		$this->assertFalse( file_exists( $file_path ) );

		// Confirm the gz file was created.
		$this->assertTrue( file_exists( $this->get_directory_path() . '/test-id/data.sql.gz' ) );
	}

	/**
	 * @covers ::run_command
	 */
	public function test_dump_exports_subsite_comments_signups_and_registration_log_without_rows() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}

		$site_id = wp_insert_site(
			[
				'domain' => 'example.org',
				'path'   => '/empty-tables/',
			]
		);

		$this->set_private_property( $this->wpcli_dumper, 'trimmer', $this->createMock( Trimmer::class ) );
		$this->set_private_property( $this->wpcli_dumper, 'scrubber', $this->createMock( Scrubber::class ) );

		$this->create_file( $this->get_directory_path() . '/test-id/data.sql' );
		$this->create_file( $this->get_directory_path() . '/test-id/data-empty.sql' );

		$this->wpcli_dumper->dump( 'test-id', [] );

		wp_delete_site( $site_id );

		$calls = $this->get_wp_cli_mock()->assertMethodCalled(
			'runcommand',
			2,
			[
				1 => [
					'db export ' . $this->get_directory_path() . '/test-id/data-empty.sql --no-data=true --tables=wp_' . $site_id . '_commentmeta,wp_' . $site_id . '_comments,wp_registration_log,wp_signups',
					[
						'launch'     => true,
						'return'     => 'all',
						'exit_error' => false,
					],
				],
			]
		);

		$this->assertStringNotContainsString( 'wp_' . $site_id . '_comments', $calls[0][0] );
		$this->assertFalse( file_exists( $this->get_directory_path() . '/test-id/data-empty.sql' ) );
	}

	/**
	 * @covers ::run_command
	 */
	public function test_dump_exports_main_site_comments_without_rows_when_url_is_a_subsite() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}

		$site_id = wp_insert_site(
			[
				'domain' => 'example.org',
				'path'   => '/url-subsite/',
			]
		);

		$this->set_private_property( $this->wpcli_dumper, 'trimmer', $this->createMock( Trimmer::class ) );
		$this->set_private_property( $this->wpcli_dumper, 'scrubber', $this->createMock( Scrubber::class ) );

		$this->create_file( $this->get_directory_path() . '/test-id/data.sql' );
		$this->create_file( $this->get_directory_path() . '/test-id/data-empty.sql' );

		switch_to_blog( $site_id );

		$this->wpcli_dumper->dump( 'test-id', [] );

		restore_current_blog();
		wp_delete_site( $site_id );

		$calls = $this->get_wp_cli_mock()->get_wpcli_mock_calls( 'runcommand' );

		$this->assertStringNotContainsString( 'wp_comments,', $calls[0][0] );
		$this->assertStringNotContainsString( 'wp_commentmeta,', $calls[0][0] );
		$this->assertStringContainsString( 'wp_commentmeta,wp_comments,', $calls[1][0] );
	}

	/**
	 * @covers ::run_command
	 */
	public function test_dump_skips_tables_of_sites_that_do_not_exist() {
		global $wpdb;

		$wpdb->query( "CREATE TABLE IF NOT EXISTS {$wpdb->base_prefix}99_users LIKE {$wpdb->users}" );
		$wpdb->query( "CREATE TABLE IF NOT EXISTS {$wpdb->base_prefix}2fa_test (id INT)" );

		$this->set_private_property( $this->wpcli_dumper, 'trimmer', $this->createMock( Trimmer::class ) );
		$this->set_private_property( $this->wpcli_dumper, 'scrubber', $this->createMock( Scrubber::class ) );

		$logged = [];
		$logger = $this->createMock( LoggerInterface::class );
		$logger->method( 'log' )->willReturnCallback(
			function ( $message, $type = 'info' ) use ( &$logged ) {
				$logged[] = [ $message, $type ];
			}
		);
		$this->wpcli_dumper->set_logger( $logger );

		$this->create_file( $this->get_directory_path() . '/test-id/data.sql' );
		$this->create_file( $this->get_directory_path() . '/test-id/data-empty.sql' );

		$this->wpcli_dumper->dump( 'test-id', [] );

		$wpdb->query( "DROP TABLE {$wpdb->base_prefix}99_users, {$wpdb->base_prefix}2fa_test" );

		$command = $this->get_wp_cli_mock()->get_wpcli_mock_calls( 'runcommand' )[0][0];

		$this->assertStringNotContainsString( 'wp_99_users', $command );
		$this->assertStringContainsString( 'wp_2fa_test,', $command );
		$this->assertContains( [ 'Skipped table wp_99_users: site 99 does not exist in this install.', 'warning' ], $logged );
	}

	/**
	 * @covers ::dump
	 * @covers ::run_command
	 * @covers ::assert_export_succeeded
	 */
	public function test_dump_throws_when_the_export_command_fails() {
		$this->set_private_property( $this->wpcli_dumper, 'trimmer', $this->createMock( Trimmer::class ) );

		$scrubber = $this->createMock( Scrubber::class );
		$scrubber->expects( $this->never() )->method( 'scrub' );
		$this->set_private_property( $this->wpcli_dumper, 'scrubber', $scrubber );

		$this->get_wp_cli_mock()->set_runcommand_result(
			(object) [
				'stdout'      => '',
				'stderr'      => 'mysqldump: Got error',
				'return_code' => 2,
			]
		);

		$this->expectException( SnapshotsException::class );
		$this->expectExceptionMessage( 'Database export failed: mysqldump: Got error' );

		$this->wpcli_dumper->dump( 'test-id', [] );
	}

	/**
	 * Creates a test sql file.
	 *
	 * @param string $file_path File path.
	 */
	protected function create_file( $file_path ) {
		$dir = dirname( $file_path );
		if ( ! file_exists( $dir ) ) {
			mkdir( $dir, 0777, true );
		}

		$handle = fopen( $file_path, 'w' );
		fwrite( $handle, 'test' );
		fclose( $handle );
	}
}
