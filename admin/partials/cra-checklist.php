<?php
/**
 * Admin view: 26-item CRA Compliance Checklist.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template partial included inside a class method; variables are in local scope, not global scope.

$checklist_state = get_option( 'erdo_craguard_checklist_state', array() );

// 26-item CRA compliance checklist organised by obligation area.
$categories = array(
	'security'      => array(
		'title' => 'Product Security',
		'icon'  => '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>',
		'color' => 'blue',
		'ref'   => 'CRA Article 10',
		'items' => array(
			'sec_1' => 'No known exploitable vulnerabilities in any released version',
			'sec_2' => 'Secure default configuration (no default passwords, unnecessary features disabled)',
			'sec_3' => 'Access control mechanisms implemented and documented',
			'sec_4' => 'Data confidentiality and integrity protection (encryption in transit and at rest)',
			'sec_5' => 'Protection against unauthorized access, modification, or disclosure',
			'sec_6' => 'Attack surface minimized (no unnecessary ports, services, or components)',
			'sec_7' => 'Security update delivery mechanism implemented and functional',
			'sec_8' => 'Least privilege principle applied throughout the codebase',
		),
	),
	'vulnerability' => array(
		'title' => 'Vulnerability Handling',
		'icon'  => '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><circle cx="12" cy="16" r="0.5" fill="currentColor"/></svg>',
		'color' => 'amber',
		'ref'   => 'CRA Articles 10 & 11',
		'items' => array(
			'vuln_1' => 'Vulnerability Disclosure Policy (VDP) published and accessible',
			'vuln_2' => 'security.txt file published at /.well-known/security.txt',
			'vuln_3' => 'Dedicated security contact channel available and actively monitored',
			'vuln_4' => 'CVE tracking and monitoring process in place for all dependencies',
			'vuln_5' => 'Patch release process defined (critical vulnerabilities addressed within 90 days)',
			'vuln_6' => 'SBOM (Software Bill of Materials) generated and kept up to date',
		),
	),
	'incident'      => array(
		'title' => 'Incident Reporting',
		'icon'  => '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>',
		'color' => 'red',
		'ref'   => 'CRA Article 14',
		'items' => array(
			'inc_1' => 'ENISA/national CSIRT reporting channel identified and configured',
			'inc_2' => '24-hour early warning process for actively exploited vulnerabilities documented',
			'inc_3' => '72-hour notification process documented and tested',
			'inc_4' => 'Final report process defined: 14 days after a fix is available (exploited vulnerabilities), one month after the notification (severe incidents)',
		),
	),
	'documentation' => array(
		'title' => 'Documentation & Conformity',
		'icon'  => '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>',
		'color' => 'purple',
		'ref'   => 'CRA Articles 13 & 22',
		'items' => array(
			'doc_1' => 'Technical security documentation prepared (architecture, threat model, security properties)',
			'doc_2' => 'User security guidance published (secure installation, configuration, and operation)',
			'doc_3' => 'EU Declaration of Conformity (DoC) prepared or actively in progress',
			'doc_4' => 'Conformity assessment completed (or self-assessment documented for Class I products)',
			'doc_5' => 'CE marking process understood and implementation timeline established',
		),
	),
	'lifecycle'     => array(
		'title' => 'Support & Lifecycle',
		'icon'  => '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>',
		'color' => 'green',
		'ref'   => 'CRA Article 10(2)',
		'items' => array(
			'life_1' => 'Security update support period defined and publicly documented (minimum 5 years or expected product lifetime)',
			'life_2' => 'End-of-life policy and product discontinuation timeline publicly communicated',
			'life_3' => 'Ongoing security monitoring and incident response process established and maintained',
		),
	),
);

$total_items     = 26;
$total_completed = count( $checklist_state );
$pct_complete    = $total_items > 0 ? round( $total_completed / $total_items * 100 ) : 0;

if ( $pct_complete >= 80 ) {
	$pct_color = '#16a34a';
} elseif ( $pct_complete >= 50 ) {
	$pct_color = '#d97706';
} else {
	$pct_color = '#2563eb';
}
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
					CRA Compliance Checklist
					<span class="erdo-craguard-version">26 items</span>
				</h1>
				<div class="erdo-craguard-header__brand-sub">EU Cyber Resilience Act — Self-Assessment</div>
			</div>
		</div>
		<div class="erdo-craguard-header__actions">
			<?php if ( $total_completed > 0 ) : ?>
			<span class="erdo-craguard-header__meta">
				<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
				<?php echo esc_html( $total_completed ); ?> of <?php echo esc_html( $total_items ); ?> completed
			</span>
			<?php endif; ?>
		</div>
	</div>

	<!-- ── Progress card ────────────────────────────────────────── -->
	<div class="erdo-craguard-cl-progress" role="region" aria-label="Checklist progress">
		<div class="erdo-craguard-cl-progress__text">
			<span class="erdo-craguard-cl-progress__label">Completed</span>
			<span class="erdo-craguard-cl-progress__count" aria-live="polite"><?php echo esc_html( $total_completed ); ?> / <?php echo esc_html( $total_items ); ?></span>
		</div>
		<div class="erdo-craguard-cl-bar" style="flex:1;">
			<div class="erdo-craguard-cl-bar__track" role="progressbar" aria-valuenow="<?php echo esc_attr( $pct_complete ); ?>" aria-valuemin="0" aria-valuemax="100" aria-label="<?php echo esc_attr( $pct_complete ); ?>% complete">
				<div class="erdo-craguard-cl-bar__fill" style="width:<?php echo esc_attr( $pct_complete ); ?>%; background: linear-gradient(90deg, #2563eb 0%, <?php echo esc_attr( $pct_color ); ?> 100%);"></div>
			</div>
			<div class="erdo-craguard-cl-bar__meta">
				<span class="erdo-craguard-cl-bar__pct" style="color:<?php echo esc_attr( $pct_color ); ?>;"><?php echo esc_html( $pct_complete ); ?>%</span>
				<span class="erdo-craguard-cl-bar__hint">
					<?php if ( 100 === $pct_complete ) : ?>
					All requirements addressed
					<?php elseif ( $pct_complete >= 80 ) : ?>
					Nearly there — <?php echo esc_html( $total_items - $total_completed ); ?> items left
					<?php else : ?>
						<?php echo esc_html( $total_items - $total_completed ); ?> items remaining
					<?php endif; ?>
				</span>
			</div>
		</div>
	</div>

	<!-- ── Category sections ────────────────────────────────────── -->
	<?php
	foreach ( $categories as $cat_key => $category ) :
		$cat_ids       = array_keys( $category['items'] );
		$cat_completed = count( array_intersect( $cat_ids, array_keys( $checklist_state ) ) );
		$cat_total     = count( $category['items'] );
		?>
	<div class="erdo-craguard-cl-section" id="erdo-cl-section-<?php echo esc_attr( $cat_key ); ?>">
		<div class="erdo-craguard-cl-section__header">
			<div class="erdo-craguard-cl-section__header-left">
				<span class="erdo-craguard-cl-section__icon erdo-craguard-cl-section__icon--<?php echo esc_attr( $category['color'] ); ?>" aria-hidden="true">
					<?php echo $category['icon']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG is hardcoded above ?>
				</span>
				<span class="erdo-craguard-cl-section__title"><?php echo esc_html( $category['title'] ); ?></span>
				<span class="erdo-craguard-cl-section__ref"><?php echo esc_html( $category['ref'] ); ?></span>
			</div>
			<span class="erdo-craguard-cl-section__tally">
				<?php echo esc_html( $cat_completed ); ?> / <?php echo esc_html( $cat_total ); ?>
			</span>
		</div>
		<div class="erdo-craguard-cl-section__items">
			<?php
			foreach ( $category['items'] as $item_id => $item_label ) :
				$is_checked = isset( $checklist_state[ $item_id ] );
				?>
			<label class="erdo-craguard-cl-item<?php echo $is_checked ? ' is-checked' : ''; ?>" for="erdo-cl-<?php echo esc_attr( $item_id ); ?>">
				<input
					type="checkbox"
					id="erdo-cl-<?php echo esc_attr( $item_id ); ?>"
					class="erdo-craguard-cl-item__checkbox"
					value="<?php echo esc_attr( $item_id ); ?>"
					<?php checked( $is_checked ); ?>
					aria-label="<?php echo esc_attr( $item_label ); ?>"
				>
				<span class="erdo-craguard-cl-item__label"><?php echo esc_html( $item_label ); ?></span>
			</label>
			<?php endforeach; ?>
		</div>
	</div>
	<?php endforeach; ?>

</div><!-- .erdo-craguard-wrap -->
