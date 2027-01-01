<?php
/**
 * Small render helpers shared by the admin screens.
 *
 * @package Erdo_CRAGuard
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Admin_View
 *
 * Keeps wording and markup for severities, scores and page headers in one
 * place. Every method echoes escaped output or returns plain text.
 */
class Erdo_CRAGuard_Admin_View {

	/**
	 * Severity labels.
	 *
	 * @return array severity => label.
	 */
	public static function severity_labels() {
		return array(
			'critical' => __( 'Critical', 'erdo-cra-compliance' ),
			'high'     => __( 'High', 'erdo-cra-compliance' ),
			'medium'   => __( 'Medium', 'erdo-cra-compliance' ),
			'low'      => __( 'Low', 'erdo-cra-compliance' ),
			'info'     => __( 'Info', 'erdo-cra-compliance' ),
		);
	}

	/**
	 * Severity badge: always text plus a coloured dot, never colour alone.
	 *
	 * @param string $severity Severity.
	 */
	public static function severity( $severity ) {
		$labels = self::severity_labels();
		printf(
			'<span class="erdo-craguard-sev erdo-craguard-sev--%s">%s</span>',
			esc_attr( $severity ),
			esc_html( isset( $labels[ $severity ] ) ? $labels[ $severity ] : $severity )
		);
	}

	/**
	 * Plain-language verdict for a score.
	 *
	 * @param int|null $score    Score.
	 * @param bool     $critical Whether a critical finding is open.
	 * @return array { key, label }
	 */
	public static function verdict( $score, $critical = false ) {
		if ( null === $score ) {
			return array(
				'key'   => 'none',
				'label' => __( 'Not checked yet', 'erdo-cra-compliance' ),
			);
		}
		if ( $critical ) {
			return array(
				'key'   => 'act',
				'label' => __( 'Act now', 'erdo-cra-compliance' ),
			);
		}
		if ( $score >= 80 ) {
			return array(
				'key'   => 'good',
				'label' => __( 'On track', 'erdo-cra-compliance' ),
			);
		}
		if ( $score >= 50 ) {
			return array(
				'key'   => 'progress',
				'label' => __( 'In progress', 'erdo-cra-compliance' ),
			);
		}
		return array(
			'key'   => 'work',
			'label' => __( 'Needs work', 'erdo-cra-compliance' ),
		);
	}

	/**
	 * Page header.
	 *
	 * @param string $title  Title.
	 * @param string $intro  One-sentence introduction.
	 * @param string $action 'scan' shows the scan button; '' nothing.
	 */
	public static function header( $title, $intro = '', $action = '' ) {
		?>
		<?php // Not a <header>: inside wp-admin's main region that would be a misplaced banner landmark. ?>
		<div class="erdo-craguard-head">
			<div>
				<p class="erdo-craguard-head__eyebrow"><?php esc_html_e( 'EU Compliance', 'erdo-cra-compliance' ); ?></p>
				<h1 class="erdo-craguard-head__title"><?php echo esc_html( $title ); ?></h1>
				<?php if ( '' !== $intro ) : ?>
					<p class="erdo-craguard-head__intro"><?php echo esc_html( $intro ); ?></p>
				<?php endif; ?>
			</div>
			<?php if ( 'scan' === $action && current_user_can( 'erdo_craguard_run_scan' ) ) : ?>
				<div class="erdo-craguard-head__action">
					<button type="button" class="button button-primary button-hero" data-erdo-craguard-scan><?php esc_html_e( 'Scan now', 'erdo-cra-compliance' ); ?></button>
					<p class="erdo-craguard-head__meta"><?php echo esc_html( self::last_scan() ); ?></p>
				</div>
			<?php endif; ?>
		</div>
		<hr class="wp-header-end">
		<?php if ( 'scan' === $action ) : ?>
			<div class="erdo-craguard-scanbar" data-erdo-craguard-scanbar hidden>
				<label for="erdo-craguard-scan-progress" data-erdo-craguard-scantext><?php esc_html_e( 'Scanning…', 'erdo-cra-compliance' ); ?></label>
				<progress id="erdo-craguard-scan-progress" max="100" value="0"></progress>
			</div>
			<?php
		endif;
	}

	/**
	 * "Last scan …" in the site's time zone.
	 *
	 * @return string
	 */
	public static function last_scan() {
		$last = Erdo_CRAGuard_Scan_Engine::get_last_run();
		if ( ! $last ) {
			return __( 'No scan yet', 'erdo-cra-compliance' );
		}
		/* translators: %s: time difference, e.g. "2 hours" */
		return sprintf( __( 'Last scan %s ago', 'erdo-cra-compliance' ), human_time_diff( (int) strtotime( $last . ' UTC' ) ) );
	}

	/**
	 * Date and time of a timestamp in the site's format and time zone.
	 *
	 * @param int $timestamp Timestamp.
	 * @return string
	 */
	public static function datetime( $timestamp ) {
		return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp );
	}

	/**
	 * URL of one of the plugin's screens.
	 *
	 * @param string $page Page slug suffix ('' = overview).
	 * @param array  $args Query arguments.
	 * @return string
	 */
	public static function url( $page = '', array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => 'erdo-craguard' . ( '' === $page ? '' : '-' . $page ) ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Whether AI buttons should be shown to this user.
	 *
	 * @return bool
	 */
	public static function ai_ready() {
		return current_user_can( 'manage_options' ) && true === Erdo_CRAGuard_Ai_Service::availability();
	}

	/**
	 * Button that opens the AI dialog.
	 *
	 * @param string $label   Button text.
	 * @param string $feature AI feature.
	 * @param array  $args    Feature arguments.
	 */
	public static function ai_button( $label, $feature, array $args = array() ) {
		printf(
			'<button type="button" class="button" data-erdo-craguard-ai="%s" data-args="%s">%s</button>',
			esc_attr( $feature ),
			esc_attr( wp_json_encode( (object) $args ) ),
			esc_html( $label )
		);
	}

	/**
	 * The dialogs every screen shares (finding details, AI).
	 */
	public static function dialogs() {
		?>
		<dialog class="erdo-craguard-drawer" id="erdo-craguard-drawer" aria-labelledby="erdo-craguard-drawer-title">
			<button type="button" class="erdo-craguard-drawer__close" data-erdo-craguard-close><span class="screen-reader-text"><?php esc_html_e( 'Close', 'erdo-cra-compliance' ); ?></span><span aria-hidden="true">×</span></button>
			<div data-erdo-craguard-drawer-body></div>
		</dialog>
		<?php if ( self::ai_ready() ) : ?>
			<dialog class="erdo-craguard-drawer" id="erdo-craguard-ai" aria-labelledby="erdo-craguard-ai-title">
				<button type="button" class="erdo-craguard-drawer__close" data-erdo-craguard-close><span class="screen-reader-text"><?php esc_html_e( 'Close', 'erdo-cra-compliance' ); ?></span><span aria-hidden="true">×</span></button>
				<h2 id="erdo-craguard-ai-title"><?php esc_html_e( 'AI assistant', 'erdo-cra-compliance' ); ?></h2>
				<p data-erdo-craguard-ai-destination></p>
				<details class="erdo-craguard-ai__preview">
					<summary><?php esc_html_e( 'Show exactly what will be sent', 'erdo-cra-compliance' ); ?></summary>
					<pre data-erdo-craguard-ai-preview></pre>
				</details>
				<p><button type="button" class="button button-primary" data-erdo-craguard-ai-send><?php esc_html_e( 'Send', 'erdo-cra-compliance' ); ?></button></p>
				<div data-erdo-craguard-ai-status role="status"></div>
				<div data-erdo-craguard-ai-result hidden>
					<label for="erdo-craguard-ai-text"><?php esc_html_e( 'Draft', 'erdo-cra-compliance' ); ?></label>
					<textarea id="erdo-craguard-ai-text" class="large-text" rows="16"></textarea>
					<p class="description" data-erdo-craguard-ai-notice></p>
					<p><button type="button" class="button" data-erdo-craguard-copy="erdo-craguard-ai-text"><?php esc_html_e( 'Copy', 'erdo-cra-compliance' ); ?></button></p>
				</div>
			</dialog>
			<?php
		endif;
	}

	/**
	 * Footer note.
	 */
	public static function disclaimer() {
		echo '<p class="erdo-craguard-disclaimer">' . esc_html__( 'This tool helps you check your site. It is not legal advice and does not guarantee compliance.', 'erdo-cra-compliance' ) . '</p>';
	}
}
