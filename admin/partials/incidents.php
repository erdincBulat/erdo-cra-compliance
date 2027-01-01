<?php
/**
 * Incidents screen: reportable incidents and their legal deadlines.
 *
 * @package Erdo_CRAGuard
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template partial included inside a class method; variables are in local scope, not global scope.

$profile    = Erdo_CRAGuard_Site_Profile::current();
$kinds      = Erdo_CRAGuard_Incidents::kinds_for( $profile );
$all_kinds  = Erdo_CRAGuard_Incidents::kind_labels();
$incidents  = Erdo_CRAGuard_Incidents::get_all();
$can_manage = current_user_can( 'erdo_craguard_manage_settings' );
$states     = array(
	'done'    => __( 'Submitted', 'erdo-cra-compliance' ),
	'overdue' => __( 'Overdue', 'erdo-cra-compliance' ),
	'due'     => __( 'Due', 'erdo-cra-compliance' ),
	'waiting' => __( 'Waiting', 'erdo-cra-compliance' ),
);

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only flag after redirect.
$saved = isset( $_GET['saved'] ) ? sanitize_key( wp_unslash( $_GET['saved'] ) ) : '';

/**
 * Hidden fields of a one-button incident form.
 *
 * @param string $id    Incident id.
 * @param string $todo  What to do.
 * @param string $stage Stage.
 */
$fields   = function ( $id, $todo, $stage = '' ) {
	printf(
		'<input type="hidden" name="action" value="%s"><input type="hidden" name="incident" value="%s"><input type="hidden" name="todo" value="%s"><input type="hidden" name="stage" value="%s">',
		esc_attr( Erdo_CRAGuard_Admin_Actions::INCIDENT ),
		esc_attr( $id ),
		esc_attr( $todo ),
		esc_attr( $stage )
	);
	wp_nonce_field( Erdo_CRAGuard_Admin_Actions::INCIDENT, '_wpnonce', false );
};
$post_url = admin_url( 'admin-post.php' );
?>
<div class="wrap erdo-craguard">
	<?php Erdo_CRAGuard_Admin_View::header( __( 'Incidents', 'erdo-cra-compliance' ), __( 'Keep track of incidents you must report to the authorities, and when each report is due.', 'erdo-cra-compliance' ) ); ?>

	<?php if ( '1' === $saved ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Saved.', 'erdo-cra-compliance' ); ?></p></div>
	<?php elseif ( '0' === $saved ) : ?>
		<div class="notice notice-error"><p><?php esc_html_e( 'Not saved. Enter a short description and a time that is not in the future.', 'erdo-cra-compliance' ); ?></p></div>
	<?php endif; ?>

	<?php foreach ( $incidents as $incident_id => $incident ) : ?>
		<section class="erdo-craguard-panel">
			<h2><?php echo esc_html( $incident['title'] ); ?></h2>
			<p class="description">
				<?php
				/* translators: 1: kind of incident, 2: date and time */
				echo esc_html( sprintf( __( '%1$s. Aware since %2$s.', 'erdo-cra-compliance' ), isset( $all_kinds[ $incident['kind'] ] ) ? $all_kinds[ $incident['kind'] ] : $incident['kind'], Erdo_CRAGuard_Admin_View::datetime( $incident['aware_at'] ) ) );
				?>
			</p>
			<ol class="erdo-craguard-stages">
				<?php foreach ( Erdo_CRAGuard_Incidents::stages( $incident ) as $stage_id => $stage ) : ?>
					<li class="is-<?php echo esc_attr( $stage['state'] ); ?>">
						<strong><?php echo esc_html( $stage['label'] ); ?></strong>
						<span class="erdo-craguard-stages__state"><?php echo esc_html( $states[ $stage['state'] ] ); ?></span>
						<span>
							<?php
							if ( $stage['done_at'] ) {
								echo esc_html( Erdo_CRAGuard_Admin_View::datetime( $stage['done_at'] ) );
							} elseif ( $stage['due'] ) {
								$left = human_time_diff( time(), $stage['due'] );
								echo esc_html( Erdo_CRAGuard_Admin_View::datetime( $stage['due'] ) ) . '<br>';
								if ( 'overdue' === $stage['state'] ) {
									/* translators: %s: time difference */
									echo esc_html( sprintf( __( '%s late', 'erdo-cra-compliance' ), $left ) );
								} else {
									/* translators: %s: time difference */
									echo esc_html( sprintf( __( '%s left', 'erdo-cra-compliance' ), $left ) );
								}
							} else {
								echo esc_html( $stage['hint'] );
							}
							?>
						</span>
						<?php if ( $can_manage ) : ?>
							<form method="post" action="<?php echo esc_url( $post_url ); ?>">
								<?php $fields( $incident_id, $stage['done_at'] ? 'undo' : 'done', $stage_id ); ?>
								<button type="submit" class="button button-small">
									<?php echo $stage['done_at'] ? esc_html__( 'Undo', 'erdo-cra-compliance' ) : esc_html__( 'Mark as submitted', 'erdo-cra-compliance' ); ?>
									<span class="screen-reader-text"><?php echo esc_html( $stage['label'] ); ?></span>
								</button>
							</form>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ol>
			<?php if ( $can_manage ) : ?>
				<div class="erdo-craguard-row">
					<?php if ( 'cra_vulnerability' === $incident['kind'] && empty( $incident['fix_at'] ) ) : ?>
						<form method="post" action="<?php echo esc_url( $post_url ); ?>">
							<?php $fields( $incident_id, 'done', 'fix' ); ?>
							<button type="submit" class="button"><?php esc_html_e( 'A fix is available now', 'erdo-cra-compliance' ); ?></button>
						</form>
					<?php endif; ?>
					<?php
					if ( Erdo_CRAGuard_Admin_View::ai_ready() && 'nis2_incident' !== $incident['kind'] ) {
						Erdo_CRAGuard_Admin_View::ai_button(
							__( 'Draft the early warning with AI', 'erdo-cra-compliance' ),
							'draft',
							array(
								'type'        => 'incident_early_warning',
								'kind'        => 'cra_incident' === $incident['kind'] ? 'incident' : 'vulnerability',
								'description' => $incident['title'],
							)
						);
					}
					?>
					<form method="post" action="<?php echo esc_url( $post_url ); ?>" data-erdo-craguard-confirm="<?php esc_attr_e( 'Delete this incident and its history? This cannot be undone.', 'erdo-cra-compliance' ); ?>">
						<?php $fields( $incident_id, 'delete' ); ?>
						<button type="submit" class="button-link button-link-delete"><?php esc_html_e( 'Delete', 'erdo-cra-compliance' ); ?></button>
					</form>
				</div>
			<?php endif; ?>
		</section>
	<?php endforeach; ?>

	<?php if ( empty( $kinds ) ) : ?>
		<section class="erdo-craguard-panel erdo-craguard-empty">
			<p><?php esc_html_e( 'According to your setup answers, neither the CRA nor NIS2 applies to you, so there is nothing to track here. A personal data breach is different: under GDPR Art. 33 you report it to your data protection authority within 72 hours.', 'erdo-cra-compliance' ); ?></p>
		</section>
	<?php elseif ( $can_manage ) : ?>
		<section class="erdo-craguard-panel" aria-labelledby="erdo-craguard-new">
			<h2 id="erdo-craguard-new"><?php esc_html_e( 'Record an incident', 'erdo-cra-compliance' ); ?></h2>
			<form method="post" action="<?php echo esc_url( $post_url ); ?>" class="erdo-craguard-form">
				<?php $fields( '', 'add' ); ?>
				<p>
					<label for="erdo-craguard-i-title"><?php esc_html_e( 'What happened, in one line', 'erdo-cra-compliance' ); ?></label>
					<input type="text" id="erdo-craguard-i-title" name="title" class="regular-text" maxlength="200" required>
				</p>
				<p>
					<label for="erdo-craguard-i-kind"><?php esc_html_e( 'Kind', 'erdo-cra-compliance' ); ?></label>
					<select id="erdo-craguard-i-kind" name="kind">
						<?php foreach ( $kinds as $value => $label ) : ?>
							<option value="<?php echo esc_attr( $value ); ?>"><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</p>
				<p>
					<label for="erdo-craguard-i-aware"><?php esc_html_e( 'When did you become aware of it?', 'erdo-cra-compliance' ); ?></label>
					<input type="datetime-local" id="erdo-craguard-i-aware" name="aware_at" value="<?php echo esc_attr( wp_date( 'Y-m-d\TH:i' ) ); ?>" required>
					<span class="description"><?php esc_html_e( 'The deadlines count from this moment.', 'erdo-cra-compliance' ); ?></span>
				</p>
				<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Start tracking', 'erdo-cra-compliance' ); ?></button></p>
			</form>
			<p class="description">
				<?php esc_html_e( 'This only tracks deadlines. You submit CRA reports through ENISA\'s Single Reporting Platform and NIS2 reports to your national CSIRT or authority.', 'erdo-cra-compliance' ); ?>
			</p>
		</section>
	<?php endif; ?>

	<?php
	Erdo_CRAGuard_Admin_View::disclaimer();
	Erdo_CRAGuard_Admin_View::dialogs();
	?>
</div>
