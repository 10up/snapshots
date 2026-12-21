<?php
/**
 * Create command class.
 *
 * @package TenUp\Snapshots
 */

namespace TenUp\Snapshots\WPCLICommands;

use Exception;
use Throwable;
use TenUpWPScrubber\JSONScrubber;
use TenUpWPScrubber\JSONValidation;
use TenUp\Snapshots\Exceptions\SnapshotsException;
use TenUp\Snapshots\Infrastructure\Service;
use TenUp\Snapshots\Snapshots\DBExportInterface;
use TenUp\Snapshots\Snapshots\FileZipper;
use TenUp\Snapshots\WPCLI\WPCLICommand;

use function TenUp\Snapshots\Utils\wp_cli;

/**
 * Create command
 *
 * @package TenUp\Snapshots\WPCLI
 *
 * @phpstan-import-type Config from JSONScrubber
 * @phpstan-import-type PlanRow from JSONScrubber
 */
class Create extends WPCLICommand {

	/**
	 * DBExportInterface instance.
	 *
	 * @var DBExportInterface
	 */
	private $dumper;

	/**
	 * FileZipper instance.
	 *
	 * @var FileZipper
	 */
	private $file_zipper;

	/**
	 * Create constructor.
	 *
	 * @param DBExportInterface $dumper           DBExportInterface instance.
	 * @param FileZipper        $file_zipper      FileZipper instance.
	 * @param array<Service>    ...$args             Additional dependencies to pass to the parent.
	 */
	public function __construct( DBExportInterface $dumper, FileZipper $file_zipper, ...$args ) {
		parent::__construct( ...$args ); // @phpstan-ignore-line

		$this->dumper      = $dumper;
		$this->file_zipper = $file_zipper;
	}


	/**
	 * Search for snapshots within a repository.
	 *
	 * @param array $args Arguments passed to the command.
	 * @param array $assoc_args Associative arguments passed to the command.
	 *
	 * @throws SnapshotsException If the snapshot cannot be created.
	 */
	public function execute( array $args, array $assoc_args ) {
		try {
			$this->set_args( $args );
			$this->set_assoc_args( $assoc_args );
			$this->set_up_logger_for_format();

			$id = $this->run();

			if ( 'json' === $this->get_assoc_arg( 'format' ) ) {
				$this->log( $this->get_success_message( $id ), 'success' );
				wp_cli()::line( wp_json_encode( $this->get_json_data( $id ) ) );
			} else {
				wp_cli()::success( $this->get_success_message( $id ) );
			}
		} catch ( Exception $e ) {
			wp_cli()::error( $e->getMessage() );
		}
	}

	/**
	 * Returns the command name.
	 *
	 * @inheritDoc
	 */
	protected function get_command() : string {
		return 'create';
	}

	/**
	 * Provides command parameters.
	 *
	 * @inheritDoc
	 */
	protected function get_command_parameters() : array {
		return [
			'shortdesc' => 'Create a snapshot locally.',
			'synopsis'  => [
				[
					'type'        => 'assoc',
					'name'        => 'repository',
					'description' => 'Repository to use.',
					'optional'    => true,
					'default'     => '10up',
				],
				[
					'type'        => 'assoc',
					'name'        => 'exclude',
					'description' => 'Exclude a file or directory from the snapshot. Enter a comma-separated list of files or directories to exclude, relative to the WP content directory.',
					'optional'    => true,
					'default'     => '',
				],
				[
					'type'        => 'flag',
					'name'        => 'exclude_uploads',
					'description' => 'Exclude uploads from pushed snapshot.',
					'optional'    => true,
					'default'     => false,
				],
				[
					'type'        => 'flag',
					'name'        => 'small',
					'description' => 'Trim data and files to create a small snapshot. Note that this action will modify your local.',
					'optional'    => true,
					'default'     => false,
				],
				[
					'type'        => 'flag',
					'name'        => 'include_files',
					'description' => 'Include files in snapshot.',
					'optional'    => true,
					'default'     => true,
				],
				[
					'type'        => 'flag',
					'name'        => 'include_db',
					'description' => 'Include database in snapshot.',
					'optional'    => true,
					'default'     => true,
				],
				[
					'type'        => 'assoc',
					'name'        => 'slug',
					'description' => 'Project slug for snapshot.',
					'optional'    => true,
					'default'     => '',
				],
				[
					'type'        => 'assoc',
					'name'        => 'description',
					'description' => 'Description of snapshot.',
					'optional'    => true,
					'default'     => '',
				],
				[
					'type'        => 'assoc',
					'name'        => 'wp_version',
					'description' => 'Override the WordPress version.',
					'optional'    => true,
					'default'     => '',
				],
				[
					'type'        => 'assoc',
					'name'        => 'author_name',
					'description' => 'Snapshot creator name.',
					'optional'    => true,
					'default'     => '',
				],
				[
					'type'        => 'assoc',
					'name'        => 'author_email',
					'description' => 'Snapshot creator email.',
					'optional'    => true,
					'default'     => '',
				],
				[
					'type'        => 'flag',
					'name'        => 'include_node_modules',
					'description' => 'Include node_modules in snapshot.',
					'optional'    => true,
					'default'     => false,
				],
				[
					'type'        => 'flag',
					'name'        => 'exclude_vendor',
					'description' => 'Exclude vendor directory from snapshot.',
					'optional'    => true,
					'default'     => false,
				],
				[
					'type'        => 'assoc',
					'name'        => 'format',
					'description' => 'Output format: text or json. With json, stdout contains only a JSON object and log messages go to stderr.',
					'optional'    => true,
					'default'     => 'text',
					'options'     => [ 'text', 'json' ],
				],
				[
					'type'        => 'assoc',
					'name'        => 'scrub_config',
					'description' => 'Path to a wp-scrubber JSON config file to run before the database dump. Note that this action will modify your local.',
					'optional'    => true,
				],
			],
			'when'      => 'after_wp_load',
		];
	}

	/**
	 * Runs the command.
	 *
	 * @return string
	 *
	 * @throws SnapshotsException If the snapshot cannot be created.
	 */
	public function run() : string {
		$contains_db    = $this->prompt->get_flag_or_prompt( $this->get_assoc_args(), 'include_db', 'Include database in snapshot?', true );
		$contains_files = $this->prompt->get_flag_or_prompt( $this->get_assoc_args(), 'include_files', 'Include files in snapshot?', true );

		if ( ! $contains_db && ! $contains_files ) {
			throw new SnapshotsException( 'You must include either the database or files in the snapshot.' );
		}

		if ( ! $contains_db && ! empty( $this->get_assoc_arg( 'scrub_config' ) ) ) {
			throw new SnapshotsException( 'The --scrub_config option needs the database in the snapshot.' );
		}

		$args = $this->get_create_args( $contains_db, $contains_files );

		if ( $contains_db && is_string( $args['scrub_config'] ) && '' !== $args['scrub_config'] ) {
			$this->load_scrub_config( $args['scrub_config'] );
		}

		$id = md5( time() . wp_rand() );
		$this->snapshots_filesystem->create_directory( $id );
		return $this->create( $args, $id );
	}

	/**
	 * Create a snapshot.
	 *
	 * @param array   $args List of arguments
	 * @param ?string $id A snapshot ID to use. If not provided, a random one will be generated.
	 *
	 * @return string Snapshot ID
	 *
	 * @throws SnapshotsException Throw exception if snapshot can't be created.
	 * @throws Throwable If the scrub fails.
	 */
	public function create( array $args, ?string $id = null ) : string {
		if ( empty( $args['contains_db'] ) && empty( $args['contains_files'] ) ) {
			throw new SnapshotsException( 'Snapshot must contain either database or files.' );
		}

		/**
		 * Define snapshot ID
		 */
		if ( ! $id ) {
			$id = md5( time() . wp_rand() );
		}

		if ( $args['contains_db'] ) {
			if ( is_string( $args['scrub_config'] ?? null ) && '' !== $args['scrub_config'] ) {
				try {
					$args['scrub_config_hash'] = $this->scrub_with_config( $args['scrub_config'] );
				} catch ( Throwable $e ) {
					$this->snapshots_filesystem->get_wp_filesystem()->rmdir( $this->snapshots_filesystem->get_file_path( '', $id ), true );

					throw $e;
				}
			}

			$this->log( 'Saving database...' );

			/**
			 * Fires right before the database is dumped.
			 *
			 * @param string $id   Snapshot ID.
			 * @param array  $args Snapshot arguments.
			 */
			do_action( 'snapshots_before_dump', $id, $args );

			$args['db_size'] = $this->dumper->dump( $id, $args );
		}

		if ( $args['contains_files'] ) {
			$this->log( 'Saving files...' );

			$args['files_size'] = $this->file_zipper->zip_files( $id, $args );
		}

		/**
		 * Finally save snapshot meta to meta.json
		 */
		$this->snapshot_meta->generate( $id, $args );

		return $id;
	}

	/**
	 * Loads and validates a wp-scrubber JSON config.
	 *
	 * @param string $file Path to the config file.
	 *
	 * @return array{0: Config, 1: string} The config object and the file contents.
	 *
	 * @throws SnapshotsException If the config cannot be loaded or is invalid.
	 */
	protected function load_scrub_config( string $file ) : array {
		if ( ! class_exists( JSONValidation::class ) || ! class_exists( JSONScrubber::class ) ) {
			throw new SnapshotsException( 'The --scrub_config option needs wp-scrubber 1.1 or newer.' );
		}

		if ( 'production' === wp_get_environment_type() && ! apply_filters( 'wp_scrubber_allow_on_production', false ) ) {
			throw new SnapshotsException( 'The --scrub_config option cannot be run on a production environment.' );
		}

		if ( ! is_readable( $file ) ) {
			throw new SnapshotsException( sprintf( 'Scrub config file %s cannot be read.', $file ) );
		}

		$contents = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

		if ( false === $contents ) {
			throw new SnapshotsException( sprintf( 'Scrub config file %s cannot be read.', $file ) );
		}

		$config = json_decode( $contents );

		if ( ! $config instanceof \stdClass ) {
			throw new SnapshotsException( 'Scrub config file is not valid JSON.' );
		}

		$errors = ( new JSONValidation( $config ) )->get_errors();

		if ( ! empty( $errors ) ) {
			throw new SnapshotsException( 'Errors found in scrub config: ' . implode( ' ', $errors ) );
		}

		/**
		 * Validated config.
		 *
		 * @var Config $config
		 */
		return [ $config, $contents ];
	}

	/**
	 * Runs a wp-scrubber JSON config against the local database.
	 *
	 * @param string $file Path to the config file.
	 *
	 * @return string SHA-256 hash of the config file contents.
	 *
	 * @throws SnapshotsException If the config cannot be loaded or is invalid.
	 */
	protected function scrub_with_config( string $file ) : string {
		/**
		 * WordPress database object.
		 *
		 * @var \wpdb $wpdb
		 */
		global $wpdb;

		list( $config, $contents ) = $this->load_scrub_config( $file );

		$site_ids = [ get_current_blog_id() ];

		if ( is_multisite() ) {
			$site_ids = [];

			foreach ( (array) get_sites( [ 'number' => 0 ] ) as $site ) {
				if ( $site instanceof \WP_Site ) {
					$site_ids[] = (int) $site->blog_id;
				}
			}
		}

		$scrubber = new JSONScrubber( $config );
		$tables   = array_map( 'strtolower', array_filter( $wpdb->get_col( 'SHOW TABLES' ), 'is_string' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$names    = array_merge( array_column( $config->custom_tables ?? [], 'name' ), $config->truncate_tables ?? [] );
		$missing  = array_filter(
			$names,
			function ( string $name ) use ( $scrubber, $site_ids, $tables, $wpdb ) : bool {
				foreach ( $site_ids as $site_id ) {
					if ( in_array( strtolower( $scrubber->get_table_name( $name, $wpdb->get_blog_prefix( $site_id ) ) ), $tables, true ) ) {
						return false;
					}
				}

				return true;
			}
		);

		if ( ! empty( $missing ) ) {
			throw new SnapshotsException( 'Could not find these scrub config tables on any site: ' . implode( ', ', $missing ) . '. Nothing was scrubbed.' );
		}

		foreach ( $site_ids as $site_id ) {
			foreach ( $this->run_scrubber( $config, $site_id, true ) as $row ) {
				if ( 'error' === $row['rows'] ) {
					throw new SnapshotsException( sprintf( 'Scrub config rule %1$s on %2$s failed. Nothing was scrubbed.', $row['name'], $row['table'] ) );
				}
			}
		}

		$this->log( 'Scrubbing database...' );

		foreach ( $site_ids as $site_id ) {
			$this->run_scrubber( $config, $site_id, false );
		}

		wp_cache_flush();

		return hash( 'sha256', $contents );
	}

	/**
	 * Runs a wp-scrubber JSON config on one site.
	 *
	 * @param object $config  The config object.
	 * @phpstan-param Config $config
	 * @param int    $site_id The site ID.
	 * @param bool   $dry_run Whether to count the rows instead of changing them.
	 *
	 * @return list<PlanRow> The dry run rows.
	 */
	protected function run_scrubber( object $config, int $site_id, bool $dry_run ) : array {
		if ( is_multisite() ) {
			switch_to_blog( $site_id );
		}

		$scrubber = new JSONScrubber( $config, true, $dry_run );
		$scrubber->scrub_users();
		$scrubber->scrub_post_types();
		$scrubber->scrub_taxonomies();
		$scrubber->scrub_options();
		$scrubber->scrub_custom_tables();
		$scrubber->truncate_tables();

		if ( is_multisite() ) {
			restore_current_blog();
		}

		return $scrubber->get_plan();
	}

	/**
	 * Returns the arguments for creating a snapshot.
	 *
	 * @param bool $contains_db Whether the snapshot contains a database.
	 * @param bool $contains_files Whether the snapshot contains files.
	 *
	 * @return array
	 *
	 * @throws SnapshotsException If the snapshot cannot be created.
	 */
	protected function get_create_args( bool $contains_db, bool $contains_files ) : array {
		$repository = $this->get_assoc_arg(
			'repository',
			[
				'key'               => 'repository',
				'prompt'            => 'Repository Slug (letters, numbers, _, and - only)',
				'sanitize_callback' => 'strtolower',
				'validate_callback' => [ $this, 'validate_slug' ],
			]
		);

		return [
			'author'               => [
				'name'  => $this->config->get_user_name() ?? $this->get_assoc_arg(
					'author_name',
					[
						'key'    => 'author_name',
						'prompt' => 'Your name',
					]
				),
				'email' => $this->config->get_user_email() ?? $this->get_assoc_arg(
					'author_email',
					[
						'key'    => 'author_email',
						'prompt' => 'Your email',
					]
				),
			],
			'contains_db'          => $contains_db,
			'contains_files'       => $contains_files,
			'description'          => $this->get_assoc_arg(
				'description',
				[
					'key'    => 'description',
					'prompt' => 'Snapshot Description (e.g. Local environment)',
				]
			),
			'exclude_uploads'      => (bool) wp_cli()::get_flag_value( $this->get_assoc_args(), 'exclude_uploads' ),
			'exclude_vendor'       => (bool) wp_cli()::get_flag_value( $this->get_assoc_args(), 'exclude_vendor' ),
			'excludes'             => array_filter( array_map( 'trim', explode( ',', $this->get_assoc_arg( 'exclude' ) ) ) ),
			'include_node_modules' => (bool) wp_cli()::get_flag_value( $this->get_assoc_args(), 'include_node_modules' ),
			'project'              => $this->get_assoc_arg(
				'slug',
				[
					'key'               => 'project',
					'prompt'            => 'Project Slug (letters, numbers, _, and - only)',
					'sanitize_callback' => 'strtolower',
					'validate_callback' => [ $this, 'validate_slug' ],
				]
			),
			'region'               => $this->get_region( $repository ),
			'repository'           => $repository,
			'scrub_config'         => $this->get_assoc_arg( 'scrub_config' ),
			'small'                => $this->get_assoc_arg( 'small' ),
			'wp_version'           => $this->get_assoc_arg( 'wp_version' ),
		];
	}


	/**
	 * Validates a slug.
	 *
	 * @param string $slug The slug to validate.
	 *
	 * @return bool
	 *
	 * @throws SnapshotsException If the slug is invalid.
	 */
	protected function validate_slug( string $slug ) : bool {
		if ( ! preg_match( '/^[a-z0-9_-]+$/', $slug ) ) {
			throw new SnapshotsException( 'Input must be letters, numbers, _, and - only.' );
		}

		return true;
	}

	/**
	 * Returns the data printed when the format is json.
	 *
	 * @param string $id The snapshot ID.
	 *
	 * @return array<string, mixed>
	 */
	protected function get_json_data( string $id ) : array {
		$meta = (array) $this->snapshot_meta->get_local( $id, $this->get_repository_name() );

		return [
			'id'             => $id,
			'contains_db'    => ! empty( $meta['contains_db'] ),
			'contains_files' => ! empty( $meta['contains_files'] ),
			'db_size'        => $meta['db_size'] ?? 0,
			'files_size'     => $meta['files_size'] ?? 0,
		];
	}

	/**
	 * Returns the success message.
	 *
	 * @param string $id The snapshot ID.
	 */
	protected function get_success_message( string $id ) : string {
		return sprintf( 'Snapshot %s created.', $id );
	}
}
