<?php
/**
 * Baselines never pretend to be earlier historical changes.
 *
 * @package DevFixture\OptionRevisions
 */

namespace DevFixture\OptionRevisions\Tracking;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


use DevFixture\OptionRevisions\Database\LiveOptions;
use DevFixture\OptionRevisions\Database\RevisionRepository;
/** Baselines never pretend to be earlier historical changes. */
final class SnapshotService {
	/**
	 * Receive the services required by this component.
	 *
	 * @param LiveOptions        $live Live option reader or current state.
	 * @param RevisionRepository $repository Revision persistence service.
	 */
	public function __construct( private LiveOptions $live, private RevisionRepository $repository ) {
	}

	/**
	 * Capture a bounded snapshot or an explicitly incomplete state.
	 *
	 * @param string $name Exact option name.
	 *
	 * @return mixed Operation result.
	 */
	public function capture( string $name ) {
		$live = $this->live->read( $name );
		if ( is_wp_error( $live ) || ! $live['state']['exists'] ) {
			return is_wp_error( $live ) ? $live : true;
		}

		return $this->repository->insert(
			$name,
			'snapshot',
			$live['state'],
			$live['state'],
			0,
			array(
				'live_fingerprint' => $live['fingerprint'],
				'baseline'         => true,
			)
		);
	}
}
