<?php
/**
 * Plugin Name:       Erdo CRA Compliance
 * Plugin URI:        https://github.com/erdincbulat/erdo-cra-compliance
 * Description:       EU Cyber Resilience Act (CRA), GDPR, and NIS2 compliance panel for WordPress. Scans installed plugins for CRA readiness, generates VDP policies, SBOM, security.txt, and PDF compliance reports.
 * Version:           1.0.1
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            Erdinc Bulat
 * Author URI:        https://github.com/erdincbulat
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       erdo-cra-compliance
 *
 * @package Erdo_CRAGuard
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Plugin version constant.
define( 'ERDO_CRAGUARD_VERSION', '1.0.1' );

// Plugin root file path.
define( 'ERDO_CRAGUARD_FILE', __FILE__ );

// Plugin directory path.
define( 'ERDO_CRAGUARD_PATH', plugin_dir_path( __FILE__ ) );

// Plugin directory URL.
define( 'ERDO_CRAGUARD_URL', plugin_dir_url( __FILE__ ) );

// Minimum WordPress version required.
define( 'ERDO_CRAGUARD_MIN_WP', '6.5' );

// Minimum PHP version required.
define( 'ERDO_CRAGUARD_MIN_PHP', '7.4' );

/**
 * Check environment requirements before loading the plugin.
 */
function erdo_craguard_check_requirements() {
	if ( version_compare( PHP_VERSION, ERDO_CRAGUARD_MIN_PHP, '<' ) ) {
		add_action(
			'admin_notices',
			function () {
				printf(
					'<div class="notice notice-error"><p><strong>Erdo CRA Compliance</strong> requires PHP %s or higher. You are running PHP %s.</p></div>',
					esc_html( ERDO_CRAGUARD_MIN_PHP ),
					esc_html( PHP_VERSION )
				);
			}
		);
		return false;
	}

	global $wp_version;
	if ( version_compare( $wp_version, ERDO_CRAGUARD_MIN_WP, '<' ) ) {
		add_action(
			'admin_notices',
			function () use ( $wp_version ) {
				printf(
					'<div class="notice notice-error"><p><strong>Erdo CRA Compliance</strong> requires WordPress %s or higher. You are running WordPress %s.</p></div>',
					esc_html( ERDO_CRAGUARD_MIN_WP ),
					esc_html( $wp_version )
				);
			}
		);
		return false;
	}

	return true;
}

/**
 * PSR-4 style autoloader for Erdo_CRAGuard_ classes.
 *
 * Maps Erdo_CRAGuard_Foo_Bar to includes/class-foo-bar.php,
 * admin/class-foo-bar.php, or modules/{type}/class-foo-bar.php
 */
function erdo_craguard_autoload( $class_name ) {
	if ( strpos( $class_name, 'Erdo_CRAGuard_' ) !== 0 ) {
		return;
	}

	// Strip prefix and convert to filename.
	$short     = str_replace( 'Erdo_CRAGuard_', '', $class_name );
	$file_name = 'class-' . strtolower( str_replace( '_', '-', $short ) ) . '.php';

	$search_dirs = array(
		ERDO_CRAGUARD_PATH . 'includes/',
		ERDO_CRAGUARD_PATH . 'admin/',
		ERDO_CRAGUARD_PATH . 'modules/scanner/',
		ERDO_CRAGUARD_PATH . 'modules/patchstack/',
		ERDO_CRAGUARD_PATH . 'modules/reports/',
		ERDO_CRAGUARD_PATH . 'modules/ai/',
		ERDO_CRAGUARD_PATH . 'cron/',
		ERDO_CRAGUARD_PATH . 'rest-api/',
	);

	foreach ( $search_dirs as $dir ) {
		$file = $dir . $file_name;
		if ( file_exists( $file ) ) {
			require_once $file;
			return;
		}
	}
}

spl_autoload_register( 'erdo_craguard_autoload' );

/**
 * Register 'weekly' cron recurrence interval — not built into WP core.
 * Registered at file-load time so it is available during activation too.
 */
function erdo_craguard_cron_schedules( $schedules ) {
	if ( ! isset( $schedules['weekly'] ) ) {
		$schedules['weekly'] = array(
			'interval' => WEEK_IN_SECONDS,
			'display'  => 'Once Weekly',
		);
	}
	return $schedules;
}
add_filter( 'cron_schedules', 'erdo_craguard_cron_schedules' );

/**
 * Activation hook — runs on plugin activation.
 */
function erdo_craguard_activate() {
	require_once ERDO_CRAGUARD_PATH . 'includes/class-activator.php';
	Erdo_CRAGuard_Activator::activate();
}
register_activation_hook( __FILE__, 'erdo_craguard_activate' );

/**
 * Deactivation hook — runs on plugin deactivation.
 */
function erdo_craguard_deactivate() {
	require_once ERDO_CRAGUARD_PATH . 'includes/class-deactivator.php';
	Erdo_CRAGuard_Deactivator::deactivate();
}
register_deactivation_hook( __FILE__, 'erdo_craguard_deactivate' );

/**
 * Bootstrap the plugin on plugins_loaded.
 */
function erdo_craguard_init() {
	if ( ! erdo_craguard_check_requirements() ) {
		return;
	}

	require_once ERDO_CRAGUARD_PATH . 'includes/class-erdo-craguard.php';
	$plugin = new Erdo_CRAGuard_Plugin();
	$plugin->run();
}
add_action( 'plugins_loaded', 'erdo_craguard_init' );
