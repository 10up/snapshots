<?php
/**
 * Tests for the prompt instance.
 *
 * @package TenUp\Snapshots
 */

namespace TenUp\Snapshots\Tests\WPCLI;

use TenUp\Snapshots\Exceptions\SnapshotsException;
use TenUp\Snapshots\Exceptions\SnapshotsInputValidationException;
use TenUp\Snapshots\Snapshots;
use TenUp\Snapshots\Tests\Fixtures\WPCLIMocking;
use TenUp\Snapshots\WPCLI\Prompt;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;


/**
 * Class TestPrompt
 *
 * @package TenUp\Snapshots\Tests\WPCLI
 *
 * @coversDefaultClass \TenUp\Snapshots\WPCLI\Prompt
 */
class TestPrompt extends TestCase {

	use WPCLIMocking;

	/**
	 * Prompt instance.
	 *
	 * @var Prompt
	 */
	private $prompt;

	/**
	 * Test setup.
	 */
	public function set_up() {
		parent::set_up();

		$this->prompt = ( new Snapshots() )->get_instance( Prompt::class );

		$this->set_up_wp_cli_mock();
	}

	/**
	 * Test teardown.
	 */
	public function tear_down() {
		parent::tear_down();

		$this->tear_down_wp_cli_mock();
	}

	/** @covers ::get_arg_or_prompt */
	public function test_returns_assoc_args_if_already_present() {
		$args = [ 'test' => 'value' ];

		$this->assertEquals( $args, $this->prompt->get_arg_or_prompt( $args, [ 'key' => 'test' ] ) );
	}


	/**
	 * @covers ::get_arg_or_prompt
	 * @covers ::readline
	 */
	public function test_calls_readline_if_not_set() {
		$args = [];

		$readline_mock = function() {
			return function() {
				return 'value';
			};
		};

		add_filter( 'snapshots_readline', $readline_mock );

		$actual_args = $this->prompt->get_arg_or_prompt( $args, [ 'key' => 'test' ] );

		$this->assertEquals( [ 'test' => 'value' ], $actual_args );

		$this->get_wp_cli_mock()->assertMethodCalled( 'line' );

		remove_filter( 'snapshots_readline', $readline_mock );
	}

	/**
	 * @covers ::get_arg_or_prompt
	 */
	public function test_calls_readline_with_validate_callback() {
		$args = [];

		$readline_mock = function() {
			return function() {
				return 'value';
			};
		};

		add_filter( 'snapshots_readline', $readline_mock );

		$actual_args = $this->prompt->get_arg_or_prompt(
			$args,
			[
				'key'               => 'test',
				'validate_callback' => function( $value ) {
					return 'value' === $value;
				},
			]
		);

		$this->assertEquals( [ 'test' => 'value' ], $actual_args );

		$this->get_wp_cli_mock()->assertMethodCalled( 'line' );

		remove_filter( 'snapshots_readline', $readline_mock );
	}

	/**
	 * @covers ::readline
	 */
	public function test_readline_with_validator() {
		$args = [];

		$readline_mock = function() {
			return function() {
				return 'value ';
			};
		};

		add_filter( 'snapshots_readline', $readline_mock );

		$result = $this->prompt->readline(
			'Prompt?',
			'',
			function( $value ) {
				return trim( $value );
			}
		);

		$this->assertEquals( 'value', $result );

		remove_filter( 'snapshots_readline', $readline_mock );
	}

	/**
	 * @covers ::readline
	 */
	public function test_readline_with_validator_that_throws() {
		$calls = 0;

		$readline_mock = function() use ( &$calls ) {
			return function() use ( &$calls ) {
				return 0 === $calls++ ? 'bad' : '';
			};
		};

		add_filter( 'snapshots_readline', $readline_mock );

		$result = $this->prompt->readline(
			'Prompt?',
			'fallback',
			function( $value ) {
				if ( 'fallback' !== $value ) {
					throw new SnapshotsInputValidationException( 'Invalid value' );
				}

				return $value;
			}
		);

		$this->assertEquals( 'fallback', $result );
		$this->assertSame( 2, $calls );

		remove_filter( 'snapshots_readline', $readline_mock );
	}

	/**
	 * @covers ::readline
	 */
	public function test_readline_retry_keeps_flag() {
		$calls = 0;

		$readline_mock = function() use ( &$calls ) {
			return function() use ( &$calls ) {
				return 0 === $calls++ ? 'bad' : false;
			};
		};

		add_filter( 'snapshots_readline', $readline_mock );

		try {
			$this->prompt->readline(
				'Prompt?',
				'',
				function() {
					throw new SnapshotsInputValidationException( 'Invalid value' );
				},
				'Label',
				'my-flag'
			);
			$this->fail( 'Expected exception was not thrown.' );
		} catch ( SnapshotsException $e ) {
			$this->assertStringContainsString( '--my-flag', $e->getMessage() );
			$this->assertStringContainsString( 'Label', $e->getMessage() );
		} finally {
			remove_filter( 'snapshots_readline', $readline_mock );
		}
	}

	/**
	 * @covers ::get_arg_or_prompt
	 */
	public function test_sanitize_callback_is_applied() {
		$args = [];

		$readline_mock = function() {
			return function() {
				return 'value    value      ';
			};
		};

		add_filter( 'snapshots_readline', $readline_mock );
		$sanitize_callback_called = false;

		$actual_args = $this->prompt->get_arg_or_prompt(
			$args,
			[
				'key'               => 'test',
				'sanitize_callback' => function( $unfiltered_value ) use ( &$sanitize_callback_called ) {
					$sanitize_callback_called = true;
					return preg_replace( '/\s+/', ' ', $unfiltered_value );
				},
			]
		);

		$this->assertTrue( $sanitize_callback_called );
		$this->assertEquals( [ 'test' => 'value value' ], $actual_args );

		$this->get_wp_cli_mock()->assertMethodCalled( 'line' );

		remove_filter( 'snapshots_readline', $readline_mock );
	}

	/** @covers ::get_flag_or_prompt */
	public function test_returns_flag_if_already_present() {
		$args = [ 'test' => true ];

		add_filter(
			'snapshots_readline',
			function() {
				return function() {
					return 'Y';
				};
			}
		);

		$this->assertEquals( true, $this->prompt->get_flag_or_prompt( $args, 'nonexistent_key', 'Prompt?', true ) );
	}

	/**
	 * String flag values are read as booleans.
	 *
	 * @covers ::get_flag_or_prompt
	 */
	public function test_string_flag_values_are_read_as_booleans() {
		$values = [
			'false' => false,
			'0'     => false,
			'no'    => false,
			'true'  => true,
			'1'     => true,
			'yes'   => true,
		];

		foreach ( $values as $value => $expected ) {
			$args = [ 'include_files' => (string) $value ];

			$this->assertSame( $expected, $this->prompt->get_flag_or_prompt( $args, 'include_files', 'Prompt?', true ), "Flag value $value was not read as expected." );
		}
	}

	/**
	 * A prompt with no input throws and names the prompt and the flag, even with a default.
	 *
	 * @covers ::get_arg_or_prompt
	 * @covers ::get_flag_or_prompt
	 * @covers ::readline
	 */
	public function test_throws_when_prompt_has_no_input() {
		$readline_mock = function() {
			return function() {
				return false;
			};
		};

		add_filter( 'snapshots_readline', $readline_mock );

		$config = [
			'key'     => 'test',
			'prompt'  => 'Test?',
			'default' => 'fallback',
		];

		try {
			$this->prompt->get_arg_or_prompt( [], $config );
			$this->fail( 'Expected an exception for a prompt with no input.' );
		} catch ( SnapshotsException $e ) {
			$this->assertSame( 'The prompt "Test?" has no input to read. Pass --test instead.', $e->getMessage() );
		}

		foreach ( [ true, false ] as $default ) {
			try {
				$this->prompt->get_flag_or_prompt( [], 'include_files', 'Include files?', $default );
				$this->fail( 'Expected an exception for a flag prompt with no input.' );
			} catch ( SnapshotsException $e ) {
				$this->assertSame( 'The prompt "Include files?" has no input to read. Pass --include_files instead.', $e->getMessage() );
			}
		}

		$this->get_wp_cli_mock()->assertMethodCalled( 'warning', 0 );

		remove_filter( 'snapshots_readline', $readline_mock );
	}

	/**
	 * An empty answer that is not the end of input uses the default.
	 *
	 * @covers ::get_arg_or_prompt
	 * @covers ::get_flag_or_prompt
	 * @covers ::readline
	 */
	public function test_uses_default_when_answer_is_empty() {
		$readline_mock = function() {
			return function() {
				return '';
			};
		};

		add_filter( 'snapshots_readline', $readline_mock );

		$config = [
			'key'     => 'test',
			'prompt'  => 'Test?',
			'default' => 'fallback',
		];

		$this->assertSame( [ 'test' => 'fallback' ], $this->prompt->get_arg_or_prompt( [], $config ) );
		$this->assertTrue( $this->prompt->get_flag_or_prompt( [], 'include_files', 'Include files?', true ) );
		$this->assertFalse( $this->prompt->get_flag_or_prompt( [], 'include_files', 'Include files?', false ) );

		remove_filter( 'snapshots_readline', $readline_mock );
	}

	/**
	 * A prompt with no input and no default throws and names the prompt.
	 *
	 * @covers ::get_arg_or_prompt
	 * @covers ::readline
	 */
	public function test_throws_when_prompt_has_no_input_and_no_default() {
		$readline_mock = function() {
			return function() {
				return false;
			};
		};

		add_filter( 'snapshots_readline', $readline_mock );

		$this->expectException( SnapshotsException::class );
		$this->expectExceptionMessage( 'The prompt "Test?" has no input to read. Pass --test instead.' );

		$this->prompt->get_arg_or_prompt(
			[],
			[
				'key'    => 'test',
				'prompt' => 'Test?',
			]
		);
	}
}
