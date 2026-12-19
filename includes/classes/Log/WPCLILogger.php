<?php
/**
 * WP_CLI-based logger.
 *
 * @package TenUp\Snapshots
 */

namespace TenUp\Snapshots\Log;

use function TenUp\Snapshots\Utils\wp_cli;

/**
 * WP_CLI-based logger.
 *
 * @package TenUp\Snapshots\Log
 */
class WPCLILogger implements LoggerInterface {

	/**
	 * Stream to write to instead of stdout.
	 *
	 * @var ?resource
	 */
	protected $stream;

	/**
	 * Writes log messages to stderr instead of stdout.
	 */
	public function use_stderr() : void {
		$this->stream = STDERR;
	}

	/**
	 * Logs a message.
	 *
	 * @param string $message Message to log.
	 * @param string $type Type of message.
	 */
	public function log( string $message, $type = 'info' ) {
		$wp_cli = wp_cli();

		switch ( $type ) {
			case 'error':
				$line = $wp_cli::colorize( '%R' . $message . '%n' );
				break;
			case 'warning':
				$line = $wp_cli::colorize( '%Y' . $message . '%n' );
				break;
			case 'success':
				$line = $wp_cli::colorize( '%G' . $message . '%n' );
				break;
			default:
				$line = $wp_cli::colorize( '%B' . $message . '%n' );
				break;
		}

		if ( $this->stream && is_string( $line ) ) {
			fwrite( $this->stream, $line . PHP_EOL ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
			return;
		}

		$wp_cli::line( $line );
	}
}
