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
use TenUp\Snapshots\Tests\Fixtures\PrivateAccess;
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

	use PrivateAccess;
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
				return 'value' . ( $calls++ );
			};
		};

		add_filter( 'snapshots_readline', $readline_mock );

		$result = $this->prompt->readline(
			'Prompt?',
			'',
			function( $value ) {
				if ( 'value2' !== $value ) {
					throw new SnapshotsInputValidationException( 'Invalid value' );
				}

				return $value;
			}
		);

		$this->assertEquals( 'value1', $result );

		remove_filter( 'snapshots_readline', $readline_mock );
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
	 * A prompt with no input uses its default and warns.
	 *
	 * @covers ::get_arg_or_prompt
	 * @covers ::get_flag_or_prompt
	 * @covers ::readline
	 */
	public function test_uses_default_when_prompt_has_no_input() {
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

		$this->assertSame( [ 'test' => 'fallback' ], $this->prompt->get_arg_or_prompt( [], $config ) );
		$this->assertTrue( $this->prompt->get_flag_or_prompt( [], 'include_files', 'Include files?', true ) );
		$this->assertFalse( $this->prompt->get_flag_or_prompt( [], 'include_files', 'Include files?', false ) );

		$this->get_wp_cli_mock()->assertMethodCalled( 'warning', 3 );
		$this->assertSame( [ 'No input for prompt "Test?". Using the default: fallback.' ], $this->get_wp_cli_mock()->get_wpcli_mock_calls( 'warning' )[0] );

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
		$this->expectExceptionMessage( 'The prompt "Test?" has no input to read and no default.' );

		$this->prompt->get_arg_or_prompt(
			[],
			[
				'key'    => 'test',
				'prompt' => 'Test?',
			]
		);
	}

	/**
	 * Prompts go to the stream, not stdout, after use_stderr.
	 *
	 * @covers ::use_stderr
	 * @covers ::get_arg_or_prompt
	 * @covers ::get_flag_or_prompt
	 * @covers ::readline
	 */
	public function test_prompts_are_written_to_the_stream() {
		$stream = fopen( 'php://memory', 'w+' );

		$this->set_private_property( $this->prompt, 'stream', $stream );

		$received_prompts = [];

		$readline_mock = function() use ( &$received_prompts ) {
			return function( $prompt ) use ( &$received_prompts ) {
				$received_prompts[] = $prompt;
				return 'y';
			};
		};

		add_filter( 'snapshots_readline', $readline_mock );

		$this->prompt->get_arg_or_prompt(
			[],
			[
				'key'    => 'test',
				'prompt' => 'Test?',
			]
		);
		$this->prompt->get_flag_or_prompt( [], 'include_files', 'Include files?', true );

		rewind( $stream );

		$this->assertSame( [ '', '' ], $received_prompts );
		$this->assertStringContainsString( 'Test?:', stream_get_contents( $stream ) );
		$this->get_wp_cli_mock()->assertMethodCalled( 'line', 0 );

		remove_filter( 'snapshots_readline', $readline_mock );
	}

	/**
	 * A prompt written to the stream is still named when it has no input.
	 *
	 * @covers ::readline
	 */
	public function test_stream_prompt_with_no_input_is_named() {
		$this->set_private_property( $this->prompt, 'stream', fopen( 'php://memory', 'w+' ) );

		$readline_mock = function() {
			return function() {
				return false;
			};
		};

		add_filter( 'snapshots_readline', $readline_mock );

		$this->prompt->readline( 'Home URL: ', 'https://example.test' );

		$this->assertSame( [ 'No input for prompt "Home URL:". Using the default: https://example.test.' ], $this->get_wp_cli_mock()->get_wpcli_mock_calls( 'warning' )[0] );

		remove_filter( 'snapshots_readline', $readline_mock );
	}
}
