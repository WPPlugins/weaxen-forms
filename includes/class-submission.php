<?php
/**
 * A visitor sends a form: spam checks, validation, saving, notification, and the announcement other plugins hear.
 *
 * @package WeaxenForms
 */

namespace WeaxenForms;

defined( 'ABSPATH' ) || exit;

/**
 * Class Submission
 */
final class Submission {

	/**
	 * Hooks for visitors with JavaScript off. With it on, the form posts to the REST route instead.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'admin_post_nopriv_wxfo_submit', array( __CLASS__, 'handle_post' ) );
		add_action( 'admin_post_wxfo_submit', array( __CLASS__, 'handle_post' ) );
	}

	/**
	 * A signed time stamp placed in the form. A real person takes a few seconds to fill it in; a bot posts at once.
	 * No nonce is used, so pages stay cacheable.
	 *
	 * @param int $form_id Form ID.
	 * @return string
	 */
	public static function token( int $form_id ): string {
		$t = time();

		return $t . '.' . hash_hmac( 'sha256', $t . '|' . $form_id, wp_salt( 'nonce' ) );
	}

	/**
	 * Whether a token is genuine, at least two seconds old, and under 30 days old.
	 *
	 * @param string $tok     Token.
	 * @param int    $form_id Form ID.
	 * @return bool
	 */
	public static function token_ok( string $tok, int $form_id ): bool {
		$p = explode( '.', $tok );

		if ( 2 !== count( $p ) || ! ctype_digit( $p[0] ) ) {
			return false;
		}

		if ( ! hash_equals( hash_hmac( 'sha256', $p[0] . '|' . $form_id, wp_salt( 'nonce' ) ), $p[1] ) ) {
			return false;
		}

		$age = time() - (int) $p[0];

		return $age >= (int) apply_filters( 'wxfo_min_seconds', 2 ) && $age < 30 * DAY_IN_SECONDS;
	}

	/**
	 * The visitor's address, or empty.
	 *
	 * @return string
	 */
	private static function ip(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

		return false !== filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}

	/**
	 * Allow a few sends per visitor per ten minutes.
	 *
	 * @return bool
	 */
	private static function rate_ok(): bool {
		$key = 'wxfo_rl_' . md5( self::ip() . wp_salt( 'nonce' ) );
		$n   = (int) get_transient( $key );

		if ( $n >= (int) apply_filters( 'wxfo_rate_limit', 8 ) ) {
			return false;
		}

		set_transient( $key, $n + 1, 10 * MINUTE_IN_SECONDS );

		return true;
	}

	/**
	 * Process one submission.
	 *
	 * @param int                 $form_id Form ID.
	 * @param array<string,mixed> $post    Posted values (wxfo_f, wxfo_t, wxfo_hp).
	 * @param string              $url     Page it came from.
	 * @param array<string,mixed> $files   Uploaded files, in PHP's $_FILES layout.
	 * @return array{ok:bool,status:int,errors:array<string,string>,message:string,redirect:string,entry:int}
	 */
	public static function process( int $form_id, array $post, string $url = '', array $files = array() ): array {
		$res  = array( 'ok' => false, 'status' => 400, 'errors' => array(), 'message' => '', 'redirect' => '', 'entry' => 0 );
		$form = Forms::get( $form_id );

		if ( ! $form || 'published' !== $form['status'] ) {
			$res['status']  = 404;
			$res['message'] = __( 'This form is not available.', 'weaxen-forms' );

			return $res;
		}

		$set = $form['settings'];
		$ok  = array( 'ok' => true, 'status' => 200, 'errors' => array(), 'message' => (string) $set['confirm_message'], 'redirect' => 'redirect' === $set['confirm_type'] ? (string) $set['confirm_url'] : '', 'entry' => 0 );

		// A filled honeypot is a bot. Answer as if it worked, so it learns nothing, and save nothing.
		if ( '' !== trim( (string) ( $post['wxfo_hp'] ?? '' ) ) ) {
			return $ok;
		}

		if ( ! wp_verify_nonce( (string) ( $post['wxfo_n'] ?? '' ), 'wxfo_submit_' . $form_id ) ) {
			$res['status']  = 403;
			$res['message'] = __( 'This page has expired. Reload it and send the form again.', 'weaxen-forms' );

			return $res;
		}

		if ( ! self::token_ok( (string) ( $post['wxfo_t'] ?? '' ), $form_id ) ) {
			$res['message'] = __( 'The form was sent too quickly or has expired. Reload the page and try again.', 'weaxen-forms' );

			return $res;
		}

		if ( ! self::rate_ok() ) {
			$res['status']  = 429;
			$res['message'] = __( 'Too many submissions. Please wait a few minutes and try again.', 'weaxen-forms' );

			return $res;
		}

		if ( Captcha::wanted( $form ) && ! Captcha::verify( (string) ( $post['wxfo_captcha'] ?? '' ) ) ) {
			$res['message'] = __( 'We could not confirm that you are human. Please try again.', 'weaxen-forms' );

			return $res;
		}

		$in      = isset( $post['wxfo_f'] ) && is_array( $post['wxfo_f'] ) ? $post['wxfo_f'] : array();
		$data    = array();
		$labels  = array();
		$vals    = array(); // What each field counts as for conditions and calculations; a hidden field counts as empty.
		$pending = array();

		foreach ( $form['fields'] as $f ) {
			$type = (string) $f['type'];

			if ( ! Fields::collects( $type ) ) {
				continue;
			}

			$name  = (string) $f['name'];
			$label = '' !== (string) $f['label'] ? (string) $f['label'] : $name;

			// Hidden by a condition: not checked, not saved.
			if ( ! Logic::visible( $f, $vals ) ) {
				$vals[ $name ] = '';
				continue;
			}

			if ( 'calc' === $type ) {
				$val             = Calc::evaluate( (string) ( $f['formula'] ?? '' ), $vals, (int) ( $f['decimals'] ?? 2 ) );
				$data[ $name ]   = $val;
				$labels[ $name ] = $label;
				$vals[ $name ]   = $val;
				continue;
			}

			if ( 'file' === $type ) {
				$one = Uploads::pick( $files, $name );
				$msg = $one ? Uploads::check( $f, $one ) : ( ! empty( $f['required'] ) ? __( 'This field is required.', 'weaxen-forms' ) : '' );

				if ( '' !== $msg ) {
					$res['errors'][ $name ] = $msg;
					continue;
				}

				$vals[ $name ]   = $one ? (string) $one['name'] : '';
				$labels[ $name ] = $label;

				if ( $one ) {
					$pending[ $name ] = array( $f, $one );
				} else {
					$data[ $name ] = '';
				}

				continue;
			}

			list( $good, $val ) = Fields::validate( $f, $in[ $name ] ?? null );

			if ( ! $good ) {
				$res['errors'][ $name ] = (string) $val;
				continue;
			}

			$data[ $name ]   = $val;
			$labels[ $name ] = $label;
			$vals[ $name ]   = is_array( $val ) && Fields::is_name_value( $val ) ? Fields::name_text( $val ) : $val;
		}

		if ( $res['errors'] ) {
			$res['status']  = 422;
			$res['message'] = __( 'Please fix the fields marked below.', 'weaxen-forms' );

			return $res;
		}

		// Everything checked out: only now are files written to disk.
		foreach ( $pending as $name => $pair ) {
			$stored = Uploads::store( $form_id, $pair[0], $pair[1] );

			if ( ! $stored ) {
				Uploads::remove_entry_files( $data );
				$res['status']  = 500;
				$res['message'] = __( 'Your file could not be saved. Please try again.', 'weaxen-forms' );

				return $res;
			}

			$data[ $name ] = $stored;
		}

		$data = (array) apply_filters( 'wxfo_submission_data', $data, $form );
		$ip   = ! empty( $set['store_ip'] ) ? self::ip() : '';
		$id   = Entries::add( $form_id, $data, $labels, $ip, $url );

		if ( $id < 1 ) {
			Uploads::remove_entry_files( $data );
			$res['status']  = 500;
			$res['message'] = __( 'Your message could not be saved. Please try again.', 'weaxen-forms' );

			return $res;
		}

		/**
		 * A form was submitted and saved. This is the one hook other plugins listen to (Weaxen Automator does).
		 *
		 * @param int                 $id      Entry ID.
		 * @param int                 $form_id Form ID.
		 * @param array<string,mixed> $data    Answers by field name.
		 * @param array<string,mixed> $form    The form (id, title, fields, settings).
		 */
		do_action( 'weaxen_forms/submitted', $id, $form_id, $data, $form );

		Notify::send( $form, $data, $labels, $id );
		$ok['entry'] = $id;

		return $ok;
	}

	/**
	 * The human-check answer from a request, whichever provider sent it.
	 *
	 * @param array<string,mixed> $p Request values.
	 * @return string
	 */
	public static function captcha_token( array $p ): string {
		foreach ( array( 'wxfo_captcha', 'cf-turnstile-response', 'g-recaptcha-response' ) as $k ) {
			if ( ! empty( $p[ $k ] ) && is_string( $p[ $k ] ) ) {
				return substr( sanitize_text_field( wp_unslash( $p[ $k ] ) ), 0, 4096 );
			}
		}

		return '';
	}

	/**
	 * A form sent without JavaScript.
	 *
	 * @return void
	 */
	public static function handle_post(): void {
		// The nonce is verified in process(), for this handler and the REST route alike.
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in process() with wp_verify_nonce().
		$form_id = isset( $_POST['wxfo_id'] ) ? absint( $_POST['wxfo_id'] ) : 0;
		$post    = array(
			'wxfo_t'  => isset( $_POST['wxfo_t'] ) ? sanitize_text_field( wp_unslash( $_POST['wxfo_t'] ) ) : '',
			'wxfo_hp' => isset( $_POST['wxfo_hp'] ) ? sanitize_text_field( wp_unslash( $_POST['wxfo_hp'] ) ) : '',
			'wxfo_n'  => isset( $_POST['wxfo_n'] ) ? sanitize_text_field( wp_unslash( $_POST['wxfo_n'] ) ) : '',
			'wxfo_captcha' => self::captcha_token( $_POST ),
			'wxfo_f'  => isset( $_POST['wxfo_f'] ) && is_array( $_POST['wxfo_f'] ) ? wp_unslash( $_POST['wxfo_f'] ) : array(), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- every value is checked and cleaned per field in Fields::validate().
		);
		// phpcs:enable
		$back = wp_get_referer();
		$back = $back ? $back : home_url( '/' );
		$res  = self::process( $form_id, $post, $back, isset( $_FILES ) && is_array( $_FILES ) ? $_FILES : array() ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput -- see above; files are checked in Uploads::check().

		if ( $res['ok'] ) {
			if ( '' !== $res['redirect'] ) {
				wp_redirect( $res['redirect'] ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- the site owner chose this address in the form settings.
				exit;
			}

			wp_safe_redirect( add_query_arg( 'wxfo_done', $form_id, remove_query_arg( 'wxfo_done', $back ) ) . '#wxfo-form-' . $form_id );
			exit;
		}

		$list = '';

		foreach ( $res['errors'] as $n => $msg ) {
			$list .= '<li>' . esc_html( $n . ': ' . $msg ) . '</li>';
		}

		wp_die( '<p>' . esc_html( $res['message'] ) . '</p>' . ( $list ? '<ul>' . $list . '</ul>' : '' ) . '<p><a href="' . esc_url( $back ) . '">' . esc_html__( 'Go back', 'weaxen-forms' ) . '</a></p>', esc_html__( 'Form not sent', 'weaxen-forms' ), array( 'response' => (int) $res['status'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
	}
}
