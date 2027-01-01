<?php
/**
 * Admin assets.
 *
 * @package Erdo_CRAGuard
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Admin
 *
 * Enqueues one stylesheet and one script, only on this plugin's screens.
 */
class Erdo_CRAGuard_Admin {

	/**
	 * Enqueue the stylesheet and script.
	 * Hooked to: admin_enqueue_scripts
	 *
	 * @param string $hook_suffix Current admin page hook.
	 */
	public function enqueue( $hook_suffix ) {
		/** This filter is documented in admin/class-admin-menu.php. */
		if ( ! in_array( $hook_suffix, (array) apply_filters( 'erdo_craguard_admin_page_hooks', array() ), true ) ) {
			return;
		}

		wp_enqueue_style( 'erdo-craguard-admin', ERDO_CRAGUARD_URL . 'assets/css/admin.css', array(), self::version( 'assets/css/admin.css' ) );
		wp_enqueue_script( 'erdo-craguard-admin', ERDO_CRAGUARD_URL . 'assets/js/admin.js', array( 'wp-api-fetch', 'wp-a11y' ), self::version( 'assets/js/admin.js' ), true );

		wp_localize_script(
			'erdo-craguard-admin',
			'erdo_craguard',
			array(
				'scan'    => current_user_can( 'erdo_craguard_run_scan' ) ? Erdo_CRAGuard_Scan_Queue::get_progress() : null,
				'strings' => array(
					/* translators: 1: checks done, 2: all checks */
					'scanning'    => __( 'Scanning… %1$d of %2$d checks done', 'erdo-cra-compliance' ),
					'scanDone'    => __( 'Scan finished. Loading the results…', 'erdo-cra-compliance' ),
					'scanResults' => __( 'The scan has finished. This page shows the new results.', 'erdo-cra-compliance' ),
					'dismissed'   => __( 'Dismissed.', 'erdo-cra-compliance' ),
					'reopened'    => __( 'Reopened.', 'erdo-cra-compliance' ),
					'scanStopped' => __( 'The scan stopped. Please start it again.', 'erdo-cra-compliance' ),
					'error'       => __( 'Something went wrong. Please try again.', 'erdo-cra-compliance' ),
					'selectFirst' => __( 'Select at least one finding first.', 'erdo-cra-compliance' ),
					'working'     => __( 'Working…', 'erdo-cra-compliance' ),
					'copied'      => __( 'Copied', 'erdo-cra-compliance' ),
					'waiting'     => __( 'Waiting for the answer. This can take up to a minute.', 'erdo-cra-compliance' ),
					'ready'       => __( 'The draft is ready.', 'erdo-cra-compliance' ),
					'truncated'   => __( 'The answer was cut off at the length limit.', 'erdo-cra-compliance' ),
				),
			)
		);
	}

	/**
	 * Cache-busting version: the file time while developing, else the plugin version.
	 *
	 * @param string $file File relative to the plugin.
	 * @return string
	 */
	private static function version( $file ) {
		return defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ? (string) filemtime( ERDO_CRAGUARD_PATH . $file ) : ERDO_CRAGUARD_VERSION;
	}
}
