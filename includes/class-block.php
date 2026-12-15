<?php
/**
 * Gutenberg block. A dynamic block: the page stores only the form ID and style choices, and the form is drawn
 * by the same Renderer as the shortcode, so a change to the form shows everywhere at once.
 *
 * @package WeaxenForms
 */

namespace WeaxenForms;

defined( 'ABSPATH' ) || exit;

/**
 * Class Block
 */
final class Block {

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'init', array( __CLASS__, 'init' ) );
	}

	/**
	 * Register the block and its editor script.
	 *
	 * @return void
	 */
	public static function init(): void {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}

		wp_register_script( 'wxfo-block-editor', WXFO_URL . 'blocks/form/editor.js', array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n', 'wp-server-side-render' ), WXFO_VERSION, true );
		wp_register_style( 'wxfo-block-editor', WXFO_URL . 'blocks/form/editor.css', array(), WXFO_VERSION );

		register_block_type( WXFO_DIR . 'blocks/form', array( 'render_callback' => array( __CLASS__, 'render' ), 'editor_style' => 'wxfo-block-editor' ) );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'editor_data' ) );
		add_action( 'enqueue_block_assets', array( __CLASS__, 'editor_frame_styles' ) );
	}

	/**
	 * The editor draws pages in a frame, so the form stylesheet has to be loaded there as well.
	 *
	 * @return void
	 */
	public static function editor_frame_styles(): void {
		if ( is_admin() ) {
			wp_enqueue_style( 'wxfo-front-editor', WXFO_URL . 'assets/css/front.css', array(), WXFO_VERSION );
		}
	}

	/**
	 * The list of forms for the picker.
	 *
	 * @return void
	 */
	public static function editor_data(): void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}

		$forms = array();

		foreach ( Forms::all() as $f ) {
			$forms[] = array( 'id' => (int) $f['id'], 'title' => (string) $f['title'], 'status' => (string) $f['status'] );
		}

		wp_add_inline_script( 'wxfo-block-editor', 'window.WXFO_BLOCK=' . wp_json_encode( array( 'forms' => $forms, 'newUrl' => current_user_can( Plugin::cap() ) ? Admin::url( Admin::SLUG, array( 'new' => 1 ) ) : '' ) ) . ';', 'before' );
	}

	/**
	 * Draw the block.
	 *
	 * @param array<string,mixed> $a Attributes.
	 * @return string
	 */
	public static function render( array $a ): string {
		$id = (int) ( $a['formId'] ?? 0 );

		if ( $id < 1 ) {
			return current_user_can( 'edit_posts' ) ? '<p class="wxfo-note"><em>' . esc_html__( 'Choose a form in the block settings.', 'weaxen-forms' ) . '</em></p>' : '';
		}

		$vars = Renderer::vars(
			array(
				'primary'    => $a['primary'] ?? '',
				'label'      => $a['label'] ?? '',
				'input_bg'   => $a['inputBg'] ?? '',
				'input_text' => $a['inputText'] ?? '',
				'border'     => $a['border'] ?? '',
				'btn_text'   => $a['btnText'] ?? '',
				'radius'     => $a['radius'] ?? '',
				'gap'        => $a['gap'] ?? '',
			)
		);

		$html = Renderer::render( $id, array( 'vars' => $vars ) );

		return '' === $html ? '' : '<div ' . get_block_wrapper_attributes( array( 'class' => 'wxfo-block' ) ) . '>' . $html . '</div>';
	}
}
