<?php
/**
 * Documents screen: report, templates and AI drafts.
 *
 * @package Erdo_CRAGuard
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template partial included inside a class method; variables are in local scope, not global scope.

$profile = Erdo_CRAGuard_Site_Profile::current();
$has_run = null !== Erdo_CRAGuard_Scan_Engine::get_last_run();

$templates = array(
	'sbom'                   => array(
		__( 'Software bill of materials (SBOM)', 'erdo-cra-compliance' ),
		__( 'A CycloneDX file listing WordPress, your active plugins and your theme with their versions and known vulnerabilities.', 'erdo-cra-compliance' ),
		'sbom.cdx.json',
		true,
	),
	'security_txt'           => array(
		__( 'security.txt', 'erdo-cra-compliance' ),
		__( 'Tells security researchers how to reach you. This plugin already serves it at /.well-known/security.txt with your admin e-mail address.', 'erdo-cra-compliance' ),
		'security.txt',
		true,
	),
	'vdp'                    => array(
		__( 'Vulnerability disclosure policy', 'erdo-cra-compliance' ),
		__( 'How people can report a security problem and what you do with the report. Software makers need one under the CRA.', 'erdo-cra-compliance' ),
		'vulnerability-disclosure-policy.txt',
		true,
	),
	'conformity_declaration' => array(
		__( 'EU declaration of conformity (CRA)', 'erdo-cra-compliance' ),
		__( 'A template with the contents CRA Annex V requires, for software you place on the market. Websites don\'t need one.', 'erdo-cra-compliance' ),
		'eu-declaration-of-conformity.txt',
		$profile->has_framework( 'cra' ),
	),
);

$drafts  = array(
	'privacy_services'        => array( __( 'Privacy policy: services we use', 'erdo-cra-compliance' ), $profile->has_framework( 'gdpr' ) ),
	'accessibility_statement' => array( __( 'Accessibility statement', 'erdo-cra-compliance' ), $profile->has_framework( 'eaa' ) ),
	'ai_transparency'         => array( __( 'AI transparency notice', 'erdo-cra-compliance' ), $profile->has_framework( 'ai_act' ) ),
	'vdp'                     => array( __( 'Vulnerability disclosure policy', 'erdo-cra-compliance' ), $profile->has_framework( 'cra' ) ),
);
$drafts  = array_filter(
	$drafts,
	function ( $draft ) {
		return $draft[1];
	}
);
$summary = Erdo_CRAGuard_Ai_Service::get_summary();
?>
<div class="wrap erdo-craguard">
	<?php Erdo_CRAGuard_Admin_View::header( __( 'Documents', 'erdo-cra-compliance' ), __( 'A report to share, and templates to start from.', 'erdo-cra-compliance' ) ); ?>

	<?php if ( current_user_can( 'erdo_craguard_export_reports' ) ) : ?>
		<section class="erdo-craguard-panel" aria-labelledby="erdo-craguard-report">
			<h2 id="erdo-craguard-report"><?php esc_html_e( 'Compliance report', 'erdo-cra-compliance' ); ?></h2>
			<p><?php esc_html_e( 'A PDF with your scores, every open finding and how to fix it. Your name, logo and colour come from the settings.', 'erdo-cra-compliance' ); ?></p>
			<div class="erdo-craguard-row">
				<?php if ( $has_run ) : ?>
					<a class="button button-primary" href="<?php echo esc_url( Erdo_CRAGuard_Admin_Actions::report_url() ); ?>"><?php esc_html_e( 'Download PDF report', 'erdo-cra-compliance' ); ?></a>
					<?php
					if ( Erdo_CRAGuard_Admin_View::ai_ready() ) {
						Erdo_CRAGuard_Admin_View::ai_button( __( 'Write an executive summary with AI', 'erdo-cra-compliance' ), 'summary' );
					}
					?>
				<?php else : ?>
					<p><a href="<?php echo esc_url( Erdo_CRAGuard_Admin_View::url() ); ?>"><?php esc_html_e( 'Run a scan first', 'erdo-cra-compliance' ); ?></a></p>
				<?php endif; ?>
			</div>
			<?php if ( $summary && ! empty( $summary['generated_at'] ) ) : ?>
				<p class="description">
					<?php
					$text = $summary['is_current']
						/* translators: %s: date and time */
						? __( 'The report includes the AI summary written on %s.', 'erdo-cra-compliance' )
						/* translators: %s: date and time */
						: __( 'The AI summary written on %s is left out of the report because the results have changed since.', 'erdo-cra-compliance' );
					echo esc_html( sprintf( $text, Erdo_CRAGuard_Admin_View::datetime( (int) $summary['generated_at'] ) ) );
					?>
				</p>
			<?php endif; ?>
		</section>
	<?php endif; ?>

	<?php if ( current_user_can( 'erdo_craguard_view_technical' ) ) : ?>
		<section class="erdo-craguard-panel" aria-labelledby="erdo-craguard-templates">
			<h2 id="erdo-craguard-templates"><?php esc_html_e( 'Templates', 'erdo-cra-compliance' ); ?></h2>
			<p><?php esc_html_e( 'Filled in with what this site knows. Check and complete them before you publish or sign anything.', 'erdo-cra-compliance' ); ?></p>
			<ul class="erdo-craguard-docs">
				<?php foreach ( $templates as $doc => $template ) : ?>
					<?php
					if ( ! $template[3] ) {
						continue;
					}
					?>
					<li>
						<h3><?php echo esc_html( $template[0] ); ?></h3>
						<p><?php echo esc_html( $template[1] ); ?></p>
						<button type="button" class="button" data-erdo-craguard-doc="<?php echo esc_attr( $doc ); ?>" data-filename="<?php echo esc_attr( $template[2] ); ?>" aria-expanded="false" aria-controls="erdo-craguard-doc-<?php echo esc_attr( $doc ); ?>">
							<?php esc_html_e( 'Create', 'erdo-cra-compliance' ); ?>
							<span class="screen-reader-text"><?php echo esc_html( $template[0] ); ?></span>
						</button>
						<div id="erdo-craguard-doc-<?php echo esc_attr( $doc ); ?>" hidden>
							<label class="screen-reader-text" for="erdo-craguard-text-<?php echo esc_attr( $doc ); ?>"><?php echo esc_html( $template[0] ); ?></label>
							<textarea id="erdo-craguard-text-<?php echo esc_attr( $doc ); ?>" class="large-text code" rows="14"></textarea>
							<p class="erdo-craguard-row">
								<button type="button" class="button" data-erdo-craguard-copy="erdo-craguard-text-<?php echo esc_attr( $doc ); ?>"><?php esc_html_e( 'Copy', 'erdo-cra-compliance' ); ?></button>
								<button type="button" class="button" data-erdo-craguard-save="erdo-craguard-text-<?php echo esc_attr( $doc ); ?>" data-filename="<?php echo esc_attr( $template[2] ); ?>"><?php esc_html_e( 'Download', 'erdo-cra-compliance' ); ?></button>
							</p>
						</div>
					</li>
				<?php endforeach; ?>
			</ul>
		</section>
	<?php endif; ?>

	<?php if ( current_user_can( 'manage_options' ) && $drafts ) : ?>
		<section class="erdo-craguard-panel" aria-labelledby="erdo-craguard-drafts">
			<h2 id="erdo-craguard-drafts"><?php esc_html_e( 'AI drafts', 'erdo-cra-compliance' ); ?></h2>
			<?php if ( Erdo_CRAGuard_Admin_View::ai_ready() ) : ?>
				<p><?php esc_html_e( 'Written from your scan results with your own AI provider. You see exactly what is sent before it leaves your site.', 'erdo-cra-compliance' ); ?></p>
				<div class="erdo-craguard-row">
					<?php
					foreach ( $drafts as $draft_type => $draft ) {
						Erdo_CRAGuard_Admin_View::ai_button( $draft[0], 'draft', array( 'type' => $draft_type ) );
					}
					?>
				</div>
			<?php else : ?>
				<p>
					<?php esc_html_e( 'Off. With your own AI provider account, this plugin can draft the texts your site is missing.', 'erdo-cra-compliance' ); ?>
					<a href="<?php echo esc_url( Erdo_CRAGuard_Admin_View::url( 'settings' ) ); ?>"><?php esc_html_e( 'Open the AI settings', 'erdo-cra-compliance' ); ?></a>
				</p>
			<?php endif; ?>
		</section>
	<?php endif; ?>

	<?php
	Erdo_CRAGuard_Admin_View::disclaimer();
	Erdo_CRAGuard_Admin_View::dialogs();
	?>
</div>
