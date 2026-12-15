<?php
/**
 * Emails after a submission: the notification to you and the optional reply to the visitor.
 *
 * @package WeaxenForms
 */

namespace WeaxenForms;

defined( 'ABSPATH' ) || exit;

/**
 * Class Notify
 */
final class Notify {

	/**
	 * Fill {tags} in a template.
	 *
	 * @param string              $text   Template.
	 * @param array<string,mixed> $form   Form.
	 * @param array<string,mixed> $data   Answers.
	 * @param array<string,string> $labels Labels.
	 * @param int                 $entry  Entry ID.
	 * @return string
	 */
	public static function fill( string $text, array $form, array $data, array $labels, int $entry ): string {
		$all = '';

		foreach ( $data as $k => $v ) {
			$all .= ( $labels[ $k ] ?? $k ) . ': ' . Entries::text( $v ) . "\n";
		}

		$text = str_replace(
			array( '{form_title}', '{site_name}', '{all_fields}', '{entry_id}' ),
			array( (string) $form['title'], wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ), rtrim( $all ), (string) $entry ),
			$text
		);

		return (string) preg_replace_callback(
			'/\{field:([a-z0-9_]+)\}/',
			static function ( $m ) use ( $data ) {
				return Entries::text( $data[ $m[1] ] ?? '' );
			},
			$text
		);
	}

	/**
	 * One line with no line breaks, for a subject or a header value.
	 *
	 * @param string $s Text.
	 * @return string
	 */
	private static function line( string $s ): string {
		return trim( (string) preg_replace( '/[\r\n]+/', ' ', $s ) );
	}

	/**
	 * Send what the form's settings ask for.
	 *
	 * @param array<string,mixed>  $form   Form.
	 * @param array<string,mixed>  $data   Answers.
	 * @param array<string,string> $labels Labels.
	 * @param int                  $entry  Entry ID.
	 * @return void
	 */
	public static function send( array $form, array $data, array $labels, int $entry ): void {
		$s = $form['settings'];

		if ( ! empty( $s['notify_on'] ) ) {
			$to = '' !== (string) $s['notify_to'] ? (string) $s['notify_to'] : (string) get_option( 'admin_email' );
			$h  = array( 'Content-Type: text/plain; charset=UTF-8' );

			foreach ( $form['fields'] as $f ) {
				if ( 'email' === $f['type'] && ! empty( $data[ $f['name'] ] ) && is_email( (string) $data[ $f['name'] ] ) ) {
					$h[] = 'Reply-To: ' . self::line( (string) $data[ $f['name'] ] );
					break;
				}
			}

			$body = self::fill( "{all_fields}\n\n--\n{form_title} (entry {entry_id})", $form, $data, $labels, $entry );
			wp_mail( $to, self::line( self::fill( (string) $s['notify_subject'], $form, $data, $labels, $entry ) ), $body, $h );
		}

		if ( ! empty( $s['reply_on'] ) && '' !== (string) $s['reply_field'] ) {
			$addr = (string) ( $data[ $s['reply_field'] ] ?? '' );

			if ( is_email( $addr ) ) {
				wp_mail(
					$addr,
					self::line( self::fill( (string) $s['reply_subject'], $form, $data, $labels, $entry ) ),
					self::fill( (string) $s['reply_message'], $form, $data, $labels, $entry ),
					array( 'Content-Type: text/plain; charset=UTF-8' )
				);
			}
		}
	}
}
