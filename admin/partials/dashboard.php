<?php
/**
 * Admin view: Main compliance dashboard.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template partial included inside render method; variables are local to that function scope.

global $wpdb;

$settings   = get_option( 'erdo_craguard_settings', array() );
$last_scan  = get_option( 'erdo_craguard_last_scan_at', null );
$frameworks = isset( $settings['active_frameworks'] ) ? $settings['active_frameworks'] : array( 'cra', 'gdpr', 'nis2' );

// Pull risk counts from DB for the dashboard cards.
$table = $wpdb->prefix . 'erdo_craguard_scan_results';
// phpcs:ignore WordPress.DB.DirectDatabaseQuery
$risk_rows = $wpdb->get_results(
	$wpdb->prepare( 'SELECT scan_type, risk_level, COUNT(*) as total FROM %i GROUP BY scan_type, risk_level', $table ), // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnsupportedPlaceholder
	ARRAY_A
);

$counts = array(
	'cra'  => array(),
	'gdpr' => array(),
	'nis2' => array(),
);
if ( $risk_rows ) {
	foreach ( $risk_rows as $row ) {
		$scan_type = $row['scan_type'];
		$level     = $row['risk_level'];
		if ( isset( $counts[ $scan_type ] ) ) {
			$counts[ $scan_type ][ $level ] = (int) $row['total'];
		}
	}
}

// Compliance score.
$total_high   = 0;
$total_medium = 0;
foreach ( $counts as $fw_counts ) {
	$total_high   += isset( $fw_counts['high'] ) ? $fw_counts['high'] : 0;
	$total_medium += isset( $fw_counts['medium'] ) ? $fw_counts['medium'] : 0;
}
$compliance_score = $last_scan
	? max( 0, 100 - ( $total_high * 10 ) - ( $total_medium * 5 ) )
	: null;

// Patchstack vulnerability data.
$ps_vuln_count = (int) get_option( 'erdo_craguard_patchstack_vuln_count', -1 );
$ps_last_scan  = get_option( 'erdo_craguard_last_patchstack_scan_at', null );
$ps_settings   = get_option( 'erdo_craguard_settings', array() );
$ps_key_set    = ! empty( $ps_settings['patchstack_key'] );

// Pull Patchstack rows from DB.
$ps_vulns = array();
if ( $ps_key_set && $ps_last_scan ) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$ps_rows = $wpdb->get_results(
		$wpdb->prepare(
			'SELECT plugin_slug, risk_level, findings FROM %i WHERE scan_type = %s ORDER BY FIELD(risk_level, %s, %s, %s, %s), plugin_slug',
			$table,
			'patchstack',
			'high',
			'medium',
			'low',
			'unknown'
		), // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnsupportedPlaceholder
		ARRAY_A
	);
	if ( $ps_rows ) {
		foreach ( $ps_rows as $row ) {
			$findings   = json_decode( $row['findings'], true );
			$ps_vulns[] = array(
				'slug'       => $row['plugin_slug'],
				'risk_level' => $row['risk_level'],
				'name'       => isset( $findings['plugin_name'] ) ? $findings['plugin_name'] : $row['plugin_slug'],
				'version'    => isset( $findings['plugin_version'] ) ? $findings['plugin_version'] : '',
				'title'      => isset( $findings['vuln_title'] ) ? $findings['vuln_title'] : '',
				'cve'        => isset( $findings['cve'] ) ? $findings['cve'] : '',
				'cvss'       => isset( $findings['cvss'] ) ? $findings['cvss'] : null,
				'fixed_in'   => isset( $findings['fixed_in'] ) ? $findings['fixed_in'] : '',
				'patched'    => isset( $findings['patched'] ) ? $findings['patched'] : false,
			);
		}
	}
}

$ps_high   = 0;
$ps_medium = 0;
$ps_low    = 0;
foreach ( $ps_vulns as $v ) {
	if ( 'high' === $v['risk_level'] ) {
		++$ps_high; } elseif ( 'medium' === $v['risk_level'] ) {
		++$ps_medium; } else {
			++$ps_low; }
}

// CRA regulatory deadlines — computed once, used in the deadline tracker section.
$now_ts        = time();
$cra_deadlines = array(
	array(
		'timestamp'  => mktime( 0, 0, 0, 6, 1, 2026 ),
		'date_label' => 'June 2026',
		'title'      => 'Vulnerability Reporting',
		'article'    => 'CRA Article 14',
		'obligation' => '24-hour early warning + 72-hour full report to ENISA/CSIRT required for all actively exploited vulnerabilities.',
	),
	array(
		'timestamp'  => mktime( 0, 0, 0, 9, 11, 2026 ),
		'date_label' => 'Sep 11, 2026',
		'title'      => 'VDP & Incident Reporting',
		'article'    => 'CRA Articles 11 & 14',
		'obligation' => 'Vulnerability Disclosure Policy becomes legally mandatory. Security incidents require 24h alert, 72h full report, and monthly updates for major incidents.',
	),
	array(
		'timestamp'  => mktime( 0, 0, 0, 12, 11, 2027 ),
		'date_label' => 'Dec 11, 2027',
		'title'      => 'Full CRA Enforcement',
		'article'    => 'CRA Full Implementation',
		'obligation' => 'Security-by-design, conformity assessment, and CE marking mandatory for all digital products on the EU market. Penalties up to €15M or 2.5% of annual turnover.',
	),
);
foreach ( $cra_deadlines as &$dl ) {
	$days       = (int) ceil( ( $dl['timestamp'] - $now_ts ) / DAY_IN_SECONDS );
	$dl['days'] = $days;
	if ( $days <= 0 ) {
		$dl['status'] = 'active';
		$dl['badge']  = 'In Force';
		$dl['footer'] = 'Active since ' . $dl['date_label'];
	} elseif ( $days <= 30 ) {
		$dl['status'] = 'urgent';
		$dl['badge']  = $days . 'd left';
		$dl['footer'] = $days . ' days remaining — act now';
	} elseif ( $days <= 120 ) {
		$dl['status'] = 'upcoming';
		$dl['badge']  = $days . 'd left';
		$dl['footer'] = $days . ' days remaining';
	} else {
		$dl['status'] = 'future';
		$dl['badge']  = $days . 'd left';
		$dl['footer'] = $days . ' days remaining';
	}
}
unset( $dl );

// SVG ring: circle r=52, cx=cy=60 → C ≈ 326.7.
$circumference = 326.7;
$score_dash    = null !== $compliance_score ? round( $compliance_score / 100 * $circumference, 1 ) : 0;
if ( null !== $compliance_score ) {
	if ( $compliance_score >= 80 ) {
		$score_color = '#16a34a';
	} elseif ( $compliance_score >= 60 ) {
		$score_color = '#d97706';
	} else {
		$score_color = '#dc2626';
	}
} else {
	$score_color = '#334155';
}

$fw_meta     = array(
	'cra'  => array(
		'label' => 'CRA',
		'full'  => 'Cyber Resilience Act',
	),
	'gdpr' => array(
		'label' => 'GDPR',
		'full'  => 'General Data Protection',
	),
	'nis2' => array(
		'label' => 'NIS2',
		'full'  => 'Network & Info Security',
	),
);
$results_url = admin_url( 'admin.php?page=erdo-craguard-scan-results' );
?>
<div class="wrap erdo-craguard-wrap">

	<!-- ── Header ──────────────────────────────────────────────── -->
	<div class="erdo-craguard-header">
		<div class="erdo-craguard-header__brand">
			<div class="erdo-craguard-header__brand-icon">
				<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
			</div>
			<div>
				<h1>
					Erdo CRA Compliance
					<span class="erdo-craguard-version">v<?php echo esc_html( ERDO_CRAGUARD_VERSION ); ?></span>
				</h1>
				<div class="erdo-craguard-header__brand-sub">EU Compliance Dashboard</div>
			</div>
		</div>
		<div class="erdo-craguard-header__actions">
			<?php if ( $last_scan ) : ?>
			<span class="erdo-craguard-header__meta">
				<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
				Last scan <?php echo esc_html( human_time_diff( strtotime( $last_scan ), time() ) ); ?> ago
			</span>
			<?php endif; ?>
			<?php if ( $last_scan ) : ?>
			<button
				type="button"
				class="button erdo-craguard-pdf-btn"
				data-nonce="<?php echo esc_attr( wp_create_nonce( 'erdo_craguard_download_pdf' ) ); ?>"
			>
				<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
				Download Report
			</button>
			<?php endif; ?>
			<?php
			$scan_cooldown_remaining = 0;
			if ( $last_scan ) {
				$elapsed  = time() - strtotime( $last_scan );
				$cooldown = 5 * MINUTE_IN_SECONDS;
				if ( $elapsed < $cooldown ) {
					$scan_cooldown_remaining = (int) ( $cooldown - $elapsed );
				}
			}
			?>
			<button
				type="button"
				class="button button-primary erdo-craguard-scan-btn"
				data-nonce="<?php echo esc_attr( wp_create_nonce( 'erdo_craguard_run_scan' ) ); ?>"
				data-cooldown="<?php echo esc_attr( $scan_cooldown_remaining ); ?>"
				<?php echo $scan_cooldown_remaining > 0 ? 'disabled' : ''; ?>
			>
				<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
				<?php
				echo $scan_cooldown_remaining > 0
					? esc_html( 'Next scan in ' . (int) ceil( $scan_cooldown_remaining / 60 ) . ' min' )
					: 'Scan Now';
				?>
			</button>
		</div>
	</div>

	<!-- ── Scan progress (shown during active scan) ─────────────── -->
	<div class="erdo-craguard-scan-progress" style="display:none;" aria-live="polite">
		<div class="erdo-craguard-scan-progress__header">
			<div class="erdo-craguard-scan-progress__dot"></div>
			<span class="erdo-craguard-scan-progress__title">Running compliance scan…</span>
		</div>
		<div class="erdo-craguard-scan-progress__bar">
			<div class="erdo-craguard-scan-progress__fill"></div>
		</div>
		<p class="erdo-craguard-scan-progress__label">Scanning installed plugins via WP.org API…</p>
	</div>

	<!-- ── Empty state ─────────────────────────────────────────── -->
	<?php if ( ! $last_scan ) : ?>
	<div class="erdo-craguard-empty-state">
		<div class="erdo-craguard-empty-state__icon">
			<svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><line x1="12" y1="8" x2="12" y2="12"/><circle cx="12" cy="16" r="0.5" fill="currentColor"/></svg>
		</div>
		<h2>No compliance data yet</h2>
		<p>Run your first scan to analyse installed plugins against EU CRA, GDPR, and NIS2 requirements.</p>
		<button
			type="button"
			class="button button-primary erdo-craguard-scan-btn"
			data-nonce="<?php echo esc_attr( wp_create_nonce( 'erdo_craguard_run_scan' ) ); ?>"
		>Run Your First Scan</button>
	</div>

	<?php else : ?>

	<!-- ── Stats grid ──────────────────────────────────────────── -->
	<div class="erdo-craguard-stats-grid">

		<!-- Compliance score card -->
		<div class="erdo-craguard-card erdo-craguard-card--score">
			<p class="erdo-craguard-card__label">Compliance Score</p>
			<div class="erdo-craguard-score-ring-wrap" role="img" aria-label="Compliance score: <?php echo esc_attr( $compliance_score ); ?> out of 100">
				<svg class="erdo-craguard-score-svg" viewBox="0 0 120 120" aria-hidden="true">
					<circle class="erdo-craguard-score-track" cx="60" cy="60" r="52"/>
					<circle
						class="erdo-craguard-score-fill"
						cx="60" cy="60" r="52"
						style="stroke:<?php echo esc_attr( $score_color ); ?>;--score-dash:<?php echo esc_attr( $score_dash ); ?>"
					/>
				</svg>
				<div class="erdo-craguard-score-center">
					<span class="erdo-craguard-score-number"><?php echo esc_html( $compliance_score ); ?></span>
					<span class="erdo-craguard-score-denom">/100</span>
				</div>
			</div>
			<p class="erdo-craguard-card__meta">Updated <?php echo esc_html( human_time_diff( strtotime( $last_scan ), time() ) ); ?> ago</p>
		</div>

		<!-- Framework cards -->
		<?php
		foreach ( $frameworks as $fw ) :
			$meta      = isset( $fw_meta[ $fw ] ) ? $fw_meta[ $fw ] : array(
				'label' => strtoupper( $fw ),
				'full'  => '',
			);
			$fw_counts = isset( $counts[ $fw ] ) ? $counts[ $fw ] : array();
			$has_data  = ! empty( $fw_counts );
			$high      = isset( $fw_counts['high'] ) ? $fw_counts['high'] : 0;
			$medium    = isset( $fw_counts['medium'] ) ? $fw_counts['medium'] : 0;
			$low       = isset( $fw_counts['low'] ) ? $fw_counts['low'] : 0;
			$unknown   = isset( $fw_counts['unknown'] ) ? $fw_counts['unknown'] : 0;
			?>
		<div class="erdo-craguard-card erdo-craguard-card--fw">
			<div class="erdo-craguard-fw-header">
				<div>
					<div class="erdo-craguard-fw-acronym"><?php echo esc_html( $meta['label'] ); ?></div>
					<div class="erdo-craguard-fw-fullname"><?php echo esc_html( $meta['full'] ); ?></div>
				</div>
				<div class="erdo-craguard-fw-icon erdo-craguard-fw-icon--<?php echo esc_attr( $fw ); ?>">
					<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
				</div>
			</div>

			<?php if ( ! $has_data ) : ?>
			<div class="erdo-craguard-fw-nodata">
				<div class="erdo-craguard-fw-nodata-label">No Data</div>
				<div class="erdo-craguard-fw-nodata-sub">Run a scan to populate</div>
			</div>
			<?php else : ?>
			<div class="erdo-craguard-fw-counts">
				<div class="erdo-craguard-fw-row">
					<span class="erdo-craguard-fw-row-label">HIGH</span>
					<span class="erdo-craguard-fw-count <?php echo $high > 0 ? 'erdo-craguard-fw-count--high' : 'erdo-craguard-fw-count--none'; ?>">
						<?php echo $high > 0 ? esc_html( $high ) : '—'; ?>
					</span>
				</div>
				<div class="erdo-craguard-fw-row">
					<span class="erdo-craguard-fw-row-label">MEDIUM</span>
					<span class="erdo-craguard-fw-count <?php echo $medium > 0 ? 'erdo-craguard-fw-count--medium' : 'erdo-craguard-fw-count--none'; ?>">
						<?php echo $medium > 0 ? esc_html( $medium ) : '—'; ?>
					</span>
				</div>
				<div class="erdo-craguard-fw-row">
					<span class="erdo-craguard-fw-row-label">LOW</span>
					<span class="erdo-craguard-fw-count <?php echo $low > 0 ? 'erdo-craguard-fw-count--low' : 'erdo-craguard-fw-count--none'; ?>">
						<?php echo $low > 0 ? esc_html( $low ) : '—'; ?>
					</span>
				</div>
				<?php if ( $unknown > 0 ) : ?>
				<div class="erdo-craguard-fw-row">
					<span class="erdo-craguard-fw-row-label">UNKNOWN</span>
					<span class="erdo-craguard-fw-count erdo-craguard-fw-count--none"><?php echo esc_html( $unknown ); ?></span>
				</div>
				<?php endif; ?>
			</div>
			<div class="erdo-craguard-fw-divider"></div>
			<a href="<?php echo esc_url( $results_url ); ?>" class="erdo-craguard-fw-link">
				View Results
				<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><polyline points="9 18 15 12 9 6"/></svg>
			</a>
			<?php endif; ?>
		</div>
		<?php endforeach; ?>

	</div><!-- .erdo-craguard-stats-grid -->
	<?php endif; ?>

	<!-- ── Score Trend ─────────────────────────────────────────── -->
	<?php
	$score_history = Erdo_CRAGuard_Score_History::get_history();
	$history_count = count( $score_history );

	if ( $history_count >= 2 ) :
		$chart_w  = 600;
		$chart_h  = 140;
		$chart_py = 14;
		$points   = array();
		foreach ( $score_history as $i => $entry ) {
			$x        = ( $i / ( $history_count - 1 ) ) * $chart_w;
			$y        = $chart_py + ( 1 - ( $entry['score'] / 100 ) ) * ( $chart_h - 2 * $chart_py );
			$dc       = $entry['score'] >= 80 ? '#16a34a' : ( $entry['score'] >= 60 ? '#d97706' : '#dc2626' );
			$points[] = array(
				'x'     => round( $x, 1 ),
				'y'     => round( $y, 1 ),
				'score' => $entry['score'],
				'color' => $dc,
				'label' => wp_date( 'M j, Y H:i', $entry['t'] ),
			);
		}
		$polyline  = implode(
			' ',
			array_map(
				function ( $p ) {
					return $p['x'] . ',' . $p['y'];
				},
				$points
			)
		);
		$area_path = 'M0,' . $chart_h . ' L' . $polyline . ' L' . $chart_w . ',' . $chart_h . ' Z';
		?>
	<div class="erdo-craguard-trend">
		<div class="erdo-craguard-trend__header">
			<h2 class="erdo-craguard-trend__title">
				<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><polyline points="3 17 9 11 13 15 21 6"/><polyline points="15 6 21 6 21 12"/></svg>
				Compliance Score Trend
			</h2>
			<span class="erdo-craguard-trend__meta">Last <?php echo esc_html( $history_count ); ?> scans</span>
		</div>
		<svg class="erdo-craguard-trend-svg" viewBox="0 0 <?php echo esc_attr( $chart_w ); ?> <?php echo esc_attr( $chart_h ); ?>" preserveAspectRatio="none" role="img" aria-label="Compliance score over the last <?php echo esc_attr( $history_count ); ?> scans">
			<path class="erdo-craguard-trend-area" d="<?php echo esc_attr( $area_path ); ?>"></path>
			<polyline class="erdo-craguard-trend-line" points="<?php echo esc_attr( $polyline ); ?>"></polyline>
			<?php foreach ( $points as $p ) : ?>
			<circle class="erdo-craguard-trend-dot" cx="<?php echo esc_attr( $p['x'] ); ?>" cy="<?php echo esc_attr( $p['y'] ); ?>" r="3.5" style="fill:<?php echo esc_attr( $p['color'] ); ?>">
				<title><?php echo esc_html( $p['label'] . ' — ' . $p['score'] . '/100' ); ?></title>
			</circle>
			<?php endforeach; ?>
		</svg>
		<div class="erdo-craguard-trend__footer">
			<span><?php echo esc_html( $points[0]['label'] ); ?></span>
			<span><?php echo esc_html( $points[ $history_count - 1 ]['label'] ); ?></span>
		</div>
	</div>
	<?php endif; ?>

	<!-- ── CRA Deadline Tracker ────────────────────────────────────── -->
	<?php
	$dl_badge_map  = array(
		'active'   => 'low',
		'urgent'   => 'high',
		'upcoming' => 'warning',
		'future'   => 'info',
	);
	$next_deadline = null;
	foreach ( $cra_deadlines as $dl ) {
		if ( $dl['days'] > 0 ) {
			$next_deadline = $dl;
			break;
		}
	}
	?>
	<div class="erdo-craguard-deadlines">
		<div class="erdo-craguard-deadlines__header">
			<h2 class="erdo-craguard-deadlines__title">
				<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
				CRA Compliance Deadlines
			</h2>
			<?php if ( $next_deadline ) : ?>
			<span class="erdo-craguard-badge erdo-craguard-badge--<?php echo esc_attr( 'urgent' === $next_deadline['status'] ? 'deadline' : 'warning' ); ?>">
				Next: <?php echo esc_html( $next_deadline['date_label'] ); ?> &mdash; <?php echo esc_html( $next_deadline['days'] ); ?> days
			</span>
			<?php endif; ?>
		</div>
		<div class="erdo-craguard-deadlines__grid">
			<?php
			foreach ( $cra_deadlines as $dl ) :
				$dl_badge_class = isset( $dl_badge_map[ $dl['status'] ] ) ? $dl_badge_map[ $dl['status'] ] : 'info';
				?>
			<div class="erdo-craguard-dl-card erdo-craguard-dl-card--<?php echo esc_attr( $dl['status'] ); ?>">
				<div class="erdo-craguard-dl-card__stripe" aria-hidden="true"></div>
				<div class="erdo-craguard-dl-card__body">
					<div class="erdo-craguard-dl-card__top">
						<span class="erdo-craguard-dl-card__date"><?php echo esc_html( $dl['date_label'] ); ?></span>
						<span class="erdo-craguard-badge erdo-craguard-badge--<?php echo esc_attr( $dl_badge_class ); ?>">
							<?php echo esc_html( $dl['badge'] ); ?>
						</span>
					</div>
					<p class="erdo-craguard-dl-card__title"><?php echo esc_html( $dl['title'] ); ?></p>
					<p class="erdo-craguard-dl-card__article"><?php echo esc_html( $dl['article'] ); ?></p>
					<p class="erdo-craguard-dl-card__desc"><?php echo esc_html( $dl['obligation'] ); ?></p>
				</div>
				<div class="erdo-craguard-dl-card__footer">
					<span class="erdo-craguard-dl-card__dot erdo-craguard-dl-card__dot--<?php echo esc_attr( $dl['status'] ); ?>" aria-hidden="true"></span>
					<span class="erdo-craguard-dl-card__countdown"><?php echo esc_html( $dl['footer'] ); ?></span>
				</div>
			</div>
			<?php endforeach; ?>
		</div>
	</div>

	<!-- ── Patchstack Vulnerability Intelligence ──────────────────── -->
	<div class="erdo-craguard-patchstack">
		<div class="erdo-craguard-patchstack__header">
			<h2 class="erdo-craguard-patchstack__title">
				<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
				Patchstack Vulnerability Intelligence
			</h2>
			<?php if ( $ps_key_set && $ps_last_scan ) : ?>
			<span class="erdo-craguard-patchstack__meta">
				Last scanned <?php echo esc_html( human_time_diff( strtotime( $ps_last_scan ), time() ) ); ?> ago
			</span>
			<?php endif; ?>
		</div>

		<?php if ( ! $ps_key_set ) : ?>
		<div class="erdo-craguard-patchstack__nokey">
			<span class="erdo-craguard-patchstack__nokey-icon">
				<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
			</span>
			<p class="erdo-craguard-patchstack__nokey-text">
				Connect Patchstack to scan your plugins for known CVEs in real time.
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=erdo-craguard-settings' ) ); ?>">Add your API key in Settings →</a>
			</p>
		</div>

		<?php elseif ( ! $ps_last_scan ) : ?>
		<div class="erdo-craguard-patchstack__nokey">
			<span class="erdo-craguard-patchstack__nokey-icon">
				<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
			</span>
			<p class="erdo-craguard-patchstack__nokey-text">
				API key configured. Run a scan to fetch live vulnerability data from Patchstack.
			</p>
		</div>

		<?php elseif ( empty( $ps_vulns ) ) : ?>
		<div class="erdo-craguard-patchstack__clean">
			<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
			No known vulnerabilities found in your installed plugins. Keep plugins updated to stay clean.
		</div>

		<?php else : ?>
		<div class="erdo-craguard-patchstack__summary">
			<div class="erdo-craguard-ps-stat erdo-craguard-ps-stat--total">
				<div class="erdo-craguard-ps-stat__number"><?php echo esc_html( count( $ps_vulns ) ); ?></div>
				<div class="erdo-craguard-ps-stat__label">Total CVEs</div>
			</div>
			<div class="erdo-craguard-ps-stat erdo-craguard-ps-stat--high">
				<div class="erdo-craguard-ps-stat__number"><?php echo esc_html( $ps_high ); ?></div>
				<div class="erdo-craguard-ps-stat__label">High</div>
			</div>
			<div class="erdo-craguard-ps-stat erdo-craguard-ps-stat--medium">
				<div class="erdo-craguard-ps-stat__number"><?php echo esc_html( $ps_medium ); ?></div>
				<div class="erdo-craguard-ps-stat__label">Medium</div>
			</div>
			<div class="erdo-craguard-ps-stat erdo-craguard-ps-stat--low">
				<div class="erdo-craguard-ps-stat__number"><?php echo esc_html( $ps_low ); ?></div>
				<div class="erdo-craguard-ps-stat__label">Low</div>
			</div>
		</div>

		<table class="erdo-craguard-ps-table" aria-label="Patchstack vulnerabilities">
			<thead>
				<tr>
					<th>Plugin</th>
					<th>Vulnerability</th>
					<th>CVSS</th>
					<th>Fix</th>
				</tr>
			</thead>
			<tbody>
				<?php
				foreach ( $ps_vulns as $vuln ) :
					$cvss_color = 'high' === $vuln['risk_level'] ? 'var(--cg-high)'
						: ( 'medium' === $vuln['risk_level'] ? 'var(--cg-medium)' : 'var(--cg-low)' );
					?>
				<tr>
					<td>
						<div class="erdo-craguard-ps-table__plugin"><?php echo esc_html( $vuln['name'] ); ?></div>
						<?php if ( $vuln['version'] ) : ?>
						<div class="erdo-craguard-ps-table__version">v<?php echo esc_html( $vuln['version'] ); ?></div>
						<?php endif; ?>
					</td>
					<td>
						<div class="erdo-craguard-ps-table__title"><?php echo esc_html( $vuln['title'] ); ?></div>
						<?php if ( $vuln['cve'] ) : ?>
						<div class="erdo-craguard-ps-table__cve"><?php echo esc_html( $vuln['cve'] ); ?></div>
						<?php endif; ?>
					</td>
					<td>
						<?php if ( null !== $vuln['cvss'] ) : ?>
						<span class="erdo-craguard-ps-table__cvss" style="color:<?php echo esc_attr( $cvss_color ); ?>">
							<?php echo esc_html( number_format( (float) $vuln['cvss'], 1 ) ); ?>
						</span>
						<?php else : ?>
						<span style="color:var(--cg-muted)">—</span>
						<?php endif; ?>
					</td>
					<td>
						<?php if ( $vuln['patched'] && $vuln['fixed_in'] ) : ?>
						<div class="erdo-craguard-ps-table__fix erdo-craguard-ps-table__fix--patched">
							Update to v<?php echo esc_html( $vuln['fixed_in'] ); ?>
						</div>
						<?php else : ?>
						<div class="erdo-craguard-ps-table__fix erdo-craguard-ps-table__fix--unpatched">
							No patch yet
						</div>
						<?php endif; ?>
					</td>
				</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php endif; ?>
	</div>


</div><!-- .erdo-craguard-wrap -->
