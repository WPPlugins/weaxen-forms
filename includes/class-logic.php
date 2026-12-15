<?php
/**
 * Conditional logic: a field can be shown only when other answers match. The server decides again on every
 * submission, so a hidden field is never validated or stored, whatever the browser did.
 *
 * @package WeaxenForms
 */

namespace WeaxenForms;

defined( 'ABSPATH' ) || exit;

/**
 * Class Logic
 */
final class Logic {

	const MAX_RULES = 6;

	/**
	 * Operators: key => label.
	 *
	 * @return array<string,string>
	 */
	public static function ops(): array {
		return array(
			'is'       => __( 'is', 'weaxen-forms' ),
			'not'      => __( 'is not', 'weaxen-forms' ),
			'contains' => __( 'contains', 'weaxen-forms' ),
			'filled'   => __( 'is filled in', 'weaxen-forms' ),
			'empty'    => __( 'is empty', 'weaxen-forms' ),
			'gt'       => __( 'is greater than', 'weaxen-forms' ),
			'lt'       => __( 'is less than', 'weaxen-forms' ),
		);
	}

	/**
	 * Clean the logic of one field from the builder. Rules may only point at fields that come before it.
	 *
	 * @param mixed    $raw       Raw logic.
	 * @param string[] $earlier   Names of the answerable fields above this one.
	 * @return array<string,mixed> Empty when there is nothing to apply.
	 */
	public static function clean( $raw, array $earlier ): array {
		if ( ! is_array( $raw ) || empty( $raw['rules'] ) || ! is_array( $raw['rules'] ) ) {
			return array();
		}

		$ops   = self::ops();
		$rules = array();

		foreach ( $raw['rules'] as $r ) {
			if ( ! is_array( $r ) ) {
				continue;
			}

			$field = Fields::slug( (string) ( $r['field'] ?? '' ) );
			$op    = (string) ( $r['op'] ?? '' );

			if ( ! in_array( $field, $earlier, true ) || ! isset( $ops[ $op ] ) ) {
				continue;
			}

			$rules[] = array(
				'field' => $field,
				'op'    => $op,
				'value' => in_array( $op, array( 'filled', 'empty' ), true ) ? '' : substr( sanitize_text_field( (string) ( $r['value'] ?? '' ) ), 0, 200 ),
			);

			if ( count( $rules ) >= self::MAX_RULES ) {
				break;
			}
		}

		return $rules ? array( 'match' => 'any' === ( $raw['match'] ?? '' ) ? 'any' : 'all', 'rules' => $rules ) : array();
	}

	/**
	 * Whether a field is shown, given the answers so far (a hidden field's answer counts as empty).
	 *
	 * @param array<string,mixed> $f    Field.
	 * @param array<string,mixed> $vals Name => cleaned value (string or list).
	 * @return bool
	 */
	public static function visible( array $f, array $vals ): bool {
		$logic = $f['logic'] ?? array();

		if ( empty( $logic['rules'] ) ) {
			return true;
		}

		$any = 'any' === ( $logic['match'] ?? 'all' );

		foreach ( $logic['rules'] as $r ) {
			$hit = self::test( $vals[ $r['field'] ] ?? '', (string) $r['op'], (string) $r['value'] );

			if ( $any && $hit ) {
				return true;
			}

			if ( ! $any && ! $hit ) {
				return false;
			}
		}

		return ! $any;
	}

	/**
	 * One rule.
	 *
	 * @param mixed  $have  The answer.
	 * @param string $op    Operator.
	 * @param string $want  Rule value.
	 * @return bool
	 */
	private static function test( $have, string $op, string $want ): bool {
		$list   = is_array( $have ) ? array_map( 'strval', $have ) : array( (string) $have );
		$filled = (bool) array_filter( $list, 'strlen' );

		switch ( $op ) {
			case 'filled':
				return $filled;
			case 'empty':
				return ! $filled;
			case 'is':
				return in_array( $want, $list, true );
			case 'not':
				return ! in_array( $want, $list, true );
			case 'contains':
				foreach ( $list as $v ) {
					if ( '' !== $want && false !== stripos( $v, $want ) ) {
						return true;
					}
				}

				return false;
			case 'gt':
			case 'lt':
				$v = $list[0];

				if ( ! is_numeric( $v ) || ! is_numeric( $want ) ) {
					return false;
				}

				return 'gt' === $op ? (float) $v > (float) $want : (float) $v < (float) $want;
		}

		return false;
	}
}
