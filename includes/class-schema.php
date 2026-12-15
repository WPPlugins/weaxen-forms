<?php
/**
 * Database tables: forms and entries.
 *
 * @package WeaxenForms
 */

namespace WeaxenForms;

defined( 'ABSPATH' ) || exit;

/**
 * Class Schema
 */
final class Schema {

	/**
	 * Table name.
	 *
	 * @param string $short forms|entries.
	 * @return string
	 */
	public static function table( string $short ): string {
		global $wpdb;

		return $wpdb->prefix . 'wxfo_' . $short;
	}

	/**
	 * CREATE TABLE statements.
	 *
	 * @return string[]
	 */
	public static function statements(): array {
		global $wpdb;

		$c = $wpdb->get_charset_collate();
		$f = self::table( 'forms' );
		$e = self::table( 'entries' );

		return array(
			"CREATE TABLE {$f} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  title varchar(190) NOT NULL DEFAULT '',
  status varchar(12) NOT NULL DEFAULT 'draft',
  fields longtext NULL,
  settings longtext NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY status (status)
) {$c};",
			"CREATE TABLE {$e} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  form_id bigint(20) unsigned NOT NULL,
  data longtext NULL,
  labels longtext NULL,
  status varchar(10) NOT NULL DEFAULT 'unread',
  ip varchar(45) NOT NULL DEFAULT '',
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  source_url varchar(255) NOT NULL DEFAULT '',
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY form_status (form_id,status),
  KEY form_created (form_id,created_at)
) {$c};",
		);
	}

	/**
	 * Create or update tables.
	 *
	 * @return void
	 */
	public static function install(): void {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		foreach ( self::statements() as $sql ) {
			dbDelta( $sql );
		}

		update_option( 'wxfo_db_version', WXFO_DB_VERSION, false );
	}
}
