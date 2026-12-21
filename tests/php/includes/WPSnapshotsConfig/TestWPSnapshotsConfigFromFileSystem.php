<?php
/**
 * Tests for the SnapshotsConfigFromFileSystem class.
 *
 * @package TenUp\Snapshots
 */

namespace TenUp\Snapshots\Tests\Config;

use TenUp\Snapshots\Snapshots;
use TenUp\Snapshots\Tests\Fixtures\DirectoryFiltering;
use TenUp\Snapshots\SnapshotsConfig\SnapshotsConfigFromFileSystem;
use TenUp\Snapshots\SnapshotsConfig\SnapshotsConfigInterface;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * Class TestConfigFromFileSystem
 *
 * @package TenUp\Snapshots\Tests\Config
 *
 * @coversDefaultClass \TenUp\Snapshots\SnapshotsConfig\SnapshotsConfigFromFileSystem
 */
class TestConfigFromFileSystem extends TestCase {

	use DirectoryFiltering;

	/**
	 * SnapshotsConfigFromFileSystem instance.
	 *
	 * @var SnapshotsConfigFromFileSystem
	 */
	private $config;

	/**
	 * Test setup.
	 */
	public function set_up() {
		parent::set_up();

		$this->config = ( new Snapshots() )->get_instance( SnapshotsConfigFromFileSystem::class );

		$this->set_up_directory_filtering();
	}

	/**
	 * Test teardown.
	 */
	public function tear_down() {
		parent::tear_down();

		$this->tear_down_directory_filtering();
	}

	/** @covers ::__construct */
	public function test_constructor() {
		$this->assertInstanceOf( SnapshotsConfigFromFileSystem::class, $this->config );
		$implements = class_implements( $this->config );
		$this->assertArrayHasKey( SnapshotsConfigInterface::class, $implements );
	}

	/**
	 * @covers ::get_repository_role_arn
	 */
	public function test_get_repository_role_arn_reads_role_arn_key() {
		$this->config->set_repositories( [ 'test' => [ 'role_arn' => 'arn:aws:iam::1:role/new' ] ] );

		$this->assertSame( 'arn:aws:iam::1:role/new', $this->config->get_repository_role_arn( 'test' ) );
	}

	/**
	 * @covers ::get_repository_role_arn
	 */
	public function test_get_repository_role_arn_reads_legacy_role_arn_key() {
		$this->config->set_repositories( [ 'test' => [ 'roleArn' => 'arn:aws:iam::1:role/old' ] ] );

		$this->assertSame( 'arn:aws:iam::1:role/old', $this->config->get_repository_role_arn( 'test' ) );
	}

	/**
	 * @covers ::get_repositories
	 * @covers ::set_repositories
	 */
	public function test_get_repositories_method_returns_default_value() {
		$this->assertEquals( [], $this->config->get_repositories() );

		$this->config->set_repositories( [ 'test' => [] ] );

		$this->assertEquals( [ 'test' => [] ], $this->config->get_repositories() );
	}

	/**
	 * @covers ::get_repository_settings
	 */
	public function test_get_repository_settings_method_returns_default_value() {
		$this->config->set_repositories( [ 'test' => [ 'test' => 'test' ] ] );

		$this->assertEquals( [ 'test' => 'test' ], $this->config->get_repository_settings( 'test' ) );
	}

	/**
	 * @covers ::get_repositories
	 */
	public function test_missing_config_file_is_created_with_defaults() {
		$this->assertEquals( [], $this->config->get_repositories() );

		$contents = file_get_contents( $this->get_directory_path() . '/config.json' );

		$this->assertSame( [ 'repositories' => [] ], json_decode( $contents, true ) );
	}

	/**
	 * @covers ::get_repositories
	 */
	public function test_malformed_config_file_is_not_overwritten() {
		$file = $this->get_directory_path() . '/config.json';

		file_put_contents( $file, '{not json' );

		$this->assertEquals( [], $this->config->get_repositories() );
		$this->assertSame( '{not json', file_get_contents( $file ) );
	}
}
