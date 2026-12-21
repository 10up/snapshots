<?php
/**
 * Push command class.
 *
 * @package TenUp\Snapshots
 */

namespace TenUp\Snapshots\WPCLICommands;

use TenUp\Snapshots\Exceptions\SnapshotsException;

/**
 * Push command
 *
 * @package TenUp\Snapshots\WPCLI
 */
final class Push extends Create {

	/**
	 * Returns the command name.
	 *
	 * @inheritDoc
	 */
	protected function get_command() : string {
		return 'push';
	}

	/**
	 * Runs the command.
	 *
	 * @return string
	 *
	 * @throws SnapshotsException If the snapshot does not exist locally or belongs to another repository.
	 */
	public function run() : string {
		$id = (string) ( $this->get_args()[0] ?? '' );

		if ( '' === $id ) {
			// Run the parent run method.
			$id = parent::run();
		}

		$meta = $this->snapshot_meta->get_local( $id, $this->get_repository_name() );

		if ( false === $meta ) {
			throw new SnapshotsException( sprintf( 'Snapshot %s belongs to a different repository.', $id ) );
		}

		if ( empty( $meta ) ) {
			throw new SnapshotsException( sprintf( 'Snapshot %s does not exist locally.', $id ) );
		}

		$this->log( 'Pushing snapshot to remote repository...' );

		$this->storage_connector->put_snapshot( $id, $this->get_aws_config() );
		$this->db_connector->insert_snapshot( $id, $this->get_aws_config(), $meta );

		return $id;
	}

	/**
	 * Provides command parameters.
	 *
	 * @inheritDoc
	 */
	protected function get_command_parameters() : array {
		$parameters = parent::get_command_parameters();

		$parameters['shortdesc'] = 'Push a snapshot to the remote repository.';

		// Add anid parameter to push a snapshot that already exists locally.
		$parameters['synopsis'][] = [
			'type'        => 'positional',
			'name'        => 'snapshot_id',
			'description' => 'ID of local snapshot to push',
			'optional'    => true,
		];

		return $parameters;
	}

	/**
	 * Returns the success message.
	 *
	 * @param string $id The snapshot ID.
	 */
	protected function get_success_message( string $id ) : string {
		return sprintf( 'Snapshot %s pushed.', $id );
	}
}
