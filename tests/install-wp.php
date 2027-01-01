<?php
/**
 * Prepares a throwaway WordPress (SQLite) for the PHPUnit tests.
 *
 * Usage: php tests/install-wp.php [version]   (default: latest)
 *
 * Downloads WordPress and the SQLite drop-in into the system temp folder, or
 * the folder in ERDO_CRAGUARD_TEST_WP. Never points at an existing site: the
 * tests create and delete data.
 *
 * @package Erdo_CRAGuard
 */

// phpcs:disable -- command-line helper that runs without WordPress.

$version = isset( $argv[1] ) ? $argv[1] : 'latest';
$root    = getenv( 'ERDO_CRAGUARD_TEST_WP' ) ?: sys_get_temp_dir() . '/erdo-craguard-tests-wp';

if ( is_dir( $root ) && ! file_exists( $root . '/.erdo-craguard-test-site' ) ) {
	fwrite( STDERR, "$root exists and was not created by this script.\n" );
	exit( 1 );
}
if ( ! is_dir( $root ) ) {
	mkdir( $root, 0777, true );
}
touch( $root . '/.erdo-craguard-test-site' );

$fetch = function ( $url, $to ) {
	$zip_file = tempnam( sys_get_temp_dir(), 'erdo' );
	if ( ! copy( $url, $zip_file ) ) {
		fwrite( STDERR, "Could not download $url\n" );
		exit( 1 );
	}
	$zip = new ZipArchive();
	$zip->open( $zip_file );
	$zip->extractTo( $to );
	$zip->close();
	unlink( $zip_file );
};

if ( ! file_exists( $root . '/wordpress/wp-settings.php' ) ) {
	$fetch( 'https://wordpress.org/' . ( 'latest' === $version ? 'latest' : 'wordpress-' . $version ) . '.zip', $root );
}
$content = $root . '/wordpress/wp-content';
$sqlite  = $content . '/plugins/sqlite-database-integration';
if ( ! is_dir( $sqlite ) ) {
	$fetch( 'https://downloads.wordpress.org/plugin/sqlite-database-integration.zip', $content . '/plugins' );
}
file_put_contents(
	$content . '/db.php',
	str_replace(
		array( '{SQLITE_IMPLEMENTATION_FOLDER_PATH}', '{SQLITE_PLUGIN}' ),
		array( $sqlite, 'sqlite-database-integration/load.php' ),
		file_get_contents( $sqlite . '/db.copy' )
	)
);
file_put_contents(
	$root . '/wordpress/wp-config.php',
	"<?php\ndefine( 'DB_NAME', 'tests' );\ndefine( 'DB_USER', '' );\ndefine( 'DB_PASSWORD', '' );\ndefine( 'DB_HOST', '' );\n"
	. "define( 'DB_CHARSET', 'utf8mb4' );\ndefine( 'DB_COLLATE', '' );\ndefine( 'WP_DEBUG', true );\ndefine( 'WP_DEBUG_DISPLAY', true );\n"
	. "define( 'DISABLE_WP_CRON', true );\ndefine( 'WP_HOME', 'https://example.test' );\ndefine( 'WP_SITEURL', 'https://example.test' );\n"
	. implode( '', array_map( function ( $key ) { return "define( '$key', 'test-$key' );\n"; }, array( 'AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT', 'LOGGED_IN_SALT', 'NONCE_SALT' ) ) )
	. "\$table_prefix = 'wp_';\nif ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', __DIR__ . '/' ); }\nrequire_once ABSPATH . 'wp-settings.php';\n"
);
echo "Ready: $root\n";
