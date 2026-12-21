<?php
/**
 * Tests covering the Create command class.
 *
 * @package TenUp\Snapshots
 */

namespace TenUp\Snapshots\Tests\Commands;

use PHPUnit\Framework\MockObject\MockObject;
use TenUp\Snapshots\Exceptions\SnapshotsException;
use TenUp\Snapshots\SnapshotsDirectory;
use TenUp\Snapshots\Snapshots;
use TenUp\Snapshots\Snapshots\FileZipper;
use TenUp\Snapshots\Snapshots\SnapshotMeta;
use TenUp\Snapshots\Tests\Fixtures\{CommandTests, PrivateAccess, WPCLIMocking};
use TenUp\Snapshots\WPCLI\WPCLICommand;
use TenUp\Snapshots\WPCLICommands\Create;
use TenUp\Snapshots\WPCLICommands\Create\WPCLIDBExport;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * Class TestCreate
 *
 * @package TenUp\Snapshots\Tests\Commands
 *
 * @coversDefaultClass \TenUp\Snapshots\WPCLICommands\Create
 */
class TestCreate extends TestCase {

	use PrivateAccess;
	use WPCLIMocking;
	use CommandTests;

	/**
	 * Create instance.
	 *
	 * @var Create
	 */
	private $command;

	/**
	 * Test setup.
	 */
	public function set_up() {
		parent::set_up();

		$this->command = ( new Snapshots() )->get_instance( Create::class );

		$this->set_up_wp_cli_mock();
	}

	/**
	 * Test teardown.
	 */
	public function tear_down() {
		parent::tear_down();

		$this->tear_down_wp_cli_mock();
	}

	/**
	 * Test that the command instance extends WPCLICommand.
	 *
	 * @covers ::__construct
	 */
	public function test_command_instance() {
		$this->assertInstanceOf( WPCLICommand::class, $this->command );
		$this->test_command_tests();
	}

	/** @covers ::get_command */
	public function test_get_command() {
		$this->assertEquals( 'create', $this->call_private_method( $this->command, 'get_command' ) );
	}

	/**
	 * @covers ::create
	 * @covers ::scrub_with_config
	 */
	public function test_create_throws_when_scrubber_classes_are_missing() {
		if ( class_exists( 'TenUpWPScrubber\\JSONScrubber' ) ) {
			$this->markTestSkipped( 'wp-scrubber 1.1 or newer is installed.' );
		}

		$this->set_private_property( $this->command, 'dumper', $this->createMock( WPCLIDBExport::class ) );

		$this->expectException( SnapshotsException::class );
		$this->expectExceptionMessage( 'The --scrub_config option needs wp-scrubber 1.1 or newer.' );

		$this->command->create(
			[
				'contains_db'    => true,
				'contains_files' => false,
				'scrub_config'   => 'scrub.json',
			],
			'test-id'
		);
	}

	/**
	 * @covers ::run
	 * @covers ::load_scrub_config
	 */
	public function test_run_checks_scrub_config_before_creating_the_directory() {
		$mock_filesystem = $this->createMock( SnapshotsDirectory::class );
		$mock_filesystem->expects( $this->never() )->method( 'create_directory' );

		$this->set_private_property( $this->command, 'snapshots_filesystem', $mock_filesystem );

		$this->command->set_assoc_arg( 'include_db', true );
		$this->command->set_assoc_arg( 'include_files', false );
		$this->command->set_assoc_arg( 'scrub_config', '/missing/scrub.json' );

		$this->expectException( SnapshotsException::class );

		$this->command->run();
	}

	/**
	 * @covers ::run
	 */
	public function test_run_throws_when_scrub_config_is_used_without_the_database() {
		$mock_filesystem = $this->createMock( SnapshotsDirectory::class );
		$mock_filesystem->expects( $this->never() )->method( 'create_directory' );

		$this->set_private_property( $this->command, 'snapshots_filesystem', $mock_filesystem );

		$this->command->set_assoc_arg( 'include_db', false );
		$this->command->set_assoc_arg( 'include_files', true );
		$this->command->set_assoc_arg( 'scrub_config', '/missing/scrub.json' );

		$this->expectException( SnapshotsException::class );
		$this->expectExceptionMessage( 'The --scrub_config option needs the database in the snapshot.' );

		$this->command->run();
	}

	/**
	 * @covers ::load_scrub_config
	 */
	public function test_load_scrub_config_refuses_production() {
		if ( ! class_exists( 'TenUpWPScrubber\\JSONScrubber' ) ) {
			$this->markTestSkipped( 'This test needs wp-scrubber 1.1 or newer.' );
		}

		if ( 'production' !== wp_get_environment_type() ) {
			$this->markTestSkipped( 'This test needs the production environment type.' );
		}

		$this->expectException( SnapshotsException::class );
		$this->expectExceptionMessage( 'The --scrub_config option cannot be run on a production environment.' );

		$this->call_private_method( $this->command, 'load_scrub_config', [ '/missing/scrub.json' ] );
	}

	/**
	 * @covers ::load_scrub_config
	 */
	public function test_load_scrub_config_runs_on_production_when_the_filter_allows_it() {
		if ( ! class_exists( 'TenUpWPScrubber\\JSONScrubber' ) ) {
			$this->markTestSkipped( 'This test needs wp-scrubber 1.1 or newer.' );
		}

		add_filter( 'wp_scrubber_allow_on_production', '__return_true' );

		$file = (string) tempnam( sys_get_temp_dir(), 'scrub' );

		file_put_contents( $file, '{"options":[{"name":"blogdescription","action":"replace","value":"Scrubbed"}]}' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

		list( $config ) = $this->call_private_method( $this->command, 'load_scrub_config', [ $file ] );

		unlink( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
		remove_all_filters( 'wp_scrubber_allow_on_production' );

		$this->assertSame( 'blogdescription', $config->options[0]->name );
	}

	/**
	 * @covers ::scrub_with_config
	 */
	public function test_scrub_with_config_runs_on_a_single_site() {
		global $wpdb;

		if ( ! class_exists( 'TenUpWPScrubber\\JSONScrubber' ) ) {
			$this->markTestSkipped( 'This test needs wp-scrubber 1.1 or newer.' );
		}

		if ( is_multisite() ) {
			$this->markTestSkipped( 'This test needs a single site.' );
		}

		add_filter( 'wp_scrubber_allow_on_production', '__return_true' );

		$original = $wpdb->get_var( "SELECT option_value FROM {$wpdb->options} WHERE option_name = 'blogdescription'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$contents = '{"options":[{"name":"blogdescription","action":"replace","value":"Scrubbed"}]}';
		$file     = (string) tempnam( sys_get_temp_dir(), 'scrub' );

		file_put_contents( $file, $contents ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		get_option( 'blogdescription' );

		$hash   = $this->call_private_method( $this->command, 'scrub_with_config', [ $file ] );
		$value  = $wpdb->get_var( "SELECT option_value FROM {$wpdb->options} WHERE option_name = 'blogdescription'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$cached = get_option( 'blogdescription' );

		$wpdb->update( $wpdb->options, [ 'option_value' => $original ], [ 'option_name' => 'blogdescription' ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		wp_cache_flush();
		unlink( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
		remove_all_filters( 'wp_scrubber_allow_on_production' );

		$this->assertSame( 'Scrubbed', $value );
		$this->assertSame( 'Scrubbed', $cached );
		$this->assertSame( hash( 'sha256', $contents ), $hash );
	}

	/**
	 * @covers ::scrub_with_config
	 * @covers ::run_scrubber
	 * @dataProvider data_scrub_configs_that_fail
	 *
	 * @param string $contents Config file contents.
	 * @param string $message  Expected error message.
	 */
	public function test_scrub_with_config_changes_nothing_when_a_rule_fails( string $contents, string $message ) {
		global $wpdb;

		if ( ! class_exists( 'TenUpWPScrubber\\JSONScrubber' ) ) {
			$this->markTestSkipped( 'This test needs wp-scrubber 1.1 or newer.' );
		}

		add_filter( 'wp_scrubber_allow_on_production', '__return_true' );

		$original = $wpdb->get_var( "SELECT option_value FROM {$wpdb->options} WHERE option_name = 'blogdescription'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$file     = (string) tempnam( sys_get_temp_dir(), 'scrub' );
		$error    = '';

		file_put_contents( $file, $contents ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

		try {
			$this->call_private_method( $this->command, 'scrub_with_config', [ $file ] );
		} catch ( SnapshotsException $e ) {
			$error = $e->getMessage();
		}

		$value = $wpdb->get_var( "SELECT option_value FROM {$wpdb->options} WHERE option_name = 'blogdescription'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		unlink( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
		remove_all_filters( 'wp_scrubber_allow_on_production' );

		$this->assertStringContainsString( $message, $error );
		$this->assertSame( $original, $value );
	}

	/**
	 * Configs whose last rule fails.
	 *
	 * @return array
	 */
	public static function data_scrub_configs_that_fail() {
		return [
			'missing table'  => [
				'{"options":[{"name":"blogdescription","action":"replace","value":"Scrubbed"}],"truncate_tables":["wp_no_such_table"]}',
				'Could not find these scrub config tables on any site: wp_no_such_table. Nothing was scrubbed.',
			],
			'missing column' => [
				'{"options":[{"name":"blogdescription","action":"replace","value":"Scrubbed"}],"custom_tables":[{"name":"wp_options","primary_key":"option_id","columns":[{"name":"no_such_column","action":"replace","value":"x"}]}]}',
				'Scrub config rule no_such_column on ',
			],
		];
	}

	/**
	 * @covers ::create
	 */
	public function test_create_removes_the_directory_when_the_scrub_fails() {
		$filesystem = $this->get_private_property( $this->command, 'snapshots_filesystem' );
		$filesystem->create_directory( 'test-scrub-fails' );

		$this->set_private_property( $this->command, 'dumper', $this->createMock( WPCLIDBExport::class ) );

		try {
			$this->command->create(
				[
					'contains_db'    => true,
					'contains_files' => false,
					'scrub_config'   => '/missing/scrub.json',
				],
				'test-scrub-fails'
			);
			$this->fail( 'The scrub did not fail.' );
		} catch ( SnapshotsException $e ) {
			$this->assertFalse( $filesystem->directory_exists( 'test-scrub-fails' ) );
		}
	}

	/**
	 * @covers ::create
	 */
	public function test_create_fires_before_dump_action() {
		$mock_dumper = $this->createMock( WPCLIDBExport::class );

		$this->set_private_property( $this->command, 'dumper', $mock_dumper );
		$this->set_private_property( $this->command, 'snapshot_meta', $this->createMock( SnapshotMeta::class ) );

		$test_args = [
			'contains_db'    => true,
			'contains_files' => false,
		];
		$calls     = [];

		add_action(
			'snapshots_before_dump',
			function ( $id, $args ) use ( &$calls ) {
				$calls[] = [ $id, $args ];
			},
			10,
			2
		);

		$mock_dumper->expects( $this->once() )
			->method( 'dump' )
			->willReturnCallback(
				function () use ( &$calls ) {
					$this->assertCount( 1, $calls );

					return 0;
				}
			);

		$this->command->create( $test_args, 'test-id' );

		$this->assertSame( [ [ 'test-id', $test_args ] ], $calls );

		remove_all_actions( 'snapshots_before_dump' );
	}

	/**
	 * @covers ::execute
	 * @covers ::get_create_args
	 * @covers ::run
	 */
	public function test_execute() {
		/**
		 * FileZipper mock
		 *
		 * @var MockObject $mock_file_zipper
		 */
		$mock_file_zipper = $this->createMock( FileZipper::class );

		/**
		 * DBDumper mock.
		 *
		 * @var MockObject $mock_dumper
		 */
		$mock_dumper = $this->createMock( WPCLIDBExport::class );

		/**
		 * SnapshotMeta mock.
		 *
		 * @var MockObject $mock_snapshot_meta
		 */
		$mock_snapshot_meta = $this->createMock( SnapshotMeta::class );

		$this->set_private_property( $this->command, 'file_zipper', $mock_file_zipper );
		$this->set_private_property( $this->command, 'dumper', $mock_dumper );
		$this->set_private_property( $this->command, 'snapshot_meta', $mock_snapshot_meta );

		$mock_dumper->expects( $this->once() )
			->method( 'dump' );

		$mock_snapshot_meta->expects( $this->once() )
			->method( 'generate' );

		$this->command->execute( [], [ 'include_db' => true ] );

		$this->get_wp_cli_mock()->assertMethodCalled(
			'line',
			6,
			[
				[
					'Repository Slug (letters, numbers, _, and - only):',
				],
				[
					'Your name:',
				],
				[
					'Your email:',
				],
				[
					'Snapshot Description (e.g. Local environment):',
				],
				[
					'Project Slug (letters, numbers, _, and - only):',
				],
				[
					'Saving database...',
				],
			]
		);
	}

	/**
	 * @covers ::execute
	 * @covers ::run
	 * @covers ::get_create_args
	 * @covers ::get_success_message
	 */
	public function test_execute_with_args_passed_in() {
		/**
		 * FileZipper mock
		 *
		 * @var MockObject $mock_file_zipper
		 */
		$mock_file_zipper = $this->createMock( FileZipper::class );

		/**
		 * DBDumper mock.
		 *
		 * @var MockObject $mock_dumper
		 */
		$mock_dumper = $this->createMock( WPCLIDBExport::class );

		/**
		 * SnapshotMeta mock.
		 *
		 * @var MockObject $mock_snapshot_meta
		 */
		$mock_snapshot_meta = $this->createMock( SnapshotMeta::class );

		$this->set_private_property( $this->command, 'file_zipper', $mock_file_zipper );
		$this->set_private_property( $this->command, 'dumper', $mock_dumper );
		$this->set_private_property( $this->command, 'snapshot_meta', $mock_snapshot_meta );

		$this->command->execute(
			[],
			[
				'author_name'   => 'Test Author',
				'description'   => 'Description!',
				'author_email'  => 'email@email.com',
				'exclude'       => 'files,directory/file.txt',
				'include_db'    => true,
				'include_files' => true,
				'repository'    => 'my-repo',
				'slug'          => 'Slug3',
				'small'         => true,
			]
		);

		$this->get_wp_cli_mock()->assertMethodCalled(
			'success',
			1
		);
	}

	/** @covers ::execute */
	public function test_execute_throws_when_db_and_files_not_included() {
		$this->command->execute(
			[],
			[
				'include_db'    => false,
				'include_files' => false,
			]
		);

		$this->get_wp_cli_mock()->assertMethodCalled(
			'error',
			1,
			[
				[
					'You must include either the database or files in the snapshot.',
				],
			]
		);
	}

	/** @covers ::validate_slug */
	public function test_validate_slug() {
		$this->assertTrue( $this->call_private_method( $this->command, 'validate_slug', [ 'slug' ] ) );

		$this->expectException( SnapshotsException::class );
		$this->expectExceptionMessage( 'Input must be letters, numbers, _, and - only.' );

		$this->call_private_method( $this->command, 'validate_slug', [ 'slug!' ] );
	}

	/**
	 * @covers ::create
	 */
	public function test_create() {
		/**
		 * FileZipper mock
		 *
		 * @var MockObject $mock_file_zipper
		 */
		$mock_file_zipper = $this->createMock( FileZipper::class );

		/**
		 * DBDumper mock.
		 *
		 * @var MockObject $mock_dumper
		 */
		$mock_dumper = $this->createMock( WPCLIDBExport::class );

		/**
		 * SnapshotMeta mock.
		 *
		 * @var MockObject $mock_snapshot_meta
		 */
		$mock_snapshot_meta = $this->createMock( SnapshotMeta::class );

		$this->set_private_property( $this->command, 'file_zipper', $mock_file_zipper );
		$this->set_private_property( $this->command, 'dumper', $mock_dumper );
		$this->set_private_property( $this->command, 'snapshot_meta', $mock_snapshot_meta );

		$test_id   = 'test-id';
		$test_args = [
			'contains_db'    => true,
			'contains_files' => true,
		];

		$mock_file_zipper->expects( $this->once() )
			->method( 'zip_files' )
			->with( $test_id, array_merge( $test_args, [ 'db_size' => 0 ] ) );

		$mock_dumper->expects( $this->once() )
			->method( 'dump' )
			->with( $test_id, $test_args );

		$mock_snapshot_meta->expects( $this->once() )
			->method( 'generate' )
			->with(
				$test_id,
				array_merge(
					$test_args,
					[
						'db_size'    => 0,
						'files_size' => 0,
					]
				)
			);

		$this->command->create( $test_args, $test_id );
	}

	/**
	 * @covers ::create
	 */
	public function test_create_will_throw_exception_if_nothing_to_create() {
		$this->expectException( SnapshotsException::class );
		$this->expectExceptionMessage( 'Snapshot must contain either database or files.' );

		$this->command->create( [], 'test-id' );
	}

	/**
	 * @covers ::execute
	 * @covers ::get_json_data
	 */
	public function test_execute_prints_json() {
		$mock_snapshot_meta = $this->createMock( SnapshotMeta::class );
		$mock_snapshot_meta->method( 'get_local' )->willReturn(
			[
				'contains_db'    => true,
				'contains_files' => false,
				'db_size'        => 123,
			]
		);

		$this->set_private_property( $this->command, 'dumper', $this->createMock( WPCLIDBExport::class ) );
		$this->set_private_property( $this->command, 'file_zipper', $this->createMock( FileZipper::class ) );
		$this->set_private_property( $this->command, 'snapshot_meta', $mock_snapshot_meta );

		$this->command->execute(
			[],
			[
				'author_name'   => 'Test Author',
				'author_email'  => 'email@email.com',
				'description'   => 'Description!',
				'format'        => 'json',
				'include_db'    => true,
				'include_files' => false,
				'repository'    => 'my-repo',
				'slug'          => 'slug3',
			]
		);

		$lines = $this->get_wp_cli_mock()->get_wpcli_mock_calls( 'line' );
		$data  = json_decode( end( $lines )[0], true );
		$id    = $data['id'];

		$this->assertCount( 1, $lines );

		$this->assertSame(
			[
				'id'             => $id,
				'contains_db'    => true,
				'contains_files' => false,
				'db_size'        => 123,
				'files_size'     => 0,
			],
			$data
		);
	}
}
