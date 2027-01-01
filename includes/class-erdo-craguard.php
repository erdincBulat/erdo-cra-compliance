<?php
/**
 * Core plugin class — registers all hooks and loads all modules.
 *
 * @package Erdo_CRAGuard
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Plugin
 *
 * Wires together admin, cron, REST API, and capabilities modules.
 * All hook registrations happen here; no side effects at class load time.
 */
class Erdo_CRAGuard_Plugin {

	/**
	 * Run the plugin — register all hooks.
	 */
	public function run() {
		// Activation hooks don't run on in-place updates, so check the schema here.
		Erdo_CRAGuard_Schema::maybe_upgrade();

		$this->load_dependencies();
		$this->define_capabilities();
		$this->define_admin_hooks();
		$this->define_cron_hooks();
		$this->define_rest_hooks();
		$this->define_public_hooks();
		$this->define_cli_hooks();
		$this->define_abilities_hooks();
	}

	/**
	 * Load required dependency files that the autoloader won't reach
	 * (e.g. files containing functions, not classes).
	 */
	private function load_dependencies() {
		// Composer autoloader (FPDF, etc.) — loaded only when vendor/ exists.
		$composer_autoload = ERDO_CRAGUARD_PATH . 'vendor/autoload.php';
		if ( file_exists( $composer_autoload ) ) {
			require_once $composer_autoload;
		}
	}

	/**
	 * Register custom capabilities on roles.
	 * Runs once; Erdo_CRAGuard_Capabilities guards against double-registration.
	 */
	private function define_capabilities() {
		add_action( 'init', array( new Erdo_CRAGuard_Capabilities(), 'register' ) );
	}

	/**
	 * Register all admin-side hooks.
	 */
	private function define_admin_hooks() {
		if ( ! is_admin() ) {
			return;
		}

		add_action( 'admin_enqueue_scripts', array( new Erdo_CRAGuard_Admin(), 'enqueue' ) );
		add_action( 'admin_menu', array( new Erdo_CRAGuard_Admin_Menu(), 'register_pages' ) );
		add_action( 'admin_init', array( new Erdo_CRAGuard_Admin_Settings(), 'register_settings' ) );

		// Form posts and downloads.
		( new Erdo_CRAGuard_Admin_Actions() )->register();

		// Setup wizard (applicability questions, self-declarations, products).
		( new Erdo_CRAGuard_Admin_Setup() )->register();

		// Optional AI assistant settings (own option, own consent).
		( new Erdo_CRAGuard_Admin_Ai_Settings() )->register();
	}

	/**
	 * Register wp_cron event callbacks.
	 */
	private function define_cron_hooks() {
		$scheduler = new Erdo_CRAGuard_Scan_Scheduler();

		add_action( 'erdo_craguard_daily_scan', array( $scheduler, 'run' ) );
		add_action( 'erdo_craguard_weekly_scan', array( $scheduler, 'run' ) );

		// Background scan steps (see Erdo_CRAGuard_Scan_Queue).
		add_action( Erdo_CRAGuard_Scan_Queue::STEP_HOOK, array( $this, 'run_scan_step' ) );

		// Email new critical/high findings once per completed scan (cron, AJAX or WP-CLI).
		add_action( 'erdo_craguard_scan_completed', array( 'Erdo_CRAGuard_Notifier', 'on_scan_completed' ) );
		add_action( 'erdo_craguard_scan_completed', array( 'Erdo_CRAGuard_Score_History', 'record' ), 10, 0 );
	}

	/**
	 * Register REST API routes.
	 */
	private function define_rest_hooks() {
		$rest = new Erdo_CRAGuard_Rest_Controller();
		add_action( 'rest_api_init', array( $rest, 'register_routes' ) );

		$rest_ai = new Erdo_CRAGuard_Rest_Ai();
		add_action( 'rest_api_init', array( $rest_ai, 'register_routes' ) );
	}

	/**
	 * Register public (front-end) hooks — runs on all requests including frontend.
	 * Only serves /.well-known/security.txt; nothing here may query or write the
	 * database on ordinary page views.
	 */
	private function define_public_hooks() {
		$security_txt = new Erdo_CRAGuard_Security_Txt();
		add_action( 'init', array( $security_txt, 'maybe_serve' ) );
	}

	/**
	 * Register the `wp erdo-craguard` WP-CLI commands, if WP-CLI is active.
	 */
	private function define_cli_hooks() {
		if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
			return;
		}

		WP_CLI::add_command( 'erdo-craguard', 'Erdo_CRAGuard_CLI_Command' );
	}

	/**
	 * Register this plugin's WordPress Abilities API integration.
	 * No-op on WordPress < 6.9 — the hooks below simply never fire there,
	 * since the Abilities API itself doesn't exist on older core.
	 */
	private function define_abilities_hooks() {
		$abilities = new Erdo_CRAGuard_Abilities();

		add_action( 'wp_abilities_api_categories_init', array( $abilities, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( $abilities, 'register_abilities' ) );
	}

	/**
	 * Cron callback for one background scan step. Takes no arguments on
	 * purpose: do_action() would otherwise pass '' as the step's time budget.
	 */
	public function run_scan_step() {
		Erdo_CRAGuard_Scan_Queue::step();
	}
}
