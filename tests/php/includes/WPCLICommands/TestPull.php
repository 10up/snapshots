<?php
/**
 * Tests covering the Pull command class.
 *
 * @package TenUp\Snapshots
 */

namespace TenUp\Snapshots\Tests\Commands;

use PHPUnit\Framework\MockObject\MockObject;
use TenUp\Snapshots\Exceptions\SnapshotsException;
use TenUp\Snapshots\FileSystem;
use TenUp\Snapshots\Snapshots;
use TenUp\Snapshots\Snapshots\SnapshotMeta;
use TenUp\Snapshots\SnapshotsDirectory;
use TenUp\Snapshots\Tests\Fixtures\{CommandTests, DirectoryFiltering, PrivateAccess, WPCLIMock, WPCLIMocking};
use TenUp\Snapshots\WordPress\Database;
use TenUp\Snapshots\WPCLI\WPCLICommand;
use TenUp\Snapshots\WPCLICommands\Pull;
use TenUp\Snapshots\WPCLICommands\Pull\URLReplacer;
use TenUp\Snapshots\WPCLICommands\Pull\URLReplacerFactory;
use WP_Filesystem_Base;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

use function TenUp\Snapshots\Utils\snapshots_wp_content_dir;

/**
 * Class TestPull
 *
 * @package TenUp\Snapshots\Tests\Commands
 *
 * @coversDefaultClass \TenUp\Snapshots\WPCLICommands\Pull
 */
class TestPull extends TestCase {

	use PrivateAccess;
	use WPCLIMocking;
	use CommandTests;
	use DirectoryFiltering;

	/**
	 * Pull instance.
	 *
	 * @var Pull
	 */
	private $command;

	/**
	 * Test setup.
	 */
	public function set_up() {
		parent::set_up();

		$this->command = ( new Snapshots() )->get_instance( Pull::class );

		$this->set_up_wp_cli_mock();

		$this->command->set_args( [ 'test-id' ] );
		$this->set_up_directory_filtering();
	}

	/**
	 * Test teardown.
	 */
	public function tear_down() {
		parent::tear_down();

		$this->tear_down_wp_cli_mock();
		$this->tear_down_directory_filtering();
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
		$this->assertEquals( 'pull', $this->call_private_method( $this->command, 'get_command' ) );
	}

	/**
	 * @covers ::get_meta
	 * @covers ::set_up_meta
	 * @covers ::get_id
	 * @covers ::get_repository_name
	 * @covers ::get_assoc_arg
	 */
	public function test_get_meta_when_both_local_and_remote_are_empty() {
		/**
		 * Mock the SnapshotMeta class.
		 *
		 * @var MockObject $snapshot_meta_mock
		 */
		$snapshot_meta_mock = $this->createMock( SnapshotMeta::class );
		$snapshot_meta_mock->method( 'get_remote' )->willReturn( [] );
		$snapshot_meta_mock->method( 'get_local' )->willReturn( [] );

		$this->command->set_assoc_args( [ 'repository' => 'test-repository' ] );

		$this->expectException( SnapshotsException::class );
		$this->expectExceptionMessage( 'Snapshot does not exist.' );

		$this->set_private_property( $this->command, 'snapshot_meta', $snapshot_meta_mock );

		$snapshot_meta_mock->expects( $this->once() )->method( 'get_remote' )
			->with(
				'test-id',
				[
					'profile'    => '',
					'repository' => 'test-repository',
					'region'     => 'us-west-1',
					'role_arn'   => '',
				]
			);
		$snapshot_meta_mock->expects( $this->once() )->method( 'get_local' )
			->with( 'test-id', 'test-repository' );

		$this->call_private_method( $this->command, 'get_meta' );
	}

	/**
	 * @covers ::get_meta
	 * @covers ::set_up_meta
	 * @covers ::get_id
	 * @covers ::get_should_download
	 */
	public function test_get_meta_when_local_is_empty() {
		$test_remote_meta = [
			'contains_files' => true,
			'contains_db'    => true,
		];

		/**
		 * Mock the SnapshotMeta class.
		 *
		 * @var MockObject $snapshot_meta_mock
		 */
		$snapshot_meta_mock = $this->createMock( SnapshotMeta::class );
		$snapshot_meta_mock->method( 'get_remote' )->willReturn( $test_remote_meta );
		$snapshot_meta_mock->method( 'get_local' )->willReturn( [] );

		$this->command->set_assoc_args(
			[
				'region'     => 'test-region',
				'repository' => 'test-repository',
			]
		);

		$this->set_private_property( $this->command, 'snapshot_meta', $snapshot_meta_mock );

		$snapshot_meta_mock->expects( $this->once() )->method( 'get_remote' );
		$snapshot_meta_mock->expects( $this->once() )->method( 'get_local' );

		$this->assertEquals( $test_remote_meta, $this->call_private_method( $this->command, 'get_meta' ) );
		// Run set_up_meta a second time to confirm mocked methods are not called again.
		$this->call_private_method( $this->command, 'set_up_meta' );

		$this->assertTrue( $this->call_private_method( $this->command, 'get_should_download' ) );
	}

	/**
	 * @covers ::set_up_meta
	 * @covers ::get_id
	 * @covers ::get_should_download
	 */
	public function test_get_meta_when_remote_is_empty() {
		$test_local_meta = [
			'contains_files' => true,
			'contains_db'    => true,
		];

		/**
		 * Mock the SnapshotMeta class.
		 *
		 * @var MockObject $snapshot_meta_mock
		 */
		$snapshot_meta_mock = $this->createMock( SnapshotMeta::class );
		$snapshot_meta_mock->method( 'get_remote' )->willReturn( [] );
		$snapshot_meta_mock->method( 'get_local' )->willReturn( $test_local_meta );

		$this->command->set_assoc_args(
			[
				'region'     => 'test-region',
				'repository' => 'test-repository',
			]
		);

		$this->set_private_property( $this->command, 'snapshot_meta', $snapshot_meta_mock );

		$snapshot_meta_mock->expects( $this->once() )->method( 'get_remote' );
		$snapshot_meta_mock->expects( $this->once() )->method( 'get_local' );

		$this->assertFalse( $this->call_private_method( $this->command, 'get_should_download' ) );
		// Run set_up_meta a second time to confirm mocked methods are not called again.
		$this->call_private_method( $this->command, 'set_up_meta' );

		$this->assertEquals( $test_local_meta, $this->call_private_method( $this->command, 'get_meta' ) );
	}

	/**
	 * @covers ::get_meta
	 * @covers ::set_up_meta
	 * @covers ::get_id
	 * @covers ::get_should_download
	 */
	public function test_get_meta_when_both_local_and_remote_are_not_empty() {
		$test_local_meta  = [
			'contains_files' => true,
			'contains_db'    => true,
		];
		$test_remote_meta = [
			'contains_files' => true,
			'contains_db'    => true,
		];

		/**
		 * Mock the SnapshotMeta class.
		 *
		 * @var MockObject $snapshot_meta_mock
		 */
		$snapshot_meta_mock = $this->createMock( SnapshotMeta::class );
		$snapshot_meta_mock->method( 'get_remote' )->willReturn( $test_remote_meta );
		$snapshot_meta_mock->method( 'get_local' )->willReturn( $test_local_meta );

		$this->command->set_assoc_args(
			[
				'region'               => 'test-region',
				'repository'           => 'test-repository',
				'overwrite_local_copy' => true,
			]
		);

		$this->set_private_property( $this->command, 'snapshot_meta', $snapshot_meta_mock );

		$snapshot_meta_mock->expects( $this->once() )->method( 'get_remote' );
		$snapshot_meta_mock->expects( $this->once() )->method( 'get_local' );

		$this->assertEquals( $test_remote_meta, $this->call_private_method( $this->command, 'get_meta' ) );
		// Run set_up_meta a second time to confirm mocked methods are not called again.
		$this->call_private_method( $this->command, 'set_up_meta' );

		$this->assertTrue( $this->call_private_method( $this->command, 'get_should_download' ) );
	}

	/** @covers ::set_up_meta */
	public function test_set_up_meta_throws_when_contains_files_and_contains_db_are_not_set() {
		$test_local_meta  = [ 'id' => 'test-id' ];
		$test_remote_meta = [ 'id' => 'test-id' ];

		/**
		 * Mock the SnapshotMeta class.
		 *
		 * @var MockObject $snapshot_meta_mock
		 */
		$snapshot_meta_mock = $this->createMock( SnapshotMeta::class );
		$snapshot_meta_mock->method( 'get_remote' )->willReturn( $test_remote_meta );
		$snapshot_meta_mock->method( 'get_local' )->willReturn( $test_local_meta );

		$this->command->set_assoc_args( [ 'repository' => 'test-repository' ] );

		$this->set_private_property( $this->command, 'snapshot_meta', $snapshot_meta_mock );

		$this->expectException( SnapshotsException::class );
		$this->expectExceptionMessage( 'Snapshot is not valid.' );

		$this->call_private_method( $this->command, 'set_up_meta' );
	}

	/** @covers ::get_should_update_wp */
	public function test_get_should_update_wp() {
		$remote_meta = [
			'contains_files' => true,
			'contains_db'    => true,
			'wp_version'     => '5.0',
		];

		/**
		 * Mock the SnapshotMeta class.
		 *
		 * @var MockObject $snapshot_meta_mock
		 */
		$snapshot_meta_mock = $this->createMock( SnapshotMeta::class );
		$snapshot_meta_mock->method( 'get_remote' )->willReturn( $remote_meta );
		$snapshot_meta_mock->method( 'get_local' )->willReturn( [] );

		$this->set_private_property( $this->command, 'snapshot_meta', $snapshot_meta_mock );
		$this->command->set_assoc_arg( 'repository', '10up' );

		$this->assertFalse( $this->call_private_method( $this->command, 'get_should_update_wp' ) );
	}

	/**
	 * Tests that the confirm_wp_version_change flag bypasses the WP version prompt.
	 *
	 * @covers ::get_should_update_wp
	 */
	public function test_get_should_update_wp_with_confirm_flag() {
		$remote_meta = [
			'contains_files' => true,
			'contains_db'    => true,
			'wp_version'     => '1.0',
		];

		/**
		 * Mock the SnapshotMeta class.
		 *
		 * @var MockObject $snapshot_meta_mock
		 */
		$snapshot_meta_mock = $this->createMock( SnapshotMeta::class );
		$snapshot_meta_mock->method( 'get_remote' )->willReturn( $remote_meta );
		$snapshot_meta_mock->method( 'get_local' )->willReturn( [] );

		$this->set_private_property( $this->command, 'snapshot_meta', $snapshot_meta_mock );
		$this->command->set_assoc_args(
			[
				'repository'                => '10up',
				'confirm_wp_version_change' => true,
			]
		);

		$this->assertTrue( $this->call_private_method( $this->command, 'get_should_update_wp' ) );

		$this->command->set_assoc_arg( 'confirm_wp_version_change', false );

		$this->assertFalse( $this->call_private_method( $this->command, 'get_should_update_wp' ) );
	}

	/** @covers ::get_skip_table_search_replace */
	public function test_get_skip_table_search_replace() {
		$this->command->set_assoc_args( [ 'skip_table_search_replace' => 'table1,table2' ] );

		$this->assertEquals( [ 'table1', 'table2' ], $this->call_private_method( $this->command, 'get_skip_table_search_replace' ) );

		$this->command->set_assoc_args( [] );

		$this->assertEquals( [], $this->call_private_method( $this->command, 'get_skip_table_search_replace' ) );
	}

	/** @covers ::download_snapshot */
	public function test_download_snapshot_passes_include_flags_explicitly() {
		$this->command->set_assoc_args(
			[
				'region'     => 'test-region',
				'repository' => 'test-repository',
			]
		);

		$this->call_private_method( $this->command, 'download_snapshot', [ false, true ] );

		$calls = $this->get_wp_cli_mock()->assertMethodCalled( 'runcommand', 1 );

		$this->assertStringContainsString( ' --include_db=false --include_files', $calls[0][0] );
	}

	/** @covers ::download_snapshot */
	public function test_download_snapshot() {
		$this->command->set_assoc_args(
			[
				'region'     => 'test-region',
				'repository' => 'test-repository',
			]
		);

		$this->call_private_method( $this->command, 'download_snapshot' );

		$this->get_wp_cli_mock()->assertMethodCalled(
			'runcommand',
			1,
			[
				[
					'snapshots download test-id --quiet --repository=test-repository --include_db --include_files',
					[
						'launch'     => true,
						'exit_error' => false,
						'return'     => 'all',
					],
				],
			]
		);

		$this->get_wp_cli_mock()->assertMethodCalled(
			'line',
			1,
			[
				[ 'Snapshot downloaded.' ],
			]
		);
	}

	/**
	 * @covers ::execute
	 */
	public function test_execute_errors_and_does_not_report_success_when_a_step_fails() {
		global $wp_version;

		$this->wpcli_mock = $this->get_runcommand_result_mock( 1, 'Error: Access denied.' );

		$snapshot_meta_mock = $this->createMock( SnapshotMeta::class );
		$snapshot_meta_mock->method( 'get_remote' )->willReturn(
			[
				'contains_files' => true,
				'contains_db'    => false,
				'wp_version'     => $wp_version,
			]
		);
		$snapshot_meta_mock->method( 'get_local' )->willReturn( [] );

		$snapshots_filesystem_mock = $this->createMock( SnapshotsDirectory::class );
		$snapshots_filesystem_mock->expects( $this->never() )->method( 'unzip_snapshot_files' );

		$this->set_private_property( $this->command, 'snapshot_meta', $snapshot_meta_mock );
		$this->set_private_property( $this->command, 'snapshots_filesystem', $snapshots_filesystem_mock );

		$this->command->execute(
			[ 'test-id' ],
			[
				'confirm'       => true,
				'include_files' => true,
				'repository'    => 'test-repository',
			]
		);

		$errors = $this->get_wp_cli_mock()->assertMethodCalled( 'error', 1 );

		$this->assertStringContainsString( 'Error: Access denied.', $errors[0][0] );
		$this->assertNotContains( [ 'Snapshot pulled successfully.' ], $this->get_wp_cli_mock()->get_wpcli_mock_calls( 'line' ) );
	}

	/**
	 * Gets a WP-CLI mock whose runcommand returns a result.
	 *
	 * @param int    $return_code Return code.
	 * @param string $stderr Error output.
	 *
	 * @return WPCLIMock
	 */
	private function get_runcommand_result_mock( int $return_code, string $stderr ) : WPCLIMock {
		return new class( $this, $return_code, $stderr ) extends WPCLIMock {
			/**
			 * Result returned by runcommand.
			 *
			 * @var object
			 */
			public static $result;

			/**
			 * Constructor.
			 *
			 * @param object $test_case Test case.
			 * @param int    $return_code Return code.
			 * @param string $stderr Error output.
			 */
			public function __construct( $test_case, int $return_code, string $stderr ) {
				parent::__construct( $test_case );

				self::$result = (object) [
					'stdout'      => '',
					'stderr'      => $stderr,
					'return_code' => $return_code,
				];
			}

			/**
			 * Records the call and returns the result for runcommand.
			 *
			 * @param string $name Method name.
			 * @param array  $arguments Method arguments.
			 *
			 * @return mixed
			 */
			public static function __callStatic( $name, $arguments ) {
				$return = parent::__callStatic( $name, $arguments );

				return 'runcommand' === $name ? self::$result : $return;
			}
		};
	}

	/** @covers ::pull_db */
	public function test_pull_db() {
		/**
		 * Mock the snapshots_filesystem variable.
		 *
		 * @var MockObject|SnapshotsDirectory $snapshots_filesystem_mock
		 */
		$snapshots_filesystem_mock = $this->createMock( SnapshotsDirectory::class );
		$snapshots_filesystem_mock->method( 'get_file_path' )->willReturn( 'test' );

		$this->set_private_property( $this->command, 'snapshots_filesystem', $snapshots_filesystem_mock );

		/**
		 * Mock WP_File_System
		 *
		 * @var MockObject|WP_Filesystem_Base $wp_filesystem_mock
		 */
		$wp_filesystem_mock = $this->createMock( WP_Filesystem_Base::class );

		/**
		 * Mock the filesystem variable.
		 *
		 * @var MockObject|FileSystem $filesystem
		 */
		$filesystem = $this->createMock( FileSystem::class );
		$filesystem->method( 'get_wp_filesystem' )->willReturn( $wp_filesystem_mock );

		$filesystem->expects( $this->once() )
			->method( 'unzip_file' )
			->with( 'test', 'test' );

		$filesystem->expects( $this->once() )
			->method( 'get_wp_filesystem' );

		$this->set_private_property( $this->command, 'filesystem', $filesystem );

		$this->call_private_method( $this->command, 'pull_db' );

		$this->get_wp_cli_mock()->assertMethodCalled(
			'runcommand',
			1,
			[
				[
					'db import test --quiet --skip-themes --skip-plugins --skip-packages',
					[
						'launch'     => true,
						'return'     => 'all',
						'exit_error' => false,
					],
				],
			]
		);

		$this->get_wp_cli_mock()->assertMethodCalled(
			'line',
			2,
			[
				[ 'Importing database...' ],
				[ 'Database imported.' ],
			]
		);
	}

	/** @covers ::rename_tables */
	public function test_rename_tables() {
		// Set up meta.
		$test_local_meta = [
			'contains_files' => true,
			'contains_db'    => true,
			'table_prefix'   => 'test_',
		];

		$this->command->set_assoc_args(
			[
				'region'     => 'test-region',
				'repository' => 'test-repository',
			]
		);

		$this->mock_snapshot_meta( $test_local_meta );

		/**
		 * Mock the Database class.
		 *
		 * @var MockObject $database_mock
		 */
		$database_mock = $this->createMock( Database::class );
		$database_mock->method( 'get_tables' )->willReturn( [ 'test_table1', 'test_table2' ] );
		$database_mock->method( 'get_blog_prefix' )->willReturn( 'wp_' );

		// Expect the database rename_table method to be called twice.
		$database_mock->expects( $this->exactly( 2 ) )
			->method( 'rename_table' )
			->withConsecutive(
				[ 'test_table1', 'wp_table1' ],
				[ 'test_table2', 'wp_table2' ]
			);

		$this->set_private_property( $this->command, 'wordpress_database', $database_mock );

		$this->call_private_method( $this->command, 'rename_tables' );
	}

	/** @covers ::update_wp */
	public function test_update_wp() {
		$this->call_private_method( $this->command, 'update_wp', [ '4.9.8' ] );

		$this->get_wp_cli_mock()->assertMethodCalled(
			'runcommand',
			1,
			[
				[
					'core update --version=4.9.8 --force --quiet --skip-themes --skip-plugins --skip-packages',
					[
						'launch'     => true,
						'return'     => 'all',
						'exit_error' => false,
					],
				],
			]
		);

		$this->get_wp_cli_mock()->assertMethodCalled(
			'line',
			2,
			[
				[ 'Updating WordPress to version 4.9.8...' ],
				[ 'WordPress updated.' ],
			]
		);
	}

	/** @covers ::pull_files */
	public function test_pull_files_with_no_errors() {

		/**
		 * Mock snapshot_filesystem.
		 *
		 * @var MockObject $snapshots_filesystem_mock
		 */
		$snapshots_filesystem_mock = $this->createMock( SnapshotsDirectory::class );
		$snapshots_filesystem_mock->method( 'unzip_snapshot_files' )->willReturn( [] );

		$snapshots_filesystem_mock->expects( $this->once() )
			->method( 'unzip_snapshot_files' )
			->with( 'test-id', snapshots_wp_content_dir() );

		$this->set_private_property( $this->command, 'snapshots_filesystem', $snapshots_filesystem_mock );

		$this->call_private_method( $this->command, 'pull_files' );

		$this->get_wp_cli_mock()->assertMethodCalled(
			'line',
			2,
			[
				[ 'Pulling files and replacing /wp-content. This could take a while...' ],
				[ 'Files pulled.' ],
			]
		);
	}

	/** @covers ::pull_files */
	public function test_pull_files_with_errors() {

		/**
		 * Mock snapshot_filesystem.
		 *
		 * @var MockObject $snapshots_filesystem_mock
		 */
		$snapshots_filesystem_mock = $this->createMock( SnapshotsDirectory::class );
		$snapshots_filesystem_mock->method( 'unzip_snapshot_files' )->willReturn( [ 'test-error' ] );

		$this->set_private_property( $this->command, 'snapshots_filesystem', $snapshots_filesystem_mock );

		$this->expectException( SnapshotsException::class );
		$this->expectExceptionMessage( 'There were errors pulling files: test-error' );

		$this->call_private_method( $this->command, 'pull_files' );
	}

	/** @covers ::activate_this_plugin */
	public function test_activate_this_plugin() {
		$this->call_private_method( $this->command, 'activate_this_plugin' );

		$this->get_wp_cli_mock()->assertMethodCalled(
			'runcommand',
			1,
			[
				[
					'plugin activate snapshots --skip-themes --skip-plugins --skip-packages',
					[
						'launch'     => true,
						'return'     => 'all',
						'exit_error' => false,
					],
				],
			]
		);
	}

	/** @covers ::replace_urls */
	public function test_replace_urls_single_site() {
		$test_local_meta = [
			'contains_files' => true,
			'contains_db'    => true,
			'multisite'      => false,
		];

		$this->command->set_assoc_args(
			[
				'region'     => 'test-region',
				'repository' => 'test-repository',
			]
		);

		$this->mock_snapshot_meta( $test_local_meta );

		/**
		 * Mock URLReplacerFactory.
		 *
		 * @var MockObject $url_replacer_factory_mock
		 */
		$url_replacer_factory_mock = $this->createMock( URLReplacerFactory::class );

		/**
		 * Mock URLReplacer.
		 *
		 * @var MockObject $url_replacer_mock
		 */
		$url_replacer_mock = $this->createMock( URLReplacer::class );
		$url_replacer_factory_mock->method( 'get' )->willReturn( $url_replacer_mock );

		$this->set_private_property( $this->command, 'url_replacer_factory', $url_replacer_factory_mock );

		$url_replacer_factory_mock->expects( $this->once() )
			->method( 'get' )
			->with(
				'single',
				$test_local_meta,
				[],
				[],
				false,
				null
			);

		$url_replacer_mock->expects( $this->once() )
			->method( 'replace_urls' );

		$this->call_private_method( $this->command, 'replace_urls' );
	}

	/** @covers ::replace_urls */
	public function test_replace_urls_multisite() {
		$test_local_meta = [
			'contains_files' => true,
			'contains_db'    => true,
			'multisite'      => true,
		];

		$this->command->set_assoc_args(
			[
				'region'                    => 'test-region',
				'repository'                => 'test-repository',
				'skip_table_search_replace' => 'table1,table2',
				'main_domain'               => 'test-domain',
			]
		);

		$this->mock_snapshot_meta( $test_local_meta );

		/**
		 * Mock URLReplacerFactory.
		 *
		 * @var MockObject $url_replacer_factory_mock
		 */
		$url_replacer_factory_mock = $this->createMock( URLReplacerFactory::class );

		/**
		 * Mock URLReplacer.
		 *
		 * @var MockObject $url_replacer_mock
		 */
		$url_replacer_mock = $this->createMock( URLReplacer::class );
		$url_replacer_factory_mock->method( 'get' )->willReturn( $url_replacer_mock );

		$this->set_private_property( $this->command, 'url_replacer_factory', $url_replacer_factory_mock );

		$url_replacer_factory_mock->expects( $this->once() )
			->method( 'get' )
			->with(
				'multi',
				$test_local_meta,
				[],
				[ 'table1', 'table2' ],
				false,
				'test-domain'
			);

		$url_replacer_mock->expects( $this->once() )
			->method( 'replace_urls' );

		$this->call_private_method( $this->command, 'replace_urls' );
	}

	/** @covers ::create_snapshots_user */
	public function test_create_snapshots_user() {

		// Assert user does not exist.
		$this->assertFalse( get_user_by( 'login', 'snapshots' ) );

		$this->call_private_method( $this->command, 'create_snapshots_user', [ false ] );

		// Assert user exists.
		$this->assertNotFalse( get_user_by( 'login', 'snapshots' ) );

		$this->get_wp_cli_mock()->assertMethodCalled(
			'line',
			1,
			[
				[ 'Creating snapshots user...' ],
			]
		);
	}

	/** @covers ::get_site_mapping */
	public function test_get_site_mapping_when_passed_as_string() {
		$test_local_meta = [
			'contains_files' => true,
			'contains_db'    => true,
			'multisite'      => true,
		];

		$this->mock_snapshot_meta( $test_local_meta );

		$to_encode = [
			[
				'old_url' => 'http://old-url.com',
				'new_url' => 'http://new-url.com',
				'blog_id' => 77,
			],
			[
				'old_url' => 'http://old-url2.com',
				'new_url' => 'http://new-url2.com',
				'blog_id' => 99,
			],
		];

		$this->command->set_assoc_arg( 'site_mapping', json_encode( $to_encode ) );
		$this->command->set_assoc_arg( 'repository', '10up' );

		$this->assertEquals(
			[
				77 => $to_encode[0],
				99 => $to_encode[1],
			],
			$this->call_private_method( $this->command, 'get_site_mapping' )
		);
	}

	/** @covers ::get_site_mapping */
	public function test_get_site_mapping_when_passed_as_file() {
		$test_local_meta = [
			'contains_files' => true,
			'contains_db'    => true,
			'multisite'      => true,
		];

		$this->mock_snapshot_meta( $test_local_meta );

		$to_encode = [
			[
				'old_url' => 'http://old-url.com',
				'new_url' => 'http://new-url.com',
				'blog_id' => 77,
			],
			[
				'old_url' => 'http://old-url2.com',
				'new_url' => 'http://new-url2.com',
				'blog_id' => 99,
			],
		];

		$filename = tempnam( sys_get_temp_dir(), 'test' );
		file_put_contents( $filename, json_encode( $to_encode ) );

		$this->command->set_assoc_arg( 'site_mapping', $filename );
		$this->command->set_assoc_arg( 'repository', '10up' );

		$this->assertEquals(
			[
				77 => $to_encode[0],
				99 => $to_encode[1],
			],
			$this->call_private_method( $this->command, 'get_site_mapping' )
		);

		unlink( $filename );
	}

	/** @covers ::get_site_mapping */
	public function test_get_site_mapping_throws_for_multisite_entry_without_blog_id() {
		$test_local_meta = [
			'contains_files' => true,
			'contains_db'    => true,
			'multisite'      => true,
		];

		$this->mock_snapshot_meta( $test_local_meta );

		$to_encode = [
			[
				'old_url' => 'http://old-url.com',
				'new_url' => 'http://new-url.com',
				'blog_id' => 77,
			],
			[
				'old_url' => 'http://old-url2.com',
				'new_url' => 'http://new-url2.com',
			],
		];

		$this->command->set_assoc_arg( 'site_mapping', json_encode( $to_encode ) );
		$this->command->set_assoc_arg( 'repository', '10up' );

		$this->expectException( SnapshotsException::class );
		$this->expectExceptionMessage( 'Every site_mapping entry needs a blog_id' );

		$this->call_private_method( $this->command, 'get_site_mapping' );
	}

	/** @covers ::execute */
	public function test_execute_checks_site_mapping_before_changing_the_database() {
		$this->mock_snapshot_meta( [ 'multisite' => true ] );

		$this->command->execute(
			[ 'test-id' ],
			[
				'repository'    => '10up',
				'include_db'    => true,
				'include_files' => false,
				'confirm'       => true,
				'site_mapping'  => json_encode( [ [ 'home_url' => 'http://new-url.com' ] ] ),
			]
		);

		$this->get_wp_cli_mock()->assertMethodCalled(
			'error',
			1,
			[ [ 'Every site_mapping entry needs a blog_id for a multisite snapshot.' ] ]
		);
		$this->get_wp_cli_mock()->assertMethodCalled( 'runcommand', 0 );
	}

	/** @covers ::get_site_mapping */
	public function test_get_site_mapping_with_single_site() {
		$test_local_meta = [
			'contains_files' => true,
			'contains_db'    => true,
			'multisite'      => false,
		];

		$to_encode = [
			[
				'home_url' => 'http://new-url.com',
				'site_url' => 'http://new-url.com',
				'blog_id'  => 77,
			],
		];

		$this->command->set_assoc_arg( 'site_mapping', json_encode( $to_encode ) );
		$this->command->set_assoc_arg( 'repository', '10up' );

		$this->mock_snapshot_meta( $test_local_meta );

		$this->assertEquals(
			[
				$to_encode[0],
			],
			$this->call_private_method( $this->command, 'get_site_mapping' )
		);
	}

	/** @covers ::get_site_mapping */
	public function test_get_site_mapping_throws_when_not_json() {
		$this->mock_snapshot_meta( [ 'multisite' => false ] );

		$this->command->set_assoc_arg( 'site_mapping', 'not json' );
		$this->command->set_assoc_arg( 'repository', '10up' );

		$this->expectException( SnapshotsException::class );
		$this->expectExceptionMessage( 'site_mapping must be a JSON array or the path to a JSON file.' );

		$this->call_private_method( $this->command, 'get_site_mapping' );
	}

	/** @covers ::get_site_mapping */
	public function test_get_site_mapping_throws_when_entry_is_not_an_object() {
		$this->mock_snapshot_meta( [ 'multisite' => false ] );

		$this->command->set_assoc_arg( 'site_mapping', wp_json_encode( [ 'http://new-url.com' ] ) );
		$this->command->set_assoc_arg( 'repository', '10up' );

		$this->expectException( SnapshotsException::class );
		$this->expectExceptionMessage( 'Every site_mapping entry must be a JSON object.' );

		$this->call_private_method( $this->command, 'get_site_mapping' );
	}

	/** @covers ::get_site_mapping */
	public function test_get_site_mapping_throws_for_single_site_entry_without_site_url() {
		$this->mock_snapshot_meta( [ 'multisite' => false ] );

		$this->command->set_assoc_arg( 'site_mapping', wp_json_encode( [ [ 'home_url' => 'http://new-url.com' ] ] ) );
		$this->command->set_assoc_arg( 'repository', '10up' );

		$this->expectException( SnapshotsException::class );
		$this->expectExceptionMessage( 'Every site_mapping entry needs a home_url and a site_url for a single-site snapshot.' );

		$this->call_private_method( $this->command, 'get_site_mapping' );
	}

	/** @covers ::needs_multisite_constants_update */
	public function test_needs_multisite_constants_update() {
		$test_local_meta = [
			'contains_files' => true,
			'contains_db'    => true,
			'multisite'      => true,
		];

		$this->mock_snapshot_meta( $test_local_meta );

		$this->assertTrue( $this->call_private_method( $this->command, 'needs_multisite_constants_update' ) );
	}

	/** @covers ::get_main_domain */
	public function test_get_main_domain() {
		$test_local_meta = [
			'contains_files' => true,
			'contains_db'    => true,
			'multisite'      => true,
		];

		$this->command->set_assoc_arg( 'main_domain', 'http://example.org' );

		$this->mock_snapshot_meta( $test_local_meta );

		$this->assertEquals( 'http://example.org', $this->call_private_method( $this->command, 'get_main_domain' ) );
	}

	/** @covers ::get_main_domain */
	public function test_get_main_domain_from_meta() {
		$test_local_meta = [
			'contains_files'      => true,
			'contains_db'         => true,
			'multisite'           => true,
			'domain_current_site' => 'http://example.org',
		];

		$this->command->set_assoc_arg( 'repository', '10up' );

		$this->mock_snapshot_meta( $test_local_meta );

		$this->call_private_method( $this->command, 'get_main_domain' );

		$this->get_wp_cli_mock()->assertMethodCalled(
			'readline',
			1,
			[
				[ 'Main domain (defaults to main domain in the snapshot: http://example.org): ' ],
			]
		);
	}

	/** @covers ::get_main_domain */
	public function test_get_main_domain_from_meta_with_no_domain() {
		$test_local_meta = [
			'contains_files' => true,
			'contains_db'    => true,
			'multisite'      => true,
		];

		$this->command->set_assoc_arg( 'repository', '10up' );

		$this->mock_snapshot_meta( $test_local_meta );

		$this->call_private_method( $this->command, 'get_main_domain' );

		$this->get_wp_cli_mock()->assertMethodCalled(
			'readline',
			1,
			[
				[ 'Main domain (mysite.test for example): ' ],
			]
		);
	}

	private function mock_snapshot_meta( $meta = [
		'contains_files' => true,
		'contains_db'    => true,
	] ) {
		$meta = array_merge(
			[
				'contains_files' => true,
				'contains_db'    => true,
			],
			$meta
		);

		/**
		 * Mock snapshot_meta.
		 *
		 * @var MockObject $snapshot_meta_mock
		 */
		$snapshot_meta_mock = $this->createMock( SnapshotMeta::class );
		$snapshot_meta_mock->method( 'get_remote' )->willReturn( [] );
		$snapshot_meta_mock->method( 'get_local' )->willReturn( $meta );

		$this->set_private_property( $this->command, 'snapshot_meta', $snapshot_meta_mock );
	}

	/**
	 * @covers ::execute
	 */
	public function test_execute_prints_json() {
		global $wp_version;

		$snapshot_meta_mock = $this->createMock( SnapshotMeta::class );
		$snapshot_meta_mock->method( 'get_remote' )->willReturn( [] );
		$snapshot_meta_mock->method( 'get_local' )->willReturn(
			[
				'contains_files' => true,
				'contains_db'    => false,
				'wp_version'     => $wp_version,
			]
		);

		$snapshots_filesystem_mock = $this->createMock( SnapshotsDirectory::class );
		$snapshots_filesystem_mock->method( 'unzip_snapshot_files' )->willReturn( [] );

		$this->set_private_property( $this->command, 'snapshot_meta', $snapshot_meta_mock );
		$this->set_private_property( $this->command, 'snapshots_filesystem', $snapshots_filesystem_mock );

		$this->command->execute(
			[ 'test-id' ],
			[
				'confirm'       => true,
				'format'        => 'json',
				'include_files' => true,
				'repository'    => 'test-repository',
			]
		);

		$lines = $this->get_wp_cli_mock()->get_wpcli_mock_calls( 'line' );

		$this->assertCount( 1, $lines );
		$this->assertSame(
			[
				wp_json_encode(
					[
						'id'       => 'test-id',
						'home_url' => home_url(),
					]
				),
			],
			end( $lines )
		);
	}

	/**
	 * @covers ::execute
	 */
	public function test_execute_fails_when_confirm_prompt_has_no_input() {
		global $wp_version;

		$this->mock_snapshot_meta(
			[
				'contains_files' => true,
				'contains_db'    => false,
				'wp_version'     => $wp_version,
			]
		);

		$readline_mock = function() {
			return function() {
				return false;
			};
		};

		add_filter( 'snapshots_readline', $readline_mock );

		$this->command->execute(
			[ 'test-id' ],
			[
				'include_files' => true,
				'repository'    => 'test-repository',
			]
		);

		$this->get_wp_cli_mock()->assertMethodCalled(
			'error',
			1,
			[ [ 'The prompt "Are you sure you want to pull this snapshot?" has no input to read. Pass --confirm instead.' ] ]
		);
		$this->get_wp_cli_mock()->assertMethodCalled( 'runcommand', 0 );

		remove_filter( 'snapshots_readline', $readline_mock );
	}

	/**
	 * @covers ::execute
	 * @covers ::resolve_url_prompts
	 */
	public function test_execute_fails_on_url_prompt_before_the_import() {
		global $wp_version;

		$this->mock_snapshot_meta(
			[
				'contains_files' => false,
				'contains_db'    => true,
				'multisite'      => false,
				'table_prefix'   => 'wp_',
				'wp_version'     => $wp_version,
				'sites'          => [
					[
						'home_url' => 'https://snapshot.test',
						'site_url' => 'https://snapshot.test',
					],
				],
			]
		);

		$readline_mock = function() {
			return function() {
				return false;
			};
		};

		add_filter( 'snapshots_readline', $readline_mock );

		$this->command->execute(
			[ 'test-id' ],
			[
				'confirm'    => true,
				'include_db' => true,
				'repository' => 'test-repository',
			]
		);

		$this->get_wp_cli_mock()->assertMethodCalled(
			'error',
			1,
			[ [ 'The prompt "Home URL (defaults to home URL in snapshot: https://snapshot.test):" has no input to read. Pass --site_mapping instead.' ] ]
		);
		$this->get_wp_cli_mock()->assertMethodCalled( 'runcommand', 0 );

		remove_filter( 'snapshots_readline', $readline_mock );
	}

	/**
	 * @covers ::execute
	 * @covers ::resolve_url_prompts
	 */
	public function test_execute_fails_on_main_domain_prompt_before_the_import() {
		global $wp_version;

		$this->mock_snapshot_meta(
			[
				'contains_files'      => false,
				'contains_db'         => true,
				'multisite'           => true,
				'domain_current_site' => 'snapshot.test',
				'table_prefix'        => 'wp_',
				'wp_version'          => $wp_version,
			]
		);

		$readline_mock = function() {
			return function() {
				return false;
			};
		};

		add_filter( 'snapshots_readline', $readline_mock );

		$this->command->execute(
			[ 'test-id' ],
			[
				'confirm'    => true,
				'include_db' => true,
				'repository' => 'test-repository',
			]
		);

		$this->get_wp_cli_mock()->assertMethodCalled(
			'error',
			1,
			[ [ 'The prompt "Main domain (defaults to main domain in the snapshot: snapshot.test):" has no input to read. Pass --main_domain instead.' ] ]
		);
		$this->get_wp_cli_mock()->assertMethodCalled( 'runcommand', 0 );

		remove_filter( 'snapshots_readline', $readline_mock );
	}
}
