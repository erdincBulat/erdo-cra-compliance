<?php
/**
 * Read-only helpers describing the WordPress installation.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Environment
 *
 * Shared by checks so each one doesn't re-derive plugin slugs differently.
 * Unlike the v1 scanners, network-activated plugins on multisite count as
 * active.
 */
class Erdo_CRAGuard_Environment {

	/**
	 * Per-request cache of get_installed_plugins().
	 *
	 * @var array|null
	 */
	private static $plugins = null;

	/**
	 * All installed plugins.
	 *
	 * @return array[] List of { file, slug, name, version, active }.
	 */
	public static function get_installed_plugins() {
		if ( null !== self::$plugins ) {
			return self::$plugins;
		}

		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		self::$plugins = array();
		foreach ( get_plugins() as $file => $data ) {
			self::$plugins[] = array(
				'file'    => $file,
				'slug'    => self::slug_from_file( $file ),
				'name'    => isset( $data['Name'] ) ? $data['Name'] : $file,
				'version' => isset( $data['Version'] ) ? $data['Version'] : '',
				'active'  => is_plugin_active( $file ),
			);
		}

		return self::$plugins;
	}

	/**
	 * All installed themes.
	 *
	 * @return array[] List of { slug, name, version, active } — active = current theme or its parent.
	 */
	public static function get_installed_themes() {
		$active = array( get_stylesheet(), get_template() );
		$themes = array();
		foreach ( wp_get_themes() as $slug => $theme ) {
			$themes[] = array(
				'slug'    => (string) $slug,
				'name'    => (string) $theme->get( 'Name' ),
				'version' => (string) $theme->get( 'Version' ),
				'active'  => in_array( $slug, $active, true ),
			);
		}
		return $themes;
	}

	/**
	 * Slugs of active plugins (including network-activated ones).
	 *
	 * @return string[]
	 */
	public static function get_active_plugin_slugs() {
		$slugs = array();
		foreach ( self::get_installed_plugins() as $plugin ) {
			if ( $plugin['active'] ) {
				$slugs[] = $plugin['slug'];
			}
		}
		return $slugs;
	}

	/**
	 * First active plugin from a slug => label map, or null.
	 *
	 * @param array $candidates Map of slug => label (or a list of slugs).
	 * @return array|null { slug, label } of the first active match.
	 */
	public static function find_active_plugin( array $candidates ) {
		$active = self::get_active_plugin_slugs();
		foreach ( $candidates as $key => $value ) {
			$slug  = is_int( $key ) ? $value : $key;
			$label = is_int( $key ) ? $value : $value;
			if ( in_array( $slug, $active, true ) ) {
				return array(
					'slug'  => $slug,
					'label' => $label,
				);
			}
		}
		return null;
	}

	/**
	 * Whether the site has a WooCommerce shop with at least one published
	 * physical product (rules on goods don't cover downloads and services).
	 *
	 * @return bool
	 */
	public static function sells_goods() {
		return 0 !== self::sample_product_id();
	}

	/**
	 * Newest published, non-virtual WooCommerce product.
	 *
	 * @return int Product id, or 0.
	 */
	public static function sample_product_id() {
		if ( ! function_exists( 'wc_get_products' ) ) {
			return 0;
		}
		$ids = wc_get_products(
			array(
				'status'     => 'publish',
				'visibility' => 'catalog',
				'virtual'    => false,
				'limit'      => 1,
				'orderby'    => 'date',
				'order'      => 'DESC',
				'return'     => 'ids',
			)
		);
		return empty( $ids ) ? 0 : (int) $ids[0];
	}

	/**
	 * Plugin slug for a plugin file: directory name, or file name for single-file plugins.
	 *
	 * @param string $file Plugin file relative to the plugins directory.
	 * @return string
	 */
	public static function slug_from_file( $file ) {
		return false !== strpos( $file, '/' ) ? dirname( $file ) : basename( $file, '.php' );
	}

	/**
	 * Forget cached data (used after a plugin is activated or deleted mid-request).
	 */
	public static function reset() {
		self::$plugins = null;
	}
}
