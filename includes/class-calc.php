<?php
/**
 * Calculation fields. A small expression parser for + - * / ( ) numbers and {field} references; nothing is
 * ever passed to eval. The server recalculates on every submission, so the browser's figure is only a preview.
 *
 * @package WeaxenForms
 */

namespace WeaxenForms;

defined( 'ABSPATH' ) || exit;

/**
 * Class Calc
 */
final class Calc {

	const MAX_LENGTH = 300;

	/**
	 * Whether a formula is well formed (every {name} is allowed to be missing at this point).
	 *
	 * @param string $formula Formula.
	 * @return bool
	 */
	public static function valid( string $formula ): bool {
		return null !== self::run( $formula, static function () {
			return 0.0;
		} );
	}

	/**
	 * Names a formula refers to.
	 *
	 * @param string $formula Formula.
	 * @return string[]
	 */
	public static function refs( string $formula ): array {
		preg_match_all( '/\{([a-z0-9_]+)\}/', $formula, $m );

		return array_values( array_unique( $m[1] ) );
	}

	/**
	 * Keep only characters a formula can use.
	 *
	 * @param string $s Text.
	 * @return string
	 */
	public static function clean( string $s ): string {
		return substr( (string) preg_replace( '/[^0-9a-z_{}+\-*\/().\s]/', '', strtolower( $s ) ), 0, self::MAX_LENGTH );
	}

	/**
	 * A figure from an answer: numbers as they are, a list as the sum of its numeric entries, anything else zero.
	 *
	 * @param mixed $v Answer.
	 * @return float
	 */
	public static function number( $v ): float {
		if ( is_array( $v ) ) {
			return array_sum( array_map( array( __CLASS__, 'number' ), $v ) );
		}

		$v = trim( (string) $v );

		return is_numeric( $v ) ? (float) $v : 0.0;
	}

	/**
	 * Work out a formula.
	 *
	 * @param string              $formula  Formula.
	 * @param array<string,mixed> $vals     Name => answer.
	 * @param int                 $decimals Decimal places.
	 * @return string Number as text; "0" when the formula is empty, broken, or divides by zero.
	 */
	public static function evaluate( string $formula, array $vals, int $decimals = 2 ): string {
		$r = self::run(
			$formula,
			static function ( string $name ) use ( $vals ): float {
				return self::number( $vals[ $name ] ?? 0 );
			}
		);

		if ( null === $r || is_nan( $r ) || is_infinite( $r ) ) {
			$r = 0.0;
		}

		$decimals = max( 0, min( 4, $decimals ) );

		return number_format( round( $r, $decimals ), $decimals, '.', '' );
	}

	/**
	 * Parse and compute. Recursive descent: expression = term (+|- term)*, term = factor (*|/ factor)*,
	 * factor = number | {name} | ( expression ) | -factor | +factor.
	 *
	 * @param string   $formula Formula.
	 * @param callable $lookup  Name => float.
	 * @return float|null Null when the formula is broken.
	 */
	private static function run( string $formula, callable $lookup ): ?float {
		$formula = self::clean( $formula );
		$token   = '\s*(\d+\.?\d*|\.\d+|\{[a-z0-9_]+\}|[-+*\/()])';

		if ( '' === trim( $formula ) || ! preg_match_all( '/' . $token . '/', $formula, $m ) || '' !== trim( (string) preg_replace( '/' . $token . '/', '', $formula ) ) ) {
			return null;
		}

		$p = new self();
		$p->t      = $m[1];
		$p->lookup = $lookup;
		$v         = $p->expr();

		return $p->fail || $p->pos !== count( $p->t ) ? null : $v;
	}

	/**
	 * Tokens.
	 *
	 * @var string[]
	 */
	private $t = array();

	/**
	 * Position.
	 *
	 * @var int
	 */
	private $pos = 0;

	/**
	 * Broken flag.
	 *
	 * @var bool
	 */
	private $fail = false;

	/**
	 * Name lookup.
	 *
	 * @var callable
	 */
	private $lookup;

	/**
	 * Sum and difference.
	 *
	 * @return float
	 */
	private function expr(): float {
		$v = $this->term();

		while ( isset( $this->t[ $this->pos ] ) && in_array( $this->t[ $this->pos ], array( '+', '-' ), true ) ) {
			$op = $this->t[ $this->pos++ ];
			$r  = $this->term();
			$v  = '+' === $op ? $v + $r : $v - $r;
		}

		return $v;
	}

	/**
	 * Product and quotient. Dividing by zero gives zero rather than an error.
	 *
	 * @return float
	 */
	private function term(): float {
		$v = $this->factor();

		while ( isset( $this->t[ $this->pos ] ) && in_array( $this->t[ $this->pos ], array( '*', '/' ), true ) ) {
			$op = $this->t[ $this->pos++ ];
			$r  = $this->factor();
			$v  = '*' === $op ? $v * $r : ( 0.0 === $r ? 0.0 : $v / $r );
		}

		return $v;
	}

	/**
	 * A number, a field, a bracket, or a sign.
	 *
	 * @return float
	 */
	private function factor(): float {
		if ( ! isset( $this->t[ $this->pos ] ) ) {
			$this->fail = true;

			return 0.0;
		}

		$tok = $this->t[ $this->pos++ ];

		if ( '-' === $tok ) {
			return -$this->factor();
		}

		if ( '+' === $tok ) {
			return $this->factor();
		}

		if ( '(' === $tok ) {
			$v = $this->expr();

			if ( ! isset( $this->t[ $this->pos ] ) || ')' !== $this->t[ $this->pos ] ) {
				$this->fail = true;

				return 0.0;
			}

			++$this->pos;

			return $v;
		}

		if ( '{' === $tok[0] ) {
			return (float) call_user_func( $this->lookup, substr( $tok, 1, -1 ) );
		}

		if ( is_numeric( $tok ) ) {
			return (float) $tok;
		}

		$this->fail = true;

		return 0.0;
	}
}
