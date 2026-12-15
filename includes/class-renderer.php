<?php
/**
 * Drawing a form on a page: shortcode, a PHP function other code can call, and the front-end assets.
 *
 * The form carries no look of its own beyond a few CSS variables, so the theme, a page builder or the block
 * settings can restyle it freely.
 *
 * @package WeaxenForms
 */

namespace WeaxenForms;

defined( 'ABSPATH' ) || exit;

/**
 * Class Renderer
 */
final class Renderer {

	/**
	 * Counter so two forms on one page get different element ids.
	 *
	 * @var int
	 */
	private static $n = 0;

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_shortcode( 'weaxen_form', array( __CLASS__, 'shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/**
	 * Register (not load) the assets; render() loads them only on pages that show a form.
	 *
	 * @return void
	 */
	public static function assets(): void {
		wp_register_style( 'wxfo-front', WXFO_URL . 'assets/css/front.css', array(), WXFO_VERSION );
		wp_register_script( 'wxfo-front', WXFO_URL . 'assets/js/front.js', array(), WXFO_VERSION, true );
	}

	/**
	 * Attributes the shortcode (and so the block and widgets) accept for styling.
	 *
	 * @return string[]
	 */
	public static function style_keys(): array {
		return array( 'primary', 'radius', 'gap', 'label', 'input_bg', 'input_text', 'border', 'btn_text' );
	}

	/**
	 * Shortcode [weaxen_form id="1" primary="#1E3A8A" radius="8"].
	 *
	 * @param array<string,string>|string $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ): string {
		$defaults = array( 'id' => '0', 'class' => '' );

		foreach ( self::style_keys() as $k ) {
			$defaults[ $k ] = '';
		}

		$a = shortcode_atts( $defaults, is_array( $atts ) ? $atts : array(), 'weaxen_form' );

		return self::render( (int) $a['id'], array( 'class' => preg_replace( '/[^A-Za-z0-9_ -]/', '', (string) $a['class'] ), 'vars' => self::vars( $a ) ) );
	}

	/**
	 * The CSS variables a set of style values produces. Every value is validated here, so the result is safe
	 * to place in a style attribute.
	 *
	 * @param array<string,mixed> $st Style values (primary, radius, gap, label, input_bg, input_text, border, btn_text).
	 * @return string
	 */
	public static function vars( array $st ): string {
		$v      = '';
		$colour = array(
			'primary'    => '--wxfo-primary',
			'label'      => '--wxfo-label',
			'input_bg'   => '--wxfo-input-bg',
			'input_text' => '--wxfo-input-text',
			'border'     => '--wxfo-border',
			'btn_text'   => '--wxfo-btn-text',
		);

		foreach ( $colour as $k => $var ) {
			$c = isset( $st[ $k ] ) ? sanitize_hex_color( trim( (string) $st[ $k ] ) ) : '';

			if ( $c ) {
				$v .= $var . ':' . $c . ';';
			}
		}

		if ( isset( $st['radius'] ) && '' !== (string) $st['radius'] && is_numeric( $st['radius'] ) ) {
			$v .= '--wxfo-radius:' . max( 0, min( 60, (int) $st['radius'] ) ) . 'px;';
		}

		if ( isset( $st['gap'] ) && '' !== (string) $st['gap'] && is_numeric( $st['gap'] ) ) {
			$v .= '--wxfo-gap:' . max( 0, min( 80, (int) $st['gap'] ) ) . 'px;';
		}

		return $v;
	}

	/**
	 * Split the fields into steps at each Step break. Fields above the first break make step 1.
	 *
	 * @param array<int,array<string,mixed>> $fields Fields.
	 * @return array<int,array{title:string,fields:array<int,array<string,mixed>>}>
	 */
	public static function steps( array $fields ): array {
		$steps = array();
		$cur   = null;

		foreach ( $fields as $f ) {
			if ( 'step' === $f['type'] ) {
				if ( null !== $cur ) {
					$steps[] = $cur;
				}

				/* translators: %d: step number */
				$cur = array( 'title' => '' !== (string) $f['label'] ? (string) $f['label'] : sprintf( __( 'Step %d', 'weaxen-forms' ), count( $steps ) + 1 ), 'fields' => array() );
				continue;
			}

			if ( null === $cur ) {
				/* translators: %d: step number */
				$cur = array( 'title' => sprintf( __( 'Step %d', 'weaxen-forms' ), 1 ), 'fields' => array() );
			}

			$cur['fields'][] = $f;
		}

		if ( null !== $cur ) {
			$steps[] = $cur;
		}

		return $steps ? $steps : array( array( 'title' => '', 'fields' => array() ) );
	}

	/**
	 * Draw a form.
	 *
	 * @param int                 $id   Form ID.
	 * @param array<string,mixed> $args Optional: class (extra CSS class), vars (extra CSS variables, already safe).
	 * @return string HTML.
	 */
	public static function render( int $id, array $args = array() ): string {
		$form = Forms::get( $id );

		if ( ! $form ) {
			return '';
		}

		if ( 'published' !== $form['status'] ) {
			return current_user_can( Plugin::cap() ) ? '<p class="wxfo-note"><em>' . esc_html__( 'This form is a draft, so visitors cannot see it. Publish it in the builder.', 'weaxen-forms' ) . '</em></p>' : '';
		}

		wp_enqueue_style( 'wxfo-front' );
		wp_enqueue_script( 'wxfo-front' );
		self::vendor_assets( $form['fields'] );

		++self::$n;
		$uid = (string) self::$n;
		$set = $form['settings'];

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display of a confirmation only.
		if ( isset( $_GET['wxfo_done'] ) && absint( $_GET['wxfo_done'] ) === $id ) {
			return '<div class="wxfo-wrap" id="wxfo-form-' . esc_attr( (string) $id ) . '"><p class="wxfo-done" role="status">' . esc_html( (string) $set['confirm_message'] ) . '</p></div>';
		}

		$style = self::vars( (array) $set['style'] ) . ( isset( $args['vars'] ) ? (string) $args['vars'] : '' );
		$class = 'wxfo-form wxfo-align-' . esc_attr( (string) $set['button_align'] ) . ( ! empty( $args['class'] ) ? ' ' . esc_attr( (string) $args['class'] ) : '' );
		$out   = '<div class="wxfo-wrap" id="wxfo-form-' . esc_attr( (string) $id ) . '">';
		$out  .= '<form class="' . $class . '" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . ( '' !== $style ? ' style="' . esc_attr( $style ) . '"' : '' ) . ' data-id="' . esc_attr( (string) $id ) . '" data-endpoint="' . esc_url( rest_url( Rest::NS . '/submit/' . $id ) ) . '" data-sending="' . esc_attr__( 'Sending…', 'weaxen-forms' ) . '" data-fail="' . esc_attr__( 'Something went wrong. Please try again.', 'weaxen-forms' ) . '" data-captcha="' . esc_attr__( 'Please complete the check.', 'weaxen-forms' ) . '">';
		$has_file = (bool) array_filter(
			$form['fields'],
			static function ( $f ): bool {
				return 'file' === $f['type'];
			}
		);
		$steps    = self::steps( $form['fields'] );
		$many     = count( $steps ) > 1;

		if ( $has_file ) {
			$out = str_replace( ' method="post"', ' method="post" enctype="multipart/form-data"', $out );
		}

		if ( $many ) {
			$out = str_replace( 'class="wxfo-form ', 'class="wxfo-form wxfo-multistep ', $out );
			$out .= '<div class="wxfo-progress' . ( 'none' === $set['steps_progress'] ? ' is-text' : '' ) . '" data-total="' . count( $steps ) . '" hidden><div class="wxfo-progress-bar"><span></span></div><p class="wxfo-progress-text" aria-live="polite"></p></div>';
		}

		foreach ( $steps as $i => $step ) {
			if ( $many ) {
				$out .= '<div class="wxfo-step" data-step="' . ( $i + 1 ) . '" data-title="' . esc_attr( $step['title'] ) . '">';
			}

			$out .= '<div class="wxfo-fields">';

			foreach ( $step['fields'] as $f ) {
				$out .= Fields::render( $f, $uid );
			}

			$out .= '</div>';

			// Every step but the last ends with Back and Next; the last one ends with Back and the submit button.
			if ( $many && $i < count( $steps ) - 1 ) {
				$out .= '<div class="wxfo-step-actions">' . ( $i > 0 ? '<button type="button" class="wxfo-prev">' . esc_html( (string) $set['steps_prev'] ) . '</button>' : '' ) . '<button type="button" class="wxfo-next">' . esc_html( (string) $set['steps_next'] ) . '</button></div></div>';
			}
		}

		if ( Captcha::wanted( $form ) ) {
			$out .= Captcha::widget();
		}

		$prev = $many ? '<button type="button" class="wxfo-prev">' . esc_html( (string) $set['steps_prev'] ) . '</button>' : '';
		$out .= '<div class="wxfo-actions">' . $prev . '<button type="submit" class="wxfo-submit">' . esc_html( (string) $set['button_text'] ) . '</button></div>';
		$out .= $many ? '</div>' : '';
		$out .= '<input type="hidden" name="action" value="wxfo_submit" /><input type="hidden" name="wxfo_id" value="' . esc_attr( (string) $id ) . '" /><input type="hidden" name="wxfo_t" value="' . esc_attr( Submission::token( $id ) ) . '" /><input type="hidden" name="wxfo_n" value="' . esc_attr( wp_create_nonce( 'wxfo_submit_' . $id ) ) . '" />';
		$out .= '<div class="wxfo-hp" aria-hidden="true"><label>' . esc_html__( 'Leave this empty', 'weaxen-forms' ) . '<input type="text" name="wxfo_hp" value="" tabindex="-1" autocomplete="off" /></label></div>';
		$out .= '<p class="wxfo-status" role="status" aria-live="polite" hidden></p>';
		$out .= '</form></div>';

		return $out;
	}

	/**
	 * Load the phone and calendar helpers, only on pages whose form uses them. They ship inside this plugin;
	 * nothing is fetched from another site.
	 *
	 * @param array<int,array<string,mixed>> $fields Form fields.
	 * @return void
	 */
	private static function vendor_assets( array $fields ): void {
		static $cfg_sent = false;

		// Block themes build the page content before the usual script hook, so make sure our own script is registered.
		if ( ! wp_script_is( 'wxfo-front', 'registered' ) ) {
			self::assets();
		}

		$types = array_column( $fields, 'type' );
		$deps  = array();
		$v     = WXFO_URL . 'assets/vendor/';

		if ( in_array( 'tel', $types, true ) ) {
			wp_enqueue_style( 'wxfo-iti', $v . 'intl-tel-input/css/intlTelInput.min.css', array(), '29.5.13' );
			wp_register_script( 'wxfo-iti', $v . 'intl-tel-input/js/intlTelInput.min.js', array(), '29.5.13', true );
			$deps[] = 'wxfo-iti';
		}

		if ( in_array( 'date', $types, true ) ) {
			wp_enqueue_style( 'wxfo-flatpickr', $v . 'flatpickr/flatpickr.min.css', array(), '4.6.13' );
			wp_register_script( 'wxfo-flatpickr', $v . 'flatpickr/flatpickr.min.js', array(), '4.6.13', true );
			$deps[] = 'wxfo-flatpickr';
			$code   = self::flatpickr_locale();

			if ( '' !== $code ) {
				wp_register_script( 'wxfo-flatpickr-l10n', $v . 'flatpickr/l10n/' . $code . '.js', array( 'wxfo-flatpickr' ), '4.6.13', true );
				$deps[] = 'wxfo-flatpickr-l10n';
			}
		}

		if ( ! $deps ) {
			return;
		}

		// The front script has to run after the helpers, whichever form on the page asked for them first.
		$reg   = wp_scripts()->registered;
		$front = $reg['wxfo-front'] ?? null;

		if ( $front ) {
			$front->deps = array_values( array_unique( array_merge( (array) $front->deps, $deps ) ) );
		}

		if ( ! $cfg_sent ) {
			$cfg_sent = true;
			$cfg      = array(
				'locale'    => self::flatpickr_locale(),
				'weekStart' => (int) get_option( 'start_of_week', 1 ),
				'badPhone'  => __( 'Enter a valid phone number.', 'weaxen-forms' ),
				'search'    => __( 'Search', 'weaxen-forms' ),
			);
			wp_add_inline_script( 'wxfo-front', 'window.wxfoCfg = ' . wp_json_encode( $cfg ) . ';', 'before' );
		}
	}

	/**
	 * The calendar language file that matches the site language, or empty for English.
	 *
	 * @return string
	 */
	private static function flatpickr_locale(): string {
		$loc  = strtolower( str_replace( '_', '-', (string) get_locale() ) );
		$dir  = WXFO_DIR . 'assets/vendor/flatpickr/l10n/';
		$tries = array( $loc, substr( $loc, 0, 5 ), substr( $loc, 0, 2 ) );

		foreach ( $tries as $c ) {
			if ( preg_match( '/^[a-z]{2}(-[a-z]{2})?$/', $c ) && 'en' !== $c && file_exists( $dir . $c . '.js' ) ) {
				return $c;
			}
		}

		return '';
	}
}
