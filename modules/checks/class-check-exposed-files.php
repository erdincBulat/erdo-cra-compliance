<?php
/**
 * Check: sensitive files are not reachable from the web.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Check_Exposed_Files
 *
 * Requests a short list of well-known sensitive paths as an anonymous
 * visitor. A path only counts as exposed when the status is 200 AND the
 * first bytes look like the real file — many servers answer 200 with a
 * "not found" page, which must not be reported. Response bodies are never
 * stored; evidence holds the path and status only.
 */
class Erdo_CRAGuard_Check_Exposed_Files extends Erdo_CRAGuard_Check {

	/**
	 * {@inheritDoc}
	 */
	public function get_id() {
		return 'security.exposed_files';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_framework() {
		return 'security';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title() {
		return __( 'No sensitive files are publicly reachable', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description() {
		return __( 'Configuration backups, environment files, debug logs and version-control folders left in the web root can reveal database passwords, file paths and source code to anyone who asks for them.', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_reference() {
		return __( 'GDPR Art. 32; NIS2 Art. 21(2)(e)', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_fix() {
		return __( 'Delete the listed files from the server, or block access to them in the server configuration. If a file with passwords was exposed, change those passwords (database, API keys) too.', 'erdo-cra-compliance' );
	}

	/**
	 * Probes: path => [ severity, matcher, title ].
	 *
	 * @return array
	 */
	private function probes() {
		$config_title = __( 'A wp-config.php backup with database credentials is downloadable', 'erdo-cra-compliance' );

		$probes = array(
			'.env'                 => array( 'critical', 'env', __( 'The .env file with secrets is downloadable', 'erdo-cra-compliance' ) ),
			'.git/HEAD'            => array( 'critical', 'git', __( 'The .git folder (source code history) is downloadable', 'erdo-cra-compliance' ) ),
			'wp-config.php.bak'    => array( 'critical', 'config', $config_title ),
			'wp-config.php~'       => array( 'critical', 'config', $config_title ),
			'wp-config.php.save'   => array( 'critical', 'config', $config_title ),
			'wp-config.php.old'    => array( 'critical', 'config', $config_title ),
			'wp-config.php.orig'   => array( 'critical', 'config', $config_title ),
			'wp-config.bak'        => array( 'critical', 'config', $config_title ),
			'wp-config.txt'        => array( 'critical', 'config', $config_title ),
			'wp-content/debug.log' => array( 'high', 'log', __( 'The PHP debug log is publicly readable', 'erdo-cra-compliance' ) ),
			'wp-content/uploads/'  => array( 'medium', 'listing', __( 'The uploads folder shows a file listing', 'erdo-cra-compliance' ) ),
			'wp-includes/'         => array( 'low', 'listing', __( 'The wp-includes folder shows a file listing', 'erdo-cra-compliance' ) ),
			'readme.html'          => array( 'info', 'readme', __( 'readme.html is public (reveals that the site runs WordPress)', 'erdo-cra-compliance' ) ),
		);

		/**
		 * Filter the sensitive paths probed over HTTP.
		 *
		 * @param array $probes path => [ severity, matcher (env|git|config|log|listing|readme), title ].
		 */
		return (array) apply_filters( 'erdo_craguard_exposed_file_probes', $probes );
	}

	/**
	 * {@inheritDoc}
	 */
	public function run() {
		$available = Erdo_CRAGuard_Loopback::available();
		if ( true !== $available ) {
			return Erdo_CRAGuard_Check_Result::not_checked( $available );
		}

		$findings = array();
		$probed   = 0;
		$failed   = array();

		foreach ( $this->probes() as $path => $probe ) {
			if ( ! is_array( $probe ) || count( $probe ) < 3 || ! in_array( $probe[0], Erdo_CRAGuard_Finding::SEVERITIES, true ) ) {
				continue;
			}

			$response = Erdo_CRAGuard_Loopback::request( $path );
			++$probed;
			if ( is_wp_error( $response ) ) {
				// A failed request says nothing about the file: never count it as "not exposed".
				$failed[] = $path;
				continue;
			}
			if ( 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
				continue;
			}

			if ( ! self::matches( $probe[1], (string) wp_remote_retrieve_body( $response ) ) ) {
				continue;
			}

			$findings[] = $this->finding(
				$probe[0],
				$probe[2],
				$path,
				/* translators: %s: URL */
				sprintf( __( 'Anyone can open %s.', 'erdo-cra-compliance' ), home_url( '/' . $path ) ),
				array(
					'path'   => $path,
					'status' => 200,
				)
			);
		}

		if ( $probed > 0 && count( $failed ) === $probed ) {
			return Erdo_CRAGuard_Check_Result::not_checked( __( 'None of the sensitive paths could be requested (timeouts or connection errors), so it is unknown whether they are exposed.', 'erdo-cra-compliance' ) );
		}

		if ( ! empty( $failed ) ) {
			$findings[] = $this->finding(
				Erdo_CRAGuard_Finding::SEVERITY_INFO,
				__( 'Some sensitive paths could not be checked', 'erdo-cra-compliance' ),
				'__probe_errors__',
				/* translators: %s: paths */
				sprintf( __( 'The request failed for: %s. They will be checked again on the next scan.', 'erdo-cra-compliance' ), implode( ', ', $failed ) ),
				array( 'paths' => $failed )
			);
		}

		return Erdo_CRAGuard_Check_Result::with_findings(
			$findings,
			/* translators: %d: number of paths */
			sprintf( _n( '%d sensitive path probed.', '%d sensitive paths probed.', $probed - count( $failed ), 'erdo-cra-compliance' ), $probed - count( $failed ) )
		)->keep( $failed );
	}

	/**
	 * Whether a response body looks like the real sensitive file.
	 *
	 * @param string $matcher Matcher key.
	 * @param string $body    First bytes of the body.
	 * @return bool
	 */
	private static function matches( $matcher, $body ) {
		$head = ltrim( substr( $body, 0, 4096 ) );

		switch ( $matcher ) {
			case 'env':
				// KEY=value lines, and not an HTML page.
				return false === stripos( $head, '<html' ) && (bool) preg_match( '/^[A-Z][A-Z0-9_]{2,}\s*=/m', $head );
			case 'git':
				return (bool) preg_match( '/^(ref: refs\/|[0-9a-f]{40}\s*$)/', $head );
			case 'config':
				return false !== strpos( $head, 'DB_PASSWORD' ) || false !== strpos( $head, 'DB_NAME' );
			case 'log':
				return (bool) preg_match( '/PHP (Fatal error|Warning|Notice|Deprecated|Parse error)/', $head );
			case 'listing':
				return (bool) preg_match( '/<title>\s*Index of \//i', $head );
			case 'readme':
				return false !== stripos( $head, 'WordPress' ) && false !== stripos( $head, '<html' );
		}

		return false;
	}
}
