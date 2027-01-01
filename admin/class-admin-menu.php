<?php
/**
 * Admin menu registration.
 *
 * @package Erdo_CRAGuard
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Admin_Menu
 *
 * Registers the top-level menu and its screens. Each screen is a partial in
 * admin/partials/; the Setup screen registers itself (Erdo_CRAGuard_Admin_Setup).
 */
class Erdo_CRAGuard_Admin_Menu {

	/**
	 * Top-level menu slug.
	 */
	const MENU_SLUG = 'erdo-craguard';

	/**
	 * Register all admin pages with WordPress.
	 */
	public function register_pages() {
		$overdue = Erdo_CRAGuard_Incidents::count_overdue();
		$badge   = $overdue ? ' <span class="awaiting-mod">' . number_format_i18n( $overdue ) . '</span>' : '';

		$hooks = array(
			add_menu_page(
				__( 'EU Compliance', 'erdo-cra-compliance' ),
				__( 'EU Compliance', 'erdo-cra-compliance' ) . $badge,
				'erdo_craguard_view_dashboard',
				self::MENU_SLUG,
				array( $this, 'render_overview' ),
				$this->get_menu_icon(),
				80
			),
			$this->add_page( __( 'Overview', 'erdo-cra-compliance' ), 'erdo_craguard_view_dashboard', self::MENU_SLUG, 'render_overview' ),
			$this->add_page( __( 'Findings', 'erdo-cra-compliance' ), 'erdo_craguard_view_dashboard', self::MENU_SLUG . '-findings', 'render_findings' ),
			$this->add_page( __( 'Documents', 'erdo-cra-compliance' ), 'erdo_craguard_export_reports', self::MENU_SLUG . '-documents', 'render_documents' ),
			$this->add_page( __( 'Incidents', 'erdo-cra-compliance' ), 'erdo_craguard_view_dashboard', self::MENU_SLUG . '-incidents', 'render_incidents', $badge ),
		);

		/**
		 * Fires after the plugin's admin pages are registered, so extensions
		 * can add their own submenu pages under self::MENU_SLUG. Add the page
		 * hook to the erdo_craguard_admin_page_hooks filter to get the
		 * plugin's admin assets on it.
		 *
		 * @param string $parent_slug Parent menu slug.
		 */
		do_action( 'erdo_craguard_admin_menu', self::MENU_SLUG );

		$hooks[] = $this->add_page( __( 'Settings', 'erdo-cra-compliance' ), 'erdo_craguard_manage_settings', self::MENU_SLUG . '-settings', 'render_settings' );

		// Expose page hooks so admin assets can target them. Merges with
		// hooks extensions add, instead of replacing them.
		$hooks = array_filter( $hooks );
		add_filter(
			'erdo_craguard_admin_page_hooks',
			function ( $existing ) use ( $hooks ) {
				return array_values( array_unique( array_merge( (array) $existing, $hooks ) ) );
			}
		);
	}

	/**
	 * Add one submenu page.
	 *
	 * @param string $title      Title.
	 * @param string $capability Capability.
	 * @param string $slug       Page slug.
	 * @param string $method     Render method.
	 * @param string $badge      HTML after the menu label.
	 * @return string|false Page hook.
	 */
	private function add_page( $title, $capability, $slug, $method, $badge = '' ) {
		/* translators: %s: screen name */
		return add_submenu_page( self::MENU_SLUG, sprintf( __( '%s — EU Compliance', 'erdo-cra-compliance' ), $title ), $title . $badge, $capability, $slug, array( $this, $method ) );
	}

	/**
	 * Include a partial after checking the capability again.
	 *
	 * @param string $partial    File name without extension.
	 * @param string $capability Capability.
	 */
	private function render( $partial, $capability ) {
		if ( ! current_user_can( $capability ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'erdo-cra-compliance' ) );
		}
		require ERDO_CRAGUARD_PATH . 'admin/partials/' . $partial . '.php';
	}

	/**
	 * Overview screen.
	 */
	public function render_overview() {
		$this->render( 'overview', 'erdo_craguard_view_dashboard' );
	}

	/**
	 * Findings screen.
	 */
	public function render_findings() {
		$this->render( 'findings', 'erdo_craguard_view_dashboard' );
	}

	/**
	 * Documents screen.
	 */
	public function render_documents() {
		$this->render( 'documents', 'erdo_craguard_export_reports' );
	}

	/**
	 * Incidents screen.
	 */
	public function render_incidents() {
		$this->render( 'incidents', 'erdo_craguard_view_dashboard' );
	}

	/**
	 * Settings screen.
	 */
	public function render_settings() {
		$this->render( 'settings-page', 'erdo_craguard_manage_settings' );
	}

	/**
	 * Return a base64-encoded SVG shield icon for the menu. Filled, because
	 * core recolours only the fill of menu icons.
	 *
	 * @return string  data:image/svg+xml;base64,... URI
	 */
	private function get_menu_icon() {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path fill="black" fill-rule="evenodd" d="M12 1 3 4.500V12c0 6.200 6.300 9.900 9 11 2.700-1.100 9-4.800 9-11V4.500L12 1zm-1.400 15.200-4-4L8 10.800l2.600 2.600L16 8l1.400 1.400-6.800 6.800z"/></svg>';
		return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}
}
