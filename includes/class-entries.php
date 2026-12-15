<?php
/**
 * Entries: saved submissions.
 *
 * @package WeaxenForms
 */

namespace WeaxenForms;

defined( 'ABSPATH' ) || exit;

/**
 * Class Entries
 */
final class Entries {

	/**
	 * Save an entry.
	 *
	 * @param int                 $form_id Form ID.
	 * @param array<string,mixed> $data    Answers by field name.
	 * @param array<string,string> $labels Field labels by name, as they were when sent.
	 * @param string              $ip      Visitor IP, or empty when the form does not keep it.
	 * @param string              $url     Page the form was on.
	 * @return int Entry ID.
	 */
	public static function add( int $form_id, array $data, array $labels, string $ip = '', string $url = '' ): int {
		global $wpdb;

		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
			Schema::table( 'entries' ),
			array(
				'form_id'    => $form_id,
				'data'       => (string) wp_json_encode( $data ),
				'labels'     => (string) wp_json_encode( $labels ),
				'status'     => 'unread',
				'ip'         => substr( $ip, 0, 45 ),
				'user_id'    => get_current_user_id(),
				'source_url' => substr( esc_url_raw( $url ), 0, 255 ),
				'created_at' => gmdate( 'Y-m-d H:i:s' ),
			)
		);

		return (int) $wpdb->insert_id;
	}

	/**
	 * Hydrate.
	 *
	 * @param array<string,mixed> $r Row.
	 * @return array<string,mixed>
	 */
	private static function hydrate( array $r ): array {
		$d = json_decode( (string) $r['data'], true );
		$l = json_decode( (string) $r['labels'], true );

		return array(
			'id'      => (int) $r['id'],
			'form_id' => (int) $r['form_id'],
			'data'    => is_array( $d ) ? $d : array(),
			'labels'  => is_array( $l ) ? $l : array(),
			'status'  => (string) $r['status'],
			'ip'      => (string) $r['ip'],
			'user_id' => (int) $r['user_id'],
			'url'     => (string) $r['source_url'],
			'created' => (string) $r['created_at'],
		);
	}

	/**
	 * One entry.
	 *
	 * @param int $id Entry ID.
	 * @return array<string,mixed>|null
	 */
	public static function get( int $id ): ?array {
		global $wpdb;

		$r = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Schema::table( 'entries' ), $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table, read fresh on purpose.

		return is_array( $r ) ? self::hydrate( $r ) : null;
	}

	/**
	 * Entries of a form, newest first.
	 *
	 * @param int    $form_id Form ID.
	 * @param string $status  all|unread|read.
	 * @param string $search  Text to look for in the answers.
	 * @param int    $page    Page, from 1.
	 * @param int    $per     Per page, 0 for everything (export).
	 * @return array{rows:array<int,array<string,mixed>>,total:int}
	 */
	public static function query( int $form_id, string $status = 'all', string $search = '', int $page = 1, int $per = 20 ): array {
		global $wpdb;

		$t      = Schema::table( 'entries' );
		$status = in_array( $status, array( 'unread', 'read' ), true ) ? $status : '';
		$like   = '' !== $search ? '%' . $wpdb->esc_like( $search ) . '%' : '';
		$limit  = $per > 0 ? $per : 1000000000; // 0 means everything (export).
		$offset = $per > 0 ? max( 0, ( $page - 1 ) * $per ) : 0;

		// One fixed query: an empty status or search simply matches everything.
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE form_id = %d AND ( %s = '' OR status = %s ) AND ( %s = '' OR data LIKE %s )", $t, $form_id, $status, $status, $like, $like ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE form_id = %d AND ( %s = '' OR status = %s ) AND ( %s = '' OR data LIKE %s ) ORDER BY id DESC LIMIT %d OFFSET %d", $t, $form_id, $status, $status, $like, $like, $limit, $offset ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.

		return array( 'rows' => array_map( array( __CLASS__, 'hydrate' ), is_array( $rows ) ? $rows : array() ), 'total' => $total );
	}

	/**
	 * Counts for the forms list: total and unread by form.
	 *
	 * @return array<int,array{total:int,unread:int}>
	 */
	public static function counts(): array {
		global $wpdb;

		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT form_id, COUNT(*) AS n, SUM(status = \'unread\') AS u FROM %i GROUP BY form_id', Schema::table( 'entries' ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
		$out  = array();

		foreach ( is_array( $rows ) ? $rows : array() as $r ) {
			$out[ (int) $r['form_id'] ] = array( 'total' => (int) $r['n'], 'unread' => (int) $r['u'] );
		}

		return $out;
	}

	/**
	 * Mark read or unread.
	 *
	 * @param int  $id   Entry ID.
	 * @param bool $read Read state.
	 * @return void
	 */
	public static function set_read( int $id, bool $read ): void {
		global $wpdb;

		$wpdb->update( Schema::table( 'entries' ), array( 'status' => $read ? 'read' : 'unread' ), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
	}

	/**
	 * Delete.
	 *
	 * @param int $id Entry ID.
	 * @return void
	 */
	public static function delete( int $id ): void {
		global $wpdb;

		$e = self::get( $id );

		if ( $e ) {
			Uploads::remove_entry_files( $e['data'] );
		}

		$wpdb->delete( Schema::table( 'entries' ), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
	}

	/**
	 * An answer as text.
	 *
	 * @param mixed $v Value.
	 * @return string
	 */
	public static function text( $v ): string {
		if ( Uploads::is_file_value( $v ) ) {
			return (string) $v['name'] . ' (' . Uploads::size( (int) ( $v['size'] ?? 0 ) ) . ')';
		}

		if ( Fields::is_name_value( $v ) ) {
			return Fields::name_text( $v );
		}

		return is_array( $v ) ? implode( ', ', array_map( 'strval', $v ) ) : (string) $v;
	}

	/**
	 * A cell safe to open in a spreadsheet: values that start with = + - @ or a tab would run as formulas.
	 *
	 * @param string $s Text.
	 * @return string
	 */
	public static function csv_safe( string $s ): string {
		return preg_match( '/^[=+\-@\t\r]/', $s ) ? "'" . $s : $s;
	}
}
