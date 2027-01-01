<?php
/**
 * PHPUnit bootstrap: a fresh WordPress (own temporary database per run) with the plugin loaded.
 *
 * @package Erdo_CRAGuard
 */

// phpcs:disable -- test bootstrap that runs before WordPress is loaded.

$root = getenv( 'ERDO_CRAGUARD_TEST_WP' ) ?: sys_get_temp_dir() . '/erdo-craguard-tests-wp';
if ( ! file_exists( $root . '/.erdo-craguard-test-site' ) || ! file_exists( $root . '/wordpress/wp-config.php' ) ) {
	fwrite( STDERR, "Run `php tests/install-wp.php` first.\n" );
	exit( 1 );
}

// Start every run with an empty database.
// A new database file per run: no leftovers, and several runs can go side by side.
$database = sys_get_temp_dir() . '/erdo-craguard-' . getmypid() . '-' . bin2hex( random_bytes( 4 ) ) . '/tests.sqlite';
mkdir( dirname( $database ) );
foreach ( glob( str_replace( '\\', '/', sys_get_temp_dir() ) . '/erdo-craguard-[0-9]*-*', GLOB_ONLYDIR ) as $old ) {
	if ( filemtime( $old ) < time() - 3600 ) { // Left behind where the file was still locked at exit.
		array_map( 'unlink', glob( $old . '/*' ) );
		@rmdir( $old );
	}
}
define( 'DB_PATH', $database );
register_shutdown_function(
	function () use ( $database ) {
		$GLOBALS['wpdb'] = null; // Close the file first; Windows can't delete open files.
		gc_collect_cycles();
		foreach ( array_diff( scandir( dirname( $database ) ), array( '.', '..' ) ) as $file ) {
			@unlink( dirname( $database ) . '/' . $file );
		}
		@rmdir( dirname( $database ) );
	}
);

$_SERVER['HTTP_HOST']       = 'example.test';
$_SERVER['SERVER_NAME']     = 'example.test';
$_SERVER['REQUEST_URI']     = '/';
$_SERVER['REQUEST_METHOD']  = 'GET';
$_SERVER['SERVER_PROTOCOL'] = 'HTTP/1.1';

define( 'WP_INSTALLING', true );
require $root . '/wordpress/wp-config.php';
require_once ABSPATH . 'wp-admin/includes/upgrade.php';
add_filter( 'pre_wp_mail', '__return_true' );
wp_install( 'Test site', 'admin', 'admin@example.test', true, '', 'password' );
wp_installing( false );

// Nothing in the tests may reach the network; tests add their own answers at priority 10.
add_filter(
	'pre_http_request',
	function ( $response, $args, $url ) {
		return false === $response ? new WP_Error( 'blocked', 'No network in tests: ' . $url ) : $response;
	},
	99,
	3
);

require dirname( __DIR__ ) . '/erdo-cra-compliance.php';
erdo_craguard_activate();
erdo_craguard_init();
( new Erdo_CRAGuard_Capabilities() )->register();

require __DIR__ . '/phpunit/class-erdo-craguard-test-case.php';
