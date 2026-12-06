<?php
/**
 * Vulnerability Incident Reports page.
 *
 * Tracks CRA Article 14 / NIS2 Article 23 mandatory reporting timeline
 * for each active vulnerability found by the Patchstack scanner.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template partial included inside a class method; variables are in local scope, not global scope.

global $wpdb;

$table         = $wpdb->prefix . 'erdo_craguard_scan_results';
$ps_settings   = get_option( 'erdo_craguard_settings', array() );
$ps_key_set    = Erdo_CRAGuard_Secrets::has( 'patchstack_key' );
$ps_vuln_count = (int) get_option( 'erdo_craguard_patchstack_vuln_count', -1 );
$reports_store = get_option( 'erdo_craguard_vuln_reports', array() );
$now_ts        = time();

$rows = array();
if ( $ps_key_set ) {
	$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->prepare(
			'SELECT plugin_slug, risk_level, findings, scanned_at FROM %i WHERE scan_type = %s ORDER BY scanned_at DESC', // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnsupportedPlaceholder
			$table,
			'patchstack'
		)
	);
}

$vulns = array();
foreach ( $rows as $row ) {
	$f = json_decode( $row->findings, true );
	if ( ! is_array( $f ) ) {
		continue;
	}

	$cve       = ! empty( $f['cve'] ) ? sanitize_text_field( $f['cve'] ) : '';
	$vid       = ! empty( $f['vuln_id'] ) ? sanitize_text_field( $f['vuln_id'] ) : '';
	$id_source = $cve ? $cve : ( $vid ? $vid : 'ps' );
	$id_key    = sanitize_key( $id_source );
	$vuln_key  = sanitize_key( $row->plugin_slug . '__' . $id_key );
	$det_ts    = strtotime( $row->scanned_at );
	$store     = isset( $reports_store[ $vuln_key ] ) ? $reports_store[ $vuln_key ] : array();

	$vulns[] = array(
		'vuln_key'       => $vuln_key,
		'id_display'     => $cve ? $cve : $vid,
		'plugin_slug'    => sanitize_text_field( $row->plugin_slug ),
		'risk_level'     => sanitize_text_field( $row->risk_level ),
		'detected_at'    => sanitize_text_field( $row->scanned_at ),
		'det_ts'         => $det_ts,
		'plugin_name'    => ! empty( $f['plugin_name'] ) ? wp_strip_all_tags( $f['plugin_name'] ) : $row->plugin_slug,
		'plugin_version' => ! empty( $f['plugin_version'] ) ? sanitize_text_field( $f['plugin_version'] ) : '',
		'vuln_title'     => ! empty( $f['vuln_title'] ) ? wp_strip_all_tags( $f['vuln_title'] ) : 'Unknown vulnerability',
		'cvss'           => isset( $f['cvss'] ) && null !== $f['cvss'] ? (float) $f['cvss'] : null,
		'fixed_in'       => ! empty( $f['fixed_in'] ) ? sanitize_text_field( $f['fixed_in'] ) : '',
		'stages'         => array(
			'early_warning' => array(
				'label'       => '24h Early Warning',
				'deadline_ts' => $det_ts + DAY_IN_SECONDS,
				'reported_at' => ! empty( $store['early_warning_at'] ) ? $store['early_warning_at'] : null,
			),
			'notification'  => array(
				'label'       => '72h Notification',
				'deadline_ts' => $det_ts + 3 * DAY_IN_SECONDS,
				'reported_at' => ! empty( $store['notification_at'] ) ? $store['notification_at'] : null,
			),
			'final_report'  => array(
				// CRA Art. 14(2)(c): 14 days after a corrective measure is available —
				// not after detection, so there is no fixed date to count down to here.
				'label'       => 'Final Report',
				'deadline_ts' => null,
				'reported_at' => ! empty( $store['final_report_at'] ) ? $store['final_report_at'] : null,
			),
		),
	);
}

// Sort high → medium → low → unknown.
usort(
	$vulns,
	function ( $a, $b ) {
		static $order = array(
			'high'    => 0,
			'medium'  => 1,
			'low'     => 2,
			'unknown' => 3,
		);
		$ao           = isset( $order[ $a['risk_level'] ] ) ? $order[ $a['risk_level'] ] : 3;
		$bo           = isset( $order[ $b['risk_level'] ] ) ? $order[ $b['risk_level'] ] : 3;
		return $ao - $bo;
	}
);

if ( ! function_exists( 'erdo_craguard_ir_stage_display' ) ) :
	/**
	 * Return display info for a single timeline stage.
	 *
	 * @param int|null $deadline_ts Unix timestamp the stage is due by, or null if it depends on an event (a fix being released).
	 * @param int|null $reported_at Unix timestamp the stage was reported at, or null if not yet reported.
	 * @param int      $now_ts      Current Unix timestamp.
	 * @return array{status: string, badge: string|null}
	 */
	function erdo_craguard_ir_stage_display( $deadline_ts, $reported_at, $now_ts ) {
		if ( $reported_at ) {
			return array(
				'status' => 'done',
				'badge'  => null,
			);
		}
		if ( null === $deadline_ts ) {
			return array(
				'status' => 'pending',
				'badge'  => null,
			);
		}
		$diff = $deadline_ts - $now_ts;
		if ( $diff <= 0 ) {
			$h = (int) abs( $diff / HOUR_IN_SECONDS );
			return array(
				'status' => 'overdue',
				'badge'  => $h < 48 ? $h . 'h overdue' : ( (int) ( $h / 24 ) ) . 'd overdue',
			);
		}
		if ( $diff < 4 * HOUR_IN_SECONDS ) {
			return array(
				'status' => 'urgent',
				'badge'  => (int) ( $diff / MINUTE_IN_SECONDS ) . 'min left',
			);
		}
		if ( $diff < DAY_IN_SECONDS ) {
			return array(
				'status' => 'urgent',
				'badge'  => (int) ( $diff / HOUR_IN_SECONDS ) . 'h left',
			);
		}
		return array(
			'status' => 'pending',
			'badge'  => (int) ( $diff / DAY_IN_SECONDS ) . 'd left',
		);
	}
endif;

$mark_nonce = wp_create_nonce( 'erdo_craguard_mark_reported' );
?>

<div class="wrap erdo-craguard-wrap">

	<!-- ── Header ──────────────────────────────────────────────────────────── -->
	<div class="erdo-craguard-header">
		<div class="erdo-craguard-header__title">
			<h1>Incident Reports</h1>
			<p class="erdo-craguard-header__subtitle">Track CRA Article 14 &amp; NIS2 Article 23 mandatory notification timeline for active vulnerabilities</p>
		</div>
	</div>

	<!-- ── Info strip ──────────────────────────────────────────────────────── -->
	<div class="erdo-craguard-ir-infostrip">
		<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
		<div class="erdo-craguard-ir-infostrip__text">
			<strong>CRA Article 14 / NIS2 Article 23 Reporting Obligations</strong>
			<span>Early warning within <strong>24 hours</strong> · Notification within <strong>72 hours</strong> · Final report <strong>14 days after a fix</strong> is available (exploited vulnerability) or <strong>one month after the notification</strong> (incident)</span>
		</div>
		<a href="https://www.enisa.europa.eu/topics/incident-response/csirt-network" target="_blank" rel="noopener" class="erdo-craguard-ir-infostrip__link">
			Find your national CSIRT
			<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
		</a>
	</div>

	<?php if ( ! $ps_key_set ) : ?>

	<!-- ── State: No API key ────────────────────────────────────────────────── -->
	<div class="erdo-craguard-patchstack__nokey">
		<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
		<div>
			<strong>Patchstack API key not configured.</strong>
			Vulnerability scanning requires a Patchstack API key.
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=erdo-craguard-settings' ) ); ?>">Configure in Settings →</a>
		</div>
	</div>

	<?php elseif ( $ps_vuln_count < 0 ) : ?>

	<!-- ── State: No scan yet ───────────────────────────────────────────────── -->
	<div class="erdo-craguard-patchstack__nokey" style="--nokey-accent: #d97706; --nokey-bg: #fffbeb; --nokey-border: #fde68a;">
		<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
		<div>
			<strong>No vulnerability scan has been run yet.</strong>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=erdo-craguard' ) ); ?>">Run a scan from the Dashboard →</a>
		</div>
	</div>

	<?php elseif ( empty( $vulns ) ) : ?>

	<!-- ── State: Clean ─────────────────────────────────────────────────────── -->
	<div class="erdo-craguard-patchstack__clean">
		<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
		<div>
			<strong>No active vulnerabilities.</strong>
			No incident reports are required at this time. Last scan: <?php echo esc_html( get_option( 'erdo_craguard_last_patchstack_scan_at', '—' ) ); ?>
		</div>
	</div>

	<?php else : ?>

	<!-- ── Vulnerability cards ──────────────────────────────────────────────── -->
	<div class="erdo-craguard-ir-cards">
		<?php
		foreach ( $vulns as $vuln ) :
			$risk       = $vuln['risk_level'];
			$cvss_label = null !== $vuln['cvss'] ? number_format( $vuln['cvss'], 1 ) : '—';
			?>

		<div class="erdo-craguard-ir-card erdo-craguard-ir-card--<?php echo esc_attr( $risk ); ?>"
			data-vuln-key="<?php echo esc_attr( $vuln['vuln_key'] ); ?>"
			data-plugin="<?php echo esc_attr( $vuln['plugin_name'] ); ?>"
			data-version="<?php echo esc_attr( $vuln['plugin_version'] ); ?>"
			data-cve="<?php echo esc_attr( $vuln['id_display'] ); ?>"
			data-cvss="<?php echo esc_attr( $cvss_label ); ?>"
			data-risk="<?php echo esc_attr( $risk ); ?>"
			data-title="<?php echo esc_attr( $vuln['vuln_title'] ); ?>"
			data-fixed-in="<?php echo esc_attr( $vuln['fixed_in'] ); ?>"
			data-detected-at="<?php echo esc_attr( $vuln['detected_at'] ); ?>">

			<!-- Card header -->
			<div class="erdo-craguard-ir-card__head">
				<span class="erdo-craguard-risk-badge erdo-craguard-risk-badge--<?php echo esc_attr( $risk ); ?>">
					<?php echo esc_html( strtoupper( $risk ) ); ?>
				</span>
				<div class="erdo-craguard-ir-card__meta">
					<span class="erdo-craguard-ir-card__plugin"><?php echo esc_html( $vuln['plugin_name'] ); ?>
						<?php if ( $vuln['plugin_version'] ) : ?>
							<span class="erdo-craguard-ir-card__version">v<?php echo esc_html( $vuln['plugin_version'] ); ?></span>
						<?php endif; ?>
					</span>
					<?php if ( $vuln['id_display'] ) : ?>
						<code class="erdo-craguard-ir-card__cve"><?php echo esc_html( $vuln['id_display'] ); ?></code>
					<?php endif; ?>
					<?php if ( null !== $vuln['cvss'] ) : ?>
						<span class="erdo-craguard-ir-card__cvss">CVSS <?php echo esc_html( $cvss_label ); ?></span>
					<?php endif; ?>
				</div>
			</div>

			<!-- Card body -->
			<div class="erdo-craguard-ir-card__body">
				<p class="erdo-craguard-ir-card__title"><?php echo esc_html( $vuln['vuln_title'] ); ?></p>

				<div class="erdo-craguard-ir-card__detected">
					Detected:
					<strong><?php echo esc_html( wp_date( 'M j, Y H:i', $vuln['det_ts'] ) ); ?></strong>
					<?php if ( $vuln['fixed_in'] ) : ?>
						&nbsp;·&nbsp; Fix available: <strong>v<?php echo esc_html( $vuln['fixed_in'] ); ?></strong>
					<?php else : ?>
						&nbsp;·&nbsp; <span class="erdo-craguard-ir-card__nopatch">No patch yet</span>
					<?php endif; ?>
				</div>

				<!-- Timeline stages -->
				<div class="erdo-craguard-ir-stages">
					<?php
					$stage_keys = array( 'early_warning', 'notification', 'final_report' );
					$last_idx   = count( $stage_keys ) - 1;
					foreach ( $stage_keys as $si => $stage_key ) :
						$stage        = $vuln['stages'][ $stage_key ];
						$display      = erdo_craguard_ir_stage_display( $stage['deadline_ts'], $stage['reported_at'], $now_ts );
						$stage_status = $display['status'];
						$badge        = $display['badge'];
						?>

					<div class="erdo-craguard-ir-stage erdo-craguard-ir-stage--<?php echo esc_attr( $stage_status ); ?>"
						data-stage="<?php echo esc_attr( $stage_key ); ?>">

						<!-- Indicator column -->
						<div class="erdo-craguard-ir-stage__track">
							<div class="erdo-craguard-ir-stage__dot">
								<?php if ( 'done' === $stage_status ) : ?>
									<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" aria-label="Reported"><polyline points="20 6 9 17 4 12"/></svg>
								<?php elseif ( 'overdue' === $stage_status ) : ?>
									<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" aria-label="Overdue"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
								<?php endif; ?>
							</div>
							<?php if ( $si < $last_idx ) : ?>
								<div class="erdo-craguard-ir-stage__line"></div>
							<?php endif; ?>
						</div>

						<!-- Content column -->
						<div class="erdo-craguard-ir-stage__content">
							<div class="erdo-craguard-ir-stage__row">
								<span class="erdo-craguard-ir-stage__label"><?php echo esc_html( $stage['label'] ); ?></span>
								<span class="erdo-craguard-ir-stage__deadline">
									<?php if ( null === $stage['deadline_ts'] ) : ?>
										<?php esc_html_e( 'Due: 14 days after a fix is available', 'erdo-cra-compliance' ); ?>
									<?php else : ?>
										Due: <?php echo esc_html( wp_date( 'M j, H:i', $stage['deadline_ts'] ) ); ?>
									<?php endif; ?>
								</span>
								<?php if ( $badge ) : ?>
									<span class="erdo-craguard-ir-stage__badge erdo-craguard-ir-stage__badge--<?php echo esc_attr( $stage_status ); ?>">
										<?php echo esc_html( $badge ); ?>
									</span>
								<?php endif; ?>
							</div>

							<?php if ( 'done' === $stage_status ) : ?>
								<div class="erdo-craguard-ir-stage__done-label">
									Reported: <?php echo esc_html( wp_date( 'M j, Y H:i', strtotime( $stage['reported_at'] ) ) ); ?>
								</div>
							<?php else : ?>
								<button type="button"
										class="button erdo-craguard-ir-mark-btn"
										data-vuln-key="<?php echo esc_attr( $vuln['vuln_key'] ); ?>"
										data-stage="<?php echo esc_attr( $stage_key ); ?>"
										data-nonce="<?php echo esc_attr( $mark_nonce ); ?>">
									Mark as Reported
								</button>
							<?php endif; ?>
						</div>

					</div><!-- .erdo-craguard-ir-stage -->
					<?php endforeach; ?>
				</div><!-- .erdo-craguard-ir-stages -->

				<!-- Generate report template -->
				<div class="erdo-craguard-ir-report-actions">
					<button type="button" class="button erdo-craguard-ir-generate-btn">
						<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
						Generate Report Template
					</button>
				</div>

				<div class="erdo-craguard-ir-report-output" hidden>
					<textarea class="erdo-craguard-doc-textarea erdo-craguard-ir-report-text"
								rows="18" readonly
								aria-label="Incident report template"></textarea>
					<div class="erdo-craguard-ir-report-toolbar">
						<button type="button" class="button erdo-craguard-ir-copy-btn">
							<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
							Copy
						</button>
						<span class="erdo-craguard-ir-copy-confirm" hidden>Copied!</span>
					</div>
				</div>

			</div><!-- .erdo-craguard-ir-card__body -->
		</div><!-- .erdo-craguard-ir-card -->
		<?php endforeach; ?>
	</div><!-- .erdo-craguard-ir-cards -->

	<?php endif; ?>

</div><!-- .erdo-craguard-wrap -->
