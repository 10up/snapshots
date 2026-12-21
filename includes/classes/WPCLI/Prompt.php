<?php
/**
 * Provides prompts via WP-CLI.
 *
 * @package TenUp\Snapshots
 */

namespace TenUp\Snapshots\WPCLI;

use TenUp\Snapshots\Exceptions\SnapshotsException;
use TenUp\Snapshots\Exceptions\SnapshotsInputValidationException;
use TenUp\Snapshots\Infrastructure\SharedService;

use function TenUp\Snapshots\Utils\snapshots_apply_filters;
use function TenUp\Snapshots\Utils\wp_cli;

/**
 * Provides prompts via WP-CLI.
 *
 * @package TenUp\Snapshots
 */
class Prompt implements SharedService {

	/**
	 * Stream to write prompts to instead of stdout.
	 *
	 * @var ?resource
	 */
	protected $stream;

	/**
	 * Writes prompts to stderr instead of stdout.
	 */
	public function use_stderr() : void {
		$this->stream = STDERR;
	}

	/**
	 * Writes a line to the prompt stream or stdout.
	 *
	 * @param string $message Message to write.
	 */
	private function line( string $message ) : void {
		if ( $this->stream ) {
			fwrite( $this->stream, $message . PHP_EOL ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
			return;
		}

		wp_cli()::line( $message );
	}

	/**
	 * Gets an argument from associative args or prompts for it if it is not set.
	 *
	 * @param array $assoc_args Associative arguments passed to the command.
	 * @param array $config Configuration for the argument.

	 * @return array
	 */
	public function get_arg_or_prompt( array $assoc_args, array $config ) : array {
		if ( isset( $config['key'] ) && isset( $assoc_args[ $config['key'] ] ) && ! empty( $assoc_args[ $config['key'] ] ) ) {
			if ( isset( $config['sanitize_callback'] ) ) {
				$assoc_args[ $config['key'] ] = call_user_func( $config['sanitize_callback'], $assoc_args[ $config['key'] ] );
			}

			return $assoc_args;
		}

		$args = array_merge(
			[
				'key'               => '',
				'prompt'            => '',
				'default'           => '',
				'validate_callback' => null,
				'sanitize_callback' => null,
			],
			$config
		);

		$key               = is_string( $args['key'] ) ? $args['key'] : '';
		$prompt            = is_string( $args['prompt'] ) ? $args['prompt'] : '';
		$default           = is_string( $args['default'] ) ? $args['default'] : '';
		$validate_callback = $args['validate_callback'];
		$sanitize_callback = $args['sanitize_callback'];

		$full_prompt = $prompt;
		$append      = '';

		if ( ! empty( $default ) ) {
			$append = " (default \"$default\")";
		}

		$this->line( $full_prompt . $append . ':' );

		$result = trim( $this->readline( '', $default, null, $full_prompt, $key ) );

		if ( ! $result ) {
			if ( empty( $default ) ) {
				return $this->get_arg_or_prompt( $assoc_args, $args );
			} else {
				$result = $default;
			}
		}

		if ( is_callable( $sanitize_callback ) ) {
			$result = call_user_func( $sanitize_callback, $result );
		}

		if ( is_callable( $validate_callback ) ) {
			try {
				call_user_func( $validate_callback, $result );
			} catch ( SnapshotsInputValidationException $e ) {
				$this->line( $e->getMessage() );
				return $this->get_arg_or_prompt( $assoc_args, $args );
			}
		}

		$assoc_args[ $key ] = $result;

		return $assoc_args;
	}

	/**
	 * Gets a flag value or prompts if it's not set.
	 *
	 * @param array  $assoc_args Associative array of arguments.
	 * @param string $flag Flag to get.
	 * @param string $prompt Prompt to display.
	 * @param bool   $default Default bool result.
	 *
	 * @return bool
	 */
	public function get_flag_or_prompt( array $assoc_args, string $flag, string $prompt, bool $default = true ) : bool {
		if ( array_key_exists( $flag, $assoc_args ) ) {
			return filter_var( wp_cli()::get_flag_value( $assoc_args, $flag ), FILTER_VALIDATE_BOOLEAN );
		}

		/**
		 * Filters acceptable get_flag_or_prompt_answers.
		 *
		 * @param array $answers Acceptable answers.
		 */
		$acceptable_answers = snapshots_apply_filters( 'snapshots_get_flag_or_prompt_answers', [ 'y', 'n', 'Y', 'N', '' ] );

		do {
			$answer = $this->readline( $prompt . ' ' . ( true === $default ? '[Y/n]:' : '[y/N]:' ) . ' ', true === $default ? 'y' : 'n', null, $prompt, $flag );
		} while ( is_array( $acceptable_answers ) && ! in_array( $answer, [ 'y', 'n', 'Y', 'N', '' ], true ) );

		if ( '' === $answer ) {
			return $default;
		}

		return in_array( $answer, [ 'y', 'Y', '' ], true );
	}

	/**
	 * Wrapper for PHP readline.
	 *
	 * @param string $prompt Prompt to display.
	 * @param string $default Default value.
	 * @param ?mixed $validator Validator function.
	 * @param string $label Name of the prompt used in messages. Defaults to the prompt.
	 * @param string $flag Flag or option to pass instead of answering the prompt.
	 * @return string
	 *
	 * @throws SnapshotsException If there is no input to read.
	 */
	public function readline( string $prompt = '', $default = '', $validator = null, string $label = '', string $flag = '' ) : string {

		/**
		 * Filters the readline callable.
		 *
		 * @param callable $readline Readline callable.
		 */
		$readline = snapshots_apply_filters( 'snapshots_readline', 'readline' );

		if ( $this->stream && '' !== $prompt ) {
			fwrite( $this->stream, $prompt ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		}

		$result = $readline( $this->stream ? '' : $prompt );

		if ( false === $result ) {
			$label = '' !== $label ? $label : trim( $prompt );
			$flag  = '' !== $flag ? '--' . $flag : 'the missing flag or option';

			throw new SnapshotsException( sprintf( 'The prompt "%s" has no input to read. Pass %s instead.', $label, $flag ) );
		}

		if ( empty( trim( $result ) ) ) {
			$result = $default;
		}

		if ( is_callable( $validator ) ) {
			try {
				$result = call_user_func( $validator, $result );
			} catch ( SnapshotsInputValidationException $e ) {
				wp_cli()::line( $e->getMessage() );
				return $this->readline( $prompt, $validator );
			}
		}

		return $result;
	}
}
