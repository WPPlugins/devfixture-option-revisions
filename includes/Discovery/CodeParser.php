<?php
/**
 * Read literal option names without executing third-party PHP.
 *
 * @package DevFixture\OptionRevisions
 */

namespace DevFixture\OptionRevisions\Discovery;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Conservative token-based discovery; computed names are observed at runtime. */
final class CodeParser {
	/**
	 * Extract standalone Options API calls with a complete literal argument.
	 *
	 * @param string $code PHP source.
	 * @return array Unique candidate names.
	 */
	public static function names( string $code ): array {
		$tokens = array_values( array_filter( token_get_all( $code ), static fn( $token ) => ! is_array( $token ) || ! in_array( $token[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) );
		$names  = array();
		foreach ( $tokens as $index => $token ) {
			if ( ! is_array( $token ) || ! in_array( $token[0], array( T_STRING, T_NAME_FULLY_QUALIFIED ), true ) ) {
				continue;
			}
			$function = strtolower( ltrim( $token[1], '\\' ) );
			if ( ! in_array( $function, array( 'get_option', 'add_option', 'update_option', 'register_setting' ), true ) || '(' !== ( $tokens[ $index + 1 ] ?? null ) ) {
				continue;
			}
			$previous = $tokens[ $index - 1 ] ?? null;
			if ( is_array( $previous ) && in_array( $previous[0], array( T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW, T_AMPERSAND_NOT_FOLLOWED_BY_VAR_OR_VARARG ), true ) ) {
				continue;
			}
			$argument = $index + 2;
			if ( 'register_setting' === $function ) {
				// Only accept a simple literal group followed by a literal option name.
				if ( ! is_array( $tokens[ $argument ] ?? null ) || T_CONSTANT_ENCAPSED_STRING !== $tokens[ $argument ][0] || ',' !== ( $tokens[ $argument + 1 ] ?? null ) ) {
					continue;
				}
				$argument += 2;
			}
			$literal = $tokens[ $argument ] ?? null;
			if ( ! is_array( $literal ) || T_CONSTANT_ENCAPSED_STRING !== $literal[0] || ! in_array( $tokens[ $argument + 1 ] ?? null, array( ',', ')' ), true ) ) {
				continue;
			}
			$value          = substr( $literal[1], 1, -1 );
			$name           = "'" === $literal[1][0] ? preg_replace_callback( '/\\\\([\\\\\'])/', static fn( $part ) => $part[1], $value ) : stripcslashes( $value );
			$names[ $name ] = true;
		}
		return array_map( 'strval', array_keys( $names ) );
	}
}
