<?php
/**
 * Tests for SingleSiteURLReplacer.
 *
 * @package TenUp\Snapshots
 */

namespace TenUp\Snapshots\Tests\WPCLICommands\Pull;

use TenUp\Snapshots\Exceptions\SnapshotsInputValidationException;
use TenUp\Snapshots\Log\WPCLILogger;
use TenUp\Snapshots\Snapshots;
use TenUp\Snapshots\SnapshotsDirectory;
use TenUp\Snapshots\Tests\Fixtures\PrivateAccess;
use TenUp\Snapshots\Tests\Fixtures\WPCLIMock;
use TenUp\Snapshots\Tests\Fixtures\WPCLIMocking;
use TenUp\Snapshots\WordPress\Database;
use TenUp\Snapshots\WPCLI\Prompt;
use TenUp\Snapshots\WPCLICommands\Pull\SingleSiteURLReplacer;
use TenUp\Snapshots\WPCLICommands\Pull\URLReplacer;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * Class TestSingleSiteURLReplacer
 *
 * @package TenUp\Snapshots\Tests\WPCLICommands\Pull
 *
 * @coversDefaultClass \TenUp\Snapshots\WPCLICommands\Pull\SingleSiteURLReplacer
 */
class TestSingleSiteURLReplacer extends TestCase {

	use WPCLIMocking;
	use PrivateAccess;

	/**
	 * URLReplacer instance.
	 *
	 * @var SingleSiteURLReplacer
	 */
	protected $url_replacer;

	/**
	 * Set up.
	 */
	public function set_up() {
		parent::set_up();

		$this->set_up_wp_cli_mock();

		$plugin             = new Snapshots();
		$this->url_replacer = new SingleSiteURLReplacer(
			$plugin->get_instance( Prompt::class ),
			$plugin->get_instance( SnapshotsDirectory::class ),
			$plugin->get_instance( Database::class ),
			$plugin->get_instance( WPCLILogger::class ),
			[
				'sites' => [
					[
						'blog_id'  => 1,
						'home_url' => 'http://home-url.com',
						'site_url' => 'http://site-url.com',
					],
				],
			],
			[],
			[],
			false,
			null
		);

		// Drop wp_blogs if it exists.
		global $wpdb;
		if ( ! is_multisite() && $wpdb->get_var( "SHOW TABLES LIKE 'wp_blogs'" ) === 'wp_blogs' ) {
			$wpdb->query( 'DROP TABLE wp_blogs' );
		}
	}

	/**
	 * Tear down.
	 */
	public function tear_down() {
		parent::tear_down();

		$this->tear_down_wp_cli_mock();
	}

	/** @covers ::__construct */
	public function test_constructor() {
		$this->assertInstanceOf( SingleSiteURLReplacer::class, $this->url_replacer );
		$this->assertInstanceOf( URLReplacer::class, $this->url_replacer );
	}

	/** @covers ::run_search_and_replace */
	public function test_run_search_and_replace() {
		$this->call_private_method( $this->url_replacer, 'run_search_and_replace', [ 'http://search.com', 'http://replace.com', [ 'table1', 'table2' ] ] );

		$this->get_wp_cli_mock()->assertMethodCalled(
			'runcommand',
			1,
			[
				[
					"search-replace 'http://search.com' 'http://replace.com' table1 table2 --precise --all-tables-with-prefix --skip-themes --skip-plugins --skip-packages",
					[
						'launch'     => true,
						'exit_error' => false,
						'return'     => 'all',
					],
				],
			]
		);
	}

	/**
	 * Search and replace logs a warning with the error text when the command fails.
	 *
	 * @covers ::run_search_and_replace
	 */
	public function test_run_search_and_replace_logs_warning_on_failure() {
		$this->wpcli_mock = $this->get_runcommand_result_mock( 1, "Error: Couldn't find any tables matching" );

		$this->call_private_method( $this->url_replacer, 'run_search_and_replace', [ 'http://search.com', 'http://replace.com', [ 'table1' ] ] );

		$calls = $this->get_wp_cli_mock()->assertMethodCalled( 'line', 1 );

		$this->assertStringContainsString( "Couldn't find any tables matching", $calls[0][0] );
	}

	/**
	 * Search and replace does not log a warning when the command succeeds.
	 *
	 * @covers ::run_search_and_replace
	 */
	public function test_run_search_and_replace_does_not_log_on_success() {
		$this->wpcli_mock = $this->get_runcommand_result_mock( 0, '' );

		$this->call_private_method( $this->url_replacer, 'run_search_and_replace', [ 'http://search.com', 'http://replace.com', [ 'table1' ] ] );

		$this->get_wp_cli_mock()->assertMethodCalled( 'line', 0 );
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

	/** @covers ::url_validator */
	public function test_url_validator_with_valid_urls() {
		$this->assertEquals( 'http://example.com', $this->call_private_method( $this->url_replacer, 'url_validator', [ 'http://example.com' ] ) );
		$this->assertEquals( 'https://example.com', $this->call_private_method( $this->url_replacer, 'url_validator', [ 'https://example.com' ] ) );
	}

	/** @covers ::url_validator */
	public function test_url_validator_with_invalid_urls() {
		$this->expectException( SnapshotsInputValidationException::class );
		$this->expectExceptionMessage( 'URL not valid. The URL should be in the form of `https://google.com`, no trailing slash needed' );

		$this->call_private_method( $this->url_replacer, 'url_validator', [ 'example.com' ] );
	}

	/** @covers ::replace_urls */
	public function test_replace_urls() {
		$tables = is_multisite() ? 'wp_blogmeta wp_blogs wp_commentmeta wp_comments wp_links wp_options wp_postmeta wp_posts wp_registration_log wp_signups wp_site wp_sitemeta wp_termmeta wp_usermeta wp_users' : 'wp_commentmeta wp_comments wp_links wp_options wp_postmeta wp_posts wp_termmeta wp_usermeta wp_users';

		$this->url_replacer->replace_urls();

		$this->get_wp_cli_mock()->assertMethodCalled(
			'runcommand',
			2,
			[
				[
					"search-replace 'http://home-url.com' 'readline2' " . $tables . ' --precise --all-tables-with-prefix --skip-themes --skip-plugins --skip-packages',
					[
						'launch'     => true,
						'exit_error' => false,
						'return'     => 'all',
					],
				],
				[
					"search-replace 'http://site-url.com' 'readline3' " . $tables . ' --precise --all-tables-with-prefix --skip-themes --skip-plugins --skip-packages',
					[
						'launch'     => true,
						'exit_error' => false,
						'return'     => 'all',
					],
				],
			]
		);
	}
}
