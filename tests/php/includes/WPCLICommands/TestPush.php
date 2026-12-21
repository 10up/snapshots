<?php
/**
 * Tests covering the Push command class.
 *
 * @package TenUp\Snapshots
 */

namespace TenUp\Snapshots\Tests\Commands;

use TenUp\Snapshots\Snapshots;
use TenUp\Snapshots\Snapshots\{DBConnectorInterface, SnapshotMeta, StorageConnectorInterface};
use TenUp\Snapshots\Tests\Fixtures\{CommandTests, PrivateAccess, WPCLIMocking};
use TenUp\Snapshots\WPCLI\WPCLICommand;
use TenUp\Snapshots\WPCLICommands\Push;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * Class TestPush
 *
 * @package TenUp\Snapshots\Tests\Commands
 *
 * @coversDefaultClass \TenUp\Snapshots\WPCLICommands\Push
 */
class TestPush extends TestCase {

	use PrivateAccess;
	use WPCLIMocking;
	use CommandTests;

	/**
	 * Push instance.
	 *
	 * @var Push
	 */
	private $command;

	/**
	 * Test setup.
	 */
	public function set_up() {
		parent::set_up();

		$this->command = ( new Snapshots() )->get_instance( Push::class );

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
		$this->assertEquals( 'push', $this->call_private_method( $this->command, 'get_command' ) );
	}

	/**
	 * @covers ::execute
	 * @covers ::get_json_data
	 */
	public function test_execute_prints_json() {
		$this->set_private_property( $this->command, 'storage_connector', $this->createMock( StorageConnectorInterface::class ) );
		$this->set_private_property( $this->command, 'db_connector', $this->createMock( DBConnectorInterface::class ) );
		$mock_snapshot_meta = $this->createMock( SnapshotMeta::class );
		$mock_snapshot_meta->method( 'get_local' )->willReturn(
			[
				'contains_db'    => true,
				'contains_files' => false,
				'db_size'        => 100,
			]
		);

		$this->set_private_property( $this->command, 'snapshot_meta', $mock_snapshot_meta );

		$this->command->execute(
			[ 'test-id' ],
			[
				'format'     => 'json',
				'repository' => 'my-repo',
			]
		);

		$lines = $this->get_wp_cli_mock()->get_wpcli_mock_calls( 'line' );

		$this->assertSame(
			[
				wp_json_encode(
					[
						'id'             => 'test-id',
						'contains_db'    => true,
						'contains_files' => false,
						'db_size'        => 100,
						'files_size'     => 0,
					]
				),
			],
			end( $lines )
		);
	}

	/**
	 * @covers ::run
	 */
	public function test_execute_errors_when_snapshot_does_not_exist_locally() {
		$mock_storage_connector = $this->createMock( StorageConnectorInterface::class );
		$mock_storage_connector->expects( $this->never() )->method( 'put_snapshot' );
		$mock_db_connector = $this->createMock( DBConnectorInterface::class );
		$mock_db_connector->expects( $this->never() )->method( 'insert_snapshot' );
		$mock_snapshot_meta = $this->createMock( SnapshotMeta::class );
		$mock_snapshot_meta->method( 'get_local' )->willReturn( [] );

		$this->set_private_property( $this->command, 'storage_connector', $mock_storage_connector );
		$this->set_private_property( $this->command, 'db_connector', $mock_db_connector );
		$this->set_private_property( $this->command, 'snapshot_meta', $mock_snapshot_meta );

		$this->command->execute( [ 'test-id' ], [ 'repository' => 'my-repo' ] );

		$this->get_wp_cli_mock()->assertMethodCalled(
			'error',
			1,
			[
				[
					'Snapshot test-id does not exist locally.',
				],
			]
		);
	}

	/**
	 * @covers ::run
	 */
	public function test_execute_errors_when_snapshot_belongs_to_another_repository() {
		$mock_storage_connector = $this->createMock( StorageConnectorInterface::class );
		$mock_storage_connector->expects( $this->never() )->method( 'put_snapshot' );
		$mock_db_connector = $this->createMock( DBConnectorInterface::class );
		$mock_db_connector->expects( $this->never() )->method( 'insert_snapshot' );
		$mock_snapshot_meta = $this->createMock( SnapshotMeta::class );
		$mock_snapshot_meta->method( 'get_local' )->willReturn( false );

		$this->set_private_property( $this->command, 'storage_connector', $mock_storage_connector );
		$this->set_private_property( $this->command, 'db_connector', $mock_db_connector );
		$this->set_private_property( $this->command, 'snapshot_meta', $mock_snapshot_meta );

		$this->command->execute( [ 'test-id' ], [ 'repository' => 'my-repo' ] );

		$this->get_wp_cli_mock()->assertMethodCalled(
			'error',
			1,
			[
				[
					'Snapshot test-id belongs to a different repository.',
				],
			]
		);
	}
}
