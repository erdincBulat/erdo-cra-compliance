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
<div class="wrap erdo-craguard">
	<?php Erdo_CRAGuard_Admin_View::header( __( 'Settings', 'erdo-cra-compliance' ) ); ?>
	<?php settings_errors(); ?>

	<form method="post" action="options.php">
		<?php
		settings_fields( Erdo_CRAGuard_Admin_Settings::OPTION_GROUP );
		do_settings_sections( Erdo_CRAGuard_Admin_Settings::PAGE_SLUG );
		submit_button();
		?>
	</form>

	<?php Erdo_CRAGuard_Admin_View::disclaimer(); ?>
</div>
