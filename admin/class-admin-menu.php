<?php
/**
 * Admin menu and submenu page registration.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Admin_Menu
 *
 * Registers the top-level menu and all submenu pages.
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
		// Top-level menu.
		$dashboard_hook = add_menu_page(
			'Erdo CRA Compliance',
			'CRA Compliance',
			'erdo_craguard_view_dashboard',
			self::MENU_SLUG,
			array( $this, 'render_dashboard' ),
			$this->get_menu_icon(),
			80
		);

		// Submenu: Dashboard (mirrors top-level).
		add_submenu_page(
			self::MENU_SLUG,
			'Dashboard — Erdo CRA Compliance',
			'Dashboard',
			'erdo_craguard_view_dashboard',
			self::MENU_SLUG,
			array( $this, 'render_dashboard' )
		);

		// Submenu: Scan Results.
		$scan_hook = add_submenu_page(
			self::MENU_SLUG,
			'Scan Results — Erdo CRA Compliance',
			'Scan Results',
			'erdo_craguard_view_dashboard',
			'erdo-craguard-scan-results',
			array( $this, 'render_scan_results' )
		);

		// Submenu: CRA Checklist.
		$checklist_hook = add_submenu_page(
			self::MENU_SLUG,
			'CRA Checklist — Erdo CRA Compliance',
			'CRA Checklist',
			'erdo_craguard_view_dashboard',
			'erdo-craguard-checklist',
			array( $this, 'render_checklist' )
		);

		// Submenu: Incident Reports.
		$reports_hook = add_submenu_page(
			self::MENU_SLUG,
			'Incident Reports — Erdo CRA Compliance',
			'Incident Reports',
			'erdo_craguard_view_dashboard',
			'erdo-craguard-vuln-reports',
			array( $this, 'render_vuln_reports' )
		);

		// Submenu: Developer Tools.
		$dev_hook = add_submenu_page(
			self::MENU_SLUG,
			'Developer Tools — Erdo CRA Compliance',
			'Developer Tools',
			'erdo_craguard_view_technical',
			'erdo-craguard-developer-tools',
			array( $this, 'render_developer_tools' )
		);

		// Submenu: Settings.
		$settings_hook = add_submenu_page(
			self::MENU_SLUG,
			'Settings — Erdo CRA Compliance',
			'Settings',
			'erdo_craguard_manage_settings',
			'erdo-craguard-settings',
			array( $this, 'render_settings' )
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

		// Expose page hooks so admin assets can target them. Merges with
		// hooks extensions add, instead of replacing them.
		$hooks = array_filter(
			array( $dashboard_hook, $scan_hook, $checklist_hook, $reports_hook, $dev_hook, $settings_hook )
		);
		add_filter(
			'erdo_craguard_admin_page_hooks',
			function ( $existing ) use ( $hooks ) {
				return array_values( array_unique( array_merge( (array) $existing, $hooks ) ) );
			}
		);
	}

	// ── Page renderers ────────────────────────────────────────────────────────

	/**
	 * Render the main compliance dashboard page.
	 */
	public function render_dashboard() {
		if ( ! current_user_can( 'erdo_craguard_view_dashboard' ) ) {
			wp_die( 'You do not have permission to view this page.' );
		}
		require_once ERDO_CRAGUARD_PATH . 'admin/partials/dashboard.php';
	}

	/**
	 * Render the CRA compliance checklist page.
	 */
	public function render_checklist() {
		if ( ! current_user_can( 'erdo_craguard_view_dashboard' ) ) {
			wp_die( 'You do not have permission to view this page.' );
		}
		require_once ERDO_CRAGUARD_PATH . 'admin/partials/cra-checklist.php';
	}

	/**
	 * Render the scan results page.
	 */
	public function render_scan_results() {
		if ( ! current_user_can( 'erdo_craguard_view_dashboard' ) ) {
			wp_die( 'You do not have permission to view this page.' );
		}
		require_once ERDO_CRAGUARD_PATH . 'admin/partials/scan-results.php';
	}

	/**
	 * Render the vulnerability reporting stages page.
	 */
	public function render_vuln_reports() {
		if ( ! current_user_can( 'erdo_craguard_view_dashboard' ) ) {
			wp_die( 'You do not have permission to view this page.' );
		}
		require_once ERDO_CRAGUARD_PATH . 'admin/partials/vuln-reports.php';
	}

	/**
	 * Render the developer tools page (VDP, SBOM, security.txt, Declaration).
	 */
	public function render_developer_tools() {
		if ( ! current_user_can( 'erdo_craguard_view_technical' ) ) {
			wp_die( 'You do not have permission to view this page.' );
		}
		require_once ERDO_CRAGUARD_PATH . 'admin/partials/developer-tools.php';
	}

	/**
	 * Render the settings page.
	 */
	public function render_settings() {
		if ( ! current_user_can( 'erdo_craguard_manage_settings' ) ) {
			wp_die( 'You do not have permission to view this page.' );
		}
		require_once ERDO_CRAGUARD_PATH . 'admin/partials/settings-page.php';
	}

	/**
	 * Return a base64-encoded SVG shield icon for the menu.
	 *
	 * @return string  data:image/svg+xml;base64,... URI
	 */
	private function get_menu_icon() {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>';
		return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}
}
