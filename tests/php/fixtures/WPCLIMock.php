<?php
/**
 * WPCLI Mock class
 *
 * @package TenUp\Snapshots
 */

namespace TenUp\Snapshots\Tests\Fixtures;

/**
 * Class WPCLIMock
 *
 * @package TenUp\Snapshots\Tests\Fixtures
 */
class WPCLIMock {
	/**
	 * Test case.
	 *
	 * @var object
	 */
	protected $test_case;

	/**
	 * Mock method calls.
	 *
	 * @var array
	 */
	protected static $wpcli_mock_calls = [];

	/**
	 * Value returned by the mocked runcommand method.
	 *
	 * @var mixed
	 */
	protected static $runcommand_result = null;

	/**
	 * Constructor.
	 *
	 * @param object $test_case Test case.
	 */
	public function __construct( $test_case ) {
		$this->test_case = $test_case;
	}

	public static function __callStatic( $name, $arguments ) {
		if ( in_array( $name, [ 'success', 'warning', 'error', 'confirm', 'halt', 'line', 'readline', 'add_command', 'format_items', 'prompt', 'runcommand' ] ) ) {
			self::$wpcli_mock_calls[ $name ][] = $arguments;
			return 'runcommand' === $name ? self::$runcommand_result : null;
		}

		if ( method_exists( 'WP_CLI', $name ) ) {
			return call_user_func_array( [ 'WP_CLI', $name ], $arguments );
		}

		if ( function_exists( '\\WP_CLI\\Utils\\' . $name ) ) {
			return call_user_func_array( '\\WP_CLI\\Utils\\' . $name, $arguments );
		}
	}

	/**
	 * Get the mock method calls.
	 *
	 * @param ?string $method Method name to get calls for.
	 *
	 * @return array
	 */
	public function get_wpcli_mock_calls( ?string $method = null ) : array {
		if ( is_null( $method ) ) {
			return self::$wpcli_mock_calls;
		}

		return self::$wpcli_mock_calls[ $method ] ?? [];
	}

	/**
	 * Reset the mock method calls.
	 */
	public function reset_wpcli_mock_calls() {
		self::$wpcli_mock_calls  = [];
		self::$runcommand_result = null;
	}

	/**
	 * Sets the value returned by the mocked runcommand method.
	 *
	 * @param mixed $result Result.
	 */
	public function set_runcommand_result( $result ) {
		self::$runcommand_result = $result;
	}

	/**
	 * Tests that a method was called.
	 *
	 * @param string $method Method name.
	 * @param int    $times  Number of times the method should have been called.
	 * @param ?array $args   Arguments to check.
	 */
	public function assertMethodCalled( string $method, int $times = 1, ?array $args = null ) {
		$calls = $this->get_wpcli_mock_calls( $method );
		$this->test_case->assertCount( $times, $calls, "Method $method was called $times times." );

		if ( ! is_null( $args ) ) {
			foreach ( $args as $index => $arg ) {
				$this->test_case->assertEquals( $arg, $calls[ $index ], "Method $method was called with the correct arguments." );
			}
		}

		return $calls;
	}

	/**
	 * Readline mock.
	 */
	public function readline( ...$args ) {
		static $readline_count = 0;

		self::$wpcli_mock_calls['readline'][] = $args;

		return 'readline' . ( $readline_count++ );
	}
}
