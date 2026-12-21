<?php
/**
 * Pull command class.
 *
 * @package TenUp\Snapshots
 */

namespace TenUp\Snapshots\WPCLICommands;

use Exception;
use TenUp\Snapshots\Exceptions\SnapshotsException;
use TenUp\Snapshots\WPCLI\WPCLICommand;
use TenUp\Snapshots\WPCLICommands\Pull\URLReplacerFactory;

use function TenUp\Snapshots\Utils\wp_cli;
use function TenUp\Snapshots\Utils\snapshots_wp_content_dir;

/**
 * Pull command
 *
 * @package TenUp\Snapshots\WPCLI
 */
final class Pull extends WPCLICommand {

	/**
	 * URLReplacer instance.
	 *
	 * @var URLReplacerFactory
	 */
	private $url_replacer_factory;

	/**
	 * The new home URL.
	 *
	 * @var ?string
	 */
	private $new_home_url;

	/**
	 * Meta data for the snapshot.
	 *
	 * @var ?array
	 */
	private $meta;

	/**
	 * Whether to download the snapshot.
	 *
	 * @var ?bool
	 */
	private $should_download;

	/**
	 * Main domain.
	 *
	 * @var ?string
	 */
	private $main_domain;

	/**
	 * Site mapping with an entry for every site in the snapshot.
	 *
	 * @var ?array<mixed>
	 */
	private $site_mapping;

	/**
	 * Class constructor.
	 *
	 * @param URLReplacerFactory $url_replacer URLReplacer instance.
	 * @param array              ...$args      Arguments passed to the command.
	 */
	public function __construct( URLReplacerFactory $url_replacer, ...$args ) {
		parent::__construct( ...$args ); // @phpstan-ignore-line

		$this->url_replacer_factory = $url_replacer;
	}

	/**
	 * Callback for the command.
	 *
	 * @param array $args Arguments passed to the command.
	 * @param array $assoc_args Associative arguments passed to the command.
	 *
	 * @throws SnapshotsException If there is an error.
	 */
	public function execute( array $args, array $assoc_args ) {
		try {
			$this->set_args( $args );
			$this->set_assoc_args( $assoc_args );
			$this->set_up_logger_for_format();

			$this->log( 'Security Warning: Snapshots creates copies of your codebase and database. This could result in data retention policy issues, please exercise extreme caution when using production data.', 'warning' );

			$meta = $this->get_meta();

			$include_files = $meta['contains_files'] && $this->prompt->get_flag_or_prompt( $this->get_assoc_args(), 'include_files', 'Do you want to pull files?' );
			$include_db    = $meta['contains_db'] && $this->prompt->get_flag_or_prompt( $this->get_assoc_args(), 'include_db', 'Do you want to pull the database?' );

			if ( ! $include_db && ! $include_files ) {
				throw new SnapshotsException( 'You must include either the DB, the files, or both.' );
			}

			if ( $include_db ) {
				$this->get_site_mapping();
			}

			if ( ! wp_cli()::get_flag_value( $this->get_assoc_args(), 'confirm' ) && 'y' !== strtolower( $this->prompt->readline( 'Are you sure you want to pull this snapshot? This is a potentially destructive operation. Please run a backup first. [y/n] ', '', null, 'Are you sure you want to pull this snapshot?', 'confirm' ) ) ) {
				return;
			}

			if ( $include_db ) {
				$this->resolve_url_prompts();
			}

			foreach ( $this->get_pull_actions( $include_db, $include_files ) as $action ) {
				$action();
			}

			$this->new_home_url = $this->new_home_url ? $this->new_home_url : home_url();

			$this->log( 'Snapshot pulled successfully.', 'success' );
			$this->log( 'Visit in your browser: ' . $this->new_home_url, 'success' );

			if ( 'localhost' !== wp_parse_url( $this->new_home_url, PHP_URL_HOST ) ) {
				$this->log( 'Make sure the following entry is in your hosts file: "127.0.0.1 ' . wp_parse_url( $this->new_home_url, PHP_URL_HOST ) . '"', 'success' );
			}

			$this->log( 'Admin login: username - "snapshots", password - "password"', 'success' );

			if ( 'json' === $this->get_assoc_arg( 'format' ) ) {
				wp_cli()::line(
					wp_json_encode(
						[
							'id'       => $this->get_id(),
							'home_url' => $this->new_home_url,
						]
					)
				);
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
		return 'pull';
	}

	/**
	 * Provides command parameters.
	 *
	 * @inheritDoc
	 */
	protected function get_command_parameters() : array {
		return [
			'shortdesc' => 'Pull a snapshot into a WordPress instance',
			'synopsis'  => [
				[
					'type'        => 'positional',
					'name'        => 'snapshot_id',
					'description' => 'Snapshot ID to pull.',
					'optional'    => false,
				],
				[
					'type'        => 'assoc',
					'name'        => 'repository',
					'description' => 'Repository to use.',
					'optional'    => true,
				],
				[
					'type'        => 'flag',
					'name'        => 'confirm',
					'description' => 'Confirm pull operation.',
					'optional'    => true,
					'default'     => false,
				],
				[
					'type'        => 'flag',
					'name'        => 'confirm_wp_download',
					'description' => 'Confirm WordPress download.',
					'optional'    => true,
					'default'     => false,
				],
				[
					'type'        => 'flag',
					'name'        => 'confirm_config_create',
					'description' => 'Confirm wp-config.php creation.',
					'optional'    => true,
					'default'     => false,
				],
				[
					'type'        => 'flag',
					'name'        => 'confirm_wp_version_change',
					'description' => 'Confirm WordPress version change.',
					'optional'    => true,
					'default'     => false,
				],
				[
					'type'        => 'flag',
					'name'        => 'confirm_ms_constant_update',
					'description' => 'Confirm multisite constant update.',
					'optional'    => true,
					'default'     => false,
				],
				[
					'type'        => 'flag',
					'name'        => 'overwrite_local_copy',
					'description' => 'Overwrite local copy of snapshot.',
					'optional'    => true,
					'default'     => false,
				],
				[
					'type'        => 'flag',
					'name'        => 'include_files',
					'description' => 'Include files in snapshot.',
					'optional'    => true,
					'default'     => false,
				],
				[
					'type'        => 'flag',
					'name'        => 'include_db',
					'description' => 'Include database in snapshot.',
					'optional'    => true,
					'default'     => false,
				],
				[
					'type'        => 'assoc',
					'name'        => 'skip_table_search_replace',
					'description' => 'Skip search and replacing specific tables. Enter a comma-separated list, leaving out the table prefix.',
					'optional'    => true,
					'default'     => '',
				],
				[
					'type'        => 'assoc',
					'name'        => 'site_mapping',
					'description' => 'JSON or path to site mapping file.',
					'optional'    => true,
				],
				[
					'type'        => 'assoc',
					'name'        => 'main_domain',
					'description' => 'Main domain for multisite snapshots.',
					'optional'    => true,
				],
				[
					'type'        => 'assoc',
					'name'        => 'format',
					'description' => 'Output format: text or json. With json, stdout contains only a JSON object and log messages go to stderr.',
					'optional'    => true,
					'default'     => 'text',
					'options'     => [ 'text', 'json' ],
				],
			],
			'when'      => 'after_wp_load',
		];
	}

	/**
	 * Gets the snapshot meta.
	 *
	 * @return array
	 */
	private function get_meta() {
		if ( is_null( $this->meta ) ) {
			$this->set_up_meta();
		}

		return $this->meta;
	}

	/**
	 * Gets whether the snapshot should be downloaded.
	 *
	 * @return bool
	 */
	private function get_should_download() {
		if ( is_null( $this->should_download ) ) {
			$this->set_up_meta();
		}

		return $this->should_download;
	}

	/**
	 * Gets the snapshot meta.
	 *
	 * @throws SnapshotsException If the snapshot does not exist.
	 */
	private function set_up_meta() {
		if ( ! is_null( $this->meta ) && ! is_null( $this->should_download ) ) {
			return;
		}

		$id              = $this->get_id();
		$repository_name = $this->get_repository_name();

		$remote_meta = $this->snapshot_meta->get_remote( $id, $this->get_aws_config() );
		$local_meta  = $this->snapshot_meta->get_local( $id, $repository_name );

		switch ( true ) {
			case ! empty( $remote_meta ) && ! empty( $local_meta ):
				$this->should_download = $this->prompt->get_flag_or_prompt( $this->get_assoc_args(), 'overwrite_local_copy', 'This snapshot exists locally. Do you want to overwrite it with the remote copy?', $this->get_default_arg_value( 'overwrite_local_copy' ) );
				$this->meta            = $this->should_download ? $remote_meta : $local_meta;
				break;
			case ! empty( $remote_meta ) && empty( $local_meta ):
				$this->meta            = $remote_meta;
				$this->should_download = true;
				break;
			case empty( $remote_meta ) && ! empty( $local_meta ):
				$this->meta            = $local_meta;
				$this->should_download = false;
				break;
			default:
				throw new SnapshotsException( 'Snapshot does not exist.' );
		}

		if ( empty( $this->meta ) || ( empty( $this->meta['contains_files'] ) && empty( $this->meta['contains_db'] ) ) ) {
			throw new SnapshotsException( 'Snapshot is not valid.' );
		}
	}

	/**
	 * Gets the actions required for the pull. These actions are collected ahead of time to ensure all checks are performed
	 * before any modifications to the file system or database which might cause side effects.
	 *
	 * @param bool $include_db    Whether to include the DB in the pull.
	 * @param bool $include_files Whether to include the files in the pull.
	 *
	 * @return callable[]
	 */
	private function get_pull_actions( bool $include_db, bool $include_files ) : array {
		$pull_actions = [];

		if ( $this->get_should_download() ) {
			$pull_actions[] = function() use ( $include_db, $include_files ) {
				$this->download_snapshot( $include_db, $include_files );
			};
		}

		if ( $include_db ) {
			$pull_actions[] = [ $this, 'rename_tables' ];
		}

		if ( $this->get_should_update_wp() ) {
			$pull_actions[] = function() {
				$this->update_wp( $this->get_meta()['wp_version'] );
			};
		}

		if ( $include_db ) {
			$pull_actions[] = [ $this, 'pull_db' ];
			$pull_actions[] = [ $this, 'replace_urls' ];

			$path_to_this_plugin_relative_to_plugins_directory = trailingslashit( basename( TENUP_SNAPSHOTS_DIR ) ) . 'wpsnapshots.php';
			if ( function_exists( 'is_plugin_active_for_network' ) && is_plugin_active_for_network( $path_to_this_plugin_relative_to_plugins_directory ) ) {
				$pull_actions[] = function() {
					$this->activate_this_plugin( true );
				};
			} elseif ( is_plugin_active( $path_to_this_plugin_relative_to_plugins_directory ) ) {
				$pull_actions[] = [ $this, 'activate_this_plugin' ];
			}

			$pull_actions[] = function() {
				$this->create_snapshots_user( $this->get_meta()['multisite'] );
			};
		}

		if ( $include_files ) {
			$pull_actions[] = [ $this, 'pull_files' ];
		}

		return $pull_actions;
	}

	/**
	 * Returns whether to update WP to the version in the snapshot.
	 *
	 * @return bool
	 */
	private function get_should_update_wp() {
		global $wp_version;

		return $wp_version !== $this->get_meta()['wp_version'] && $this->prompt->get_flag_or_prompt(
			$this->get_assoc_args(),
			'confirm_wp_version_change',
			'This snapshot is running WordPress version ' . $this->get_meta()['wp_version'] . ', and you are running version ' . $wp_version . '. Do you want to change your version to match the snapshot?'
		);
	}

	/**
	 * Gets the snapshot ID.
	 *
	 * @return string
	 */
	private function get_id() : string {
		return $this->get_args()[0];
	}

	/**
	 * Gets the value of the skip_table_search_replace argument.
	 *
	 * @return array
	 */
	private function get_skip_table_search_replace() : array {
		$skip_table_search_replace = $this->get_assoc_arg( 'skip_table_search_replace' );

		if ( empty( $skip_table_search_replace ) ) {
			return [];
		}

		return explode( ',', $skip_table_search_replace );
	}


	/**
	 * Downloads the snapshot.
	 *
	 * @param bool $include_db    Whether to include the database in the snapshot.
	 * @param bool $include_files Whether to include the files in the snapshot.
	 *
	 * @throws SnapshotsException If the snapshot does not exist or is not valid.
	 */
	private function download_snapshot( bool $include_db = true, bool $include_files = true ) {
		$command = 'snapshots download ' . $this->get_id() . ' --quiet --repository=' . $this->get_repository_name();

		$command .= $include_db ? ' --include_db' : ' --include_db=false';
		$command .= $include_files ? ' --include_files' : ' --include_files=false';

		$this->run_command( $command );

		$this->log( 'Snapshot downloaded.', 'success' );
	}

	/**
	 * Runs a WP-CLI command in a new process.
	 *
	 * @param string $command The command to run.
	 *
	 * @throws SnapshotsException If the command fails.
	 */
	private function run_command( string $command ) : void {
		$result = (array) wp_cli()::runcommand(
			$command,
			[
				'launch'     => true,
				'exit_error' => false,
				'return'     => 'all',
			]
		);

		if ( ! empty( $result['return_code'] ) ) {
			$stderr = $result['stderr'] ?? '';
			throw new SnapshotsException( sprintf( 'Command "wp %s" failed: %s', $command, trim( is_string( $stderr ) ? $stderr : '' ) ) );
		}
	}


	/**
	 * Pulls the DB.
	 */
	private function pull_db() {
		$this->log( 'Importing database...' );

		// Unzip data.sql.gz
		$this->filesystem->unzip_file( $this->snapshots_filesystem->get_file_path( 'data.sql.gz', $this->get_id() ), $this->snapshots_filesystem->get_file_path( '', $this->get_id() ) );

		$command = 'db import ' . $this->snapshots_filesystem->get_file_path( 'data.sql', $this->get_id() ) . ' --quiet --skip-themes --skip-plugins --skip-packages';

		$this->run_command( $command );

		$this->filesystem->get_wp_filesystem()->delete( $this->snapshots_filesystem->get_file_path( 'data.sql', $this->get_id() ) );

		$this->log( 'Database imported.', 'success' );
	}

	/**
	 * Renames the table prefixes.
	 */
	private function rename_tables() {
		$main_blog_id         = defined( 'BLOG_ID_CURRENT_SITE' ) ? BLOG_ID_CURRENT_SITE : null;
		$current_table_prefix = $this->wordpress_database->get_blog_prefix( $main_blog_id );

		$snapshot_table_prefix = $this->get_meta()['table_prefix'];

		/**
		 * Update table prefixes
		 */
		if ( ! empty( $snapshot_table_prefix ) && ! empty( $current_table_prefix ) && $snapshot_table_prefix !== $current_table_prefix ) {
			foreach ( $this->wordpress_database->get_tables( false ) as $table ) {
				if ( 0 === strpos( $table, $snapshot_table_prefix ) ) {
					/**
					 * Update this table to use the current config prefix
					 */
					$new_table = preg_replace( '/^' . $snapshot_table_prefix . '/', $current_table_prefix, $table, 1 );
					$this->wordpress_database->rename_table( $table, $new_table );
				}
			}
		}
	}

	/**
	 * Updates WP.
	 *
	 * @param string $wp_version The version of WP to update to.
	 */
	private function update_wp( string $wp_version ) {
		$this->log( 'Updating WordPress to version ' . $wp_version . '...' );

		$command = 'core update --version=' . $wp_version . ' --force --quiet --skip-themes --skip-plugins --skip-packages';

		$this->run_command( $command );

		$this->log( 'WordPress updated.', 'success' );
	}

	/**
	 * Pulls files from the snapshot into the environment.
	 *
	 * @throws SnapshotsException If the files could not be pulled.
	 */
	private function pull_files() {
		$this->log( 'Pulling files and replacing /wp-content. This could take a while...' );

		$errors = $this->snapshots_filesystem->unzip_snapshot_files( $this->get_id(), snapshots_wp_content_dir() );

		if ( ! empty( $errors ) ) {
			throw new SnapshotsException( 'There were errors pulling files: ' . implode( ' ', $errors ) );
		}

		$this->log( 'Files pulled.', 'success' );
	}

	/**
	 * Activates this plugin.
	 *
	 * @param bool $network_activate Whether to network activate the plugin.
	 */
	private function activate_this_plugin( bool $network_activate = false ) {
		$this->log( 'Reactivating this plugin...' );

		$command = 'plugin activate snapshots --skip-themes --skip-plugins --skip-packages';

		if ( $network_activate ) {
			$command .= ' --network';
		}

		wp_cli()::runcommand(
			$command,
			[
				'launch'     => true,
				'return'     => 'all',
				'exit_error' => false,
			]
		);
	}

	/**
	 * Replaces urls in the database.
	 */
	private function replace_urls() {
		$multisite = $this->get_meta()['multisite'];

		$this->new_home_url = $this->url_replacer_factory->get(
			$multisite ? 'multi' : 'single',
			$this->get_meta(),
			$this->site_mapping ?? $this->get_site_mapping(),
			$this->get_skip_table_search_replace(),
			$multisite && $this->prompt->get_flag_or_prompt( $this->get_assoc_args(), 'confirm_ms_constant_update', 'Constants need to be updated in your wp-config.php file. Want Snapshots to do this automatically?', true ),
			$multisite ? $this->get_main_domain() : null
		)->replace_urls();
	}

	/**
	 * Asks the URL, main domain and constants prompts before the pull changes anything.
	 */
	private function resolve_url_prompts() : void {
		$multisite          = ! empty( $this->get_meta()['multisite'] );
		$this->site_mapping = $this->get_site_mapping();

		if ( $multisite ) {
			$this->get_main_domain();
			$this->set_assoc_arg( 'confirm_ms_constant_update', $this->prompt->get_flag_or_prompt( $this->get_assoc_args(), 'confirm_ms_constant_update', 'Constants need to be updated in your wp-config.php file. Want Snapshots to do this automatically?', true ) );
		}

		$sites = $this->get_meta()['sites'] ?? [];

		foreach ( is_array( $sites ) ? $sites : [] as $site ) {
			if ( ! is_array( $site ) || ! is_string( $site['home_url'] ?? null ) || ! is_string( $site['site_url'] ?? null ) ) {
				continue;
			}

			$key = $multisite && is_numeric( $site['blog_id'] ?? null ) ? (int) $site['blog_id'] : 0;

			$mapped = $this->site_mapping[ $key ] ?? null;

			if ( ! is_array( $mapped ) || empty( $mapped['home_url'] ) ) {
				$this->site_mapping[ $key ] = [
					'blog_id'  => $site['blog_id'] ?? null,
					'home_url' => $this->prompt->readline( 'Home URL (defaults to home URL in snapshot: ' . $site['home_url'] . '): ', $site['home_url'], null, '', 'site_mapping' ),
					'site_url' => $this->prompt->readline( 'Site URL (defaults to site URL in snapshot: ' . $site['site_url'] . '): ', $site['site_url'], null, '', 'site_mapping' ),
				];
			}

			if ( ! $multisite ) {
				break;
			}
		}
	}

	/**
	 * Creates the snapshots user.
	 *
	 * @param bool $multisite Whether this is a multisite install.
	 */
	private function create_snapshots_user( bool $multisite ) : void {
		$this->log( 'Creating snapshots user...' );

		$user = get_user_by( 'login', 'snapshots' );

		$user_args = [
			'user_login' => 'snapshots',
			'user_pass'  => 'password',
			'user_email' => 'snapshots@snapshots.test',
			'role'       => 'administrator',
		];

		if ( ! empty( $user ) ) {
			$user_args['ID']        = $user->ID;
			$user_args['user_pass'] = wp_hash_password( 'password' );
		}

		$user_id = wp_insert_user( $user_args );

		if ( is_wp_error( $user_id ) ) {
			$this->log( 'There was an error creating the snapshots user.', 'error' );
			$this->log( $user_id->get_error_message(), 'error' );
		} elseif ( $multisite && function_exists( 'grant_super_admin' ) ) {
				grant_super_admin( $user_id );
		}
	}

	/**
	 * Gets the site mapping.
	 *
	 * @return array
	 *
	 * @throws SnapshotsException If the site mapping is not valid.
	 */
	protected function get_site_mapping() : array {
		$site_mapping     = [];
		$site_mapping_raw = $this->get_assoc_arg( 'site_mapping' );

		if ( ! empty( $site_mapping_raw ) ) {
			if ( $this->snapshots_filesystem->get_wp_filesystem()->exists( $site_mapping_raw ) ) {
				$site_mapping_raw = $this->snapshots_filesystem->get_wp_filesystem()->get_contents( $site_mapping_raw );
			}

			$site_mapping_raw = json_decode( $site_mapping_raw, true );

			if ( ! is_array( $site_mapping_raw ) ) {
				throw new SnapshotsException( 'site_mapping must be a JSON array or the path to a JSON file.' );
			}

			foreach ( $site_mapping_raw as $site ) {
				if ( ! is_array( $site ) ) {
					throw new SnapshotsException( 'Every site_mapping entry must be a JSON object.' );
				}

				if ( empty( $this->get_meta()['multisite'] ) && ( empty( $site['home_url'] ) || empty( $site['site_url'] ) ) ) {
					throw new SnapshotsException( 'Every site_mapping entry needs a home_url and a site_url for a single-site snapshot.' );
				}

				if ( ! empty( $site['blog_id'] ) ) {
					$site_mapping[ (int) $site['blog_id'] ] = $site;
				} elseif ( ! empty( $this->get_meta()['multisite'] ) ) {
					throw new SnapshotsException( 'Every site_mapping entry needs a blog_id for a multisite snapshot.' );
				} else {
					$site_mapping[] = $site;
				}
			}

			if ( empty( $this->get_meta()['multisite'] ) ) {
				$site_mapping = array_values( $site_mapping );
			}
		}

		return $site_mapping;
	}

	/**
	 * Returns whether multisite constants need to be updated.
	 *
	 * @return bool
	 */
	protected function needs_multisite_constants_update() : bool {
		return ! defined( 'BLOG_ID_CURRENT_SITE' )
			|| ( ! empty( $this->meta['blog_id_current_site'] ) && BLOG_ID_CURRENT_SITE !== (int) $this->meta['blog_id_current_site'] )
			|| ! defined( 'SITE_ID_CURRENT_SITE' )
			|| ( ! empty( $this->meta['site_id_current_site'] ) && SITE_ID_CURRENT_SITE !== (int) $this->meta['site_id_current_site'] )
			|| ! defined( 'PATH_CURRENT_SITE' )
			|| ( ! empty( $this->meta['path_current_site'] ) && PATH_CURRENT_SITE !== $this->meta['path_current_site'] )
			|| ! defined( 'MULTISITE' )
			|| ! MULTISITE
			|| ! defined( 'DOMAIN_CURRENT_SITE' )
			|| DOMAIN_CURRENT_SITE !== $this->get_main_domain()
			|| ! defined( 'SUBDOMAIN_INSTALL' )
			|| SUBDOMAIN_INSTALL !== $this->meta['subdomain_install'];
	}

	/**
	 * Get the main domain from the snapshot.
	 *
	 * @return string
	 */
	private function get_main_domain() : string {
		if ( is_null( $this->main_domain ) ) {
			$this->main_domain = $this->get_assoc_arg( 'main_domain' );

			if ( empty( $this->main_domain ) ) {

				$snapshot_main_domain = ! empty( $this->get_meta()['domain_current_site'] ) ? $this->get_meta()['domain_current_site'] : '';

				if ( ! empty( $snapshot_main_domain ) ) {
					$this->main_domain = $this->prompt->readline( 'Main domain (defaults to main domain in the snapshot: ' . $snapshot_main_domain . '): ', $snapshot_main_domain, [ $this, 'domain_validator' ], '', 'main_domain' );
				} else {
					$example_site = 'mysite.test';

					if ( ! empty( $this->meta['sites'][0]['home_url'] ) ) {
						$example_site = wp_parse_url( $this->meta['sites'][0]['home_url'], PHP_URL_HOST );
					}

					$this->main_domain = $this->prompt->readline( 'Main domain (' . $example_site . ' for example): ', '', [ $this, 'domain_validator' ], '', 'main_domain' );
				}
			}
		}

		return $this->main_domain;
	}
}
