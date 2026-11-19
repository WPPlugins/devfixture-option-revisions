<?php
/**
 * Restore through Options API with optimistic concurrency and explicit auditing.
 *
 * @package DevFixture\OptionRevisions
 */

namespace DevFixture\OptionRevisions\Revisions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


use DevFixture\OptionRevisions\Database\LiveOptions;
use DevFixture\OptionRevisions\Database\RevisionRepository;
use DevFixture\OptionRevisions\Tracking\OptionTracker;
use DevFixture\OptionRevisions\Security\ProtectedOptions;
use DevFixture\OptionRevisions\Security\AccessControl;

/** Restore through Options API with optimistic concurrency and explicit auditing. */
final class RestoreService {
	/**
	 * Receive the services required by this component.
	 *
	 * @param RevisionRepository $repository Revision persistence service.
	 * @param RevisionSerializer $serializer Versioned snapshot codec.
	 * @param LiveOptions        $live Live option reader or current state.
	 * @param OptionTracker      $tracker Request-local tracking coordinator.
	 * @param ProtectedOptions   $protected_options Hard exclusion policy.
	 * @param AccessControl      $access Capability enforcement service.
	 */
	public function __construct( private RevisionRepository $repository, private RevisionSerializer $serializer, private LiveOptions $live, private OptionTracker $tracker, private ProtectedOptions $protected_options, private AccessControl $access ) {
	}

	/**
	 * Authorize and validate the requested restoration state.
	 *
	 * @param string $name Exact option name.
	 * @param int    $id Stored revision identifier.
	 * @param string $side The old or new state of the selected revision.
	 *
	 * @return mixed Operation result.
	 */
	public function target( string $name, int $id, string $side = 'new' ) {
		if ( ! $this->access->allowed() ) {
			return new \WP_Error( 'forbidden', __( 'Permission denied.', 'devfixture-option-revisions' ) );
		}

		if ( $this->protected_options->blocked( $name ) ) {
			return new \WP_Error( 'protected', __( 'Protected options cannot be restored.', 'devfixture-option-revisions' ) );
		}

		if ( ! in_array( $side, array( 'old', 'new' ), true ) ) {
			return new \WP_Error( 'invalid', __( 'Invalid snapshot selection.', 'devfixture-option-revisions' ) );
		}

		$row = $this->repository->get( $id, $name );
		if ( is_wp_error( $row ) ) {
			return $row;
		}

		try {
			$state = $this->serializer->unpack( $row[ $side . '_state' ] );
			$value = $this->serializer->value( $state );
			// A newer security policy can make an older snapshot unsafe to restore.
			$checked = $this->serializer->capture( $name, $state['exists'], $value );
			if ( ! $checked['restorable'] ) {
				return new \WP_Error( 'incomplete', $this->serializer->reason( $checked ) );
			}

			return $state;
		} catch ( \Throwable $e ) {
			return new \WP_Error( 'incomplete', __( 'This snapshot is redacted, incomplete, unsupported, or invalid. It cannot be restored.', 'devfixture-option-revisions' ) );
		}
	}

	/**
	 * Apply a confirmation-bound Options API restore and audit its actual outcome.
	 *
	 * @param string $name Exact option name.
	 * @param int    $id Stored revision identifier.
	 * @param string $observed Confirmation-bound live-state fingerprint.
	 * @param string $side The old or new state of the selected revision.
	 *
	 * @return mixed Operation result.
	 */
	public function restore( string $name, int $id, string $observed, string $side = 'new' ) {
		$target = $this->target( $name, $id, $side );
		if ( is_wp_error( $target ) ) {
			return $target;
		}

		$before = $this->live->read( $name );
		if ( is_wp_error( $before ) ) {
			return $before;
		}

		if ( ! hash_equals( $before['fingerprint'], $observed ) ) {
			return new \WP_Error( 'conflict', __( 'The live option changed after confirmation was opened. Review it and confirm again.', 'devfixture-option-revisions' ) );
		}

		if ( ! $before['state']['restorable'] ) {
			return new \WP_Error( 'unsafe_before', __( 'The live value cannot be fully preserved. Restore is blocked so the operation remains reversible.', 'devfixture-option-revisions' ) );
		}

		$desired = $this->live->target_fingerprint( $name, $target );
		if ( hash_equals( $desired, $before['fingerprint'] ) ) {
			return array(
				'changed'     => false,
				'revision_id' => 0,
			);
		}

		$this->tracker->begin_restore( $name );
		$success = false;
		try {
			// Invalidate option caches so WordPress does not apply stale cached values.
			wp_cache_delete( $name, 'options' );
			wp_cache_delete( 'alloptions', 'options' );
			wp_cache_delete( 'notoptions', 'options' );
			if ( ! $target['exists'] ) {
				$success = delete_option( $name );
			} elseif ( $before['state']['exists'] ) {
				$success = update_option( $name, $this->serializer->value( $target ) );
			} else {
					$success = add_option( $name, $this->serializer->value( $target ), '', false );
			}
		} catch ( \Throwable $e ) {
			$success = false;
		} finally {
			$this->tracker->end_restore( $name );
		}

		$after = $this->live->read( $name );
		if ( is_wp_error( $after ) ) {
			return new \WP_Error( 'verify_failed', __( 'The operation ran, but its result could not be verified or audited. Inspect the current option before retrying.', 'devfixture-option-revisions' ) );
		}

		$changed = ! hash_equals( $before['fingerprint'], $after['fingerprint'] );
		if ( $changed ) {
			$event = ! $after['state']['exists'] ? 'deleted' : ( $before['state']['exists'] ? 'updated' : 'created' );
			$audit = $this->repository->insert(
				$name,
				$event,
				$before['state'],
				$after['state'],
				$id,
				array(
					'restored_side'    => $side,
					'live_fingerprint' => $after['fingerprint'],
					'target_matched'   => hash_equals( $desired, $after['fingerprint'] ),
				)
			);
			if ( is_wp_error( $audit ) ) {
				return new \WP_Error( 'partial_failure', __( 'The option changed, but its restoration history could not be saved. The change and audit are not atomic. Inspect the current value before proceeding.', 'devfixture-option-revisions' ) );
			}
		}

		if ( ! $success || ! hash_equals( $desired, $after['fingerprint'] ) ) {
			return new \WP_Error( 'restore_failed', __( 'Restore did not reach the requested value. A database failure, concurrent write, or option filter may have intervened. Any observed change was recorded.', 'devfixture-option-revisions' ) );
		}

		return array(
			'changed'     => true,
			'revision_id' => $audit,
		);
	}
}
