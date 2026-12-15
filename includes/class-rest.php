<?php
/**
 * REST routes. Visitors post a form to submit/<id>. The builder reads and saves forms with forms/<id>, which
 * needs the manage capability and the WordPress REST nonce.
 *
 * @package WeaxenForms
 */

namespace WeaxenForms;

defined( 'ABSPATH' ) || exit;

/**
 * Class Rest
 */
final class Rest {

	const NS = 'weaxen-forms/v1';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Routes.
	 *
	 * @return void
	 */
	public static function routes(): void {
		register_rest_route(
			self::NS,
			'/submit/(?P<id>\d+)',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'submit' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			self::NS,
			'/nonce/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'fresh_nonce' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			self::NS,
			'/forms/(?P<id>\d+)',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'get_form' ),
					'permission_callback' => array( __CLASS__, 'can' ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'save_form' ),
					'permission_callback' => array( __CLASS__, 'can' ),
				),
			)
		);
	}

	/**
	 * Permission for the builder.
	 *
	 * @return bool
	 */
	public static function can(): bool {
		return current_user_can( Plugin::cap() );
	}

	/**
	 * A visitor's submission.
	 *
	 * @param \WP_REST_Request $req Request.
	 * @return \WP_REST_Response
	 */
	public static function submit( \WP_REST_Request $req ): \WP_REST_Response {
		$p = $req->get_body_params();

		if ( ! $p ) {
			$j = $req->get_json_params();
			$p = is_array( $j ) ? $j : array();
		}

		$post = array(
			'wxfo_t'  => isset( $p['wxfo_t'] ) ? sanitize_text_field( (string) $p['wxfo_t'] ) : '',
			'wxfo_hp' => isset( $p['wxfo_hp'] ) ? sanitize_text_field( (string) $p['wxfo_hp'] ) : '',
			'wxfo_n'  => isset( $p['wxfo_n'] ) ? sanitize_text_field( (string) $p['wxfo_n'] ) : '',
			'wxfo_captcha' => Submission::captcha_token( $p ),
			'wxfo_f'  => isset( $p['wxfo_f'] ) && is_array( $p['wxfo_f'] ) ? $p['wxfo_f'] : array(),
		);
		$url  = isset( $p['wxfo_url'] ) ? esc_url_raw( (string) $p['wxfo_url'] ) : '';
		$res  = Submission::process( (int) $req['id'], $post, $url, (array) $req->get_file_params() );

		return new \WP_REST_Response(
			array(
				'ok'       => $res['ok'],
				'message'  => $res['message'],
				'errors'   => (object) $res['errors'],
				'redirect' => $res['redirect'],
			),
			$res['status']
		);
	}

	/**
	 * A new submit nonce, for a page that was cached for longer than a nonce lives.
	 *
	 * @param \WP_REST_Request $req Request.
	 * @return \WP_REST_Response
	 */
	public static function fresh_nonce( \WP_REST_Request $req ): \WP_REST_Response {
		$r = new \WP_REST_Response( array( 'nonce' => wp_create_nonce( 'wxfo_submit_' . (int) $req['id'] ) ), 200 );
		$r->header( 'Cache-Control', 'no-store' );

		return $r;
	}

	/**
	 * One form for the builder.
	 *
	 * @param \WP_REST_Request $req Request.
	 * @return \WP_REST_Response
	 */
	public static function get_form( \WP_REST_Request $req ): \WP_REST_Response {
		$f = Forms::get( (int) $req['id'] );

		return $f ? new \WP_REST_Response( $f, 200 ) : new \WP_REST_Response( array( 'message' => 'Not found' ), 404 );
	}

	/**
	 * Save from the builder.
	 *
	 * @param \WP_REST_Request $req Request.
	 * @return \WP_REST_Response
	 */
	public static function save_form( \WP_REST_Request $req ): \WP_REST_Response {
		$j  = $req->get_json_params();
		$id = Forms::save( (int) $req['id'], is_array( $j ) ? $j : array() );

		if ( $id < 1 ) {
			return new \WP_REST_Response( array( 'message' => __( 'The form could not be saved.', 'weaxen-forms' ) ), 400 );
		}

		return new \WP_REST_Response( Forms::get( $id ), 200 );
	}
}
