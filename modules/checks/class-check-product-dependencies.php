<?php
/**
 * Check: your own products ship no dependencies with known vulnerabilities.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Check_Product_Dependencies
 *
 * For each plugin or theme marked as "your product" on the Setup screen,
 * reads the third-party packages it ships — vendor/composer/installed.json
 * (what Composer actually installed), else composer.lock, and
 * package-lock.json — skipping development-only packages, and looks them
 * up in the OSV.dev database (free, no key; only package names and
 * versions are sent).
 *
 * Manufacturers must identify the components in their product (SBOM) and
 * remediate vulnerabilities without delay (CRA Annex I Part II(1)–(2)).
 */
class Erdo_CRAGuard_Check_Product_Dependencies extends Erdo_CRAGuard_Check {

	const OSV_BATCH   = 'https://api.osv.dev/v1/querybatch';
	const OSV_VULN    = 'https://api.osv.dev/v1/vulns/';
	const MAX_DEPS    = 500;
	const MAX_DETAILS = 40;

	/**
	 * {@inheritDoc}
	 */
	public function get_id() {
		return 'cra.product_dependencies';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_framework() {
		return 'cra';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title() {
		return __( 'Your products ship no vulnerable dependencies', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description() {
		return __( 'Libraries bundled with your plugin or theme are part of your product. A known vulnerability in one of them is a vulnerability in your product.', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_reference() {
		return __( 'CRA Annex I Part II(1)–(2), Art. 13(5)–(6)', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_fix() {
		return __( 'Update the listed packages (composer update / npm update) to a fixed version, rebuild, and release a security update of your product.', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function run() {
		$products = (array) get_option( Erdo_CRAGuard_Admin_Setup::PRODUCTS_OPTION, array() );
		if ( empty( $products ) ) {
			return Erdo_CRAGuard_Check_Result::not_checked( __( 'No products selected. Mark the plugins and themes you make under EU Compliance → Setup.', 'erdo-cra-compliance' ) );
		}

		$deps = array();
		foreach ( $products as $product ) {
			$dir = self::product_dir( (string) $product );
			if ( null === $dir ) {
				continue;
			}
			foreach ( self::read_dependencies( $dir ) as $dep ) {
				$dep['product'] = (string) $product;
				$deps[]         = $dep;
			}
		}

		if ( empty( $deps ) ) {
			return Erdo_CRAGuard_Check_Result::pass( __( 'The selected products ship no Composer or npm dependencies with a lock file to check.', 'erdo-cra-compliance' ) );
		}
		$deps = array_slice( $deps, 0, self::MAX_DEPS );

		$results = $this->query_osv( $deps );
		if ( is_string( $results ) ) {
			return Erdo_CRAGuard_Check_Result::not_checked( $results );
		}

		$findings = array();
		$details  = 0;
		foreach ( $deps as $i => $dep ) {
			$ids = isset( $results[ $i ] ) ? $results[ $i ] : array();
			foreach ( $ids as $vuln_id ) {
				$info = $details < self::MAX_DETAILS ? $this->vuln_details( $vuln_id ) : array();
				++$details;
				$findings[] = $this->dependency_finding( $dep, $vuln_id, $info );
			}
		}

		return Erdo_CRAGuard_Check_Result::with_findings(
			$findings,
			sprintf(
				/* translators: %d: number of packages */
				_n( '%d bundled package checked against OSV.dev.', '%d bundled packages checked against OSV.dev.', count( $deps ), 'erdo-cra-compliance' ),
				count( $deps )
			)
		);
	}

	/**
	 * Filesystem directory of a "plugin:slug" / "theme:slug" product.
	 *
	 * @param string $product Product id.
	 * @return string|null
	 */
	private static function product_dir( $product ) {
		list( $type, $slug ) = array_pad( explode( ':', $product, 2 ), 2, '' );
		$slug                = sanitize_file_name( $slug );
		if ( '' === $slug ) {
			return null;
		}
		$dir = 'theme' === $type ? trailingslashit( get_theme_root( $slug ) ) . $slug : trailingslashit( WP_PLUGIN_DIR ) . $slug;
		return is_dir( $dir ) ? $dir : null;
	}

	/**
	 * Shipped (non-dev) packages of a product.
	 *
	 * @param string $dir Product directory.
	 * @return array[] { name, version, ecosystem }
	 */
	public static function read_dependencies( $dir ) {
		$deps = array();

		$installed = self::read_json( $dir . '/vendor/composer/installed.json' );
		$lock      = self::read_json( $dir . '/composer.lock' );
		if ( is_array( $installed ) ) {
			$packages = isset( $installed['packages'] ) ? $installed['packages'] : $installed; // Composer 2 vs 1 format.
			$dev      = isset( $installed['dev-package-names'] ) ? (array) $installed['dev-package-names'] : array();
			foreach ( (array) $packages as $pkg ) {
				if ( isset( $pkg['name'], $pkg['version'] ) && ! in_array( $pkg['name'], $dev, true ) ) {
					$deps[] = self::dep( $pkg['name'], $pkg['version'], 'Packagist' );
				}
			}
		} elseif ( is_array( $lock ) && isset( $lock['packages'] ) ) {
			foreach ( (array) $lock['packages'] as $pkg ) {
				if ( isset( $pkg['name'], $pkg['version'] ) ) {
					$deps[] = self::dep( $pkg['name'], $pkg['version'], 'Packagist' );
				}
			}
		}

		$npm = self::read_json( $dir . '/package-lock.json' );
		if ( is_array( $npm ) ) {
			if ( isset( $npm['packages'] ) && is_array( $npm['packages'] ) ) {
				foreach ( $npm['packages'] as $path => $pkg ) {
					if ( '' === $path || ! empty( $pkg['dev'] ) || empty( $pkg['version'] ) ) {
						continue;
					}
					$name   = isset( $pkg['name'] ) ? $pkg['name'] : preg_replace( '#^.*node_modules/#', '', (string) $path );
					$deps[] = self::dep( $name, $pkg['version'], 'npm' );
				}
			} elseif ( isset( $npm['dependencies'] ) && is_array( $npm['dependencies'] ) ) {
				foreach ( $npm['dependencies'] as $name => $pkg ) {
					if ( empty( $pkg['dev'] ) && ! empty( $pkg['version'] ) ) {
						$deps[] = self::dep( $name, $pkg['version'], 'npm' );
					}
				}
			}
		}

		$unique = array();
		foreach ( $deps as $dep ) {
			$unique[ $dep['ecosystem'] . '|' . $dep['name'] . '|' . $dep['version'] ] = $dep;
		}
		return array_values( $unique );
	}

	/**
	 * Normalised dependency entry.
	 *
	 * @param string $name      Package name.
	 * @param string $version   Version (a leading "v" is removed).
	 * @param string $ecosystem OSV ecosystem.
	 * @return array
	 */
	private static function dep( $name, $version, $ecosystem ) {
		return array(
			'name'      => (string) $name,
			'version'   => ltrim( (string) $version, 'vV' ),
			'ecosystem' => $ecosystem,
		);
	}

	/**
	 * Decode a JSON file, or null.
	 *
	 * @param string $file Path.
	 * @return array|null
	 */
	private static function read_json( $file ) {
		if ( ! is_readable( $file ) || filesize( $file ) > 20 * MB_IN_BYTES ) {
			return null;
		}
		$data = json_decode( (string) file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
		return is_array( $data ) ? $data : null;
	}

	/**
	 * Query OSV in one batch (cached for 12 hours).
	 *
	 * @param array[] $deps Dependencies.
	 * @return array|string index => vuln ids, or an error message.
	 */
	private function query_osv( array $deps ) {
		$queries = array();
		foreach ( $deps as $dep ) {
			$queries[] = array(
				'package' => array(
					'name'      => $dep['name'],
					'ecosystem' => $dep['ecosystem'],
				),
				'version' => $dep['version'],
			);
		}

		$cache_key = 'erdo_craguard_osv_' . md5( wp_json_encode( $queries ) );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$response = wp_remote_post(
			self::OSV_BATCH,
			array(
				'timeout' => 20,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( array( 'queries' => $queries ) ),
			)
		);
		if ( is_wp_error( $response ) ) {
			/* translators: %s: error message */
			return sprintf( __( 'OSV.dev could not be reached: %s', 'erdo-cra-compliance' ), $response->get_error_message() );
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( 200 !== (int) wp_remote_retrieve_response_code( $response ) || ! isset( $body['results'] ) || ! is_array( $body['results'] ) ) {
			return __( 'Unexpected response from OSV.dev.', 'erdo-cra-compliance' );
		}

		$out = array();
		foreach ( $body['results'] as $i => $row ) {
			$out[ $i ] = array();
			foreach ( isset( $row['vulns'] ) ? (array) $row['vulns'] : array() as $vuln ) {
				if ( ! empty( $vuln['id'] ) ) {
					$out[ $i ][] = sanitize_text_field( $vuln['id'] );
				}
			}
		}

		set_transient( $cache_key, $out, 12 * HOUR_IN_SECONDS );
		return $out;
	}

	/**
	 * Summary, severity and fixed versions of one OSV record (cached for a day).
	 *
	 * @param string $id OSV id.
	 * @return array { summary, severity, fixed[] }
	 */
	private function vuln_details( $id ) {
		$cache_key = 'erdo_craguard_osvv_' . md5( $id );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$response = wp_remote_get( self::OSV_VULN . rawurlencode( $id ), array( 'timeout' => 10 ) );
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return array();
		}
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) ) {
			return array();
		}

		$fixed = array();
		foreach ( isset( $data['affected'] ) ? (array) $data['affected'] : array() as $affected ) {
			foreach ( isset( $affected['ranges'] ) ? (array) $affected['ranges'] : array() as $range ) {
				foreach ( isset( $range['events'] ) ? (array) $range['events'] : array() as $event ) {
					if ( ! empty( $event['fixed'] ) ) {
						$fixed[] = sanitize_text_field( $event['fixed'] );
					}
				}
			}
		}

		$info = array(
			'summary'  => isset( $data['summary'] ) ? trim( wp_strip_all_tags( (string) $data['summary'] ) ) : '',
			'severity' => isset( $data['database_specific']['severity'] ) ? strtoupper( (string) $data['database_specific']['severity'] ) : '',
			'fixed'    => array_values( array_unique( $fixed ) ),
		);
		set_transient( $cache_key, $info, DAY_IN_SECONDS );
		return $info;
	}

	/**
	 * Finding for one vulnerable dependency.
	 *
	 * @param array  $dep     Dependency.
	 * @param string $vuln_id OSV id.
	 * @param array  $info    Details (may be empty).
	 * @return Erdo_CRAGuard_Finding
	 */
	private function dependency_finding( array $dep, $vuln_id, array $info ) {
		$map      = array(
			'CRITICAL' => Erdo_CRAGuard_Finding::SEVERITY_CRITICAL,
			'HIGH'     => Erdo_CRAGuard_Finding::SEVERITY_HIGH,
			'MODERATE' => Erdo_CRAGuard_Finding::SEVERITY_MEDIUM,
			'MEDIUM'   => Erdo_CRAGuard_Finding::SEVERITY_MEDIUM,
			'LOW'      => Erdo_CRAGuard_Finding::SEVERITY_LOW,
		);
		$severity = isset( $info['severity'], $map[ $info['severity'] ] ) ? $map[ $info['severity'] ] : Erdo_CRAGuard_Finding::SEVERITY_MEDIUM;

		$details = sprintf(
			/* translators: 1: product, 2: package, 3: version, 4: advisory id */
			__( '%1$s ships %2$s %3$s, affected by %4$s.', 'erdo-cra-compliance' ),
			$dep['product'],
			$dep['name'],
			$dep['version'],
			$vuln_id
		);
		if ( ! empty( $info['summary'] ) ) {
			$details .= ' ' . $info['summary'] . '.';
		}
		if ( ! empty( $info['fixed'] ) ) {
			/* translators: %s: versions */
			$details .= ' ' . sprintf( __( 'Fixed in: %s.', 'erdo-cra-compliance' ), implode( ', ', array_slice( $info['fixed'], 0, 5 ) ) );
		}

		return $this->finding(
			$severity,
			/* translators: 1: package, 2: version, 3: advisory id */
			sprintf( __( 'Vulnerable dependency %1$s %2$s (%3$s)', 'erdo-cra-compliance' ), $dep['name'], $dep['version'], $vuln_id ),
			$dep['product'] . ':' . substr( md5( $dep['ecosystem'] . $dep['name'] . $dep['version'] . $vuln_id ), 0, 16 ),
			$details,
			array(
				'product'   => $dep['product'],
				'package'   => $dep['name'],
				'version'   => $dep['version'],
				'ecosystem' => $dep['ecosystem'],
				'advisory'  => $vuln_id,
				'url'       => 'https://osv.dev/vulnerability/' . rawurlencode( $vuln_id ),
			)
		);
	}
}
