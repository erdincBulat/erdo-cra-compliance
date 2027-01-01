<?php
/**
 * Picks and fetches the pages that content checks look at.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Page_Sampler
 *
 * GDPR, accessibility and consumer-law checks look at a small, fixed
 * sample of public pages as an anonymous visitor sees them (no consent
 * given, not logged in): the home page, the privacy policy, up to two
 * pages that contain a form, the newest post, and — with WooCommerce —
 * the shop, My Account and newest product pages. At most MAX_PAGES are fetched per scan.
 * The parsed results (never the HTML) are kept in a short-lived transient,
 * because a background scan spans several requests that all need them.
 */
class Erdo_CRAGuard_Page_Sampler {

	const MAX_PAGES  = 8;
	const BODY_LIMIT = 1048576;
	const CACHE_KEY  = 'erdo_craguard_page_samples';
	const CACHE_TTL  = 10 * MINUTE_IN_SECONDS;

	/**
	 * Per-request cache.
	 *
	 * @var array|null
	 */
	private static $pages = null;

	/**
	 * Form shortcodes/blocks that mark a page as containing a form.
	 *
	 * @var string[]
	 */
	const FORM_MARKERS = array( '[contact-form-7', 'wp:contact-form-7', '[wpforms', 'wp:wpforms', '[gravityform', 'wp:gravityforms', '[fluentform', 'wp:fluentform', '[formidable', '[ninja_form', 'wp:ninja-forms', '[forminator', 'wp:jetpack/contact-form', '[mc4wp_form', '<form' );

	/**
	 * Sampled pages with their scan results.
	 *
	 * @return array[] { url, kind, error: string|null, status: int, headers: array, scan: array|null }
	 */
	public static function get_pages() {
		if ( null !== self::$pages ) {
			return self::$pages;
		}

		$cached = get_transient( self::CACHE_KEY );
		if ( is_array( $cached ) ) {
			self::$pages = $cached;
			return $cached;
		}

		$privacy = self::privacy_url();
		$pages   = array();
		foreach ( self::candidates() as $url => $kind ) {
			$response = Erdo_CRAGuard_Loopback::request(
				$url,
				array(
					'redirection' => 3,
					'limit'       => self::BODY_LIMIT,
				)
			);

			if ( is_wp_error( $response ) ) {
				$pages[] = array(
					'url'     => $url,
					'kind'    => $kind,
					'error'   => $response->get_error_message(),
					'status'  => 0,
					'headers' => array(),
					'scan'    => null,
				);
				continue;
			}

			$status  = (int) wp_remote_retrieve_response_code( $response );
			$raw     = wp_remote_retrieve_headers( $response );
			$headers = array_change_key_case( is_object( $raw ) && method_exists( $raw, 'getAll' ) ? $raw->getAll() : (array) $raw, CASE_LOWER );
			$pages[] = array(
				'url'     => $url,
				'kind'    => $kind,
				'error'   => $status >= 400 ? sprintf( 'HTTP %d', $status ) : null,
				'status'  => $status,
				'headers' => $headers,
				'scan'    => $status < 400 ? Erdo_CRAGuard_Html_Scan::scan( (string) wp_remote_retrieve_body( $response ), $privacy ) : null,
			);
		}

		self::$pages = $pages;
		if ( self::get_scanned() ) {
			set_transient( self::CACHE_KEY, $pages, self::CACHE_TTL );
		}
		return $pages;
	}

	/**
	 * Successfully scanned pages only.
	 *
	 * @return array[]
	 */
	public static function get_scanned() {
		return array_values(
			array_filter(
				self::get_pages(),
				function ( $page ) {
					return null !== $page['scan'];
				}
			)
		);
	}

	/**
	 * Reason to give when no page could be scanned, or null if some were.
	 *
	 * @return string|null
	 */
	public static function failure_reason() {
		$available = Erdo_CRAGuard_Loopback::available();
		if ( true !== $available ) {
			return $available;
		}
		if ( empty( self::get_scanned() ) ) {
			return __( 'None of the sampled pages could be loaded, so their content could not be checked.', 'erdo-cra-compliance' );
		}
		return null;
	}

	/**
	 * Published privacy policy URL, or ''.
	 *
	 * @return string
	 */
	public static function privacy_url() {
		$id = (int) get_option( 'wp_page_for_privacy_policy' );
		return ( $id && 'publish' === get_post_status( $id ) ) ? (string) get_permalink( $id ) : '';
	}

	/**
	 * URL => kind of the pages to sample.
	 *
	 * @return array
	 */
	private static function candidates() {
		// The first kind of a URL stays (+=): a front page with a form is still the home page.
		$urls = array( home_url( '/' ) => 'home' );

		$privacy = self::privacy_url();
		if ( '' !== $privacy ) {
			$urls += array( $privacy => 'privacy' );
		}

		foreach ( self::form_pages( 2 ) as $id ) {
			$urls += array( (string) get_permalink( $id ) => 'form' );
		}

		if ( function_exists( 'wc_get_page_id' ) ) {
			foreach ( array(
				'shop'      => 'shop',
				'myaccount' => 'account',
			) as $page => $kind ) {
				$id = (int) wc_get_page_id( $page );
				if ( $id > 0 && 'publish' === get_post_status( $id ) ) {
					$urls += array( (string) get_permalink( $id ) => $kind );
				}
			}

			$product = Erdo_CRAGuard_Environment::sample_product_id();
			if ( $product ) {
				$urls += array( (string) get_permalink( $product ) => 'product' );
			}
		}

		$latest = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'has_password'   => false,
			)
		);
		if ( ! empty( $latest ) ) {
			$urls += array( (string) get_permalink( $latest[0] ) => 'post' );
		}

		/**
		 * Filter the pages sampled for content checks.
		 *
		 * @param array $urls URL => kind (home, privacy, form, shop, account, product, post, …).
		 */
		$urls = (array) apply_filters( 'erdo_craguard_sampled_pages', $urls );

		return array_slice( array_filter( $urls ), 0, self::MAX_PAGES, true );
	}

	/**
	 * IDs of published pages/posts that contain a form.
	 *
	 * @param int $limit Max.
	 * @return int[]
	 */
	private static function form_pages( $limit ) {
		global $wpdb;

		$like   = array();
		$params = array();
		foreach ( self::FORM_MARKERS as $marker ) {
			$like[]   = 'post_content LIKE %s';
			$params[] = '%' . $wpdb->esc_like( $marker ) . '%';
		}
		$params[] = (int) $limit;

		$sql = "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_password = '' AND post_type IN ('page','post') AND (" . implode( ' OR ', $like ) . ') ORDER BY post_type = \'page\' DESC, ID ASC LIMIT %d';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- built from fixed fragments; values prepared.
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( $sql, $params ) ) );
	}

	/**
	 * Forget the pages loaded in this request.
	 */
	public static function reset() {
		self::$pages = null;
	}

	/**
	 * Forget stored pages too, so the next scan sees the site as it is now.
	 */
	public static function forget() {
		self::$pages = null;
		delete_transient( self::CACHE_KEY );
	}
}
