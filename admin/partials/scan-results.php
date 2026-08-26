<?php
/**
 * Admin view: Scan results table.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template partial included inside render method; variables are local to that function scope.

global $wpdb;
$table     = $wpdb->prefix . 'erdo_craguard_scan_results';
$last_scan = get_option( 'erdo_craguard_last_scan_at', null );

$scan_cooldown_remaining = 0;
if ( $last_scan ) {
	$elapsed  = time() - strtotime( $last_scan );
	$cooldown = 5 * MINUTE_IN_SECONDS;
	if ( $elapsed < $cooldown ) {
		$scan_cooldown_remaining = (int) ( $cooldown - $elapsed );
	}
}
$results = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->prepare(
		'SELECT * FROM %i ORDER BY scanned_at DESC LIMIT %d', // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnsupportedPlaceholder
		$table,
		500
	)
);

// Build per-type counts for filter tab badges.
$type_counts = array(
	'all'  => 0,
	'cra'  => 0,
	'gdpr' => 0,
	'nis2' => 0,
);
if ( $results ) {
	foreach ( $results as $row ) {
		++$type_counts['all'];
		if ( isset( $type_counts[ $row->scan_type ] ) ) {
			++$type_counts[ $row->scan_type ];
		}
	}
}

$results_url = esc_url( admin_url( 'admin.php?page=erdo-craguard-scan-results' ) );
?>
<div class="wrap erdo-craguard-wrap">

	<!-- ── Header ──────────────────────────────────────────────── -->
	<div class="erdo-craguard-header">
		<div class="erdo-craguard-header__brand">
			<div>
				<h1>Scan Results</h1>
			</div>
		</div>
		<div class="erdo-craguard-header__actions">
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
					: 'Run New Scan';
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
		<p class="erdo-craguard-scan-progress__label">Fetching plugin metadata from WP.org API…</p>
	</div>

	<?php if ( empty( $results ) ) : ?>
	<div class="erdo-craguard-empty-state">
		<div class="erdo-craguard-empty-state__icon">
			<svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2"/><line x1="8" y1="12" x2="16" y2="12"/><line x1="8" y1="8" x2="16" y2="8"/><line x1="8" y1="16" x2="12" y2="16"/></svg>
		</div>
		<h2>No scan results yet</h2>
		<p>Run a scan from the <a href="<?php echo esc_url( admin_url( 'admin.php?page=erdo-craguard' ) ); ?>">Dashboard</a> to see compliance findings here.</p>
	</div>

	<?php else : ?>

	<!-- ── Filter bar ──────────────────────────────────────────── -->
	<div class="erdo-craguard-filter-bar" role="group" aria-label="Filter results by framework">
		<button class="erdo-craguard-filter-btn is-active" data-filter="all">
			All
			<span class="erdo-craguard-filter-count"><?php echo esc_html( $type_counts['all'] ); ?></span>
		</button>
		<?php if ( $type_counts['cra'] > 0 ) : ?>
		<button class="erdo-craguard-filter-btn" data-filter="cra">
			CRA
			<span class="erdo-craguard-filter-count"><?php echo esc_html( $type_counts['cra'] ); ?></span>
		</button>
		<?php endif; ?>
		<?php if ( $type_counts['gdpr'] > 0 ) : ?>
		<button class="erdo-craguard-filter-btn" data-filter="gdpr">
			GDPR
			<span class="erdo-craguard-filter-count"><?php echo esc_html( $type_counts['gdpr'] ); ?></span>
		</button>
		<?php endif; ?>
		<?php if ( $type_counts['nis2'] > 0 ) : ?>
		<button class="erdo-craguard-filter-btn" data-filter="nis2">
			NIS2
			<span class="erdo-craguard-filter-count"><?php echo esc_html( $type_counts['nis2'] ); ?></span>
		</button>
		<?php endif; ?>
	</div>

	<!-- ── Results table ───────────────────────────────────────── -->
	<div class="erdo-craguard-results-wrap">
		<table class="wp-list-table widefat fixed striped erdo-craguard-results-table">
			<thead>
				<tr>
					<th scope="col" style="width:22%">Plugin / Site</th>
					<th scope="col" style="width:9%">Framework</th>
					<th scope="col" style="width:10%">Risk Level</th>
					<th scope="col">Findings</th>
					<th scope="col" style="width:15%">Scanned At</th>
				</tr>
			</thead>
			<tbody>
			<?php
			foreach ( $results as $row ) :
				$findings    = json_decode( $row->findings, true );
				$badge_class = 'erdo-craguard-badge--' . esc_attr( $row->risk_level );
				?>
				<tr data-scan-type="<?php echo esc_attr( $row->scan_type ); ?>">
					<td>
						<?php if ( '__site__' === $row->plugin_slug ) : ?>
							<span class="erdo-craguard-plugin-name">Site-wide</span>
						<?php elseif ( ! empty( $findings['plugin_name'] ) ) : ?>
							<div class="erdo-craguard-plugin-name"><?php echo esc_html( $findings['plugin_name'] ); ?></div>
							<?php if ( ! empty( $findings['plugin_version'] ) ) : ?>
							<div class="erdo-craguard-plugin-version">v<?php echo esc_html( $findings['plugin_version'] ); ?></div>
							<?php endif; ?>
						<?php else : ?>
							<span class="erdo-craguard-plugin-name"><?php echo esc_html( $row->plugin_slug ); ?></span>
						<?php endif; ?>
					</td>
					<td>
						<span class="erdo-craguard-type-chip erdo-craguard-type-chip--<?php echo esc_attr( $row->scan_type ); ?>">
							<?php echo esc_html( strtoupper( $row->scan_type ) ); ?>
						</span>
					</td>
					<td>
						<span class="erdo-craguard-badge <?php echo esc_attr( $badge_class ); ?>">
							<?php echo esc_html( strtoupper( $row->risk_level ) ); ?>
						</span>
					</td>
					<td>
						<?php
						$messages = array();
						if ( ! empty( $findings['reasons'] ) && is_array( $findings['reasons'] ) ) {
							$messages = $findings['reasons'];
						} elseif ( ! empty( $findings['summary'] ) && is_array( $findings['summary'] ) ) {
							$messages = $findings['summary'];
						}

						if ( ! empty( $messages ) ) {
							echo '<ul class="erdo-craguard-findings-list">';
							foreach ( array_slice( $messages, 0, 3 ) as $msg ) {
								echo '<li>' . esc_html( $msg ) . '</li>';
							}
							echo '</ul>';
							if ( count( $messages ) > 3 ) {
								echo '<span class="erdo-craguard-findings-more">+ ' . esc_html( count( $messages ) - 3 ) . ' more findings</span>';
							}
						} else {
							echo '<span style="color:var(--cg-light)">—</span>';
						}
						?>
					</td>
					<td class="erdo-craguard-timestamp"><?php echo esc_html( $row->scanned_at ); ?></td>
				</tr>
			<?php endforeach; ?>
				<tr class="erdo-craguard-no-filter-row">
					<td colspan="5">No results match the selected filter.</td>
				</tr>
			</tbody>
		</table>
	</div><!-- .erdo-craguard-results-wrap -->

	<?php endif; ?>

</div><!-- .erdo-craguard-wrap -->
