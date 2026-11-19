<?php
/**
 * Bounded field-level comparisons of safe typed nodes.
 *
 * @package DevFixture\OptionRevisions
 */

// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode, WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Binary-safe data encoding only; payloads are never executed.


namespace DevFixture\OptionRevisions\Revisions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


/** Bounded field-level comparisons of safe typed nodes. */
final class DiffService {
	/**
	 * Component state.
	 *
	 * @var array
	 */
	private array $changes = array();
	/**
	 * Component state.
	 *
	 * @var bool
	 */
	private bool $truncated = false;
	/**
	 * Compute bounded typed field differences between captured states.
	 *
	 * @param array $old Previous captured value or state.
	 * @param array $next_state New captured state.
	 *
	 * @return array Operation result.
	 */
	public function compare( array $old, array $next_state ): array {
		$this->changes   = array();
		$this->truncated = false;
		if ( $old['exists'] !== $next_state['exists'] ) {
			$this->add( '$', $old['exists'] ? 'removed' : 'added', $old['exists'] ? $old['payload'] : array( 't' => 'absent' ), $next_state['exists'] ? $next_state['payload'] : array( 't' => 'absent' ) );
		} elseif ( $old['exists'] ) {
			$this->walk( '$', $old['payload'], $next_state['payload'] );
		}

			return array(
				'changes'    => $this->changes,
				'truncated'  => $this->truncated,
				'incomplete' => ! $old['complete'] || ! $next_state['complete'] || $old['redacted'] || $next_state['redacted'],
			);
	}

	/**
	 * Append one field difference within the output limit.
	 *
	 * @param string $path Typed field path.
	 * @param string $kind Operation or difference category.
	 * @param mixed  $old Previous captured value or state.
	 * @param mixed  $next_state New captured state.
	 *
	 * @return void Nothing.
	 */
	private function add( string $path, string $kind, $old, $next_state ): void {
		if ( count( $this->changes ) >= 200 ) {
			$this->truncated = true;
			return;
		}

		$this->changes[] = array(
			'path' => $path,
			'kind' => $kind,
			'old'  => $this->text( $old ),
			'new'  => $this->text( $next_state ),
		);
	}

	/**
	 * Recursively compare ordered typed collections.
	 *
	 * @param string $path Typed field path.
	 * @param mixed  $old Previous captured value or state.
	 * @param mixed  $next_state New captured state.
	 *
	 * @return void Nothing.
	 */
	private function walk( string $path, $old, $next_state ): void {
		if ( $old === $next_state ) {
			return;
		}

		if ( count( $this->changes ) >= 200 ) {
			$this->truncated = true;
			return;
		}

		if ( in_array( $old['t'] ?? '', array( 'array', 'object' ), true ) && ( $old['t'] ?? '' ) === ( $next_state['t'] ?? '' ) ) {
			$a = array();
			$b = array();
			foreach ( $old['v'] as $e ) {
				$a[ $e['kt'] . ':' . $e['k'] ] = $e;
			}

			foreach ( $next_state['v'] as $e ) {
				$b[ $e['kt'] . ':' . $e['k'] ] = $e;
			}

			if ( array_keys( $a ) !== array_keys( $b ) && ! array_diff_key( $a, $b ) && ! array_diff_key( $b, $a ) ) {
				$this->add( $path, 'order', array( 't' => 'order' ), array( 't' => 'order' ) );
			}

			foreach ( $a as $key => $e ) {
				$p = $path . '[' . wp_json_encode( base64_decode( $e['k'] ) ) . ']';
				if ( ! isset( $b[ $key ] ) ) {
					$this->add( $p, 'removed', $e['v'], array( 't' => 'absent' ) );
				} else {
					$this->walk( $p, $e['v'], $b[ $key ]['v'] );
				}
			}

			foreach ( array_diff_key( $b, $a ) as $e ) {
				$this->add( $path . '[' . wp_json_encode( base64_decode( $e['k'] ) ) . ']', 'added', array( 't' => 'absent' ), $e['v'] );
			}

			return;
		}

		$this->add( $path, 'modified', $old, $next_state );
	}

	/**
	 * Format a safe node for a bounded textual preview.
	 *
	 * @param mixed $node Safe typed payload node.
	 * @param int   $depth Current recursion depth.
	 *
	 * @return string Operation result.
	 */
	public function text( $node, int $depth = 0 ): string {
		if ( ! is_array( $node ) ) {
			return __( 'Not captured', 'devfixture-option-revisions' );
		}

		if ( $depth > 5 ) {
			return '…';
		}

		$result = match ( $node['t'] ) {
			'absent' => __( 'Does not exist', 'devfixture-option-revisions' ),
			'redacted' => __( '[Redacted]', 'devfixture-option-revisions' ),
			'unsupported' => __( '[Unsupported value]', 'devfixture-option-revisions' ),
			'order' => __( 'Array key order changed', 'devfixture-option-revisions' ),
			'string' => (string) wp_json_encode( base64_decode( $node['v'] ), JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
			'boolean' => $node['v'] ? 'true' : 'false',
			'NULL' => 'null',
			'integer' => (string) $node['v'],
			'double' => (string) unpack( 'Ev', hex2bin( $node['v'] ) )['v'] . ' (float)',
			'array', 'object' => $this->array_text( $node['v'], $depth ),
			default => __( '[Unsupported value]', 'devfixture-option-revisions' ),
		};
		return strlen( $result ) > 2048 ? substr( $result, 0, 2048 ) . '…' : $result;
	}

	/**
	 * Format a bounded subset of collection entries.
	 *
	 * @param array $entries Ordered typed collection entries.
	 * @param int   $depth Current recursion depth.
	 *
	 * @return string Operation result.
	 */
	private function array_text( array $entries, int $depth ): string {
		$lines = array();
		foreach ( array_slice( $entries, 0, 15 ) as $e ) {
			$lines[] = wp_json_encode( base64_decode( $e['k'] ) ) . ': ' . $this->text( $e['v'], $depth + 1 );
		}

		if ( count( $entries ) > 15 ) {
			$lines[] = '…';
		}

		return "{\n" . implode( ",\n", $lines ) . "\n}";
	}
}
