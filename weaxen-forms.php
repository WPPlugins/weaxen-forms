<?php
/**
 * Plugin Name:       Weaxen Forms
 * Plugin URI:        https://weaxen.com/product/weaxen-forms
 * Description:       Build contact, enquiry and signup forms with a drag-and-drop builder, keep every entry, and send each submission to Weaxen Automator or any other plugin.
 * Version:           0.5.3
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            Weaxen
 * Author URI:        https://weaxen.com/about-us/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       weaxen-forms
 * Domain Path:       /languages
 *
 * @package WeaxenForms
 */

defined( 'ABSPATH' ) || exit;

define( 'WXFO_VERSION', '0.5.3' );
define( 'WXFO_DB_VERSION', '1' );
define( 'WXFO_FILE', __FILE__ );
define( 'WXFO_DIR', plugin_dir_path( __FILE__ ) );
define( 'WXFO_URL', plugin_dir_url( __FILE__ ) );

/**
 * Classes live in includes/class-<name>.php: WeaxenForms\Entries_Page is includes/class-entries-page.php.
 */
spl_autoload_register(
	static function ( $class ) {
		if ( 0 !== strpos( $class, 'WeaxenForms\\' ) ) {
			return;
		}

		$slug = strtolower( str_replace( '_', '-', substr( $class, strlen( 'WeaxenForms\\' ) ) ) );
		$file = WXFO_DIR . 'includes/class-' . $slug . '.php';

		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

require_once WXFO_DIR . 'includes/functions.php';

register_activation_hook( __FILE__, array( 'WeaxenForms\\Schema', 'install' ) );
add_action( 'plugins_loaded', array( 'WeaxenForms\\Plugin', 'boot' ) );
