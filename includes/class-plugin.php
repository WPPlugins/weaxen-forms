<?php
/**
 * Boot.
 *
 * @package WeaxenForms
 */

namespace WeaxenForms;

defined( 'ABSPATH' ) || exit;

/**
 * Class Plugin
 */
final class Plugin {

	/**
	 * Start everything.
	 *
	 * @return void
	 */
	public static function boot(): void {
		if ( get_option( 'wxfo_db_version' ) !== WXFO_DB_VERSION ) {
			Schema::install();
		}

		Renderer::register();
		Submission::register();
		Rest::register();
		Block::register();
		Elementor::register();

		if ( is_admin() ) {
			Admin::register();
			Entries_Page::register();
		}
	}

	/**
	 * Capability needed to manage forms and read entries.
	 *
	 * @return string
	 */
	public static function cap(): string {
		return (string) apply_filters( 'wxfo_capability', 'manage_options' );
	}
}
