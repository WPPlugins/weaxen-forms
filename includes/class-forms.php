<?php
/**
 * Forms: storage, cleaning of what the builder sends, starter templates.
 *
 * @package WeaxenForms
 */

namespace WeaxenForms;

defined( 'ABSPATH' ) || exit;

/**
 * Class Forms
 */
final class Forms {

	const MAX_FIELDS = 60;

	/**
	 * Default settings.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults(): array {
		return array(
			'button_text'     => __( 'Send', 'weaxen-forms' ),
			'button_align'    => 'left',
			'confirm_type'    => 'message',
			'confirm_message' => __( 'Thank you. We have received your message.', 'weaxen-forms' ),
			'confirm_url'     => '',
			'notify_on'       => 1,
			'notify_to'       => '',
			'notify_subject'  => __( 'New submission: {form_title}', 'weaxen-forms' ),
			'reply_on'        => 0,
			'reply_field'     => '',
			'reply_subject'   => __( 'We received your message', 'weaxen-forms' ),
			'reply_message'   => __( "Hello,\n\nThank you for getting in touch. We have your message and will reply soon.\n\n{site_name}", 'weaxen-forms' ),
			'store_ip'        => 0,
			'captcha'         => 0,
			'steps_progress'  => 'bar',
			'steps_next'      => __( 'Next', 'weaxen-forms' ),
			'steps_prev'      => __( 'Back', 'weaxen-forms' ),
			'style'           => array( 'primary' => '', 'radius' => '', 'gap' => '' ),
		);
	}

	/**
	 * Clean settings from the builder.
	 *
	 * @param array<string,mixed> $raw Raw settings.
	 * @return array<string,mixed>
	 */
	public static function clean_settings( array $raw ): array {
		$d   = self::defaults();
		$out = array();

		$out['button_text']   = substr( sanitize_text_field( (string) ( $raw['button_text'] ?? $d['button_text'] ) ), 0, 60 );
		$out['button_text']   = '' === $out['button_text'] ? (string) $d['button_text'] : $out['button_text'];
		$out['button_align']  = in_array( $raw['button_align'] ?? '', array( 'left', 'center', 'right', 'full' ), true ) ? (string) $raw['button_align'] : 'left';
		$out['confirm_type']  = 'redirect' === ( $raw['confirm_type'] ?? '' ) ? 'redirect' : 'message';
		$out['confirm_message'] = substr( sanitize_textarea_field( (string) ( $raw['confirm_message'] ?? $d['confirm_message'] ) ), 0, 1000 );
		$out['confirm_url']   = substr( esc_url_raw( trim( (string) ( $raw['confirm_url'] ?? '' ) ), array( 'http', 'https' ) ), 0, 500 );

		if ( 'redirect' === $out['confirm_type'] && '' === $out['confirm_url'] ) {
			$out['confirm_type'] = 'message';
		}

		$out['notify_on']      = empty( $raw['notify_on'] ) ? 0 : 1;
		$out['notify_to']      = self::emails( (string) ( $raw['notify_to'] ?? '' ) );
		$out['notify_subject'] = substr( sanitize_text_field( (string) ( $raw['notify_subject'] ?? $d['notify_subject'] ) ), 0, 190 );
		$out['reply_on']       = empty( $raw['reply_on'] ) ? 0 : 1;
		$out['reply_field']    = self::slugless( (string) ( $raw['reply_field'] ?? '' ) );
		$out['reply_subject']  = substr( sanitize_text_field( (string) ( $raw['reply_subject'] ?? $d['reply_subject'] ) ), 0, 190 );
		$out['reply_message']  = substr( sanitize_textarea_field( (string) ( $raw['reply_message'] ?? $d['reply_message'] ) ), 0, 3000 );
		$out['store_ip']       = empty( $raw['store_ip'] ) ? 0 : 1;
		$out['captcha']        = empty( $raw['captcha'] ) ? 0 : 1;
		$out['steps_progress'] = 'none' === ( $raw['steps_progress'] ?? '' ) ? 'none' : 'bar';
		$out['steps_next']     = substr( sanitize_text_field( (string) ( $raw['steps_next'] ?? $d['steps_next'] ) ), 0, 30 );
		$out['steps_next']     = '' === $out['steps_next'] ? (string) $d['steps_next'] : $out['steps_next'];
		$out['steps_prev']     = substr( sanitize_text_field( (string) ( $raw['steps_prev'] ?? $d['steps_prev'] ) ), 0, 30 );
		$out['steps_prev']     = '' === $out['steps_prev'] ? (string) $d['steps_prev'] : $out['steps_prev'];

		$st = is_array( $raw['style'] ?? null ) ? $raw['style'] : array();
		$pc = sanitize_hex_color( (string) ( $st['primary'] ?? '' ) );

		$out['style'] = array(
			'primary' => $pc ? $pc : '',
			'radius'  => isset( $st['radius'] ) && is_numeric( $st['radius'] ) ? (string) max( 0, min( 40, (int) $st['radius'] ) ) : '',
			'gap'     => isset( $st['gap'] ) && is_numeric( $st['gap'] ) ? (string) max( 4, min( 60, (int) $st['gap'] ) ) : '',
		);

		return $out;
	}

	/**
	 * Keep only characters allowed in a field name.
	 *
	 * @param string $s Text.
	 * @return string
	 */
	private static function slugless( string $s ): string {
		return substr( preg_replace( '/[^a-z0-9_]/', '', strtolower( $s ) ), 0, 40 );
	}

	/**
	 * A comma list of valid email addresses.
	 *
	 * @param string $s Text.
	 * @return string
	 */
	public static function emails( string $s ): string {
		$out = array();

		foreach ( preg_split( '/[\s,;]+/', $s ) as $e ) {
			$e = sanitize_email( $e );

			if ( '' !== $e && is_email( $e ) ) {
				$out[] = $e;
			}
		}

		return implode( ', ', array_slice( array_unique( $out ), 0, 5 ) );
	}

	/**
	 * Clean a list of fields.
	 *
	 * @param mixed $raw Raw list.
	 * @return array<int,array<string,mixed>>
	 */
	public static function clean_fields( $raw ): array {
		$out     = array();
		$used    = array();
		$earlier = array();

		foreach ( is_array( $raw ) ? $raw : array() as $r ) {
			$f = is_array( $r ) ? Fields::clean( $r, $used ) : null;

			if ( $f ) {
				// Conditions may only look at fields above, so nothing can depend on itself.
				if ( ! in_array( $f['type'], array( 'hidden', 'step' ), true ) ) {
					$logic = Logic::clean( $r['logic'] ?? array(), $earlier );

					if ( $logic ) {
						$f['logic'] = $logic;
					}
				}

				if ( isset( $f['name'] ) && Fields::collects( (string) $f['type'] ) ) {
					$earlier[] = (string) $f['name'];
				}

				$out[] = $f;
			}

			if ( count( $out ) >= self::MAX_FIELDS ) {
				break;
			}
		}

		return $out;
	}

	/**
	 * Hydrate a row.
	 *
	 * @param array<string,mixed> $r Row.
	 * @return array<string,mixed>
	 */
	private static function hydrate( array $r ): array {
		$fields   = json_decode( (string) $r['fields'], true );
		$settings = json_decode( (string) $r['settings'], true );

		return array(
			'id'       => (int) $r['id'],
			'title'    => (string) $r['title'],
			'status'   => (string) $r['status'],
			'fields'   => is_array( $fields ) ? $fields : array(),
			'settings' => array_merge( self::defaults(), is_array( $settings ) ? $settings : array() ),
			'created'  => (string) $r['created_at'],
			'updated'  => (string) $r['updated_at'],
		);
	}

	/**
	 * One form.
	 *
	 * @param int $id Form ID.
	 * @return array<string,mixed>|null
	 */
	public static function get( int $id ): ?array {
		global $wpdb;

		$r = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Schema::table( 'forms' ), $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table, read fresh on purpose.

		return is_array( $r ) ? self::hydrate( $r ) : null;
	}

	/**
	 * All forms, newest first, with entry counts.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function all(): array {
		global $wpdb;

		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT %d', Schema::table( 'forms' ), 500 ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.

		return array_map( array( __CLASS__, 'hydrate' ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * Save a form. ID 0 creates.
	 *
	 * @param int                 $id  Form ID.
	 * @param array<string,mixed> $in  Raw title, status, fields, settings.
	 * @return int The ID, or 0 on failure.
	 */
	public static function save( int $id, array $in ): int {
		global $wpdb;

		$title  = substr( trim( sanitize_text_field( (string) ( $in['title'] ?? '' ) ) ), 0, 190 );
		$title  = '' === $title ? __( 'Untitled form', 'weaxen-forms' ) : $title;
		$status = 'published' === ( $in['status'] ?? '' ) ? 'published' : 'draft';
		$fields = self::clean_fields( $in['fields'] ?? array() );
		$set    = self::clean_settings( is_array( $in['settings'] ?? null ) ? $in['settings'] : array() );
		$now    = gmdate( 'Y-m-d H:i:s' );
		$data   = array(
			'title'      => $title,
			'status'     => $status,
			'fields'     => (string) wp_json_encode( $fields ),
			'settings'   => (string) wp_json_encode( $set ),
			'updated_at' => $now,
		);

		if ( $id > 0 ) {
			if ( ! self::get( $id ) ) {
				return 0;
			}

			$wpdb->update( Schema::table( 'forms' ), $data, array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.

			return $id;
		}

		$data['created_at'] = $now;
		$wpdb->insert( Schema::table( 'forms' ), $data ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.

		return (int) $wpdb->insert_id;
	}

	/**
	 * Delete a form and its entries.
	 *
	 * @param int $id Form ID.
	 * @return void
	 */
	public static function delete( int $id ): void {
		global $wpdb;

		Uploads::remove_form( $id );
		$wpdb->delete( Schema::table( 'entries' ), array( 'form_id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
		$wpdb->delete( Schema::table( 'forms' ), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
	}

	/**
	 * Copy a form as a draft.
	 *
	 * @param int $id Form ID.
	 * @return int New ID.
	 */
	public static function duplicate( int $id ): int {
		$f = self::get( $id );

		if ( ! $f ) {
			return 0;
		}

		/* translators: %s: form title */
		return self::save( 0, array( 'title' => sprintf( __( '%s (copy)', 'weaxen-forms' ), $f['title'] ), 'status' => 'draft', 'fields' => $f['fields'], 'settings' => $f['settings'] ) );
	}

	/**
	 * Published forms with their answerable fields, for pickers in other plugins (Weaxen Automator, for one).
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function for_pickers(): array {
		$out = array();

		foreach ( self::all() as $f ) {
			if ( 'published' !== $f['status'] ) {
				continue;
			}

			$fields = array();

			foreach ( $f['fields'] as $x ) {
				if ( 'name' === $x['type'] ) {
					foreach ( Fields::part_keys() as $k => $key ) {
						if ( ! empty( $x['parts'][ $k ]['show'] ) ) {
							$fields[] = array( 'name' => (string) $x['name'] . '.' . $key, 'label' => (string) $x['label'] . ' – ' . (string) $x['parts'][ $k ]['label'], 'type' => 'text' );
						}
					}

					continue;
				}

				if ( Fields::collects( (string) $x['type'] ) && 'file' !== $x['type'] ) {
					$fields[] = array( 'name' => (string) $x['name'], 'label' => (string) $x['label'], 'type' => (string) $x['type'] );
				}
			}

			$out[] = array( 'id' => (int) $f['id'], 'title' => (string) $f['title'], 'fields' => $fields );
		}

		return $out;
	}

	/**
	 * Starter templates.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function templates(): array {
		$t = static function ( string $type, string $label, array $extra = array() ): array {
			return array_merge( array( 'type' => $type, 'label' => $label ), $extra );
		};

		return array(
			'blank'   => array(
				'label'  => __( 'Blank form', 'weaxen-forms' ),
				'desc'   => __( 'Start from nothing.', 'weaxen-forms' ),
				'fields' => array(),
				'set'    => array(),
			),
			'contact' => array(
				'label'  => __( 'Contact form', 'weaxen-forms' ),
				'desc'   => __( 'Name, email and a message.', 'weaxen-forms' ),
				'fields' => array(
					$t( 'name', __( 'Your name', 'weaxen-forms' ), array( 'name' => 'name' ) ),
					$t( 'email', __( 'Email address', 'weaxen-forms' ), array( 'name' => 'email', 'required' => 1 ) ),
					$t( 'textarea', __( 'Message', 'weaxen-forms' ), array( 'name' => 'message', 'required' => 1 ) ),
				),
				'set'    => array( 'reply_on' => 1, 'reply_field' => 'email' ),
			),
			'signup'  => array(
				'label'  => __( 'Newsletter signup', 'weaxen-forms' ),
				'desc'   => __( 'Name, email and a consent box.', 'weaxen-forms' ),
				'fields' => array(
					$t( 'name', __( 'Your name', 'weaxen-forms' ), array( 'name' => 'name', 'width' => 50, 'parts' => array( 'first' => array( 'required' => 0, 'label' => __( 'First name', 'weaxen-forms' ) ), 'last' => array( 'show' => 0 ) ) ) ),
					$t( 'email', __( 'Email address', 'weaxen-forms' ), array( 'name' => 'email', 'required' => 1, 'width' => 50 ) ),
					$t( 'consent', __( 'Yes, send me emails and I know I can unsubscribe at any time.', 'weaxen-forms' ), array( 'name' => 'consent', 'required' => 1 ) ),
				),
				'set'    => array( 'button_text' => __( 'Subscribe', 'weaxen-forms' ), 'confirm_message' => __( 'Thank you for subscribing.', 'weaxen-forms' ), 'notify_on' => 0 ),
			),
			'enquiry' => array(
				'label'  => __( 'Enquiry form', 'weaxen-forms' ),
				'desc'   => __( 'Name, email, phone, what they need, budget and details.', 'weaxen-forms' ),
				'fields' => array(
					$t( 'name', __( 'Your name', 'weaxen-forms' ), array( 'name' => 'name' ) ),
					$t( 'email', __( 'Email address', 'weaxen-forms' ), array( 'name' => 'email', 'required' => 1, 'width' => 50 ) ),
					$t( 'tel', __( 'Phone', 'weaxen-forms' ), array( 'name' => 'phone', 'width' => 50 ) ),
					$t( 'select', __( 'What do you need?', 'weaxen-forms' ), array( 'name' => 'service', 'required' => 1, 'width' => 50, 'options' => array( array( 'label' => __( 'A new website', 'weaxen-forms' ), 'value' => 'website' ), array( 'label' => __( 'SEO', 'weaxen-forms' ), 'value' => 'seo' ), array( 'label' => __( 'Something else', 'weaxen-forms' ), 'value' => 'other' ) ) ) ),
					$t( 'textarea', __( 'Tell us more', 'weaxen-forms' ), array( 'name' => 'details' ) ),
				),
				'set'    => array( 'reply_on' => 1, 'reply_field' => 'email', 'button_text' => __( 'Send enquiry', 'weaxen-forms' ) ),
			),
		);
	}

	/**
	 * Create a form from a template.
	 *
	 * @param string $key   Template key.
	 * @param string $title Title.
	 * @return int
	 */
	public static function from_template( string $key, string $title ): int {
		$all = self::templates();
		$tpl = $all[ $key ] ?? $all['blank'];

		return self::save(
			0,
			array(
				'title'    => '' !== $title ? $title : (string) $tpl['label'],
				'status'   => 'draft',
				'fields'   => $tpl['fields'],
				'settings' => array_merge( self::defaults(), $tpl['set'] ),
			)
		);
	}
}
