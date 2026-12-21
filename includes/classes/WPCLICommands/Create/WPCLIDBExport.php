<?php
/**
 * WPCLIDBExport class
 *
 * @package TenUp\Snapshots
 */

namespace TenUp\Snapshots\WPCLICommands\Create;

use TenUp\Snapshots\Log\{LoggerInterface, Logging};
use TenUp\Snapshots\SnapshotsDirectory;
use TenUp\Snapshots\WordPress\Database;
use TenUp\Snapshots\Exceptions\SnapshotsException;
use TenUp\Snapshots\Snapshots\{DBExportInterface};

use function TenUp\Snapshots\Utils\wp_cli;

/**
 * Class WPCLIDBExport
 *
 * @package TenUp\Snapshots
 */
class WPCLIDBExport implements DBExportInterface {

	use Logging;

	/**
	 * Trimmer instance.
	 *
	 * @var Trimmer
	 */
	private $trimmer;

	/**
	 * SnapshotsDirectory instance.
	 *
	 * @var SnapshotsDirectory
	 */
	private $snapshot_files;

	/**
	 * Scrubber instance.
	 *
	 * @var Scrubber
	 */
	private $scrubber;

	/**
	 * Database instance.
	 *
	 * @var Database
	 */
	private $wordpress_database;

	/**
	 * Class constructor.
	 *
	 * @param Trimmer            $trimmer Trimmer instance.
	 * @param SnapshotsDirectory $snapshot_files SnapshotsDirectory instance.
	 * @param Scrubber           $scrubber Scrubber instance.
	 * @param Database           $wordpress_database Database instance.
	 * @param LoggerInterface    $logger LoggerInterface instance.
	 */
	public function __construct( Trimmer $trimmer, SnapshotsDirectory $snapshot_files, Scrubber $scrubber, Database $wordpress_database, LoggerInterface $logger ) {
		$this->trimmer            = $trimmer;
		$this->snapshot_files     = $snapshot_files;
		$this->scrubber           = $scrubber;
		$this->wordpress_database = $wordpress_database;
		$this->set_logger( $logger );
	}

	/**
	 * Creates a DB dump using WP-CLI.
	 *
	 * @param string $id The snapshot ID.
	 * @param array  $args The snapshot arguments.
	 *
	 * @return int The size of the created file.
	 *
	 * @throws SnapshotsException If an error occurs.
	 */
	public function dump( string $id, array $args ) : int {
		if ( ! empty( $args['small'] ) ) {
			$this->trimmer->trim( is_multisite() ? get_sites() : null );
		}

		$this->snapshot_files->create_directory( $id );

		$this->run_command( $id );

		$this->scrub( $id );

		$this->log( 'Compressing database backup...' );

		if ( ! class_exists( 'PharData' ) ) {
			throw new SnapshotsException( 'PharData class not found.' );
		}

		$sql_file = $this->snapshot_files->get_file_path( 'data.sql', $id );

		// Gzip in pieces to avoid memory issues.
		$file_handle = fopen( $sql_file, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_read_fopen
		$gzip_handle = gzopen( $sql_file . '.gz', 'wb' );

		while ( ! feof( $file_handle ) ) {
			$buffer = fread( $file_handle, 4096 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_read_fread
			gzwrite( $gzip_handle, $buffer );
		}

		fclose( $file_handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_read_fclose
		gzclose( $gzip_handle );

		$this->log( 'Removing uncompressed database backup...' );

		$this->snapshot_files->delete_file( 'data.sql', $id );

		return $this->snapshot_files->get_wp_filesystem()->size( $sql_file . '.gz' );
	}

	/**
	 * Runs the WP-CLI command to dump the database.
	 *
	 * @param string $id The snapshot ID.
	 *
	 * @throws SnapshotsException If the export fails.
	 */
	private function run_command( string $id ) {
		/** @var \wpdb $wpdb */ // phpcs:ignore Generic.Commenting.DocComment.MissingShort
		global $wpdb;

		$result_file = $this->snapshot_files->get_file_path( 'data.sql', $id );

		// Build command.
		$command = "db export {$result_file} --tables=";

		/**
		 * We only export tables with WP prefix
		 */
		$this->log( 'Getting WordPress tables...' );

		$tables       = $this->wordpress_database->get_tables();
		$empty_tables = [];
		$site_ids     = is_multisite() ? (array) get_sites(
			[
				'fields' => 'ids',
				'number' => 0,
			]
		) : [];

		foreach ( $tables as $table ) {
			if ( ! is_string( $table ) ) {
				continue;
			}

			// These tables will be handled by the scrubber
			if ( in_array( $table, [ $wpdb->users, $wpdb->usermeta, $wpdb->comments, $wpdb->commentmeta ], true ) ) {
				continue;
			}

			// Skip if table ends with _temp
			if ( substr( $table, -5 ) === '_temp' ) {
				continue;
			}

			if ( preg_match( '/^' . preg_quote( $wpdb->base_prefix, '/' ) . '(\d+)_/', $table, $matches ) && ! in_array( (int) $matches[1], $site_ids, true ) ) {
				$this->log( "Skipped table {$table}: site {$matches[1]} does not exist in this install.", 'warning' );
				continue;
			}

			if ( in_array( $table, [ $wpdb->signups, $wpdb->registration_log, $wpdb->base_prefix . 'comments', $wpdb->base_prefix . 'commentmeta' ], true ) || preg_match( '/^' . preg_quote( $wpdb->base_prefix, '/' ) . '\d+_comment(s|meta)$/', $table ) ) {
				$empty_tables[] = $table;
				continue;
			}

			$command .= $table . ',';
		}

		$this->log( 'Exporting database...' );

		$this->assert_export_succeeded(
			wp_cli()::runcommand(
				$command,
				[
					'launch'     => true,
					'return'     => 'all',
					'exit_error' => false,
				]
			)
		);

		if ( empty( $empty_tables ) ) {
			return;
		}

		$empty_file = $this->snapshot_files->get_file_path( 'data-empty.sql', $id );

		$this->assert_export_succeeded(
			wp_cli()::runcommand(
				"db export {$empty_file} --no-data=true --tables=" . implode( ',', $empty_tables ),
				[
					'launch'     => true,
					'return'     => 'all',
					'exit_error' => false,
				]
			)
		);

		file_put_contents( $result_file, $this->snapshot_files->get_file_contents( 'data-empty.sql', $id ), FILE_APPEND ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_read_file_put_contents
		$this->snapshot_files->delete_file( 'data-empty.sql', $id );
	}

	/**
	 * Throws if a WP-CLI command result reports a failure.
	 *
	 * @param mixed $result The result of WP_CLI::runcommand() with return set to all.
	 *
	 * @throws SnapshotsException If the command failed.
	 */
	private function assert_export_succeeded( $result ) : void {
		$result = (array) $result;

		if ( 0 === ( $result['return_code'] ?? 0 ) ) {
			return;
		}

		$stderr = $result['stderr'] ?? '';

		throw new SnapshotsException( 'Database export failed: ' . ( is_string( $stderr ) ? trim( $stderr ) : '' ) );
	}

	/**
	 * Scrubs the database dump.
	 *
	 * @param string $id The snapshot ID.
	 *
	 * @throws SnapshotsException If an error occurs.
	 */
	private function scrub( string $id ) {
		try {
			$this->scrubber->scrub( $id );
		} catch ( SnapshotsException $e ) {

			// Delete the file if it exists.
			if ( $this->snapshot_files->file_exists( 'data.sql', $id ) ) {
				$this->snapshot_files->delete_file( 'data.sql', $id );
			}

			throw $e;
		}
	}
}
