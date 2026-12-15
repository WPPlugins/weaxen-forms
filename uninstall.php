<?php
/**
 * Removes data only when the owner asked for it on the Forms screen.
 *
 * @package WeaxenForms
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

if ( ! (int) get_option( 'wxfo_delete_data', 0 ) ) {
	return;
}

global $wpdb;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}wxfo_entries" );
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}wxfo_forms" );
// phpcs:enable

// Uploaded files: the private folder and everything in it.
$wxfo_u = wp_upload_dir( null, false );

if ( ! empty( $wxfo_u['basedir'] ) && is_dir( $wxfo_u['basedir'] . '/weaxen-forms' ) ) {
	$wxfo_it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $wxfo_u['basedir'] . '/weaxen-forms', FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );

	foreach ( $wxfo_it as $wxfo_f ) {
		$wxfo_f->isDir() ? rmdir( $wxfo_f->getPathname() ) : wp_delete_file( $wxfo_f->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
	}

	rmdir( $wxfo_u['basedir'] . '/weaxen-forms' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
}

delete_option( 'wxfo_captcha' );
delete_option( 'wxfo_delete_data' );
delete_option( 'wxfo_db_version' );
