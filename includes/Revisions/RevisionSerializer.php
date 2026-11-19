<?php
/**
 * Versioned, type-preserving snapshots with structural limits.
 *
 * @package DevFixture\OptionRevisions
 */

// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode, WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Binary-safe data encoding only; payloads are never executed.


namespace DevFixture\OptionRevisions\Revisions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


use DevFixture\OptionRevisions\Security\SensitiveDataPolicy;

/** Versioned, type-preserving snapshots with structural limits. */
final class RevisionSerializer {
	/**
	 * Receive the services required by this component.
	 *
	 * @param SensitiveDataPolicy $policy Sensitive-key policy.
	 */
	public function __construct( private SensitiveDataPolicy $policy ) {
	}

	/**
	 * Capture a bounded snapshot or an explicitly incomplete state.
	 *
	 * @param string $name Exact option name.
	 * @param bool   $exists Whether the option exists independently of its value.
	 * @param mixed  $value Value or field data.
	 *
	 * @return array Operation result.
	 */
	public function capture( string $name, bool $exists, $value = null ): array {
		$state = array(
			'version'    => 1,
			'exists'     => $exists,
			'type'       => $exists ? gettype( $value ) : 'absent',
			'complete'   => true,
			'redacted'   => false,
			'restorable' => true,
			'reason'     => '',
			'payload'    => null,
		);
		if ( ! $exists ) {
			return $state;
		}

		$nodes = 0;
		try {
			$state['payload'] = $this->encode( $value, $name, $state, $nodes, 0 );
		} catch ( \OverflowException $e ) {
			$state['complete']   = false;
			$state['restorable'] = false;
			$state['reason']     = 'limit';
			$state['payload']    = null;
		}

			return $state;
	}

	/**
	 * Build typed nodes within the shared depth and item limits.
	 *
	 * @param mixed  $value Value or field data.
	 * @param string $key Field or setting identifier.
	 * @param array  $state Versioned snapshot envelope.
	 * @param int    $nodes Number of visited nodes.
	 * @param int    $depth Current recursion depth.
	 *
	 * @return array Operation result.
	 * @throws \OverflowException When the snapshot cannot be represented safely.
	 */
	private function encode( $value, string $key, array &$state, int &$nodes, int $depth ): array {
		if ( ++$nodes > 5000 || $depth > 32 ) {
			throw new \OverflowException();
		}

		if ( $this->policy->sensitive( $key ) ) {
			$state['redacted']   = true;
			$state['restorable'] = false;
			$state['reason']     = 'redacted';
			return array( 't' => 'redacted' );
		}

		if ( is_array( $value ) ) {
			$entries = array();
			foreach ( $value as $k => $v ) {
				$entries[] = array(
					'k'  => base64_encode( (string) $k ),
					'kt' => is_int( $k ) ? 'integer' : 'string',
					'v'  => $this->encode( $v, (string) $k, $state, $nodes, $depth + 1 ),
				);
			}

			return array(
				't' => 'array',
				'v' => $entries,
			);
		}

		if ( $value instanceof \stdClass || $value instanceof \__PHP_Incomplete_Class ) {
			$properties = (array) $value;
			$class_name = $properties['__PHP_Incomplete_Class_Name'] ?? 'stdClass';
			if ( 'stdClass' === $class_name ) {
				unset( $properties['__PHP_Incomplete_Class_Name'] );
				$state['complete']   = false;
				$state['restorable'] = false;
				$state['reason']     = 'unsupported';
				$node                = $this->encode( $properties, $key, $state, $nodes, $depth + 1 );
				$node['t']           = 'object';
				return $node;
			}
		}
		if ( is_object( $value ) || is_resource( $value ) ) {
			// Never invoke object methods, serializers, magic accessors, or constructors.
			$state['complete']   = false;
			$state['restorable'] = false;
			$state['reason']     = 'unsupported';
			return array( 't' => 'unsupported' );
		}

		if ( is_string( $value ) ) {
			return array(
				't' => 'string',
				'v' => base64_encode( $value ),
			);
		}

		if ( is_float( $value ) ) {
			return array(
				't' => 'double',
				'v' => bin2hex( pack( 'E', $value ) ),
			);
		}

		return array(
			't' => gettype( $value ),
			'v' => $value,
		);
	}

	/**
	 * Encode a versioned snapshot as JSON with binary-safe payloads.
	 *
	 * @param array $state Versioned snapshot envelope.
	 *
	 * @return string Operation result.
	 */
	public function pack( array $state ): string {
		return (string) wp_json_encode( $state, JSON_UNESCAPED_SLASHES );
	}

	/**
	 * Decode and validate the versioned snapshot envelope.
	 *
	 * @param string $data Encoded snapshot data.
	 *
	 * @return array Operation result.
	 * @throws \UnexpectedValueException When the snapshot cannot be represented safely.
	 */
	public function unpack( string $data ): array {
		$state = json_decode( $data, true, 128 );
		if ( ! is_array( $state ) || 1 !== ( $state['version'] ?? null ) || ! is_bool( $state['exists'] ?? null ) ) {
			throw new \UnexpectedValueException( 'Invalid snapshot.' );
		}

		return $state;
	}

	/**
	 * Recover a value only from a complete restorable snapshot.
	 *
	 * @param array $state Versioned snapshot envelope.
	 *
	 * @return mixed Operation result.
	 * @throws \UnexpectedValueException When the snapshot cannot be represented safely.
	 */
	public function value( array $state ) {
		if ( empty( $state['complete'] ) || empty( $state['restorable'] ) || ! empty( $state['redacted'] ) ) {
			throw new \UnexpectedValueException( 'Incomplete snapshot.' );
		}

		return $state['exists'] ? $this->decode( $state['payload'] ) : null;
	}

	/**
	 * Reconstruct supported primitive values and ordered arrays.
	 *
	 * @param array $node Safe typed payload node.
	 *
	 * @return mixed Operation result.
	 * @throws \UnexpectedValueException When the snapshot cannot be represented safely.
	 */
	private function decode( array $node ) {
		switch ( $node['t'] ) {
			case 'array':
				$out = array();
				foreach ( $node['v'] as $item ) {
					$key = base64_decode( $item['k'], true );
					if ( false === $key ) {
						throw new \UnexpectedValueException();
					}
					$out[ 'integer' === $item['kt'] ? (int) $key : $key ] = $this->decode( $item['v'] );
				}

				return $out;
			case 'string':
				$v = base64_decode( $node['v'], true );
				if ( false === $v ) {
					throw new \UnexpectedValueException();
				}
				return $v;
			case 'double':
				if ( ! preg_match( '/^[a-f0-9]{16}$/', $node['v'] ) ) {
					throw new \UnexpectedValueException();
				}
				return unpack( 'Evalue', hex2bin( $node['v'] ) )['value'];
			case 'integer':
				return (int) $node['v'];
			case 'boolean':
				return (bool) $node['v'];
			case 'NULL':
				return null;
		}

		throw new \UnexpectedValueException( 'Unsupported snapshot.' );
	}

	/**
	 * Decode database bytes without allowing object instantiation.
	 *
	 * @param string $name Exact option name.
	 * @param string $raw Database-origin bytes only.
	 *
	 * @return array Operation result.
	 */
	public function from_database( string $name, string $raw ): array {
		if ( is_serialized( $raw ) ) {
			// Only database-origin data reaches this call. Classes are always disabled.
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize,WordPress.PHP.NoSilencedErrors.Discouraged -- Classes disabled; malformed serialized values become non-restorable.
			$value = @unserialize(
				$raw,
				array(
					'allowed_classes' => false,
					'max_depth'       => 33,
				)
			); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize,WordPress.PHP.NoSilencedErrors.Discouraged
			if ( false === $value && 'b:0;' !== $raw ) {
				return $this->unavailable( 'unsupported' );
			}

			return $this->capture( $name, true, $value );
		}

		return $this->capture( $name, true, $raw );
	}

	/**
	 * Represent an existing value whose payload was not captured.
	 *
	 * @param string $reason Non-restorable reason code.
	 *
	 * @return array Operation result.
	 */
	public function unavailable( string $reason ): array {
		return array(
			'version'    => 1,
			'exists'     => true,
			'type'       => 'unknown',
			'complete'   => false,
			'redacted'   => false,
			'restorable' => false,
			'reason'     => $reason,
			'payload'    => null,
		);
	}

	/**
	 * Reapply the current sensitive-key policy before presentation.
	 *
	 * @param string $name Exact option name.
	 * @param array  $state Versioned snapshot envelope.
	 *
	 * @return array Operation result.
	 */
	public function display_state( string $name, array $state ): array {
		if ( $this->policy->sensitive( $name ) ) {
			return $this->capture( $name, $state['exists'], '[redacted]' );
		}

		$walk             = function ( $node ) use ( &$walk, &$state ) {
			if ( ! is_array( $node ) ) {
				return $node;
			}

			if ( in_array( $node['t'] ?? '', array( 'array', 'object' ), true ) ) {
				foreach ( $node['v'] as &$entry ) {
					if ( $this->policy->sensitive( (string) base64_decode( $entry['k'], true ) ) ) {
						$entry['v']          = array( 't' => 'redacted' );
						$state['redacted']   = true;
						$state['restorable'] = false;
						$state['reason']     = 'redacted';
					} else {
						$entry['v'] = $walk( $entry['v'] );
					}
				}
			}

			return $node;
		};
		$state['payload'] = $walk( $state['payload'] );
		return $state;
	}

	/**
	 * Explain why a captured state cannot be restored.
	 *
	 * @param array $state Versioned snapshot envelope.
	 *
	 * @return string Operation result.
	 */
	public function reason( array $state ): string {
		return match ( $state['reason'] ?? '' ) {
			'redacted' => __( 'Sensitive fields were redacted. This state cannot be restored.', 'devfixture-option-revisions' ),
			'limit' => __( 'The size, depth, or item limit was exceeded. This state cannot be restored.', 'devfixture-option-revisions' ),
			'unsupported' => __( 'This state contains unsupported or invalid data and cannot be restored.', 'devfixture-option-revisions' ),
			default => '',
		};
	}
}
