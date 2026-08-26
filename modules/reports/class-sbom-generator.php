<?php
/**
 * SBOM generator — CycloneDX 1.5 JSON format.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Sbom_Generator
 *
 * Produces a CycloneDX 1.5 SBOM covering WordPress core, all active plugins,
 * the active theme, and Patchstack vulnerability findings from the latest scan.
 * Used by both the admin UI and the REST endpoint.
 */
class Erdo_CRAGuard_Sbom_Generator {

	/**
	 * Generate the SBOM data structure.
	 *
	 * @return array CycloneDX-structured array (ready for json_encode).
	 */
	public function generate() {
		global $wp_version;

		$components = array();

		// WordPress core.
		$components[] = array(
			'type'               => 'platform',
			'bom-ref'            => 'wordpress-core',
			'name'               => 'WordPress',
			'version'            => $wp_version,
			'description'        => 'Open-source content management system',
			'supplier'           => array( 'name' => 'WordPress.org' ),
			'licenses'           => array(
				array( 'license' => array( 'id' => 'GPL-2.0-or-later' ) ),
			),
			'purl'               => 'pkg:wordpress/wordpress@' . $wp_version,
			'externalReferences' => array(
				array(
					'type' => 'website',
					'url'  => 'https://wordpress.org',
				),
				array(
					'type' => 'vcs',
					'url'  => 'https://github.com/WordPress/WordPress',
				),
			),
		);

		// PHP runtime.
		$components[] = array(
			'type'               => 'platform',
			'bom-ref'            => 'php-runtime',
			'name'               => 'PHP',
			'version'            => PHP_VERSION,
			'supplier'           => array( 'name' => 'The PHP Group' ),
			'licenses'           => array(
				array( 'license' => array( 'id' => 'PHP-3.01' ) ),
			),
			'purl'               => 'pkg:github/php/php-src@' . PHP_VERSION,
			'externalReferences' => array(
				array(
					'type' => 'website',
					'url'  => 'https://php.net',
				),
			),
		);

		// Active plugins.
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$all_plugins    = get_plugins();
		$active_plugins = (array) get_option( 'active_plugins', array() );

		foreach ( $active_plugins as $plugin_file ) {
			if ( ! isset( $all_plugins[ $plugin_file ] ) ) {
				continue;
			}

			$data = $all_plugins[ $plugin_file ];
			$slug = dirname( $plugin_file );
			if ( '.' === $slug ) {
				$slug = basename( $plugin_file, '.php' );
			}

			$component = array(
				'type'        => 'library',
				'bom-ref'     => 'plugin-' . sanitize_key( $slug ),
				'name'        => wp_strip_all_tags( $data['Name'] ),
				'version'     => sanitize_text_field( $data['Version'] ),
				'description' => $data['Description'] ? wp_strip_all_tags( $data['Description'] ) : '',
				'supplier'    => array( 'name' => wp_strip_all_tags( $data['Author'] ) ),
				'purl'        => 'pkg:wordpress-plugin/' . rawurlencode( $slug ) . '@' . rawurlencode( $data['Version'] ),
			);

			$license = $this->normalize_license( isset( $data['License'] ) ? $data['License'] : '' );
			if ( $license ) {
				$component['licenses'] = array(
					array( 'license' => array( 'id' => $license ) ),
				);
			}

			if ( ! empty( $data['PluginURI'] ) ) {
				$component['externalReferences'] = array(
					array(
						'type' => 'website',
						'url'  => esc_url_raw( $data['PluginURI'] ),
					),
				);
			}

			$components[] = $component;
		}

		// Active theme.
		$theme = wp_get_theme();
		if ( $theme->exists() ) {
			$theme_slug = $theme->get_stylesheet();

			$theme_component = array(
				'type'        => 'library',
				'bom-ref'     => 'theme-' . sanitize_key( $theme_slug ),
				'name'        => wp_strip_all_tags( $theme->get( 'Name' ) ),
				'version'     => sanitize_text_field( $theme->get( 'Version' ) ),
				'description' => wp_strip_all_tags( $theme->get( 'Description' ) ),
				'supplier'    => array( 'name' => wp_strip_all_tags( $theme->get( 'Author' ) ) ),
				'purl'        => 'pkg:wordpress-theme/' . rawurlencode( $theme_slug ) . '@' . rawurlencode( $theme->get( 'Version' ) ),
			);

			$theme_license = $this->normalize_license( $theme->get( 'License' ) );
			if ( $theme_license ) {
				$theme_component['licenses'] = array(
					array( 'license' => array( 'id' => $theme_license ) ),
				);
			}

			if ( $theme->get( 'ThemeURI' ) ) {
				$theme_component['externalReferences'] = array(
					array(
						'type' => 'website',
						'url'  => esc_url_raw( $theme->get( 'ThemeURI' ) ),
					),
				);
			}

			$components[] = $theme_component;
		}

		$site_url        = get_site_url();
		$vulnerabilities = $this->get_vulnerabilities();

		$sbom = array(
			'bomFormat'    => 'CycloneDX',
			'specVersion'  => '1.5',
			'serialNumber' => 'urn:uuid:' . wp_generate_uuid4(),
			'version'      => 1,
			'metadata'     => array(
				'timestamp'  => gmdate( 'Y-m-d\TH:i:s\Z' ),
				'lifecycles' => array(
					array( 'phase' => 'operations' ),
				),
				'tools'      => array(
					'components' => array(
						array(
							'type'     => 'application',
							'name'     => 'Erdo CRA Compliance',
							'version'  => ERDO_CRAGUARD_VERSION,
							'supplier' => array( 'name' => 'Erdo' ),
						),
					),
				),
				'component'  => array(
					'type'    => 'application',
					'name'    => get_bloginfo( 'name' ),
					'version' => $wp_version,
					'purl'    => 'pkg:wordpress-site/' . rawurlencode( preg_replace( '#^https?://#', '', untrailingslashit( $site_url ) ) ) . '@' . $wp_version,
				),
			),
			'components'   => $components,
			'declarations' => array(
				'standards' => array(
					array(
						'bom-ref'            => 'std-cra-2024',
						'name'               => 'EU Cyber Resilience Act',
						'version'            => '2024/2847',
						'description'        => 'Regulation (EU) 2024/2847 — horizontal cybersecurity requirements for products with digital elements',
						'externalReferences' => array(
							array(
								'type' => 'documentation',
								'url'  => 'https://eur-lex.europa.eu/legal-content/EN/TXT/?uri=OJ:L_202402847',
							),
						),
					),
				),
			),
		);

		if ( ! empty( $vulnerabilities ) ) {
			$sbom['vulnerabilities'] = $vulnerabilities;
		}

		return $sbom;
	}

	/**
	 * Return the SBOM as a formatted JSON string.
	 *
	 * @return string|false JSON string, or false on failure.
	 */
	public function generate_json() {
		return wp_json_encode(
			$this->generate(),
			JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
		);
	}

	/**
	 * Read Patchstack vulnerability rows from the last scan and format them
	 * as CycloneDX 1.5 vulnerability objects.
	 *
	 * @return array Array of CycloneDX vulnerability entries, empty if no scan data.
	 */
	private function get_vulnerabilities() {
		global $wpdb;

		$table = $wpdb->prefix . 'erdo_craguard_scan_results';

		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				'SELECT plugin_slug, risk_level, findings FROM %i WHERE scan_type = %s ORDER BY scanned_at DESC', // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnsupportedPlaceholder
				$table,
				'patchstack'
			)
		);

		if ( empty( $rows ) ) {
			return array();
		}

		$vulns      = array();
		$loop_index = 0;

		foreach ( $rows as $row ) {
			$f = json_decode( $row->findings, true );
			if ( ! is_array( $f ) ) {
				continue;
			}

			$cve     = ! empty( $f['cve'] ) ? $f['cve'] : '';
			$vuln_id = ! empty( $f['vuln_id'] ) ? $f['vuln_id'] : '';
			$id      = $cve ? $cve : $vuln_id;
			$id_slug = $id ? $id : ( 'ps-' . $row->plugin_slug . '-' . $loop_index );
			$bom_ref = 'vuln-' . sanitize_key( $id_slug );

			$entry = array(
				'bom-ref' => $bom_ref,
				'source'  => array(
					'name' => 'Patchstack',
					'url'  => 'https://patchstack.com/database/',
				),
				'affects' => array(
					array( 'ref' => 'plugin-' . sanitize_key( $row->plugin_slug ) ),
				),
			);

			if ( $id ) {
				$entry['id'] = sanitize_text_field( $id );
			}

			if ( ! empty( $f['vuln_title'] ) ) {
				$entry['description'] = wp_strip_all_tags( $f['vuln_title'] );
			}

			if ( isset( $f['cvss'] ) && null !== $f['cvss'] ) {
				$entry['ratings'] = array(
					array(
						'score'    => (float) $f['cvss'],
						'severity' => sanitize_key( $row->risk_level ),
						'method'   => 'CVSSv3',
					),
				);
			}

			if ( ! empty( $f['fixed_in'] ) ) {
				$entry['recommendation'] = 'Update to version ' . sanitize_text_field( $f['fixed_in'] ) . ' or later.';
			} else {
				$entry['recommendation'] = 'No patch available yet. Consider disabling or replacing this plugin.';
			}

			if ( ! empty( $f['references'] ) && is_array( $f['references'] ) ) {
				$ext_refs = array();
				foreach ( $f['references'] as $ref_url ) {
					if ( is_string( $ref_url ) && filter_var( $ref_url, FILTER_VALIDATE_URL ) ) {
						$ext_refs[] = array(
							'type' => 'advisory',
							'url'  => esc_url_raw( $ref_url ),
						);
					}
				}
				if ( ! empty( $ext_refs ) ) {
					$entry['externalReferences'] = $ext_refs;
				}
			}

			$vulns[] = $entry;
			++$loop_index;
		}

		return $vulns;
	}

	/**
	 * Map a WP plugin/theme license string to an SPDX identifier.
	 *
	 * @param string $license_str Raw license string from plugin header.
	 * @return string SPDX ID or sanitized original.
	 */
	private function normalize_license( $license_str ) {
		if ( ! $license_str ) {
			return '';
		}

		$map = array(
			'GPL-2.0-or-later' => 'GPL-2.0-or-later',
			'GPL-2.0+'         => 'GPL-2.0-or-later',
			'GPLv2 or later'   => 'GPL-2.0-or-later',
			'GNU GPL v2'       => 'GPL-2.0-or-later',
			'GPL-3.0-or-later' => 'GPL-3.0-or-later',
			'GPL-3.0+'         => 'GPL-3.0-or-later',
			'GPLv3 or later'   => 'GPL-3.0-or-later',
			'GPLv3'            => 'GPL-3.0-only',
			'GPL-3.0-only'     => 'GPL-3.0-only',
			'MIT'              => 'MIT',
			'Apache 2.0'       => 'Apache-2.0',
			'Apache-2.0'       => 'Apache-2.0',
			'ISC'              => 'ISC',
			'BSD-2-Clause'     => 'BSD-2-Clause',
			'BSD-3-Clause'     => 'BSD-3-Clause',
		);

		foreach ( $map as $pattern => $spdx ) {
			if ( false !== stripos( $license_str, $pattern ) ) {
				return $spdx;
			}
		}

		return sanitize_text_field( $license_str );
	}
}
