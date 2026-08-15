<?php
/**
 * CRA risk scoring engine.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Risk_Scorer
 *
 * Evaluates WP.org plugin metadata against CRA compliance criteria and
 * returns a structured risk assessment: HIGH / MEDIUM / LOW / UNKNOWN.
 */
class Erdo_CRAGuard_Risk_Scorer {

	// Days since last update thresholds.
	const HIGH_STALE_DAYS   = 730; // 2 years
	const MEDIUM_STALE_DAYS = 365; // 1 year

	// WP major-version lag thresholds.
	const HIGH_WP_LAG   = 2;
	const MEDIUM_WP_LAG = 1;

	// Score thresholds that map to risk levels.
	const THRESHOLD_HIGH   = 40;
	const THRESHOLD_MEDIUM = 20;

	/**
	 * Score a plugin based on its WP.org metadata.
	 *
	 * @param array $wporg_data  Raw response from the WP.org plugins API.
	 * @return array {
	 *   risk_level string  'high'|'medium'|'low'|'unknown'
	 *   reasons    array   Human-readable findings.
	 *   score      int     Internal numeric score (higher = worse).
	 * }
	 */
	public function score( array $wporg_data = array() ) {
		if ( empty( $wporg_data ) ) {
			return array(
				'risk_level' => 'unknown',
				'reasons'    => array( 'No WP.org data available — manual review required.' ),
				'score'      => 0,
			);
		}

		$score   = 0;
		$reasons = array();

		$score += $this->check_last_updated( $wporg_data, $reasons );
		$score += $this->check_wp_version_lag( $wporg_data, $reasons );
		$score += $this->check_php_requirement( $wporg_data, $reasons );
		$score += $this->check_support_resolution( $wporg_data, $reasons );
		$score += $this->check_low_rating( $wporg_data, $reasons );
		$this->add_low_install_note( $wporg_data, $reasons );

		if ( $score >= self::THRESHOLD_HIGH ) {
			$risk_level = 'high';
		} elseif ( $score >= self::THRESHOLD_MEDIUM ) {
			$risk_level = 'medium';
		} else {
			$risk_level = 'low';
			if ( empty( $reasons ) ) {
				$reasons[] = 'Plugin appears up to date and well-maintained.';
			}
		}

		return array(
			'risk_level' => $risk_level,
			'reasons'    => $reasons,
			'score'      => $score,
		);
	}

	/**
	 * Check how long ago the plugin was last updated.
	 *
	 * @param array  $data    WP.org plugin data.
	 * @param array &$reasons Reasons list to append to.
	 * @return int Points added to the risk score.
	 */
	private function check_last_updated( array $data, array &$reasons ) {
		if ( empty( $data['last_updated'] ) ) {
			return 0;
		}

		$last_updated = strtotime( $data['last_updated'] );
		$days_ago     = ( time() - $last_updated ) / DAY_IN_SECONDS;

		if ( $days_ago >= self::HIGH_STALE_DAYS ) {
			$reasons[] = sprintf(
				'Not updated for over 2 years (last update: %s). Under CRA, unmaintained software must be patched or removed.',
				esc_html( gmdate( 'Y-m-d', $last_updated ) )
			);
			return 40;
		}

		if ( $days_ago >= self::MEDIUM_STALE_DAYS ) {
			$reasons[] = sprintf(
				'Not updated for over 1 year (last update: %s). Monitor for security patches.',
				esc_html( gmdate( 'Y-m-d', $last_updated ) )
			);
			return 20;
		}

		return 0;
	}

	/**
	 * Check how far behind the "tested up to" WP version is.
	 *
	 * @param array  $data    WP.org plugin data.
	 * @param array &$reasons Reasons list to append to.
	 * @return int Points added to the risk score.
	 */
	private function check_wp_version_lag( array $data, array &$reasons ) {
		if ( empty( $data['tested'] ) ) {
			return 0;
		}

		$tested_major  = (int) $data['tested'];
		$current_major = (int) get_bloginfo( 'version' );
		$lag           = $current_major - $tested_major;

		if ( $lag >= self::HIGH_WP_LAG ) {
			$reasons[] = sprintf(
				'Tested up to WP %s — %d major version(s) behind WP %s. Untested compatibility is a CRA risk indicator.',
				esc_html( $data['tested'] ),
				$lag,
				esc_html( get_bloginfo( 'version' ) )
			);
			return 30;
		}

		if ( $lag >= self::MEDIUM_WP_LAG ) {
			$reasons[] = sprintf(
				'Tested up to WP %s — 1 major version behind current. Update testing recommended.',
				esc_html( $data['tested'] )
			);
			return 15;
		}

		return 0;
	}

	/**
	 * Check if the plugin supports end-of-life PHP versions.
	 *
	 * @param array  $data    WP.org plugin data.
	 * @param array &$reasons Reasons list to append to.
	 * @return int Points added to the risk score.
	 */
	private function check_php_requirement( array $data, array &$reasons ) {
		if ( empty( $data['requires_php'] ) ) {
			return 0;
		}

		$required = (float) $data['requires_php'];

		if ( $required < 7.4 ) {
			$reasons[] = sprintf(
				'Requires PHP %s — supports end-of-life PHP versions. This increases the attack surface under CRA Article 13.',
				esc_html( $data['requires_php'] )
			);
			return 20;
		}

		return 0;
	}

	/**
	 * Check support-thread resolution rate — low resolution suggests abandoned maintenance.
	 *
	 * @param array  $data    WP.org plugin data.
	 * @param array &$reasons Reasons list to append to.
	 * @return int Points added.
	 */
	private function check_support_resolution( array $data, array &$reasons ) {
		$threads  = isset( $data['support_threads'] )          ? (int) $data['support_threads']          : 0;
		$resolved = isset( $data['support_threads_resolved'] ) ? (int) $data['support_threads_resolved'] : 0;

		if ( $threads < 10 ) {
			return 0;
		}

		$pct = (int) round( ( $resolved / $threads ) * 100 );

		if ( $pct < 30 ) {
			$reasons[] = sprintf(
				'Low support resolution rate: %d%% of %d open threads resolved. May indicate maintenance neglect.',
				$pct,
				$threads
			);
			return 15;
		}

		return 0;
	}

	/**
	 * Check if the plugin has a very low user rating (evidence of quality/security concerns).
	 *
	 * @param array  $data    WP.org plugin data.
	 * @param array &$reasons Reasons list to append to.
	 * @return int Points added.
	 */
	private function check_low_rating( array $data, array &$reasons ) {
		$rating      = isset( $data['rating'] )      ? (float) $data['rating']      : 0;
		$num_ratings = isset( $data['num_ratings'] ) ? (int)   $data['num_ratings'] : 0;

		if ( $num_ratings < 50 || $rating <= 0 ) {
			return 0;
		}

		// WP.org rating is out of 100.
		$out_of_five = $rating / 20;

		if ( $out_of_five < 3.0 ) {
			$reasons[] = sprintf(
				'Low user rating: %.1f/5 based on %d ratings. Poor reception may indicate reliability or security concerns.',
				$out_of_five,
				$num_ratings
			);
			return 10;
		}

		return 0;
	}

	/**
	 * Note if the plugin has very few active installs (hard to assess risk).
	 *
	 * @param array  $data    WP.org plugin data.
	 * @param array &$reasons Reasons list to append to.
	 */
	private function add_low_install_note( array $data, array &$reasons ) {
		if ( isset( $data['active_installs'] ) && (int) $data['active_installs'] < 100 ) {
			$reasons[] = 'Very low install count — limited community security scrutiny. Review source code manually.';
		}
	}
}
