<?php
/**
 * Capture only successful Options API changes.
 *
 * @package DevFixture\OptionRevisions
 */

namespace DevFixture\OptionRevisions\Tracking;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


use DevFixture\OptionRevisions\Database\LiveOptions;
use DevFixture\OptionRevisions\Database\RevisionRepository;
use DevFixture\OptionRevisions\Revisions\RevisionSerializer;

/** Capture only successful Options API changes. */
final class OptionTracker {
	/**
	 * Whether current site storage is ready.
	 *
	 * @var bool
	 */
	private bool $enabled = true;

	/**
	 * Enable hooks only when current-site storage exists.
	 *
	 * @param bool $enabled Storage readiness.
	 * @return void Nothing.
	 */
	public function set_enabled( bool $enabled ): void {
		$this->enabled = $enabled; }

	/**
	 * Component state.
	 *
	 * @var array
	 */
	private array $deleting = array();
	/**
	 * Component state.
	 *
	 * @var array
	 */
	private array $restoring = array();
	/**
	 * Receive the services required by this component.
	 *
	 * @param TrackingRules      $rules Tracking eligibility service.
	 * @param RevisionSerializer $serializer Versioned snapshot codec.
	 * @param RevisionRepository $repository Revision persistence service.
	 * @param LiveOptions        $live Live option reader or current state.
	 */
	public function __construct( private TrackingRules $rules, private RevisionSerializer $serializer, private RevisionRepository $repository, private LiveOptions $live ) {
	}

	/**
	 * Register this component with WordPress hooks.
	 *
	 * @return void Nothing.
	 */
	public function register(): void {
		add_action( 'added_option', array( $this, 'added' ), 10, 2 );
		add_action( 'updated_option', array( $this, 'updated' ), 10, 3 );
		add_action( 'delete_option', array( $this, 'before_delete' ), PHP_INT_MAX, 1 );
		add_action( 'deleted_option', array( $this, 'deleted' ), 10, 1 );
	}

	/**
	 * Remove this component from WordPress hooks.
	 *
	 * @return void Nothing.
	 */
	public function unregister(): void {
		foreach ( array(
			'added_option'   => 'added',
			'updated_option' => 'updated',
			'delete_option'  => 'before_delete',
			'deleted_option' => 'deleted',
		) as $hook => $method ) {
			remove_action( $hook, array( $this, $method ), 'delete_option' === $hook ? PHP_INT_MAX : 10 );
		}
	}

	/**
	 * Mark this site and option as undergoing an explicitly audited restore.
	 *
	 * @param string $name Exact option name.
	 *
	 * @return void Nothing.
	 */
	public function begin_restore( string $name ): void {
		$this->restoring[ get_current_blog_id() . ':' . $name ] = true;
	}

	/**
	 * Clear request-local restore context.
	 *
	 * @param string $name Exact option name.
	 *
	 * @return void Nothing.
	 */
	public function end_restore( string $name ): void {
		unset( $this->restoring[ get_current_blog_id() . ':' . $name ] );
	}

	/**
	 * Check eligibility while avoiding duplicate restore audit events.
	 *
	 * @param string $name Exact option name.
	 *
	 * @return bool Operation result.
	 */
	private function should_track( string $name ): bool {
		return $this->enabled && ! isset( $this->restoring[ get_current_blog_id() . ':' . $name ] ) && $this->rules->tracked( $name );
	}

	/**
	 * Record a successful option creation.
	 *
	 * @param string $name Exact option name.
	 * @param mixed  $value Value or field data.
	 *
	 * @return void Nothing.
	 */
	public function added( string $name, $value ): void {
		if ( ! $this->should_track( $name ) ) {
			return;
		}

		$this->record( $name, 'created', $this->serializer->capture( $name, false ), $this->serializer->capture( $name, true, $value ) );
	}

	/**
	 * Record a successful changed-value update.
	 *
	 * @param string $name Exact option name.
	 * @param mixed  $old Previous captured value or state.
	 * @param mixed  $new_value New value supplied by WordPress.
	 *
	 * @return void Nothing.
	 */
	public function updated( string $name, $old, $new_value ): void {
		if ( ! $this->should_track( $name ) || $old === $new_value ) {
			return;
		}

		$this->record( $name, 'updated', $this->serializer->capture( $name, true, $old ), $this->serializer->capture( $name, true, $new_value ) );
	}

	/**
	 * Capture the prior database state before WordPress deletes an option.
	 *
	 * @param string $name Exact option name.
	 *
	 * @return void Nothing.
	 */
	public function before_delete( string $name ): void {
		if ( ! $this->should_track( $name ) ) {
			return;
		}

		$live = $this->live->read( $name );
		// Replace stale pending state from a prior failed attempt. A successful nested
		// deletion removes the sole live row, so the outer delete cannot succeed again.
		if ( ! is_wp_error( $live ) ) {
			$this->deleting[ get_current_blog_id() . ':' . $name ] = $live['state'];
		}
	}

	/**
	 * Persist deletion only after the Options API confirms success.
	 *
	 * @param string $name Exact option name.
	 *
	 * @return void Nothing.
	 */
	public function deleted( string $name ): void {
		if ( ! isset( $this->deleting[ get_current_blog_id() . ':' . $name ] ) ) {
			return;
		}

		$old = $this->deleting[ get_current_blog_id() . ':' . $name ];
		unset( $this->deleting[ get_current_blog_id() . ':' . $name ] );
		$this->record( $name, 'deleted', $old, $this->serializer->capture( $name, false ) );
	}

	/**
	 * Attach a live-state fingerprint and persist the captured event.
	 *
	 * @param string $name Exact option name.
	 * @param string $event Supported event type.
	 * @param array  $old Previous captured value or state.
	 * @param array  $new_value New value supplied by WordPress.
	 *
	 * @return void Nothing.
	 */
	private function record( string $name, string $event, array $old, array $new_value ): void {
		// Nested option callbacks may already have changed the live database again.
		// Bind complete snapshots to their captured event value, not that later state.
		$fingerprint = '';
		if ( $new_value['restorable'] ) {
			$fingerprint = $this->live->target_fingerprint( $name, $new_value );
		} else {
			$live        = $this->live->read( $name );
			$fingerprint = is_wp_error( $live ) ? '' : $live['fingerprint'];
		}
		$this->repository->insert(
			$name,
			$event,
			$old,
			$new_value,
			0,
			array(
				'live_fingerprint' => $fingerprint,
				'complete'         => $new_value['complete'],
				'redacted'         => $new_value['redacted'],
			)
		);
	}
}
