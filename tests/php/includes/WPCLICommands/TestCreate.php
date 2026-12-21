<?php
/**
 * Tests covering the Create command class.
 *
 * @package TenUp\Snapshots
 */

namespace TenUp\Snapshots\Tests\Commands;

use PHPUnit\Framework\MockObject\MockObject;
use TenUp\Snapshots\Exceptions\SnapshotsException;
use TenUp\Snapshots\Snapshots;
use TenUp\Snapshots\SnapshotsConfig\SnapshotsConfigInterface;
use TenUp\Snapshots\Snapshots\FileZipper;
use TenUp\Snapshots\Snapshots\SnapshotMeta;
use TenUp\Snapshots\Tests\Fixtures\{CommandTests, DirectoryFiltering, PrivateAccess, WPCLIMocking};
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
	use DirectoryFiltering;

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

	/**
	 * @covers \TenUp\Snapshots\WPCLI\WPCLICommand::set_assoc_args
	 */
	public function test_flag_values_are_cast_to_booleans() {
		$this->command->set_assoc_args(
			[
				'small'           => 'false',
				'exclude_uploads' => '0',
				'exclude_vendor'  => 'no',
				'include_files'   => 'true',
				'exclude'         => 'false',
			]
		);

		$this->assertFalse( $this->command->get_assoc_arg( 'small' ) );
		$this->assertFalse( $this->command->get_assoc_arg( 'exclude_uploads' ) );
		$this->assertFalse( $this->command->get_assoc_arg( 'exclude_vendor' ) );
		$this->assertTrue( $this->command->get_assoc_arg( 'include_files' ) );
		$this->assertSame( 'false', $this->command->get_assoc_arg( 'exclude' ) );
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
	 * @covers ::create
	 */
	public function test_execute_errors_and_removes_snapshot_directory_when_db_export_fails() {
		$this->set_up_directory_filtering();

		$mock_dumper = $this->createMock( WPCLIDBExport::class );
		$mock_dumper->method( 'dump' )->willThrowException( new SnapshotsException( 'Database export failed: boom' ) );

		$mock_snapshot_meta = $this->createMock( SnapshotMeta::class );
		$mock_snapshot_meta->expects( $this->never() )->method( 'generate' );

		$this->set_private_property( $this->command, 'dumper', $mock_dumper );
		$this->set_private_property( $this->command, 'snapshot_meta', $mock_snapshot_meta );

		$this->command->execute(
			[],
			[
				'author_name'   => 'Test Author',
				'description'   => 'Description!',
				'author_email'  => 'email@email.com',
				'include_db'    => true,
				'include_files' => false,
				'repository'    => 'my-repo',
				'slug'          => 'slug3',
			]
		);

		$this->get_wp_cli_mock()->assertMethodCalled( 'error', 1, [ [ 'Database export failed: boom' ] ] );
		$this->get_wp_cli_mock()->assertMethodCalled( 'success', 0 );
		$this->assertSame( [], glob( $this->get_directory_path() . '/*', GLOB_ONLYDIR ) );

		$this->tear_down_directory_filtering();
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

	/**
	 * Author flags win over the user in the config file.
	 *
	 * @covers ::get_create_args
	 */
	public function test_author_flags_override_config() {
		$mock_config = $this->createMock( SnapshotsConfigInterface::class );
		$mock_config->method( 'get_user_name' )->willReturn( 'Config Author' );
		$mock_config->method( 'get_user_email' )->willReturn( 'config@email.com' );
		$mock_config->method( 'get_repository_region' )->willReturn( 'us-west-1' );

		$this->set_private_property( $this->command, 'config', $mock_config );

		$this->command->set_assoc_args(
			[
				'author_name'  => 'Flag Author',
				'author_email' => 'flag@email.com',
				'description'  => 'Description!',
				'repository'   => 'my-repo',
				'slug'         => 'slug3',
			]
		);

		$args = $this->call_private_method( $this->command, 'get_create_args', [ true, true ] );

		$this->assertSame(
			[
				'name'  => 'Flag Author',
				'email' => 'flag@email.com',
			],
			$args['author']
		);
	}

	/**
	 * The author flags have no default.
	 *
	 * @covers ::get_command_parameters
	 */
	public function test_author_flags_have_no_default() {
		$this->assertNull( $this->call_private_method( $this->command, 'get_default_arg_value', [ 'author_name' ] ) );
		$this->assertNull( $this->call_private_method( $this->command, 'get_default_arg_value', [ 'author_email' ] ) );
	}
}
