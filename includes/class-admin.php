<?php
/**
 * Admin: menu, the forms list, the template chooser, and the builder page that hosts the JavaScript builder.
 *
 * @package WeaxenForms
 */

namespace WeaxenForms;

defined( 'ABSPATH' ) || exit;

/**
 * Class Admin
 */
final class Admin {

	const SLUG    = 'wxfo';
	const BUILDER = 'wxfo-builder';
	const SETTINGS = 'wxfo-settings';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );

		foreach ( array( 'create', 'duplicate', 'delete', 'settings' ) as $a ) {
			add_action( 'admin_post_wxfo_' . $a, array( __CLASS__, 'handle_' . $a ) );
		}
	}

	/**
	 * Menu.
	 *
	 * @return void
	 */
	public static function menu(): void {
		$cap = Plugin::cap();

		add_menu_page( __( 'Weaxen Forms', 'weaxen-forms' ), __( 'Weaxen Forms', 'weaxen-forms' ), $cap, self::SLUG, array( __CLASS__, 'render_list' ), 'dashicons-feedback', 58 );
		add_submenu_page( self::SLUG, __( 'All forms', 'weaxen-forms' ), __( 'All forms', 'weaxen-forms' ), $cap, self::SLUG, array( __CLASS__, 'render_list' ) );
		add_submenu_page( self::SLUG, __( 'Entries', 'weaxen-forms' ), __( 'Entries', 'weaxen-forms' ), $cap, Entries_Page::SLUG, array( Entries_Page::class, 'render' ) );
		add_submenu_page( self::SLUG, __( 'Settings', 'weaxen-forms' ), __( 'Settings', 'weaxen-forms' ), $cap, self::SETTINGS, array( __CLASS__, 'render_settings' ) );
		add_submenu_page( '', __( 'Form builder', 'weaxen-forms' ), __( 'Form builder', 'weaxen-forms' ), $cap, self::BUILDER, array( __CLASS__, 'render_builder' ) );
	}

	/**
	 * Address of a screen.
	 *
	 * @param string              $page  Page slug.
	 * @param array<string,mixed> $extra Extra arguments.
	 * @return string
	 */
	public static function url( string $page = self::SLUG, array $extra = array() ): string {
		return add_query_arg( array_merge( array( 'page' => $page ), $extra ), admin_url( 'admin.php' ) );
	}

	/**
	 * Is this one of our screens?
	 *
	 * @param string $hook Hook suffix.
	 * @return bool
	 */
	private static function ours( string $hook ): bool {
		return false !== strpos( $hook, self::SLUG ) || false !== strpos( $hook, 'wxfo' );
	}

	/**
	 * Assets for the builder and shared admin styles.
	 *
	 * @param string $hook Hook suffix.
	 * @return void
	 */
	public static function assets( string $hook ): void {
		if ( ! self::ours( $hook ) ) {
			return;
		}

		wp_enqueue_style( 'wxfo-admin', WXFO_URL . 'assets/css/admin.css', array(), WXFO_VERSION );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';

		if ( self::BUILDER !== $page ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$id   = isset( $_GET['form'] ) ? absint( $_GET['form'] ) : 0;
		$form = $id ? Forms::get( $id ) : null;

		if ( ! $form ) {
			return;
		}

		wp_enqueue_style( 'wxfo-front', WXFO_URL . 'assets/css/front.css', array(), WXFO_VERSION );
		wp_enqueue_script( 'wxfo-builder', WXFO_URL . 'assets/js/builder.js', array(), WXFO_VERSION, true );

		$types = array();

		foreach ( Fields::types() as $k => $t ) {
			$types[] = array( 'key' => $k, 'label' => $t['label'], 'group' => $t['group'], 'input' => $t['input'], 'options' => $t['options'] );
		}

		wp_localize_script(
			'wxfo-builder',
			'WXFO',
			array(
				'rest'       => esc_url_raw( rest_url( Rest::NS . '/forms/' ) ),
				'nonce'      => wp_create_nonce( 'wp_rest' ),
				'form'       => $form,
				'types'      => $types,
				'listUrl'    => self::url(),
				'entriesUrl' => self::url( Entries_Page::SLUG, array( 'form' => $id ) ),
				'captchaReady' => Captcha::ready(),
				'settingsUrl'  => self::url( self::SETTINGS ),
				'ops'          => Logic::ops(),
				'maxMb'        => Uploads::server_max_mb(),
				'defaultTypes' => Uploads::default_extensions(),
				'safeTypes'    => Uploads::safe_extensions(),
				'countries'    => Countries::codes(),
				'siteCountry'  => Countries::site_default(),
				'dateFormats'  => Fields::date_formats(),
				'groups'     => array(
					'input'  => __( 'Text and numbers', 'weaxen-forms' ),
					'choice' => __( 'Choices', 'weaxen-forms' ),
					'layout' => __( 'Layout', 'weaxen-forms' ),
					'other'  => __( 'Other', 'weaxen-forms' ),
				),
			)
		);
	}

	/**
	 * Permission and nonce for a handler.
	 *
	 * @param string $action Nonce action.
	 * @return void
	 */
	private static function guard( string $action ): void {
		if ( ! current_user_can( Plugin::cap() ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'weaxen-forms' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( $action );
	}

	/**
	 * Create a form from a template and open the builder.
	 *
	 * @return void
	 */
	public static function handle_create(): void {
		self::guard( 'wxfo_create' );
		check_admin_referer( 'wxfo_create' ); // Also checked inside guard(); repeated here so the check is visible where input is read.
		$id = Forms::from_template( sanitize_key( (string) wp_unslash( $_POST['template'] ?? 'blank' ) ), sanitize_text_field( (string) wp_unslash( $_POST['title'] ?? '' ) ) );
		wp_safe_redirect( $id > 0 ? self::url( self::BUILDER, array( 'form' => $id ) ) : self::url() );
		exit;
	}

	/**
	 * Duplicate.
	 *
	 * @return void
	 */
	public static function handle_duplicate(): void {
		self::guard( 'wxfo_duplicate' );
		check_admin_referer( 'wxfo_duplicate' ); // Also checked inside guard(); repeated here so the check is visible where input is read.
		$id = Forms::duplicate( absint( $_POST['form'] ?? 0 ) );
		wp_safe_redirect( $id > 0 ? self::url( self::BUILDER, array( 'form' => $id ) ) : self::url() );
		exit;
	}

	/**
	 * Delete a form and its entries.
	 *
	 * @return void
	 */
	public static function handle_delete(): void {
		self::guard( 'wxfo_delete' );
		check_admin_referer( 'wxfo_delete' ); // Also checked inside guard(); repeated here so the check is visible where input is read.
		Forms::delete( absint( $_POST['form'] ?? 0 ) );
		wp_safe_redirect( self::url( self::SLUG, array( 'wxfo_msg' => 'deleted' ) ) );
		exit;
	}

	/**
	 * Plugin settings.
	 *
	 * @return void
	 */
	public static function handle_settings(): void {
		self::guard( 'wxfo_settings' );
		check_admin_referer( 'wxfo_settings' ); // Also checked inside guard(); repeated here so the check is visible where input is read.
		update_option( 'wxfo_delete_data', empty( $_POST['delete_data'] ) ? 0 : 1, false );
		update_option( Captcha::OPTION, Captcha::clean( isset( $_POST['captcha'] ) && is_array( $_POST['captcha'] ) ? wp_unslash( $_POST['captcha'] ) : array() ), false ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- every value is cleaned in Captcha::clean().
		wp_safe_redirect( self::url( self::SETTINGS, array( 'wxfo_msg' => 'saved' ) ) );
		exit;
	}

	/**
	 * The forms list, or the template chooser.
	 *
	 * @return void
	 */
	public static function render_list(): void {
		if ( ! current_user_can( Plugin::cap() ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'weaxen-forms' ) );
		}

		$act = esc_url( admin_url( 'admin-post.php' ) );
		$m   = isset( $_GET['wxfo_msg'] ) ? sanitize_key( wp_unslash( $_GET['wxfo_msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.

		echo '<div class="wrap wxfo-admin"><h1 class="wp-heading-inline">' . esc_html__( 'Weaxen Forms', 'weaxen-forms' ) . '</h1>';

		if ( isset( $_GET['new'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
			echo '</div>';
			self::render_templates( $act );

			return;
		}

		echo ' <a href="' . esc_url( self::url( self::SLUG, array( 'new' => 1 ) ) ) . '" class="page-title-action">' . esc_html__( 'Add new', 'weaxen-forms' ) . '</a><hr class="wp-header-end" />';

		if ( 'deleted' === $m || 'saved' === $m ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( 'deleted' === $m ? __( 'Form deleted.', 'weaxen-forms' ) : __( 'Saved.', 'weaxen-forms' ) ) . '</p></div>';
		}

		$forms  = Forms::all();
		$counts = Entries::counts();

		if ( ! $forms ) {
			echo '<div class="wxfo-empty"><h2>' . esc_html__( 'Build your first form', 'weaxen-forms' ) . '</h2><p>' . esc_html__( 'Pick a starting point: a contact form, a newsletter signup, an enquiry form, or a blank page. You can change everything afterwards.', 'weaxen-forms' ) . '</p><a class="button button-primary button-hero" href="' . esc_url( self::url( self::SLUG, array( 'new' => 1 ) ) ) . '">' . esc_html__( 'Create a form', 'weaxen-forms' ) . '</a></div>';
		} else {
			echo '<table class="wp-list-table widefat striped"><thead><tr><th>' . esc_html__( 'Form', 'weaxen-forms' ) . '</th><th>' . esc_html__( 'Shortcode', 'weaxen-forms' ) . '</th><th>' . esc_html__( 'Status', 'weaxen-forms' ) . '</th><th>' . esc_html__( 'Entries', 'weaxen-forms' ) . '</th><th>' . esc_html__( 'Updated', 'weaxen-forms' ) . '</th><th></th></tr></thead><tbody>';

			foreach ( $forms as $f ) {
				$c   = $counts[ $f['id'] ] ?? array( 'total' => 0, 'unread' => 0 );
				$ent = '<a href="' . esc_url( self::url( Entries_Page::SLUG, array( 'form' => $f['id'] ) ) ) . '">' . (int) $c['total'] . '</a>' . ( $c['unread'] ? ' <span class="wxfo-badge">' . (int) $c['unread'] . ' ' . esc_html__( 'new', 'weaxen-forms' ) . '</span>' : '' );
				echo '<tr><td><strong><a href="' . esc_url( self::url( self::BUILDER, array( 'form' => $f['id'] ) ) ) . '">' . esc_html( $f['title'] ) . '</a></strong></td><td><code>[weaxen_form id="' . (int) $f['id'] . '"]</code></td><td>' . esc_html( 'published' === $f['status'] ? __( 'Published', 'weaxen-forms' ) : __( 'Draft', 'weaxen-forms' ) ) . '</td><td>' . $ent . '</td><td>' . esc_html( mysql2date( get_option( 'date_format' ), $f['updated'] ) ) . '</td><td style="text-align:right">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
				echo '<a class="button button-small" href="' . esc_url( self::url( self::BUILDER, array( 'form' => $f['id'] ) ) ) . '">' . esc_html__( 'Edit', 'weaxen-forms' ) . '</a> ';

				foreach ( array( 'duplicate' => __( 'Duplicate', 'weaxen-forms' ), 'delete' => __( 'Delete', 'weaxen-forms' ) ) as $a => $label ) {
					echo '<form method="post" action="' . $act . '" style="display:inline"' . ( 'delete' === $a ? ' onsubmit="return confirm(\'' . esc_js( __( 'Delete this form and all of its entries?', 'weaxen-forms' ) ) . '\')"' : '' ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
					wp_nonce_field( 'wxfo_' . $a );
					echo '<input type="hidden" name="action" value="wxfo_' . esc_attr( $a ) . '" /><input type="hidden" name="form" value="' . (int) $f['id'] . '" /><button class="button button-small' . ( 'delete' === $a ? ' button-link-delete' : '' ) . '">' . esc_html( $label ) . '</button></form> ';
				}

				echo '</td></tr>';
			}

			echo '</tbody></table>';
		}

		echo '<h2>' . esc_html__( 'Using a form', 'weaxen-forms' ) . '</h2><p>' . esc_html__( 'Paste the shortcode into any page, post or widget. In the block editor add the Weaxen Form block; in Elementor drag in the Weaxen Form widget. Both let you restyle the form without code. Entries are saved here.', 'weaxen-forms' ) . '</p>';

		if ( defined( 'WXAU_VERSION' ) ) {
			echo '<p>' . esc_html__( 'Weaxen Automator is active. Open a new automation that starts when a form is submitted:', 'weaxen-forms' ) . ' ';

			foreach ( $forms as $f ) {
				if ( 'published' !== $f['status'] ) {
					continue;
				}

				echo '<a class="button button-small" href="' . esc_url( add_query_arg( array( 'page' => 'wxau-automations', 'new' => 1, 'trigger' => 'weaxen_form', 'form' => (int) $f['id'] ), admin_url( 'admin.php' ) ) ) . '">' . esc_html( $f['title'] ) . '</a> ';
			}

			echo '</p>';
		} else {
			echo '<p>' . esc_html__( 'Install Weaxen Automator to send each submission to your email list, tag people and start automations.', 'weaxen-forms' ) . '</p>';
		}
		echo '</div>';
	}

	/**
	 * Settings: the human check, and what happens to data on uninstall.
	 *
	 * @return void
	 */
	public static function render_settings(): void {
		if ( ! current_user_can( Plugin::cap() ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'weaxen-forms' ) );
		}

		$c = Captcha::settings();

		echo '<div class="wrap wxfo-admin"><h1>' . esc_html__( 'Weaxen Forms settings', 'weaxen-forms' ) . '</h1>';

		if ( isset( $_GET['wxfo_msg'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Saved.', 'weaxen-forms' ) . '</p></div>';
		}

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="max-width:720px">';
		wp_nonce_field( 'wxfo_settings' );
		echo '<input type="hidden" name="action" value="wxfo_settings" />';
		echo '<h2>' . esc_html__( 'Human check (optional)', 'weaxen-forms' ) . '</h2><p>' . esc_html__( 'Forms already have a honeypot, a timing check and a rate limit, with no third party involved. If you still get spam, add a human check. When it is on, the visitor\'s browser loads the provider\'s script and the provider receives the check data. Then switch it on per form in the form settings.', 'weaxen-forms' ) . '</p><table class="form-table"><tbody>';
		echo '<tr><th><label for="wxfo-c-p">' . esc_html__( 'Provider', 'weaxen-forms' ) . '</label></th><td><select id="wxfo-c-p" name="captcha[provider]">';

		foreach ( Captcha::providers() as $k => $l ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $c['provider'], $k, false ) . '>' . esc_html( $l ) . '</option>';
		}

		echo '</select></td></tr>';
		echo '<tr><th><label for="wxfo-c-s">' . esc_html__( 'Site key', 'weaxen-forms' ) . '</label></th><td><input type="text" class="regular-text" id="wxfo-c-s" name="captcha[site]" value="' . esc_attr( $c['site'] ) . '" autocomplete="off" /></td></tr>';
		echo '<tr><th><label for="wxfo-c-k">' . esc_html__( 'Secret key', 'weaxen-forms' ) . '</label></th><td><input type="password" class="regular-text" id="wxfo-c-k" name="captcha[secret]" value="" autocomplete="new-password" placeholder="' . esc_attr( '' !== $c['secret'] ? __( 'Saved. Leave blank to keep it.', 'weaxen-forms' ) : '' ) . '" /><p class="description">' . esc_html__( 'If you change provider, enter its secret key again.', 'weaxen-forms' ) . '</p></td></tr>';
		echo '<tr><th><label for="wxfo-c-t">' . esc_html__( 'reCAPTCHA v3 score needed', 'weaxen-forms' ) . '</label></th><td><input type="number" step="0.1" min="0.1" max="0.9" id="wxfo-c-t" name="captcha[threshold]" value="' . esc_attr( (string) $c['threshold'] ) . '" /> <span class="description">' . esc_html__( '0.5 is the usual starting point. Higher blocks more.', 'weaxen-forms' ) . '</span></td></tr>';
		echo '</tbody></table><h2>' . esc_html__( 'Data', 'weaxen-forms' ) . '</h2><p><label><input type="checkbox" name="delete_data" value="1"' . checked( (int) get_option( 'wxfo_delete_data', 0 ), 1, false ) . ' /> ' . esc_html__( 'Delete all forms and entries when this plugin is deleted', 'weaxen-forms' ) . '</label></p><p class="description">' . esc_html__( 'Uploaded files live in a private folder, uploads/weaxen-forms, and are removed with their entry or form. With this option on they are removed with the plugin too.', 'weaxen-forms' ) . '</p>';
		echo '<p><button class="button button-primary">' . esc_html__( 'Save', 'weaxen-forms' ) . '</button></p></form></div>';
	}

	/**
	 * Template chooser.
	 *
	 * @param string $act Form action.
	 * @return void
	 */
	private static function render_templates( string $act ): void {
		echo '<div class="wrap wxfo-admin"><h2>' . esc_html__( 'Choose a starting point', 'weaxen-forms' ) . '</h2><form method="post" action="' . $act . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
		wp_nonce_field( 'wxfo_create' );
		echo '<input type="hidden" name="action" value="wxfo_create" /><p><label for="wxfo-t-title"><strong>' . esc_html__( 'Form name', 'weaxen-forms' ) . '</strong></label><br /><input type="text" id="wxfo-t-title" name="title" class="regular-text" maxlength="190" /></p><div class="wxfo-templates">';
		$first = true;

		foreach ( Forms::templates() as $k => $t ) {
			echo '<label class="wxfo-template"><input type="radio" name="template" value="' . esc_attr( $k ) . '"' . checked( $first, true, false ) . ' /><strong>' . esc_html( $t['label'] ) . '</strong><span>' . esc_html( $t['desc'] ) . '</span></label>';
			$first = false;
		}

		echo '</div><p><button class="button button-primary button-large">' . esc_html__( 'Create and open the builder', 'weaxen-forms' ) . '</button> <a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Cancel', 'weaxen-forms' ) . '</a></p></form></div>';
	}

	/**
	 * The builder host.
	 *
	 * @return void
	 */
	public static function render_builder(): void {
		if ( ! current_user_can( Plugin::cap() ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'weaxen-forms' ) );
		}

		$id = isset( $_GET['form'] ) ? absint( $_GET['form'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.

		if ( ! Forms::get( $id ) ) {
			echo '<div class="wrap"><h1>' . esc_html__( 'Weaxen Forms', 'weaxen-forms' ) . '</h1><p>' . esc_html__( 'That form does not exist.', 'weaxen-forms' ) . ' <a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Back to all forms', 'weaxen-forms' ) . '</a></p></div>';

			return;
		}

		echo '<div class="wrap wxfo-admin wxfo-builder-wrap"><div id="wxfo-app"><p>' . esc_html__( 'Loading the builder…', 'weaxen-forms' ) . '</p></div><noscript><p>' . esc_html__( 'The builder needs JavaScript.', 'weaxen-forms' ) . '</p></noscript></div>';
	}
}
