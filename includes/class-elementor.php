<?php
/**
 * Elementor integration: registers the widget when Elementor is active. The widget class itself lives in
 * integrations/elementor-widget.php, which is loaded only then, because it extends an Elementor class.
 *
 * @package WeaxenForms
 */

namespace WeaxenForms;

defined( 'ABSPATH' ) || exit;

/**
 * Class Elementor
 */
final class Elementor {

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'elementor/widgets/register', array( __CLASS__, 'widgets' ) );
	}

	/**
	 * Add the widget.
	 *
	 * @param object $manager Elementor widgets manager.
	 * @return void
	 */
	public static function widgets( $manager ): void {
		if ( ! class_exists( '\Elementor\Widget_Base' ) ) {
			return;
		}

		require_once WXFO_DIR . 'integrations/elementor-widget.php';
		$manager->register( new \WeaxenForms\Integrations\Elementor_Widget() );
	}

	/**
	 * Choices for the form picker: ID => title.
	 *
	 * @return array<int|string,string>
	 */
	public static function choices(): array {
		$out = array( '' => __( 'Choose a form…', 'weaxen-forms' ) );

		foreach ( Forms::all() as $f ) {
			$out[ (int) $f['id'] ] = $f['title'] . ( 'published' === $f['status'] ? '' : ' (' . __( 'draft', 'weaxen-forms' ) . ')' );
		}

		return $out;
	}
}
