<?php
/**
 * Admin view: Plugin settings page.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap erdo-craguard-wrap">

	<div class="erdo-craguard-header">
		<div class="erdo-craguard-header__title">
			<h1>Settings</h1>
		</div>
	</div>

	<form method="post" action="options.php" class="erdo-craguard-settings-form">
		<?php
		settings_fields( Erdo_CRAGuard_Admin_Settings::OPTION_GROUP );
		do_settings_sections( Erdo_CRAGuard_Admin_Settings::PAGE_SLUG );
		submit_button( 'Save Settings' );
		?>
	</form>

	<p style="margin-top: 20px; color: #646970; font-size: 12px;">
		This plugin provides compliance assistance tools only. It does not constitute legal advice and does not guarantee regulatory compliance. Consult a qualified legal professional for your specific situation.
	</p>

</div><!-- .erdo-craguard-wrap -->
