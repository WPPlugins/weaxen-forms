<?php
/**
 * Field types: what each is, how a builder definition is cleaned, how a visitor's answer is checked, and how
 * the field is drawn. Adding a type means adding it to types() and handling it in validate() and render().
 *
 * @package WeaxenForms
 */

namespace WeaxenForms;

defined( 'ABSPATH' ) || exit;

/**
 * Class Fields
 */
final class Fields {

	const MAX_OPTIONS = 50;

	/**
	 * Types: key => label, group, whether it collects an answer, whether it has options.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function types(): array {
		return array(
			'name'      => array( 'label' => __( 'Name', 'weaxen-forms' ), 'group' => 'input', 'input' => true, 'options' => false ),
			'text'      => array( 'label' => __( 'Short text', 'weaxen-forms' ), 'group' => 'input', 'input' => true, 'options' => false ),
			'email'     => array( 'label' => __( 'Email', 'weaxen-forms' ), 'group' => 'input', 'input' => true, 'options' => false ),
			'tel'       => array( 'label' => __( 'Phone', 'weaxen-forms' ), 'group' => 'input', 'input' => true, 'options' => false ),
			'number'    => array( 'label' => __( 'Number', 'weaxen-forms' ), 'group' => 'input', 'input' => true, 'options' => false ),
			'textarea'  => array( 'label' => __( 'Long text', 'weaxen-forms' ), 'group' => 'input', 'input' => true, 'options' => false ),
			'date'      => array( 'label' => __( 'Date', 'weaxen-forms' ), 'group' => 'input', 'input' => true, 'options' => false ),
			'select'    => array( 'label' => __( 'Dropdown', 'weaxen-forms' ), 'group' => 'choice', 'input' => true, 'options' => true ),
			'radio'     => array( 'label' => __( 'Choose one', 'weaxen-forms' ), 'group' => 'choice', 'input' => true, 'options' => true ),
			'checkbox'  => array( 'label' => __( 'Choose many', 'weaxen-forms' ), 'group' => 'choice', 'input' => true, 'options' => true ),
			'consent'   => array( 'label' => __( 'Consent box', 'weaxen-forms' ), 'group' => 'choice', 'input' => true, 'options' => false ),
			'file'      => array( 'label' => __( 'File upload', 'weaxen-forms' ), 'group' => 'other', 'input' => true, 'options' => false ),
			'calc'      => array( 'label' => __( 'Calculation', 'weaxen-forms' ), 'group' => 'other', 'input' => true, 'options' => false ),
			'hidden'    => array( 'label' => __( 'Hidden value', 'weaxen-forms' ), 'group' => 'other', 'input' => true, 'options' => false ),
			'step'      => array( 'label' => __( 'Step break', 'weaxen-forms' ), 'group' => 'layout', 'input' => false, 'options' => false ),
			'heading'   => array( 'label' => __( 'Heading', 'weaxen-forms' ), 'group' => 'layout', 'input' => false, 'options' => false ),
			'paragraph' => array( 'label' => __( 'Paragraph', 'weaxen-forms' ), 'group' => 'layout', 'input' => false, 'options' => false ),
			'divider'   => array( 'label' => __( 'Divider', 'weaxen-forms' ), 'group' => 'layout', 'input' => false, 'options' => false ),
		);
	}

	/**
	 * Whether a type collects an answer.
	 *
	 * @param string $type Type.
	 * @return bool
	 */
	public static function collects( string $type ): bool {
		$t = self::types();

		return isset( $t[ $type ] ) && ! empty( $t[ $type ]['input'] );
	}

	/**
	 * A field name from a label.
	 *
	 * @param string $s Text.
	 * @return string
	 */
	public static function slug( string $s ): string {
		$s = strtolower( remove_accents( $s ) );
		$s = trim( (string) preg_replace( '/[^a-z0-9]+/', '_', $s ), '_' );

		return substr( $s, 0, 40 );
	}

	/**
	 * Clean one field from the builder.
	 *
	 * @param array<string,mixed> $raw  Raw field.
	 * @param string[]            $used Names already taken (updated).
	 * @return array<string,mixed>|null Null when the type is unknown.
	 */
	public static function clean( array $raw, array &$used ): ?array {
		$types = self::types();
		$type  = sanitize_key( (string) ( $raw['type'] ?? '' ) );

		if ( ! isset( $types[ $type ] ) ) {
			return null;
		}

		$f = array(
			'id'    => substr( preg_replace( '/[^a-z0-9_]/', '', strtolower( (string) ( $raw['id'] ?? '' ) ) ), 0, 20 ),
			'type'  => $type,
			'label' => substr( sanitize_text_field( (string) ( $raw['label'] ?? '' ) ), 0, 300 ),
		);

		if ( '' === $f['id'] ) {
			$f['id'] = 'f' . substr( md5( uniqid( '', true ) ), 0, 8 );
		}

		if ( $types[ $type ]['input'] ) {
			$name = self::slug( (string) ( $raw['name'] ?? '' ) );
			$name = '' === $name ? self::slug( $f['label'] ) : $name;
			$name = '' === $name ? $type : $name;
			$base = $name;
			$n    = 2;

			while ( in_array( $name, $used, true ) || 0 === strpos( $name, 'wxfo' ) ) {
				$name = substr( $base, 0, 36 ) . '_' . $n;
				++$n;
			}

			$used[]       = $name;
			$f['name']    = $name;
			$f['required'] = empty( $raw['required'] ) ? 0 : 1;
		}

		$width      = (int) ( $raw['width'] ?? 100 );
		$f['width'] = in_array( $width, array( 100, 50, 33 ), true ) ? $width : 100;

		switch ( $type ) {
			case 'text':
			case 'email':
			case 'tel':
			case 'number':
			case 'textarea':
			case 'date':
				$f['placeholder'] = substr( sanitize_text_field( (string) ( $raw['placeholder'] ?? '' ) ), 0, 200 );
				$f['help']        = substr( sanitize_text_field( (string) ( $raw['help'] ?? '' ) ), 0, 300 );

				if ( 'tel' === $type ) {
					$f['country'] = Countries::clean( $raw['country'] ?? '' );
				}

				if ( 'date' === $type ) {
					$fmt          = (string) ( $raw['format'] ?? '' );
					$f['format']  = array_key_exists( $fmt, self::date_formats() ) ? $fmt : 'd/m/Y';
					$f['no_past'] = empty( $raw['no_past'] ) ? 0 : 1;
					$f['min']     = self::iso_date_or_blank( $raw['min'] ?? '' );
					$f['max']     = self::iso_date_or_blank( $raw['max'] ?? '' );
				}

				if ( 'number' === $type ) {
					$f['min'] = self::num_or_blank( $raw['min'] ?? '' );
					$f['max'] = self::num_or_blank( $raw['max'] ?? '' );
				}

				break;
			case 'name':
				$f['help']     = substr( sanitize_text_field( (string) ( $raw['help'] ?? '' ) ), 0, 300 );
				$f['parts']    = self::clean_parts( $raw['parts'] ?? null );
				$shown         = array_filter( $f['parts'], static function ( $p ) {
					return ! empty( $p['show'] );
				} );
				$f['required'] = in_array( 1, array_column( $shown, 'required' ), true ) ? 1 : 0;
				break;
			case 'select':
			case 'radio':
			case 'checkbox':
				$f['help']    = substr( sanitize_text_field( (string) ( $raw['help'] ?? '' ) ), 0, 300 );
				$f['options'] = self::clean_options( $raw['options'] ?? array() );

				if ( 'select' === $type ) {
					$f['placeholder'] = substr( sanitize_text_field( (string) ( $raw['placeholder'] ?? '' ) ), 0, 200 );
				}

				break;
			case 'consent':
				$f['help'] = substr( sanitize_text_field( (string) ( $raw['help'] ?? '' ) ), 0, 300 );
				break;
			case 'file':
				$f['help']   = substr( sanitize_text_field( (string) ( $raw['help'] ?? '' ) ), 0, 300 );
				$f['types']  = Uploads::clean_extensions( (string) ( $raw['types'] ?? '' ) );
				$f['max_mb'] = max( 1, min( Uploads::server_max_mb(), (int) ( $raw['max_mb'] ?? 5 ) ) );
				break;
			case 'calc':
				$f['help']     = substr( sanitize_text_field( (string) ( $raw['help'] ?? '' ) ), 0, 300 );
				$f['formula']  = Calc::clean( (string) ( $raw['formula'] ?? '' ) );
				$f['decimals'] = max( 0, min( 4, (int) ( $raw['decimals'] ?? 2 ) ) );
				$f['prefix']   = substr( sanitize_text_field( (string) ( $raw['prefix'] ?? '' ) ), 0, 10 );
				$f['suffix']   = substr( sanitize_text_field( (string) ( $raw['suffix'] ?? '' ) ), 0, 10 );
				break;
			case 'hidden':
				$f['value'] = substr( sanitize_text_field( (string) ( $raw['value'] ?? '' ) ), 0, 300 );
				break;
			case 'paragraph':
				$f['text'] = substr( sanitize_textarea_field( (string) ( $raw['text'] ?? '' ) ), 0, 2000 );
				break;
		}

		return $f;
	}

	/**
	 * Name parts with their defaults: first and last on, middle off.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function default_parts(): array {
		return array(
			'first'  => array( 'show' => 1, 'required' => 1, 'label' => __( 'First name', 'weaxen-forms' ), 'placeholder' => '' ),
			'middle' => array( 'show' => 0, 'required' => 0, 'label' => __( 'Middle name', 'weaxen-forms' ), 'placeholder' => '' ),
			'last'   => array( 'show' => 1, 'required' => 1, 'label' => __( 'Last name', 'weaxen-forms' ), 'placeholder' => '' ),
		);
	}

	/**
	 * Storage keys for the parts, matching Fluent Forms.
	 *
	 * @return array<string,string>
	 */
	public static function part_keys(): array {
		return array( 'first' => 'first_name', 'middle' => 'middle_name', 'last' => 'last_name' );
	}

	/**
	 * Clean the name parts. At least one part always shows.
	 *
	 * @param mixed $raw Raw parts.
	 * @return array<string,array<string,mixed>>
	 */
	private static function clean_parts( $raw ): array {
		$raw = is_array( $raw ) ? $raw : array();
		$out = array();

		foreach ( self::default_parts() as $k => $d ) {
			$r         = is_array( $raw[ $k ] ?? null ) ? $raw[ $k ] : array();
			$has       = array_key_exists( 'show', $r );
			$label     = substr( sanitize_text_field( (string) ( $r['label'] ?? '' ) ), 0, 60 );
			$out[ $k ] = array(
				'show'        => $has ? ( empty( $r['show'] ) ? 0 : 1 ) : $d['show'],
				'required'    => array_key_exists( 'required', $r ) ? ( empty( $r['required'] ) ? 0 : 1 ) : $d['required'],
				'label'       => '' !== $label ? $label : $d['label'],
				'placeholder' => substr( sanitize_text_field( (string) ( $r['placeholder'] ?? '' ) ), 0, 100 ),
			);
		}

		if ( ! array_filter( array_column( $out, 'show' ) ) ) {
			$out['first']['show'] = 1;
		}

		return $out;
	}

	/**
	 * A name answer as one line: first, middle and last separated by spaces.
	 *
	 * @param array<string,mixed> $v Stored parts.
	 * @return string
	 */
	public static function name_text( array $v ): string {
		$bits = array();

		foreach ( self::part_keys() as $key ) {
			if ( isset( $v[ $key ] ) && '' !== trim( (string) $v[ $key ] ) ) {
				$bits[] = trim( (string) $v[ $key ] );
			}
		}

		return implode( ' ', $bits );
	}

	/**
	 * Whether a stored value is a name answer.
	 *
	 * @param mixed $v Value.
	 * @return bool
	 */
	public static function is_name_value( $v ): bool {
		return is_array( $v ) && ( isset( $v['first_name'] ) || isset( $v['last_name'] ) || isset( $v['middle_name'] ) );
	}

	/**
	 * Display formats a date field can use (PHP style, also understood by the calendar).
	 *
	 * @return array<string,string>
	 */
	public static function date_formats(): array {
		return array(
			'd/m/Y'   => '31/12/2026 (day first)',
			'm/d/Y'   => '12/31/2026 (month first)',
			'Y-m-d'   => '2026-12-31',
			'd-m-Y'   => '31-12-2026',
			'j F Y'   => '31 December 2026',
			'F j, Y'  => 'December 31, 2026',
		);
	}

	/**
	 * A YYYY-MM-DD date, or empty.
	 *
	 * @param mixed $v Value.
	 * @return string
	 */
	private static function iso_date_or_blank( $v ): string {
		$v = trim( (string) $v );
		$d = \DateTime::createFromFormat( 'Y-m-d', $v );

		return $d && $d->format( 'Y-m-d' ) === $v ? $v : '';
	}

	/**
	 * A number as text, or empty.
	 *
	 * @param mixed $v Value.
	 * @return string
	 */
	private static function num_or_blank( $v ): string {
		return is_numeric( $v ) ? (string) ( 0 + $v ) : '';
	}

	/**
	 * Options as label and value pairs.
	 *
	 * @param mixed $raw Raw list.
	 * @return array<int,array{label:string,value:string}>
	 */
	private static function clean_options( $raw ): array {
		$out  = array();
		$seen = array();

		foreach ( is_array( $raw ) ? $raw : array() as $o ) {
			$label = is_array( $o ) ? (string) ( $o['label'] ?? '' ) : (string) $o;
			$value = is_array( $o ) ? (string) ( $o['value'] ?? '' ) : (string) $o;
			$label = substr( sanitize_text_field( $label ), 0, 200 );
			$value = substr( sanitize_text_field( '' === trim( $value ) ? $label : $value ), 0, 200 );

			if ( '' === $label || isset( $seen[ $value ] ) ) {
				continue;
			}

			$seen[ $value ] = 1;
			$out[]          = array( 'label' => $label, 'value' => $value );

			if ( count( $out ) >= self::MAX_OPTIONS ) {
				break;
			}
		}

		return $out;
	}

	/**
	 * Check and clean one visitor answer.
	 *
	 * @param array<string,mixed> $f   Field.
	 * @param mixed               $raw Posted value.
	 * @return array{0:bool,1:mixed} OK flag and the cleaned value, or the problem text.
	 */
	public static function validate( array $f, $raw ): array {
		$type     = (string) $f['type'];
		$required = ! empty( $f['required'] );
		$label    = '' !== (string) $f['label'] ? (string) $f['label'] : (string) $f['name'];

		if ( 'hidden' === $type ) {
			return array( true, (string) ( $f['value'] ?? '' ) );
		}

		if ( in_array( $type, array( 'file', 'calc' ), true ) ) {
			return array( true, '' ); // Handled by Submission: a file is stored, a calculation is worked out.
		}

		$missing = __( 'This field is required.', 'weaxen-forms' );

		if ( 'checkbox' === $type ) {
			$vals = array_values( array_filter( array_map( 'strval', is_array( $raw ) ? $raw : array() ), 'strlen' ) );
			$ok   = array_column( (array) $f['options'], 'value' );

			foreach ( $vals as $v ) {
				if ( ! in_array( $v, $ok, true ) ) {
					return array( false, __( 'Choose from the options shown.', 'weaxen-forms' ) );
				}
			}

			return $required && ! $vals ? array( false, $missing ) : array( true, $vals );
		}

		if ( 'name' === $type ) {
			return self::validate_name( $f, $raw );
		}

		if ( is_array( $raw ) ) {
			return array( false, __( 'That answer is not valid.', 'weaxen-forms' ) );
		}

		$v = (string) $raw;

		if ( 'textarea' === $type ) {
			$v = trim( sanitize_textarea_field( $v ) );
			$v = substr( $v, 0, 5000 );
		} else {
			$v = trim( sanitize_text_field( $v ) );
			$v = substr( $v, 0, 500 );
		}

		if ( 'consent' === $type ) {
			$on = '' !== $v && '0' !== $v;

			return $required && ! $on ? array( false, __( 'Please tick this box to continue.', 'weaxen-forms' ) ) : array( true, $on ? 'Yes' : '' );
		}

		if ( '' === $v ) {
			return $required ? array( false, $missing ) : array( true, '' );
		}

		switch ( $type ) {
			case 'email':
				$e = sanitize_email( $v );

				return is_email( $e ) ? array( true, $e ) : array( false, __( 'Enter a valid email address.', 'weaxen-forms' ) );
			case 'tel':
				return self::validate_tel( $v );
			case 'number':
				if ( ! is_numeric( $v ) ) {
					return array( false, __( 'Enter a number.', 'weaxen-forms' ) );
				}

				if ( '' !== (string) ( $f['min'] ?? '' ) && (float) $v < (float) $f['min'] ) {
					/* translators: %s: smallest allowed number */
					return array( false, sprintf( __( 'Enter %s or more.', 'weaxen-forms' ), $f['min'] ) );
				}

				if ( '' !== (string) ( $f['max'] ?? '' ) && (float) $v > (float) $f['max'] ) {
					/* translators: %s: largest allowed number */
					return array( false, sprintf( __( 'Enter %s or less.', 'weaxen-forms' ), $f['max'] ) );
				}

				return array( true, $v );
			case 'date':
				return self::validate_date( $f, $v );
			case 'select':
			case 'radio':
				return in_array( $v, array_column( (array) $f['options'], 'value' ), true ) ? array( true, $v ) : array( false, __( 'Choose from the options shown.', 'weaxen-forms' ) );
		}

		unset( $label );

		return array( true, $v );
	}

	/**
	 * A phone number. With a leading + (or 00) it must be a real international number and is stored as +digits;
	 * without one (a visitor with no JavaScript) it is kept as typed.
	 *
	 * @param string $v Cleaned text.
	 * @return array{0:bool,1:string}
	 */
	private static function validate_tel( string $v ): array {
		$bad   = __( 'Enter a valid phone number.', 'weaxen-forms' );
		$clean = preg_replace( '/[\s().\-]/', '', $v );
		$clean = (string) preg_replace( '/^00/', '+', (string) $clean );

		if ( 0 === strpos( $clean, '+' ) ) {
			return preg_match( '/^\+[1-9][0-9]{6,14}$/', $clean ) ? array( true, $clean ) : array( false, $bad );
		}

		return preg_match( '/^[0-9]{5,15}$/', $clean ) ? array( true, $v ) : array( false, $bad );
	}

	/**
	 * A date, always posted as YYYY-MM-DD, within the limits the form sets.
	 *
	 * @param array<string,mixed> $f Field.
	 * @param string              $v Cleaned text.
	 * @return array{0:bool,1:string}
	 */
	private static function validate_date( array $f, string $v ): array {
		$d = \DateTime::createFromFormat( 'Y-m-d', $v );

		if ( ! $d || $d->format( 'Y-m-d' ) !== $v ) {
			return array( false, __( 'Enter a valid date.', 'weaxen-forms' ) );
		}

		$min = (string) ( $f['min'] ?? '' );

		if ( ! empty( $f['no_past'] ) ) {
			$today = (string) wp_date( 'Y-m-d' );
			$min   = '' === $min || $today > $min ? $today : $min;
		}

		$nice = static function ( string $iso ): string {
			return (string) wp_date( (string) get_option( 'date_format', 'j F Y' ), (int) strtotime( $iso . ' 12:00:00 UTC' ) );
		};

		if ( '' !== $min && $v < $min ) {
			/* translators: %s: earliest date allowed */
			return array( false, sprintf( __( 'Choose %s or a later date.', 'weaxen-forms' ), $nice( $min ) ) );
		}

		$max = (string) ( $f['max'] ?? '' );

		if ( '' !== $max && $v > $max ) {
			/* translators: %s: latest date allowed */
			return array( false, sprintf( __( 'Choose %s or an earlier date.', 'weaxen-forms' ), $nice( $max ) ) );
		}

		return array( true, $v );
	}

	/**
	 * A name answer: one value per visible part. Hidden parts are ignored whatever was posted.
	 *
	 * @param array<string,mixed> $f   Field.
	 * @param mixed               $raw Posted parts.
	 * @return array{0:bool,1:mixed}
	 */
	private static function validate_name( array $f, $raw ): array {
		$in    = is_array( $raw ) ? $raw : ( null === $raw || '' === $raw ? array() : null );
		$parts = isset( $f['parts'] ) && is_array( $f['parts'] ) ? $f['parts'] : self::default_parts();
		$out   = array();

		if ( null === $in ) {
			return array( false, __( 'That answer is not valid.', 'weaxen-forms' ) );
		}

		foreach ( self::part_keys() as $k => $key ) {
			$p = $parts[ $k ] ?? array();

			if ( empty( $p['show'] ) ) {
				continue;
			}

			$one = $in[ $key ] ?? '';

			if ( is_array( $one ) ) {
				return array( false, __( 'That answer is not valid.', 'weaxen-forms' ) );
			}

			$one = substr( trim( sanitize_text_field( (string) $one ) ), 0, 100 );

			if ( '' === $one && ! empty( $p['required'] ) ) {
				/* translators: %s: the part of the name, such as First name */
				return array( false, sprintf( __( '%s is required.', 'weaxen-forms' ), (string) ( $p['label'] ?? $key ) ) );
			}

			$out[ $key ] = $one;
		}

		return array( true, '' === self::name_text( $out ) ? '' : $out );
	}

	/**
	 * Draw one field.
	 *
	 * @param array<string,mixed> $f    Field.
	 * @param string              $uid  Form instance ID, so two forms on a page keep unique ids.
	 * @param mixed               $prev Previous value when a page reloads after an error.
	 * @return string HTML.
	 */
	public static function render( array $f, string $uid, $prev = null ): string {
		$type = (string) $f['type'];
		$w    = (int) $f['width'];
		$lg   = ! empty( $f['logic']['rules'] ) ? ' data-logic="' . esc_attr( (string) wp_json_encode( $f['logic'] ) ) . '"' : '';

		if ( 'divider' === $type ) {
			return '<div class="wxfo-field wxfo-w-100 wxfo-type-divider"' . $lg . '><hr /></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $lg escaped above.
		}

		if ( 'heading' === $type ) {
			return '<div class="wxfo-field wxfo-w-100 wxfo-type-heading"' . $lg . '><h3 class="wxfo-heading">' . esc_html( (string) $f['label'] ) . '</h3></div>';
		}

		if ( 'paragraph' === $type ) {
			return '<div class="wxfo-field wxfo-w-100 wxfo-type-paragraph"' . $lg . '><p>' . nl2br( esc_html( (string) ( $f['text'] ?? '' ) ) ) . '</p></div>';
		}

		$name = (string) $f['name'];

		if ( 'hidden' === $type ) {
			return '<input type="hidden" name="wxfo_f[' . esc_attr( $name ) . ']" value="' . esc_attr( (string) ( $f['value'] ?? '' ) ) . '" />';
		}

		$id   = 'wxfo-' . $uid . '-' . $name;
		$req  = ! empty( $f['required'] );
		$star = $req ? '<span class="wxfo-req" aria-hidden="true"> *</span>' : '';
		$desc = ( ! empty( $f['help'] ) ? $id . '-help ' : '' ) . $id . '-error';
		$ra   = $req ? ' required aria-required="true"' : '';
		$n    = 'wxfo_f[' . esc_attr( $name ) . ']';
		$out  = '<div class="wxfo-field wxfo-w-' . $w . ' wxfo-type-' . esc_attr( $type ) . '" data-name="' . esc_attr( $name ) . '"' . $lg . ( 'calc' === $type ? ' data-formula="' . esc_attr( (string) ( $f['formula'] ?? '' ) ) . '" data-decimals="' . (int) ( $f['decimals'] ?? 2 ) . '" data-prefix="' . esc_attr( (string) ( $f['prefix'] ?? '' ) ) . '" data-suffix="' . esc_attr( (string) ( $f['suffix'] ?? '' ) ) . '"' : '' ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.

		if ( in_array( $type, array( 'radio', 'checkbox' ), true ) ) {
			$out .= '<fieldset class="wxfo-group" aria-describedby="' . esc_attr( trim( $desc ) ) . '"><legend>' . esc_html( (string) $f['label'] ) . $star . '</legend>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $star is fixed markup.
			$sel  = is_array( $prev ) ? $prev : ( null === $prev ? array() : array( (string) $prev ) );

			foreach ( (array) $f['options'] as $i => $o ) {
				$oid  = $id . '-' . $i;
				$out .= '<label class="wxfo-choice" for="' . esc_attr( $oid ) . '"><input type="' . esc_attr( $type ) . '" id="' . esc_attr( $oid ) . '" name="' . $n . ( 'checkbox' === $type ? '[]' : '' ) . '" value="' . esc_attr( $o['value'] ) . '"' . checked( in_array( $o['value'], $sel, true ), true, false ) . ( 'radio' === $type ? $ra : '' ) . ' /> <span>' . esc_html( $o['label'] ) . '</span></label>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $n built from esc_attr().
			}

			$out .= '</fieldset>';
		} elseif ( 'calc' === $type ) {
			$out .= '<label for="' . esc_attr( $id ) . '">' . esc_html( (string) $f['label'] ) . '</label><output class="wxfo-calc-out" id="' . esc_attr( $id ) . '" aria-live="polite">' . esc_html( (string) ( $f['prefix'] ?? '' ) . number_format( 0, (int) ( $f['decimals'] ?? 2 ), '.', '' ) . (string) ( $f['suffix'] ?? '' ) ) . '</output>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
		} elseif ( 'file' === $type ) {
			$out .= '<label for="' . esc_attr( $id ) . '">' . esc_html( (string) $f['label'] ) . $star . '</label><input type="file" id="' . esc_attr( $id ) . '" name="wxfo_file[' . esc_attr( $name ) . ']" accept="' . esc_attr( '.' . str_replace( ',', ',.', (string) ( $f['types'] ?? Uploads::default_extensions() ) ) ) . '" data-max="' . (int) ( $f['max_mb'] ?? 5 ) . '"' . $ra . ' aria-describedby="' . esc_attr( trim( $desc ) ) . '" />'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
		} elseif ( 'name' === $type ) {
			$out .= self::render_name( $f, $id, $prev, $desc, $star );
		} elseif ( 'consent' === $type ) {
			$out .= '<label class="wxfo-choice" for="' . esc_attr( $id ) . '"><input type="checkbox" id="' . esc_attr( $id ) . '" name="' . $n . '" value="1"' . checked( ! empty( $prev ), true, false ) . $ra . ' aria-describedby="' . esc_attr( trim( $desc ) ) . '" /> <span>' . esc_html( (string) $f['label'] ) . $star . '</span></label>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
		} else {
			$out .= '<label for="' . esc_attr( $id ) . '">' . esc_html( (string) $f['label'] ) . $star . '</label>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $star is fixed markup.
			$pv   = is_array( $prev ) || null === $prev ? '' : (string) $prev;
			$ph   = ! empty( $f['placeholder'] ) ? ' placeholder="' . esc_attr( (string) $f['placeholder'] ) . '"' : '';
			$ad   = ' aria-describedby="' . esc_attr( trim( $desc ) ) . '"';

			if ( 'textarea' === $type ) {
				$out .= '<textarea id="' . esc_attr( $id ) . '" name="' . $n . '" rows="5" maxlength="5000"' . $ph . $ra . $ad . '>' . esc_textarea( $pv ) . '</textarea>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
			} elseif ( 'select' === $type ) {
				$out .= '<select id="' . esc_attr( $id ) . '" name="' . $n . '"' . $ra . $ad . '><option value="">' . esc_html( '' !== (string) ( $f['placeholder'] ?? '' ) ? (string) $f['placeholder'] : __( 'Choose…', 'weaxen-forms' ) ) . '</option>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.

				foreach ( (array) $f['options'] as $o ) {
					$out .= '<option value="' . esc_attr( $o['value'] ) . '"' . selected( $pv, $o['value'], false ) . '>' . esc_html( $o['label'] ) . '</option>';
				}

				$out .= '</select>';
			} else {
				$extra = '';

				if ( 'number' === $type ) {
					$extra .= ( '' !== (string) ( $f['min'] ?? '' ) ? ' min="' . esc_attr( (string) $f['min'] ) . '"' : '' ) . ( '' !== (string) ( $f['max'] ?? '' ) ? ' max="' . esc_attr( (string) $f['max'] ) . '"' : '' ) . ' step="any"';
				}

				if ( 'tel' === $type ) {
					$country = '' !== (string) ( $f['country'] ?? '' ) ? (string) $f['country'] : Countries::site_default();
					$extra  .= ' data-country="' . esc_attr( $country ) . '"';
				}

				if ( 'date' === $type ) {
					$min = (string) ( $f['min'] ?? '' );

					if ( ! empty( $f['no_past'] ) ) {
						$today = (string) wp_date( 'Y-m-d' );
						$min   = '' === $min || $today > $min ? $today : $min;
					}

					$extra .= ' data-format="' . esc_attr( (string) ( $f['format'] ?? 'd/m/Y' ) ) . '"' . ( '' !== $min ? ' min="' . esc_attr( $min ) . '"' : '' ) . ( '' !== (string) ( $f['max'] ?? '' ) ? ' max="' . esc_attr( (string) $f['max'] ) . '"' : '' );
				}

				$auto  = array( 'email' => 'email', 'tel' => 'tel' );
				$extra .= isset( $auto[ $type ] ) ? ' autocomplete="' . $auto[ $type ] . '"' : '';
				$out  .= '<input type="' . esc_attr( $type ) . '" id="' . esc_attr( $id ) . '" name="' . $n . '" value="' . esc_attr( $pv ) . '" maxlength="500"' . $extra . $ph . $ra . $ad . ' />'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
			}
		}

		if ( ! empty( $f['help'] ) ) {
			$out .= '<p class="wxfo-help" id="' . esc_attr( $id . '-help' ) . '">' . esc_html( (string) $f['help'] ) . '</p>';
		}

		return $out . '<p class="wxfo-error" id="' . esc_attr( $id . '-error' ) . '" role="alert" hidden></p></div>';
	}

	/**
	 * The name group: one box per visible part.
	 *
	 * @param array<string,mixed> $f    Field.
	 * @param string              $id   Base id.
	 * @param mixed               $prev Previous answer.
	 * @param string              $desc Described-by ids.
	 * @param string              $star Required marker for the legend.
	 * @return string
	 */
	private static function render_name( array $f, string $id, $prev, string $desc, string $star ): string {
		$parts = isset( $f['parts'] ) && is_array( $f['parts'] ) ? $f['parts'] : self::default_parts();
		$prev  = is_array( $prev ) ? $prev : array();
		$name  = 'wxfo_f[' . esc_attr( (string) $f['name'] ) . ']';
		$auto  = array( 'first' => 'given-name', 'middle' => 'additional-name', 'last' => 'family-name' );
		$out   = '<fieldset class="wxfo-namebox" aria-describedby="' . esc_attr( trim( $desc ) ) . '"><legend>' . esc_html( (string) $f['label'] ) . $star . '</legend><div class="wxfo-name-row">';

		foreach ( self::part_keys() as $k => $key ) {
			$p = $parts[ $k ] ?? array();

			if ( empty( $p['show'] ) ) {
				continue;
			}

			$pid  = $id . '-' . $k;
			$req  = ! empty( $p['required'] );
			$out .= '<div class="wxfo-name-part"><label for="' . esc_attr( $pid ) . '">' . esc_html( (string) $p['label'] ) . ( $req ? '<span class="wxfo-req" aria-hidden="true"> *</span>' : '' ) . '</label><input type="text" id="' . esc_attr( $pid ) . '" name="' . $name . '[' . esc_attr( $key ) . ']" value="' . esc_attr( (string) ( $prev[ $key ] ?? '' ) ) . '" maxlength="100" autocomplete="' . esc_attr( $auto[ $k ] ) . '"' . ( '' !== (string) $p['placeholder'] ? ' placeholder="' . esc_attr( (string) $p['placeholder'] ) . '"' : '' ) . ( $req ? ' required aria-required="true"' : '' ) . ' /></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
		}

		return $out . '</div></fieldset>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	}
}
