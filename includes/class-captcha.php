<?php
/**
 * Optional human check: Cloudflare Turnstile, Google reCAPTCHA v2 (tick box) or v3 (invisible score).
 * Off until a provider and keys are saved on the Settings screen and the form switches it on. The provider's
 * script loads only on pages that show such a form, and the answer is checked on the server.
 *
 * @package WeaxenForms
 */

namespace WeaxenForms;

defined( 'ABSPATH' ) || exit;

/**
 * Class Captcha
 */
final class Captcha {

	const OPTION = 'wxfo_captcha';

	/**
	 * Providers: key => label.
	 *
	 * @return array<string,string>
	 */
	public static function providers(): array {
		return array(
			'none'         => __( 'Off', 'weaxen-forms' ),
			'turnstile'    => __( 'Cloudflare Turnstile', 'weaxen-forms' ),
			'recaptcha_v3' => __( 'Google reCAPTCHA v3 (invisible)', 'weaxen-forms' ),
			'recaptcha_v2' => __( 'Google reCAPTCHA v2 (tick box)', 'weaxen-forms' ),
		);
	}

	/**
	 * Saved settings.
	 *
	 * @return array<string,mixed>
	 */
	public static function settings(): array {
		$s = get_option( self::OPTION, array() );
		$s = is_array( $s ) ? $s : array();

		return array(
			'provider'  => isset( self::providers()[ $s['provider'] ?? '' ] ) ? (string) $s['provider'] : 'none',
			'site'      => (string) ( $s['site'] ?? '' ),
			'secret'    => (string) ( $s['secret'] ?? '' ),
			'threshold' => (float) ( $s['threshold'] ?? 0.5 ),
		);
	}

	/**
	 * Whether the provider and both keys are saved.
	 *
	 * @return bool
	 */
	public static function ready(): bool {
		$s = self::settings();

		return 'none' !== $s['provider'] && '' !== $s['site'] && '' !== $s['secret'];
	}

	/**
	 * Whether this form asks for the check right now. The renderer and the server both use this, so a form
	 * is never shown a widget the server would not check, nor the other way round.
	 *
	 * @param array<string,mixed> $form Form.
	 * @return bool
	 */
	public static function wanted( array $form ): bool {
		return ! empty( $form['settings']['captcha'] ) && self::ready();
	}

	/**
	 * Markup placed in the form, and the provider's script.
	 *
	 * @return string
	 */
	public static function widget(): string {
		$s   = self::settings();
		$src = array(
			'turnstile'    => 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit',
			'recaptcha_v2' => 'https://www.google.com/recaptcha/api.js?render=explicit',
			'recaptcha_v3' => 'https://www.google.com/recaptcha/api.js?render=' . rawurlencode( $s['site'] ),
		);

		wp_enqueue_script( 'wxfo-captcha-' . $s['provider'], $src[ $s['provider'] ], array(), null, true ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- the provider's script, versionless by design.

		return '<div class="wxfo-captcha" data-provider="' . esc_attr( $s['provider'] ) . '" data-sitekey="' . esc_attr( $s['site'] ) . '"></div><input type="hidden" name="wxfo_captcha" value="" />';
	}

	/**
	 * Check the visitor's answer with the provider.
	 *
	 * @param string $token Token from the widget.
	 * @return bool
	 */
	public static function verify( string $token ): bool {
		$s = self::settings();

		if ( '' === $token || strlen( $token ) > 4096 ) {
			return false;
		}

		$url = 'turnstile' === $s['provider'] ? 'https://challenges.cloudflare.com/turnstile/v0/siteverify' : 'https://www.google.com/recaptcha/api/siteverify';
		$r   = wp_remote_post( $url, array( 'timeout' => 8, 'body' => array( 'secret' => $s['secret'], 'response' => $token ) ) );

		if ( is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ) {
			// The provider could not be reached. Default is to refuse, so an outage is never a way around the check.
			return (bool) apply_filters( 'wxfo_captcha_fail_open', false );
		}

		$j = json_decode( (string) wp_remote_retrieve_body( $r ), true );

		if ( ! is_array( $j ) || empty( $j['success'] ) ) {
			return false;
		}

		if ( 'recaptcha_v3' === $s['provider'] ) {
			return isset( $j['score'] ) && (float) $j['score'] >= (float) $s['threshold'] && 'wxfo_submit' === ( $j['action'] ?? '' );
		}

		return true;
	}

	/**
	 * Clean the Settings form input. A blank secret keeps the saved one.
	 *
	 * @param array<string,mixed> $in Posted values.
	 * @return array<string,mixed>
	 */
	public static function clean( array $in ): array {
		$old = self::settings();
		$key = static function ( $v ): string {
			return substr( (string) preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $v ), 0, 200 );
		};
		$sec = $key( $in['secret'] ?? '' );
		$thr = isset( $in['threshold'] ) && is_numeric( $in['threshold'] ) ? max( 0.1, min( 0.9, (float) $in['threshold'] ) ) : 0.5;

		return array(
			'provider'  => isset( self::providers()[ $in['provider'] ?? '' ] ) ? (string) $in['provider'] : 'none',
			'site'      => $key( $in['site'] ?? '' ),
			'secret'    => '' !== $sec ? $sec : $old['secret'],
			'threshold' => $thr,
		);
	}
}
