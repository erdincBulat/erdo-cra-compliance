<?php
/**
 * Findings screen: filterable list, and every check with its outcome.
 *
 * @package Erdo_CRAGuard
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template partial included inside a class method; variables are in local scope, not global scope.

$filters    = Erdo_CRAGuard_Admin_Actions::findings_filters();
$profile    = Erdo_CRAGuard_Site_Profile::current();
$labels     = Erdo_CRAGuard_Check_Registry::get_frameworks();
$applicable = array_intersect_key( $labels, array_flip( $profile->get_frameworks() ) );
$severities = Erdo_CRAGuard_Admin_View::severity_labels();
$statuses   = array(
	'open'      => __( 'Open', 'erdo-cra-compliance' ),
	'dismissed' => __( 'Dismissed', 'erdo-cra-compliance' ),
	'resolved'  => __( 'Resolved', 'erdo-cra-compliance' ),
);
$can_manage = current_user_can( 'erdo_craguard_manage_settings' );

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view switch.
$view = isset( $_GET['view'] ) && 'checks' === $_GET['view'] ? 'checks' : 'list';
?>
<div class="wrap erdo-craguard">
	<?php Erdo_CRAGuard_Admin_View::header( __( 'Findings', 'erdo-cra-compliance' ), __( 'Everything the scan found, with the reason and the fix.', 'erdo-cra-compliance' ), 'scan' ); ?>

	<nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e( 'Views', 'erdo-cra-compliance' ); ?>">
		<a class="nav-tab <?php echo 'list' === $view ? 'nav-tab-active' : ''; ?>" <?php echo 'list' === $view ? 'aria-current="page"' : ''; ?> href="<?php echo esc_url( Erdo_CRAGuard_Admin_View::url( 'findings' ) ); ?>"><?php esc_html_e( 'Findings', 'erdo-cra-compliance' ); ?></a>
		<a class="nav-tab <?php echo 'checks' === $view ? 'nav-tab-active' : ''; ?>" <?php echo 'checks' === $view ? 'aria-current="page"' : ''; ?> href="<?php echo esc_url( Erdo_CRAGuard_Admin_View::url( 'findings', array( 'view' => 'checks' ) ) ); ?>"><?php esc_html_e( 'All checks and score', 'erdo-cra-compliance' ); ?></a>
	</nav>

	<?php if ( 'checks' === $view ) : ?>
		<?php
		$scores        = Erdo_CRAGuard_Scorer::calculate();
		$check_results = ( new Erdo_CRAGuard_Findings_Store() )->get_check_statuses();
		$result_labels = array(
			'pass'           => __( 'Passed', 'erdo-cra-compliance' ),
			'fail'           => __( 'Findings', 'erdo-cra-compliance' ),
			'not_checked'    => __( 'Could not be checked', 'erdo-cra-compliance' ),
			'not_applicable' => __( 'Not applicable', 'erdo-cra-compliance' ),
			'not_run'        => __( 'Not run yet', 'erdo-cra-compliance' ),
		);
		?>
		<p><?php echo esc_html( Erdo_CRAGuard_Scorer::explain() ); ?></p>
		<?php foreach ( $scores['frameworks'] as $fw => $row ) : ?>
			<section class="erdo-craguard-panel">
				<h2>
					<?php echo esc_html( $row['label'] ); ?>
					<?php if ( null !== $row['score'] ) : ?>
						<span class="erdo-craguard-score-inline">
							<?php
							/* translators: %d: score */
							echo esc_html( sprintf( __( '%d of 100', 'erdo-cra-compliance' ), $row['score'] ) );
							?>
						</span>
					<?php endif; ?>
				</h2>
				<div class="erdo-craguard-scroll" tabindex="0" role="region" aria-label="<?php echo esc_attr( $row['label'] ); ?>">
				<table class="widefat striped">
					<thead><tr>
						<th scope="col"><?php esc_html_e( 'Check', 'erdo-cra-compliance' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Result', 'erdo-cra-compliance' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Points off', 'erdo-cra-compliance' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Legal basis', 'erdo-cra-compliance' ); ?></th>
					</tr></thead>
					<tbody>
					<?php foreach ( Erdo_CRAGuard_Check_Registry::get_checks() as $check_id => $check ) : ?>
						<?php
						if ( $fw !== $check->get_framework() ) {
							continue;
						}
						$result = ! $check->applies( $profile ) ? 'not_applicable' : ( isset( $check_results[ $check_id ]['status'] ) ? $check_results[ $check_id ]['status'] : 'not_run' );
						$note   = isset( $check_results[ $check_id ]['note'] ) && 'not_applicable' !== $result ? (string) $check_results[ $check_id ]['note'] : '';
						$points = 0;
						foreach ( $row['deductions'] as $deduction ) {
							$points += $check_id === $deduction['check_id'] ? $deduction['points'] : 0;
						}
						?>
						<tr>
							<td><strong><?php echo esc_html( $check->get_title() ); ?></strong><?php echo '' !== $note ? '<br><span class="description">' . esc_html( $note ) . '</span>' : ''; ?></td>
							<td><span class="erdo-craguard-result erdo-craguard-result--<?php echo esc_attr( $result ); ?>"><?php echo esc_html( isset( $result_labels[ $result ] ) ? $result_labels[ $result ] : $result ); ?></span></td>
							<td><?php echo esc_html( $points ? number_format_i18n( $points ) : '–' ); ?></td>
							<td><?php echo esc_html( $check->get_reference() ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				</div>
			</section>
		<?php endforeach; ?>
	<?php else : ?>
		<?php $rows = Erdo_CRAGuard_Admin_Actions::filtered_findings( $filters ); ?>
		<form method="get" class="erdo-craguard-filters">
			<input type="hidden" name="page" value="erdo-craguard-findings">
			<p>
				<label for="erdo-craguard-f-framework"><?php esc_html_e( 'Rules', 'erdo-cra-compliance' ); ?></label>
				<select id="erdo-craguard-f-framework" name="framework">
					<option value=""><?php esc_html_e( 'All that apply', 'erdo-cra-compliance' ); ?></option>
					<?php foreach ( $applicable as $value => $label ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $filters['framework'], $value ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>
			<p>
				<label for="erdo-craguard-f-severity"><?php esc_html_e( 'Severity', 'erdo-cra-compliance' ); ?></label>
				<select id="erdo-craguard-f-severity" name="severity">
					<option value=""><?php esc_html_e( 'Any', 'erdo-cra-compliance' ); ?></option>
					<?php foreach ( $severities as $value => $label ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $filters['severity'], $value ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>
			<p>
				<label for="erdo-craguard-f-status"><?php esc_html_e( 'Status', 'erdo-cra-compliance' ); ?></label>
				<select id="erdo-craguard-f-status" name="status">
					<?php foreach ( $statuses as $value => $label ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $filters['status'], $value ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>
			<p>
				<label for="erdo-craguard-f-search"><?php esc_html_e( 'Search', 'erdo-cra-compliance' ); ?></label>
				<input type="search" id="erdo-craguard-f-search" name="s" value="<?php echo esc_attr( $filters['s'] ); ?>">
			</p>
			<p class="erdo-craguard-filters__go">
				<button type="submit" class="button"><?php esc_html_e( 'Apply', 'erdo-cra-compliance' ); ?></button>
				<?php if ( current_user_can( 'erdo_craguard_export_reports' ) && $rows ) : ?>
					<a class="button" href="<?php echo esc_url( Erdo_CRAGuard_Admin_Actions::csv_url( $filters ) ); ?>"><?php esc_html_e( 'Download CSV', 'erdo-cra-compliance' ); ?></a>
				<?php endif; ?>
			</p>
		</form>

		<?php if ( ! $rows ) : ?>
			<section class="erdo-craguard-panel erdo-craguard-empty">
				<?php if ( null === Erdo_CRAGuard_Scan_Engine::get_last_run() ) : ?>
					<p><?php esc_html_e( 'Nothing has been checked yet. Press "Scan now" to start.', 'erdo-cra-compliance' ); ?></p>
				<?php else : ?>
					<p><?php esc_html_e( 'No findings match these filters.', 'erdo-cra-compliance' ); ?></p>
				<?php endif; ?>
			</section>
		<?php else : ?>
			<p role="status">
				<?php
				/* translators: %d: number of findings */
				echo esc_html( sprintf( _n( '%d finding', '%d findings', count( $rows ), 'erdo-cra-compliance' ), count( $rows ) ) );
				?>
			</p>
			<form data-erdo-craguard-bulk data-erdo-craguard-status="<?php echo 'open' === $filters['status'] ? 'dismissed' : 'open'; ?>">
				<table class="widefat erdo-craguard-list">
					<thead><tr>
						<?php if ( $can_manage && 'resolved' !== $filters['status'] ) : ?>
							<td class="check-column"><input type="checkbox" data-erdo-craguard-all aria-label="<?php esc_attr_e( 'Select all findings', 'erdo-cra-compliance' ); ?>"></td>
						<?php endif; ?>
						<th scope="col"><?php esc_html_e( 'Severity', 'erdo-cra-compliance' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Finding', 'erdo-cra-compliance' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Rules', 'erdo-cra-compliance' ); ?></th>
						<th scope="col"><?php esc_html_e( 'First seen', 'erdo-cra-compliance' ); ?></th>
					</tr></thead>
					<tbody>
					<?php foreach ( $rows as $finding ) : ?>
						<tr>
							<?php if ( $can_manage && 'resolved' !== $filters['status'] ) : ?>
								<th scope="row" class="check-column"><input type="checkbox" name="ids[]" value="<?php echo esc_attr( $finding['id'] ); ?>" aria-label="<?php echo esc_attr( $finding['title'] ); ?>"></th>
							<?php endif; ?>
							<td><?php Erdo_CRAGuard_Admin_View::severity( $finding['severity'] ); ?></td>
							<td>
								<button type="button" class="button-link erdo-craguard-list__open" data-erdo-craguard-finding="<?php echo esc_attr( $finding['id'] ); ?>"><?php echo esc_html( $finding['title'] ); ?></button>
								<?php require ERDO_CRAGUARD_PATH . 'admin/partials/finding-detail.php'; ?>
							</td>
							<td><?php echo esc_html( isset( $labels[ $finding['framework'] ] ) ? $labels[ $finding['framework'] ] : $finding['framework'] ); ?></td>
							<td><?php echo esc_html( wp_date( get_option( 'date_format' ), (int) strtotime( $finding['first_seen'] . ' UTC' ) ) ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<?php if ( $can_manage && 'open' === $filters['status'] ) : ?>
					<p class="erdo-craguard-bulk">
						<label for="erdo-craguard-bulk-reason"><?php esc_html_e( 'Reason for dismissing the selected findings', 'erdo-cra-compliance' ); ?></label>
						<input type="text" id="erdo-craguard-bulk-reason" name="reason" class="regular-text" required>
						<button type="submit" class="button"><?php esc_html_e( 'Dismiss selected', 'erdo-cra-compliance' ); ?></button>
					</p>
				<?php elseif ( $can_manage && 'dismissed' === $filters['status'] ) : ?>
					<p class="erdo-craguard-bulk"><button type="submit" class="button"><?php esc_html_e( 'Reopen selected', 'erdo-cra-compliance' ); ?></button></p>
				<?php endif; ?>
			</form>
		<?php endif; ?>
	<?php endif; ?>

	<?php
	Erdo_CRAGuard_Admin_View::disclaimer();
	Erdo_CRAGuard_Admin_View::dialogs();
	?>
</div>
