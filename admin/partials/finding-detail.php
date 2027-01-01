<?php
/**
 * Detail of one finding, kept in a <template> and shown in the drawer.
 *
 * @package Erdo_CRAGuard
 *
 * @var array $finding Finding row from Erdo_CRAGuard_Findings_Store::query().
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template partial included inside a class method; variables are in local scope, not global scope.

$check         = Erdo_CRAGuard_Check_Registry::get( $finding['check_id'] );
$advisory_url  = isset( $finding['evidence']['advisory']['url'] ) ? (string) $finding['evidence']['advisory']['url'] : '';
$checked_pages = isset( $finding['evidence']['pages'] ) && is_array( $finding['evidence']['pages'] ) ? $finding['evidence']['pages'] : array();
$accounts      = current_user_can( 'erdo_craguard_view_technical' ) && isset( $finding['evidence']['accounts'] ) ? array_filter( (array) $finding['evidence']['accounts'], 'is_string' ) : array();
$is_open       = 'open' === $finding['status'];
$is_dismissed  = 'dismissed' === $finding['status'];
?>
<template id="erdo-craguard-finding-<?php echo esc_attr( $finding['id'] ); ?>">
	<?php Erdo_CRAGuard_Admin_View::severity( $finding['severity'] ); ?>
	<h2 id="erdo-craguard-drawer-title"><?php echo esc_html( $finding['title'] ); ?></h2>

	<h3><?php esc_html_e( 'What was found', 'erdo-cra-compliance' ); ?></h3>
	<p><?php echo esc_html( '' !== (string) $finding['details'] ? $finding['details'] : $finding['title'] ); ?></p>
	<?php if ( $accounts ) : ?>
		<p>
			<?php
			/* translators: %s: login names */
			echo esc_html( sprintf( __( 'Accounts: %s', 'erdo-cra-compliance' ), implode( ', ', $accounts ) ) );
			?>
		</p>
	<?php endif; ?>
	<?php if ( $checked_pages ) : ?>
		<details>
			<summary><?php esc_html_e( 'Checked pages', 'erdo-cra-compliance' ); ?></summary>
			<ul>
				<?php foreach ( $checked_pages as $page_url ) : ?>
					<?php if ( is_string( $page_url ) ) : ?>
						<li><a href="<?php echo esc_url( $page_url ); ?>"><?php echo esc_html( $page_url ); ?></a></li>
					<?php endif; ?>
				<?php endforeach; ?>
			</ul>
		</details>
	<?php endif; ?>
	<?php if ( '' !== $advisory_url ) : ?>
		<p><a href="<?php echo esc_url( $advisory_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Read the security advisory (opens in a new tab)', 'erdo-cra-compliance' ); ?></a></p>
	<?php endif; ?>

	<?php if ( $check ) : ?>
		<h3><?php esc_html_e( 'How to fix it', 'erdo-cra-compliance' ); ?></h3>
		<p><?php echo esc_html( $check->get_fix() ); ?></p>
		<h3><?php esc_html_e( 'Why it matters', 'erdo-cra-compliance' ); ?></h3>
		<p><?php echo esc_html( $check->get_description() ); ?></p>
		<?php if ( '' !== $check->get_reference() ) : ?>
			<p class="description"><?php echo esc_html( $check->get_reference() ); ?></p>
		<?php endif; ?>
	<?php endif; ?>

	<?php if ( $is_open && Erdo_CRAGuard_Admin_View::ai_ready() ) : ?>
		<p><?php Erdo_CRAGuard_Admin_View::ai_button( __( 'Explain this with AI', 'erdo-cra-compliance' ), 'explain', array( 'finding_id' => (int) $finding['id'] ) ); ?></p>
	<?php endif; ?>

	<?php if ( $is_dismissed ) : ?>
		<h3><?php esc_html_e( 'Dismissed', 'erdo-cra-compliance' ); ?></h3>
		<p><?php echo esc_html( '' !== (string) $finding['dismissed_reason'] ? $finding['dismissed_reason'] : __( 'No reason given.', 'erdo-cra-compliance' ) ); ?></p>
	<?php endif; ?>

	<?php if ( current_user_can( 'erdo_craguard_manage_settings' ) && ( $is_open || $is_dismissed ) ) : ?>
		<form class="erdo-craguard-dismiss" data-erdo-craguard-status="<?php echo $is_open ? 'dismissed' : 'open'; ?>" data-ids="<?php echo esc_attr( $finding['id'] ); ?>">
			<?php if ( $is_open ) : ?>
				<label for="erdo-craguard-reason"><?php esc_html_e( 'Not relevant, or solved another way? Say why, so your records show it.', 'erdo-cra-compliance' ); ?></label>
				<textarea id="erdo-craguard-reason" name="reason" rows="2" required></textarea>
				<button type="submit" class="button"><?php esc_html_e( 'Dismiss finding', 'erdo-cra-compliance' ); ?></button>
			<?php else : ?>
				<button type="submit" class="button"><?php esc_html_e( 'Reopen finding', 'erdo-cra-compliance' ); ?></button>
			<?php endif; ?>
		</form>
	<?php endif; ?>
</template>
