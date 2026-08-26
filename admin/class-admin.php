<?php
/**
 * Admin-side asset registration.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Admin
 *
 * Enqueues CSS and JS only on plugin admin pages.
 */
class Erdo_CRAGuard_Admin {

	/**
	 * Admin page hook suffixes registered by Erdo_CRAGuard_Admin_Menu.
	 * Populated by filter to avoid tight coupling.
	 *
	 * @var array<string>
	 */
	private $page_hooks = array();

	/**
	 * Enqueue admin stylesheets.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 */
	public function enqueue_styles( $hook_suffix ) {
		if ( ! $this->is_plugin_page( $hook_suffix ) ) {
			return;
		}

		wp_enqueue_style(
			'erdo-craguard-admin',
			ERDO_CRAGUARD_URL . 'assets/css/admin-dashboard.css',
			array(),
			ERDO_CRAGUARD_VERSION
		);

		wp_enqueue_style(
			'erdo-craguard-print',
			ERDO_CRAGUARD_URL . 'assets/css/admin-print.css',
			array(),
			ERDO_CRAGUARD_VERSION,
			'print'
		);
	}

	/**
	 * Enqueue admin scripts.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 */
	public function enqueue_scripts( $hook_suffix ) {
		if ( ! $this->is_plugin_page( $hook_suffix ) ) {
			return;
		}

		wp_enqueue_script(
			'erdo-craguard-admin',
			ERDO_CRAGUARD_URL . 'assets/js/admin-dashboard.js',
			array( 'jquery' ),
			ERDO_CRAGUARD_VERSION,
			true
		);

		wp_enqueue_script(
			'erdo-craguard-scan-progress',
			ERDO_CRAGUARD_URL . 'assets/js/scan-progress.js',
			array( 'jquery' ),
			ERDO_CRAGUARD_VERSION,
			true
		);

		wp_enqueue_script(
			'erdo-craguard-checklist',
			ERDO_CRAGUARD_URL . 'assets/js/cra-checklist.js',
			array( 'jquery' ),
			ERDO_CRAGUARD_VERSION,
			true
		);

		// Pass AJAX URL and nonces to JS.
		wp_localize_script(
			'erdo-craguard-admin',
			'erdo_craguard',
			array(
				'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
				'nonces'       => array(
					'runScan'       => wp_create_nonce( 'erdo_craguard_run_scan' ),
					'generateDoc'   => wp_create_nonce( 'erdo_craguard_generate_doc' ),
					'downloadPdf'   => wp_create_nonce( 'erdo_craguard_download_pdf' ),
					'scanStatus'    => wp_create_nonce( 'erdo_craguard_scan_status' ),
					'saveChecklist'   => wp_create_nonce( 'erdo_craguard_checklist' ),
					'patchstackTest'  => wp_create_nonce( 'erdo_craguard_patchstack_test' ),
					'markReported'    => wp_create_nonce( 'erdo_craguard_mark_reported' ),
				),
				'strings'      => array(
					'scanning'   => 'Scanning...',
					'scanDone'   => 'Scan complete.',
					'scanFailed' => 'Scan failed. Please try again.',
					'generating' => 'Generating document...',
				),
			)
		);
	}

	/**
	 * Check whether the current admin page belongs to this plugin.
	 *
	 * @param string $hook_suffix Current page hook.
	 * @return bool
	 */
	private function is_plugin_page( $hook_suffix ) {
		// Collect plugin page hooks from admin menu class via filter.
		if ( empty( $this->page_hooks ) ) {
			$this->page_hooks = apply_filters( 'erdo_craguard_admin_page_hooks', array() );
		}

		if ( in_array( $hook_suffix, $this->page_hooks, true ) ) {
			return true;
		}

		// Fallback: match by slug prefix.
		return strpos( $hook_suffix, 'erdo-craguard' ) !== false;
	}
}
