<?php
/**
 * Admin view: Developer Tools — VDP, SBOM, security.txt, Conformity Declaration.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template partial included inside render method; variables are local to that function scope.

$site_url = get_site_url();
?>
<div class="wrap erdo-craguard-wrap">

	<div class="erdo-craguard-header">
		<div class="erdo-craguard-header__brand">
			<div class="erdo-craguard-header__brand-icon">
				<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
			</div>
			<div>
				<h1 class="erdo-craguard-header__brand-title">Developer Tools</h1>
				<div class="erdo-craguard-header__brand-sub">EU compliance documents &amp; APIs</div>
			</div>
		</div>
		<div class="erdo-craguard-header__actions">
			<span class="erdo-craguard-version">v<?php echo esc_html( ERDO_CRAGUARD_VERSION ); ?></span>
		</div>
	</div>

	<!-- CRA Deadline Alert -->
	<div class="erdo-craguard-deadline-banner">
		<div class="erdo-craguard-deadline-banner__icon">
			<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
		</div>
		<div class="erdo-craguard-deadline-banner__body">
			<?php
			$erdo_craguard_reporting = Erdo_CRAGuard_Regulatory_Calendar::get( 'cra_reporting' );
			$erdo_craguard_full      = Erdo_CRAGuard_Regulatory_Calendar::get( 'cra_full_application' );
			?>
			<strong>
			<?php
			echo esc_html(
				sprintf(
					/* translators: %s: date */
					__( 'For software manufacturers: CRA vulnerability and incident reporting (Art. 14) applies since %s.', 'erdo-cra-compliance' ),
					Erdo_CRAGuard_Regulatory_Calendar::display_date( $erdo_craguard_reporting )
				)
			);
			?>
			</strong>
			<?php
			echo esc_html(
				sprintf(
					/* translators: %s: date */
					__( 'A coordinated vulnerability disclosure policy, SBOM and CE marking are required for products placed on the market from %s. These duties apply to manufacturers (e.g. plugin or theme vendors), not to ordinary website owners.', 'erdo-cra-compliance' ),
					Erdo_CRAGuard_Regulatory_Calendar::display_date( $erdo_craguard_full )
				)
			);
			?>
		</div>
	</div>

	<!-- REST API info strip -->
	<div class="erdo-craguard-api-strip">
		<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M22 12h-4l-3 9L9 3l-3 9H2"/></svg>
		<span>SBOM REST API:</span>
		<code><?php echo esc_html( $site_url ); ?>/wp-json/erdo-craguard/v1/sbom</code>
		<span class="erdo-craguard-api-strip__note">Requires authentication · Returns CycloneDX 1.5 JSON</span>
	</div>

	<!-- Legal disclaimer notice -->
	<div class="notice notice-warning inline" style="margin: 0 0 16px; padding: 10px 14px; border-left-color: #f0b429;">
		<p style="margin: 0; font-size: 13px;">
			<strong>Legal notice:</strong> Generated documents are templates and starting points only. They do not constitute legal advice and do not guarantee regulatory compliance. Review all outputs with a qualified legal or compliance professional before regulatory use.
		</p>
	</div>

	<!-- Tool cards grid -->
	<div class="erdo-craguard-tools-grid">

		<!-- ── VDP Policy ──────────────────────────────────────────────────────── -->
		<div class="erdo-craguard-tool-card" id="erdo-craguard-tool-vdp">
			<div class="erdo-craguard-tool-card__header">
				<div class="erdo-craguard-tool-card__icon erdo-craguard-tool-card__icon--blue">
					<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><line x1="10" y1="9" x2="8" y2="9"/></svg>
				</div>
				<div class="erdo-craguard-tool-card__meta">
					<h3 class="erdo-craguard-tool-card__title">Vulnerability Disclosure Policy</h3>
					<span class="erdo-craguard-badge erdo-craguard-badge--warning"><?php echo esc_html( sprintf( /* translators: %s: date */ __( 'CRA: required from %s', 'erdo-cra-compliance' ), Erdo_CRAGuard_Regulatory_Calendar::display_date( $erdo_craguard_full ) ) ); ?></span>
				</div>
			</div>
			<p class="erdo-craguard-tool-card__desc">
				Generate a VDP policy template pre-filled with your site name,
				contact email, and response timeline. Review and customise before publishing at
				<code><?php echo esc_html( get_site_url() ); ?>/security-policy</code>.
			</p>
			<div class="erdo-craguard-tool-card__actions">
				<button type="button"
					class="button button-primary erdo-craguard-generate-doc-btn"
					data-doc-type="vdp">
					Generate VDP
				</button>
			</div>
			<div class="erdo-craguard-tool-output" id="erdo-craguard-tool-output-vdp">
				<textarea
					id="erdo-craguard-doc-output-vdp"
					class="erdo-craguard-doc-textarea"
					rows="16"
					readonly
					aria-label="Generated VDP policy document"></textarea>
				<div class="erdo-craguard-tool-output__actions">
					<button type="button"
						class="button erdo-craguard-copy-btn"
						data-target="#erdo-craguard-doc-output-vdp">
						<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
						Copy
					</button>
					<button type="button"
						class="button erdo-craguard-download-btn"
						data-target="#erdo-craguard-doc-output-vdp"
						data-filename="vdp-policy.txt">
						<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
						Download .txt
					</button>
				</div>
			</div>
		</div>

		<!-- ── SBOM ───────────────────────────────────────────────────────────── -->
		<div class="erdo-craguard-tool-card" id="erdo-craguard-tool-sbom">
			<div class="erdo-craguard-tool-card__header">
				<div class="erdo-craguard-tool-card__icon erdo-craguard-tool-card__icon--purple">
					<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"/><line x1="3" y1="9" x2="21" y2="9"/><line x1="9" y1="21" x2="9" y2="9"/></svg>
				</div>
				<div class="erdo-craguard-tool-card__meta">
					<h3 class="erdo-craguard-tool-card__title">Software Bill of Materials</h3>
					<span class="erdo-craguard-badge erdo-craguard-badge--info">CycloneDX 1.5 JSON</span>
				</div>
			</div>
			<p class="erdo-craguard-tool-card__desc">
				Export a machine-readable SBOM listing WordPress core, all active plugins, and
				the active theme. Includes Patchstack vulnerability findings when a scan has run.
				Also available as a REST endpoint for automated pipelines.
			</p>
			<div class="erdo-craguard-tool-card__actions">
				<button type="button"
					class="button button-primary erdo-craguard-generate-doc-btn"
					data-doc-type="sbom">
					Generate SBOM
				</button>
			</div>
			<div class="erdo-craguard-tool-output" id="erdo-craguard-tool-output-sbom">
				<textarea
					id="erdo-craguard-doc-output-sbom"
					class="erdo-craguard-doc-textarea erdo-craguard-doc-textarea--code"
					rows="16"
					readonly
					aria-label="Generated SBOM JSON document"></textarea>
				<div class="erdo-craguard-tool-output__actions">
					<button type="button"
						class="button erdo-craguard-copy-btn"
						data-target="#erdo-craguard-doc-output-sbom">
						<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
						Copy JSON
					</button>
					<button type="button"
						class="button erdo-craguard-download-btn"
						data-target="#erdo-craguard-doc-output-sbom"
						data-filename="sbom.json">
						<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
						Download .json
					</button>
				</div>
			</div>
		</div>

		<!-- ── security.txt ───────────────────────────────────────────────────── -->
		<div class="erdo-craguard-tool-card" id="erdo-craguard-tool-security_txt">
			<div class="erdo-craguard-tool-card__header">
				<div class="erdo-craguard-tool-card__icon erdo-craguard-tool-card__icon--green">
					<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
				</div>
				<div class="erdo-craguard-tool-card__meta">
					<h3 class="erdo-craguard-tool-card__title">security.txt</h3>
					<span class="erdo-craguard-badge erdo-craguard-badge--info">RFC 9116</span>
				</div>
			</div>
			<p class="erdo-craguard-tool-card__desc">
				Generate an RFC 9116-compliant <code>security.txt</code> file. Erdo CRA Compliance
				serves it automatically at
				<a href="<?php echo esc_url( get_site_url() . '/.well-known/security.txt' ); ?>"
					target="_blank" rel="noopener">/.well-known/security.txt</a>
				— no manual upload needed.
			</p>
			<div class="erdo-craguard-tool-card__actions">
				<button type="button"
					class="button button-primary erdo-craguard-generate-doc-btn"
					data-doc-type="security_txt">
					Generate security.txt
				</button>
				<a href="<?php echo esc_url( get_site_url() . '/.well-known/security.txt' ); ?>"
					target="_blank"
					rel="noopener"
					class="button erdo-craguard-tool-card__preview-link">
					<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
					Preview live
				</a>
			</div>
			<div class="erdo-craguard-tool-output" id="erdo-craguard-tool-output-security_txt">
				<textarea
					id="erdo-craguard-doc-output-security_txt"
					class="erdo-craguard-doc-textarea erdo-craguard-doc-textarea--code"
					rows="14"
					readonly
					aria-label="Generated security.txt content"></textarea>
				<div class="erdo-craguard-tool-output__actions">
					<button type="button"
						class="button erdo-craguard-copy-btn"
						data-target="#erdo-craguard-doc-output-security_txt">
						<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
						Copy
					</button>
					<button type="button"
						class="button erdo-craguard-download-btn"
						data-target="#erdo-craguard-doc-output-security_txt"
						data-filename="security.txt">
						<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
						Download
					</button>
				</div>
			</div>
		</div>

		<!-- ── Conformity Declaration ─────────────────────────────────────────── -->
		<div class="erdo-craguard-tool-card" id="erdo-craguard-tool-conformity_declaration">
			<div class="erdo-craguard-tool-card__header">
				<div class="erdo-craguard-tool-card__icon erdo-craguard-tool-card__icon--amber">
					<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
				</div>
				<div class="erdo-craguard-tool-card__meta">
					<h3 class="erdo-craguard-tool-card__title">EU Declaration of Conformity</h3>
					<span class="erdo-craguard-badge erdo-craguard-badge--warning"><?php echo esc_html( sprintf( /* translators: %s: date */ __( 'CRA: required from %s', 'erdo-cra-compliance' ), Erdo_CRAGuard_Regulatory_Calendar::display_date( $erdo_craguard_full ) ) ); ?></span>
				</div>
			</div>
			<p class="erdo-craguard-tool-card__desc">
				A ready-to-complete CE marking declaration template covering CRA, GDPR, and NIS2.
				Review with qualified legal counsel before signing and filing.
			</p>
			<div class="erdo-craguard-tool-card__actions">
				<button type="button"
					class="button button-primary erdo-craguard-generate-doc-btn"
					data-doc-type="conformity_declaration">
					Generate Declaration
				</button>
			</div>
			<div class="erdo-craguard-tool-output" id="erdo-craguard-tool-output-conformity_declaration">
				<textarea
					id="erdo-craguard-doc-output-conformity_declaration"
					class="erdo-craguard-doc-textarea"
					rows="16"
					readonly
					aria-label="Generated EU Declaration of Conformity template"></textarea>
				<div class="erdo-craguard-tool-output__actions">
					<button type="button"
						class="button erdo-craguard-copy-btn"
						data-target="#erdo-craguard-doc-output-conformity_declaration">
						<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
						Copy
					</button>
					<button type="button"
						class="button erdo-craguard-download-btn"
						data-target="#erdo-craguard-doc-output-conformity_declaration"
						data-filename="eu-declaration-of-conformity.txt">
						<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
						Download .txt
					</button>
				</div>
			</div>
		</div>

	</div><!-- .erdo-craguard-tools-grid -->

</div><!-- .erdo-craguard-wrap -->
