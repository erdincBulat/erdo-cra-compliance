<?php
/**
 * Check: the privacy policy is linked and names the services in use.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Check_Policy_Disclosure
 *
 * Two findings:
 *   link      the home page has no link to the privacy policy        — medium
 *   services  third-party services found on the sampled pages are not
 *             mentioned in the policy text (keyword search)           — low
 * Requires a published privacy policy; gdpr.privacy_policy reports a
 * missing one.
 */
class Erdo_CRAGuard_Check_Policy_Disclosure extends Erdo_CRAGuard_Check {

	/**
	 * {@inheritDoc}
	 */
	public function get_id() {
		return 'gdpr.policy_disclosure';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_framework() {
		return 'gdpr';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title() {
		return __( 'The privacy policy is easy to find and complete', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description() {
		return __( 'Visitors must be able to reach the privacy policy from every page, and it must name the recipients of their data — including services such as analytics, fonts, maps or video embeds.', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_reference() {
		return __( 'GDPR Art. 12(1), 13(1)(e)', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_fix() {
		return __( 'Link the privacy policy in the site footer, and add a section for each listed service: who provides it, what data it receives, why, and where it is processed.', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function run() {
		$policy_url = Erdo_CRAGuard_Page_Sampler::privacy_url();
		if ( '' === $policy_url ) {
			return Erdo_CRAGuard_Check_Result::not_checked( __( 'There is no published privacy policy to check (see "A privacy policy is published").', 'erdo-cra-compliance' ) );
		}

		$pages = Erdo_CRAGuard_Page_Sampler::get_scanned();
		$home  = null;
		foreach ( $pages as $page ) {
			if ( 'home' === $page['kind'] ) {
				$home = $page;
			}
		}
		if ( null === $home ) {
			$reason = Erdo_CRAGuard_Page_Sampler::failure_reason();
			return Erdo_CRAGuard_Check_Result::not_checked( null !== $reason ? $reason : __( 'The home page could not be loaded.', 'erdo-cra-compliance' ) );
		}

		$findings = array();

		$linked = false;
		$target = untrailingslashit( $policy_url );
		$path   = untrailingslashit( (string) wp_parse_url( $policy_url, PHP_URL_PATH ) );
		foreach ( $home['scan']['links'] as $link ) {
			$href = untrailingslashit( $link['href'] );
			if ( $href === $target || ( '' !== $path && $href === $path ) ) {
				$linked = true;
				break;
			}
		}
		if ( ! $linked ) {
			$findings[] = $this->finding(
				Erdo_CRAGuard_Finding::SEVERITY_MEDIUM,
				__( 'The home page does not link to the privacy policy', 'erdo-cra-compliance' ),
				'link',
				/* translators: %s: URL */
				sprintf( __( 'No link to %s was found on the home page.', 'erdo-cra-compliance' ), $policy_url )
			);
		}

		$missing = $this->undisclosed_services( $pages );
		if ( ! empty( $missing ) ) {
			$findings[] = $this->finding(
				Erdo_CRAGuard_Finding::SEVERITY_LOW,
				sprintf(
					/* translators: %d: number of services */
					_n( '%d service in use is not mentioned in the privacy policy', '%d services in use are not mentioned in the privacy policy', count( $missing ), 'erdo-cra-compliance' ),
					count( $missing )
				),
				'services',
				/* translators: %s: service names */
				sprintf( __( 'Not found in the policy text: %s.', 'erdo-cra-compliance' ), implode( ', ', $missing ) ),
				array( 'services' => $missing )
			);
		}

		return Erdo_CRAGuard_Check_Result::with_findings(
			$findings,
			empty( $findings ) ? __( 'The privacy policy is linked from the home page and names the services found.', 'erdo-cra-compliance' ) : ''
		);
	}

	/**
	 * Labels of detected services whose keywords do not appear in the policy.
	 *
	 * @param array[] $pages Scanned pages.
	 * @return string[]
	 */
	private function undisclosed_services( array $pages ) {
		$policy_id = (int) get_option( 'wp_page_for_privacy_policy' );
		$policy    = strtolower( wp_strip_all_tags( (string) get_post_field( 'post_content', $policy_id ) ) );
		foreach ( $pages as $page ) {
			if ( 'privacy' === $page['kind'] ) {
				// The rendered page also includes text added by blocks or shortcodes.
				$policy .= ' ' . strtolower( $page['scan']['text'] );
			}
		}

		$catalog = Erdo_CRAGuard_Service_Catalog::services();
		$missing = array();
		foreach ( Erdo_CRAGuard_Service_Catalog::detect_on_pages( $pages ) as $key => $service ) {
			$keywords = isset( $catalog[ $key ][2] ) ? (array) $catalog[ $key ][2] : array( $service['label'] );
			$found    = false;
			foreach ( $keywords as $keyword ) {
				if ( '' !== trim( $keyword ) && false !== strpos( $policy, strtolower( $keyword ) ) ) {
					$found = true;
					break;
				}
			}
			if ( ! $found ) {
				$missing[] = $service['label'];
			}
		}
		return $missing;
	}
}
