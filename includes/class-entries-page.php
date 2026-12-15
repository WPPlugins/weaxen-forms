<?php
/**
 * Entries screen: pick a form, search and filter its entries, read one, export all as CSV.
 *
 * @package WeaxenForms
 */

namespace WeaxenForms;

defined( 'ABSPATH' ) || exit;

/**
 * Class Entries_Page
 */
final class Entries_Page {

	const SLUG = 'wxfo-entries';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'admin_post_wxfo_entry', array( __CLASS__, 'handle_entry' ) );
		add_action( 'admin_post_wxfo_export', array( __CLASS__, 'handle_export' ) );
		add_action( 'admin_post_wxfo_file', array( __CLASS__, 'handle_file' ) );
	}

	/**
	 * Mark read or unread, or delete.
	 *
	 * @return void
	 */
	public static function handle_entry(): void {
		if ( ! current_user_can( Plugin::cap() ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'weaxen-forms' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( 'wxfo_entry' );
		$id  = absint( $_POST['entry'] ?? 0 );
		$e   = Entries::get( $id );
		$op  = sanitize_key( (string) wp_unslash( $_POST['op'] ?? '' ) );
		$to  = Admin::url( self::SLUG, array( 'form' => $e ? $e['form_id'] : 0 ) );

		if ( $e ) {
			if ( 'delete' === $op ) {
				Entries::delete( $id );
			} elseif ( 'unread' === $op ) {
				Entries::set_read( $id, false );
			} elseif ( 'read' === $op ) {
				Entries::set_read( $id, true );
			}
		}

		wp_safe_redirect( $to );
		exit;
	}

	/**
	 * Send an uploaded file to someone allowed to read entries. The file's real location is never shown.
	 *
	 * @return void
	 */
	public static function handle_file(): void {
		if ( ! current_user_can( Plugin::cap() ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'weaxen-forms' ), '', array( 'response' => 403 ) );
		}

		$id    = isset( $_GET['entry'] ) ? absint( $_GET['entry'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked on the next line.
		check_admin_referer( 'wxfo_file_' . $id );
		$field = isset( $_GET['field'] ) ? sanitize_key( wp_unslash( $_GET['field'] ) ) : '';
		$e     = Entries::get( $id );
		$v     = $e ? ( $e['data'][ $field ] ?? null ) : null;
		$path  = Uploads::is_file_value( $v ) ? Uploads::path( (string) $v['file'] ) : '';

		if ( '' === $path ) {
			wp_die( esc_html__( 'That file no longer exists.', 'weaxen-forms' ), '', array( 'response' => 404 ) );
		}

		nocache_headers();
		header( 'Content-Type: application/octet-stream' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Disposition: attachment; filename="' . str_replace( '"', '', sanitize_file_name( (string) $v['name'] ) ) . '"' );
		header( 'Content-Length: ' . (int) filesize( $path ) );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- streaming a private download.
		exit;
	}

	/**
	 * CSV of every entry of a form (with the current search and filter).
	 *
	 * @return void
	 */
	public static function handle_export(): void {
		if ( ! current_user_can( Plugin::cap() ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'weaxen-forms' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( 'wxfo_export' );
		$form = Forms::get( absint( $_POST['form'] ?? 0 ) );

		if ( ! $form ) {
			wp_die( esc_html__( 'That form does not exist.', 'weaxen-forms' ) );
		}

		$cols = array();
		$lab  = array();

		foreach ( $form['fields'] as $f ) {
			if ( Fields::collects( (string) $f['type'] ) ) {
				$cols[]            = (string) $f['name'];
				$lab[ $f['name'] ] = '' !== (string) $f['label'] ? (string) $f['label'] : (string) $f['name'];
			}
		}

		$q = Entries::query( (int) $form['id'], 'all', '', 1, 0 );

		// Answers to fields that were later removed still belong in the file.
		foreach ( $q['rows'] as $r ) {
			foreach ( $r['data'] as $k => $v ) {
				if ( ! in_array( $k, $cols, true ) ) {
					$cols[]    = (string) $k;
					$lab[ $k ] = (string) ( $r['labels'][ $k ] ?? $k );
				}
			}
		}

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( 'weaxen-form-' . $form['id'] . '-' . gmdate( 'Y-m-d' ) . '.csv' ) . '"' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming a download.
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		fputcsv( $out, array_merge( array( 'ID', 'Date (UTC)', 'Status' ), array_map( array( Entries::class, 'csv_safe' ), array_values( $lab ) ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fputcsv

		foreach ( $q['rows'] as $r ) {
			$row = array( $r['id'], $r['created'], $r['status'] );

			foreach ( $cols as $c ) {
				$row[] = Entries::csv_safe( Entries::text( $r['data'][ $c ] ?? '' ) );
			}

			fputcsv( $out, $row ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fputcsv
		}

		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	/**
	 * Render.
	 *
	 * @return void
	 */
	public static function render(): void {
		if ( ! current_user_can( Plugin::cap() ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'weaxen-forms' ) );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display filters only.
		$fid    = isset( $_GET['form'] ) ? absint( $_GET['form'] ) : 0;
		$eid    = isset( $_GET['entry'] ) ? absint( $_GET['entry'] ) : 0;
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'all';
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$page   = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		// phpcs:enable

		echo '<div class="wrap wxfo-admin"><h1>' . esc_html__( 'Entries', 'weaxen-forms' ) . '</h1>';

		$forms = Forms::all();

		if ( ! $forms ) {
			echo '<p>' . esc_html__( 'No forms yet.', 'weaxen-forms' ) . ' <a href="' . esc_url( Admin::url() ) . '">' . esc_html__( 'Create one', 'weaxen-forms' ) . '</a></p></div>';

			return;
		}

		if ( ! $fid ) {
			$fid = (int) $forms[0]['id'];
		}

		echo '<form method="get" style="margin:12px 0"><input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '" /><select name="form" onchange="this.form.submit()">';

		foreach ( $forms as $f ) {
			echo '<option value="' . (int) $f['id'] . '"' . selected( $fid, $f['id'], false ) . '>' . esc_html( $f['title'] ) . '</option>';
		}

		echo '</select> <noscript><button class="button">' . esc_html__( 'Show', 'weaxen-forms' ) . '</button></noscript></form>';
		$form = Forms::get( $fid );

		if ( ! $form ) {
			echo '</div>';

			return;
		}

		if ( $eid ) {
			self::render_entry( $form, $eid );
			echo '</div>';

			return;
		}

		$q    = Entries::query( $fid, $status, $search, $page, 20 );
		$cols = array();

		foreach ( $form['fields'] as $f ) {
			if ( Fields::collects( (string) $f['type'] ) && count( $cols ) < 4 ) {
				$cols[] = $f;
			}
		}

		echo '<form method="get" class="wxfo-filters"><input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '" /><input type="hidden" name="form" value="' . (int) $fid . '" /><select name="status">';

		foreach ( array( 'all' => __( 'All', 'weaxen-forms' ), 'unread' => __( 'Unread', 'weaxen-forms' ), 'read' => __( 'Read', 'weaxen-forms' ) ) as $k => $l ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $status, $k, false ) . '>' . esc_html( $l ) . '</option>';
		}

		echo '</select> <input type="search" name="s" value="' . esc_attr( $search ) . '" placeholder="' . esc_attr__( 'Search answers', 'weaxen-forms' ) . '" /> <button class="button">' . esc_html__( 'Filter', 'weaxen-forms' ) . '</button></form>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin:8px 0">';
		wp_nonce_field( 'wxfo_export' );
		echo '<input type="hidden" name="action" value="wxfo_export" /><input type="hidden" name="form" value="' . (int) $fid . '" /><button class="button">' . esc_html__( 'Download all as CSV', 'weaxen-forms' ) . '</button></form>';

		if ( ! $q['rows'] ) {
			echo '<p>' . esc_html__( 'No entries match.', 'weaxen-forms' ) . '</p></div>';

			return;
		}

		echo '<table class="widefat striped"><thead><tr><th>#</th><th>' . esc_html__( 'Date', 'weaxen-forms' ) . '</th>';

		foreach ( $cols as $c ) {
			echo '<th>' . esc_html( '' !== (string) $c['label'] ? (string) $c['label'] : (string) $c['name'] ) . '</th>';
		}

		echo '<th></th></tr></thead><tbody>';

		foreach ( $q['rows'] as $r ) {
			$view = Admin::url( self::SLUG, array( 'form' => $fid, 'entry' => $r['id'] ) );
			echo '<tr' . ( 'unread' === $r['status'] ? ' style="font-weight:600"' : '' ) . '><td>' . (int) $r['id'] . '</td><td>' . esc_html( mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), get_date_from_gmt( $r['created'] ) ) ) . '</td>';

			foreach ( $cols as $c ) {
				echo '<td>' . esc_html( wp_html_excerpt( Entries::text( $r['data'][ $c['name'] ] ?? '' ), 60, '…' ) ) . '</td>';
			}

			echo '<td style="text-align:right"><a class="button button-small" href="' . esc_url( $view ) . '">' . esc_html__( 'View', 'weaxen-forms' ) . '</a></td></tr>';
		}

		echo '</tbody></table>';
		$pages = (int) ceil( $q['total'] / 20 );

		if ( $pages > 1 ) {
			echo '<p class="wxfo-pager">';

			for ( $i = 1; $i <= $pages; $i++ ) {
				echo $i === $page ? '<strong>' . (int) $i . '</strong> ' : '<a href="' . esc_url( Admin::url( self::SLUG, array( 'form' => $fid, 'status' => $status, 's' => $search, 'paged' => $i ) ) ) . '">' . (int) $i . '</a> ';
			}

			echo '</p>';
		}

		echo '</div>';
	}

	/**
	 * One entry in full. Opening it marks it read.
	 *
	 * @param array<string,mixed> $form Form.
	 * @param int                 $id   Entry ID.
	 * @return void
	 */
	private static function render_entry( array $form, int $id ): void {
		$e = Entries::get( $id );

		if ( ! $e || (int) $e['form_id'] !== (int) $form['id'] ) {
			echo '<p>' . esc_html__( 'That entry does not exist.', 'weaxen-forms' ) . '</p>';

			return;
		}

		if ( 'unread' === $e['status'] ) {
			Entries::set_read( $id, true );
		}

		echo '<p><a href="' . esc_url( Admin::url( self::SLUG, array( 'form' => $form['id'] ) ) ) . '">&larr; ' . esc_html__( 'All entries', 'weaxen-forms' ) . '</a></p><table class="widefat striped" style="max-width:720px"><tbody>';
		echo '<tr><th>' . esc_html__( 'Received', 'weaxen-forms' ) . '</th><td>' . esc_html( mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), get_date_from_gmt( $e['created'] ) ) ) . '</td></tr>';

		foreach ( $e['data'] as $k => $v ) {
			if ( Uploads::is_file_value( $v ) ) {
				$link = wp_nonce_url( add_query_arg( array( 'action' => 'wxfo_file', 'entry' => $id, 'field' => $k ), admin_url( 'admin-post.php' ) ), 'wxfo_file_' . $id );
				echo '<tr><th>' . esc_html( (string) ( $e['labels'][ $k ] ?? $k ) ) . '</th><td><a href="' . esc_url( $link ) . '">' . esc_html( Entries::text( $v ) ) . '</a></td></tr>';
				continue;
			}

			echo '<tr><th>' . esc_html( (string) ( $e['labels'][ $k ] ?? $k ) ) . '</th><td>' . nl2br( esc_html( Entries::text( $v ) ) ) . '</td></tr>';
		}

		if ( '' !== $e['url'] ) {
			echo '<tr><th>' . esc_html__( 'Sent from', 'weaxen-forms' ) . '</th><td><a href="' . esc_url( $e['url'] ) . '" rel="noopener noreferrer">' . esc_html( $e['url'] ) . '</a></td></tr>';
		}

		if ( '' !== $e['ip'] ) {
			echo '<tr><th>' . esc_html__( 'IP address', 'weaxen-forms' ) . '</th><td>' . esc_html( $e['ip'] ) . '</td></tr>';
		}

		echo '</tbody></table>';

		foreach ( array( 'unread' => __( 'Mark as unread', 'weaxen-forms' ), 'delete' => __( 'Delete entry', 'weaxen-forms' ) ) as $op => $label ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin:10px 6px 0 0"' . ( 'delete' === $op ? ' onsubmit="return confirm(\'' . esc_js( __( 'Delete this entry?', 'weaxen-forms' ) ) . '\')"' : '' ) . '>';
			wp_nonce_field( 'wxfo_entry' );
			echo '<input type="hidden" name="action" value="wxfo_entry" /><input type="hidden" name="entry" value="' . (int) $id . '" /><input type="hidden" name="op" value="' . esc_attr( $op ) . '" /><button class="button' . ( 'delete' === $op ? ' button-link-delete' : '' ) . '">' . esc_html( $label ) . '</button></form>';
		}
	}
}
