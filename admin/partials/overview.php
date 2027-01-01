<?php
/**
 * Overview screen: what to do first, readiness per framework, dates.
 *
 * @package Erdo_CRAGuard
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template partial included inside a class method; variables are in local scope, not global scope.

$profile    = Erdo_CRAGuard_Site_Profile::current();
$frameworks = $profile->get_frameworks();
$labels     = Erdo_CRAGuard_Check_Registry::get_frameworks();
$scores     = Erdo_CRAGuard_Scorer::calculate();
$store      = new Erdo_CRAGuard_Findings_Store();
$findings   = $store->query( array( 'framework' => $frameworks ) );
$has_run    = null !== Erdo_CRAGuard_Scan_Engine::get_last_run();

// At most one finding per check, so ten outdated plugins don't crowd out everything else.
$first = array();
foreach ( $findings as $finding ) {
	if ( 'info' !== $finding['severity'] && ! isset( $first[ $finding['check_id'] ] ) ) {
		$first[ $finding['check_id'] ] = $finding;
	}
}
$to_do = count( $first );
$first = array_slice( $first, 0, 3 );

$critical = array();
$open     = array();
foreach ( $findings as $finding ) {
	if ( 'info' === $finding['severity'] ) {
		continue;
	}
	$open[ $finding['framework'] ] = isset( $open[ $finding['framework'] ] ) ? $open[ $finding['framework'] ] + 1 : 1;
	if ( 'critical' === $finding['severity'] ) {
		$critical[ $finding['framework'] ] = true;
	}
}

$overdue = Erdo_CRAGuard_Incidents::count_overdue();
$history = Erdo_CRAGuard_Score_History::get_history();
$today   = time();

// What is still to come first, then what is in force, newest first.
$milestones = Erdo_CRAGuard_Regulatory_Calendar::for_profile( $profile );
$upcoming   = array();
$in_force   = array();
foreach ( $milestones as $milestone ) {
	if ( Erdo_CRAGuard_Regulatory_Calendar::timestamp( $milestone ) > $today ) {
		$upcoming[] = $milestone;
	} else {
		array_unshift( $in_force, $milestone );
	}
}
?>
<div class="wrap erdo-craguard">
	<?php Erdo_CRAGuard_Admin_View::header( __( 'Overview', 'erdo-cra-compliance' ), __( 'Which EU rules apply to your site, where you stand, and what to fix first.', 'erdo-cra-compliance' ), 'scan' ); ?>

	<?php if ( $overdue ) : ?>
		<div class="notice notice-error inline"><p>
			<?php
			/* translators: %d: number of reports */
			echo esc_html( sprintf( _n( '%d incident report is overdue.', '%d incident reports are overdue.', $overdue, 'erdo-cra-compliance' ), $overdue ) );
			?>
			<a href="<?php echo esc_url( Erdo_CRAGuard_Admin_View::url( 'incidents' ) ); ?>"><?php esc_html_e( 'Open incidents', 'erdo-cra-compliance' ); ?></a>
		</p></div>
	<?php endif; ?>

	<?php if ( ! $has_run ) : ?>
		<section class="erdo-craguard-panel erdo-craguard-empty">
			<h2><?php esc_html_e( 'Start in two steps', 'erdo-cra-compliance' ); ?></h2>
			<ol>
				<li>
					<?php if ( $profile->is_completed() ) : ?>
						<?php esc_html_e( 'Setup is done.', 'erdo-cra-compliance' ); ?>
					<?php elseif ( current_user_can( 'erdo_craguard_manage_settings' ) ) : ?>
						<a href="<?php echo esc_url( Erdo_CRAGuard_Admin_View::url( 'setup' ) ); ?>"><?php esc_html_e( 'Answer a few questions', 'erdo-cra-compliance' ); ?></a>
						<?php esc_html_e( 'so only the rules that apply to you are checked. It takes about a minute.', 'erdo-cra-compliance' ); ?>
					<?php else : ?>
						<?php esc_html_e( 'An administrator answers the setup questions.', 'erdo-cra-compliance' ); ?>
					<?php endif; ?>
				</li>
				<li><?php esc_html_e( 'Press "Scan now". The scan reads your site as a visitor sees it and changes nothing.', 'erdo-cra-compliance' ); ?></li>
			</ol>
		</section>
	<?php else : ?>
		<section class="erdo-craguard-panel" aria-labelledby="erdo-craguard-first">
			<h2 id="erdo-craguard-first" class="erdo-craguard-lead">
				<?php
				if ( 0 === $to_do ) {
					esc_html_e( 'Nothing needs fixing right now.', 'erdo-cra-compliance' );
				} elseif ( $to_do <= 3 ) {
					esc_html_e( 'Fix these first.', 'erdo-cra-compliance' );
				} else {
					/* translators: %d: number of topics that need attention */
					echo esc_html( sprintf( __( 'Fix these three first. %d topics need attention in total.', 'erdo-cra-compliance' ), $to_do ) );
				}
				?>
			</h2>
			<?php if ( $first ) : ?>
				<ol class="erdo-craguard-todo">
					<?php foreach ( $first as $finding ) : ?>
						<li>
							<button type="button" class="erdo-craguard-todo__item" data-erdo-craguard-finding="<?php echo esc_attr( $finding['id'] ); ?>">
								<?php Erdo_CRAGuard_Admin_View::severity( $finding['severity'] ); ?>
								<span class="erdo-craguard-todo__title"><?php echo esc_html( $finding['title'] ); ?></span>
								<span class="erdo-craguard-todo__area"><?php echo esc_html( isset( $labels[ $finding['framework'] ] ) ? $labels[ $finding['framework'] ] : $finding['framework'] ); ?></span>
							</button>
							<?php require ERDO_CRAGUARD_PATH . 'admin/partials/finding-detail.php'; ?>
						</li>
					<?php endforeach; ?>
				</ol>
				<p><a href="<?php echo esc_url( Erdo_CRAGuard_Admin_View::url( 'findings' ) ); ?>"><?php esc_html_e( 'See all findings', 'erdo-cra-compliance' ); ?></a></p>
			<?php endif; ?>
		</section>
	<?php endif; ?>

	<div class="erdo-craguard-columns">
		<section class="erdo-craguard-panel" aria-labelledby="erdo-craguard-rules">
			<h2 id="erdo-craguard-rules"><?php esc_html_e( 'The rules that apply to you', 'erdo-cra-compliance' ); ?></h2>
			<?php if ( ! $profile->is_completed() ) : ?>
				<p class="description"><?php esc_html_e( 'Guessed from your installed plugins until you complete the setup.', 'erdo-cra-compliance' ); ?></p>
			<?php endif; ?>
			<ul class="erdo-craguard-ledger">
				<?php
				foreach ( $scores['frameworks'] as $fw => $row ) :
					$verdict   = Erdo_CRAGuard_Admin_View::verdict( $row['score'], isset( $critical[ $fw ] ) );
					$unchecked = $row['not_checked'] + $row['not_run'];
					?>
					<li class="erdo-craguard-ledger__row erdo-craguard-ledger__row--<?php echo esc_attr( $verdict['key'] ); ?>">
						<div class="erdo-craguard-ledger__name">
							<a href="<?php echo esc_url( Erdo_CRAGuard_Admin_View::url( 'findings', array( 'framework' => $fw ) ) ); ?>"><?php echo esc_html( $row['label'] ); ?></a>
							<span>
								<?php
								$count = isset( $open[ $fw ] ) ? $open[ $fw ] : 0;
								/* translators: %d: number of open findings */
								echo esc_html( sprintf( _n( '%d open finding', '%d open findings', $count, 'erdo-cra-compliance' ), $count ) );
								if ( $unchecked && $has_run ) {
									/* translators: %d: number of checks */
									echo ' · ' . esc_html( sprintf( _n( '%d check could not run', '%d checks could not run', $unchecked, 'erdo-cra-compliance' ), $unchecked ) );
								}
								?>
							</span>
						</div>
						<div class="erdo-craguard-ledger__bar" aria-hidden="true"><i style="width:<?php echo esc_attr( (string) (int) $row['score'] ); ?>%"></i></div>
						<div class="erdo-craguard-ledger__score">
							<strong><?php echo null === $row['score'] ? '–' : esc_html( number_format_i18n( $row['score'] ) ); ?></strong>
							<span><?php echo esc_html( $verdict['label'] ); ?></span>
						</div>
					</li>
				<?php endforeach; ?>
			</ul>
			<?php $others = array_diff_key( $profile->get_applicability(), $scores['frameworks'] ); ?>
			<?php if ( $others ) : ?>
				<details class="erdo-craguard-others">
					<summary>
						<?php
						/* translators: %d: number of EU frameworks */
						echo esc_html( sprintf( _n( '%d other rule set does not apply', '%d other rule sets do not apply', count( $others ), 'erdo-cra-compliance' ), count( $others ) ) );
						?>
					</summary>
					<dl>
						<?php foreach ( $others as $fw => $row ) : ?>
							<dt><?php echo esc_html( isset( $labels[ $fw ] ) ? $labels[ $fw ] : $fw ); ?></dt>
							<dd><?php echo esc_html( $row['reason'] ); ?></dd>
						<?php endforeach; ?>
					</dl>
				</details>
			<?php endif; ?>
			<p class="description"><?php esc_html_e( 'The score counts what this scan can see. It is a work indicator, not a legal assessment.', 'erdo-cra-compliance' ); ?> <a href="<?php echo esc_url( Erdo_CRAGuard_Admin_View::url( 'findings', array( 'view' => 'checks' ) ) ); ?>"><?php esc_html_e( 'How it is calculated', 'erdo-cra-compliance' ); ?></a></p>

			<?php if ( count( $history ) > 1 ) : ?>
				<h3><?php esc_html_e( 'Overall score over time', 'erdo-cra-compliance' ); ?></h3>
				<?php
				$points = array();
				$last_i = count( $history ) - 1;
				foreach ( $history as $i => $entry ) {
					$points[] = round( 4 + 592 * $i / $last_i, 1 ) . ',' . round( 76 - 72 * $entry['score'] / 100, 1 );
				}
				$from = $history[0];
				$to   = $history[ $last_i ];
				/* translators: 1: first score, 2: first date, 3: latest score, 4: latest date */
				$summary = sprintf( __( 'From %1$d on %2$s to %3$d on %4$s.', 'erdo-cra-compliance' ), $from['score'], wp_date( get_option( 'date_format' ), $from['t'] ), $to['score'], wp_date( get_option( 'date_format' ), $to['t'] ) );
				?>
				<svg class="erdo-craguard-trend" viewBox="0 0 600 80" preserveAspectRatio="none" aria-hidden="true" focusable="false"><line x1="0" y1="76" x2="600" y2="76"/><polyline points="<?php echo esc_attr( implode( ' ', $points ) ); ?>"/></svg>
				<p class="description"><?php echo esc_html( $summary ); ?></p>
			<?php endif; ?>
		</section>

		<section class="erdo-craguard-panel" aria-labelledby="erdo-craguard-dates">
			<h2 id="erdo-craguard-dates"><?php esc_html_e( 'Your dates', 'erdo-cra-compliance' ); ?></h2>
			<ol class="erdo-craguard-dates">
				<?php foreach ( array_merge( $upcoming, $in_force ) as $milestone ) : ?>
					<?php $ahead = Erdo_CRAGuard_Regulatory_Calendar::timestamp( $milestone ) > $today; ?>
					<li class="<?php echo $ahead ? 'is-ahead' : 'is-past'; ?>">
						<details>
							<summary>
								<time datetime="<?php echo esc_attr( $milestone['date'] ); ?>"><?php echo esc_html( Erdo_CRAGuard_Regulatory_Calendar::display_date( $milestone ) ); ?></time>
								<span class="erdo-craguard-dates__title"><?php echo esc_html( $milestone['title'] ); ?></span>
								<span class="erdo-craguard-dates__state"><?php echo $ahead ? esc_html__( 'Upcoming', 'erdo-cra-compliance' ) : esc_html__( 'In force', 'erdo-cra-compliance' ); ?></span>
							</summary>
							<p><?php echo esc_html( $milestone['obligation'] ); ?></p>
							<p class="description"><?php echo esc_html( $milestone['who'] . ' · ' . $milestone['article'] ); ?></p>
						</details>
					</li>
				<?php endforeach; ?>
			</ol>
			<?php if ( ! array_intersect( array( 'gdpr', 'eaa', 'consumer', 'ai_act', 'nis2', 'cra' ), $frameworks ) ) : ?>
				<p><?php esc_html_e( 'No EU deadlines apply to your answers.', 'erdo-cra-compliance' ); ?></p>
			<?php endif; ?>
		</section>
	</div>

	<?php if ( $has_run && Erdo_CRAGuard_Admin_View::ai_ready() ) : ?>
		<section class="erdo-craguard-panel" aria-labelledby="erdo-craguard-ask">
			<h2 id="erdo-craguard-ask"><?php esc_html_e( 'Ask about your results', 'erdo-cra-compliance' ); ?></h2>
			<form data-erdo-craguard-ask class="erdo-craguard-ask">
				<label for="erdo-craguard-question"><?php esc_html_e( 'Your question', 'erdo-cra-compliance' ); ?></label>
				<input type="text" id="erdo-craguard-question" class="regular-text" maxlength="500" required placeholder="<?php esc_attr_e( 'What should I fix before the weekend?', 'erdo-cra-compliance' ); ?>">
				<button type="submit" class="button"><?php esc_html_e( 'Ask the AI assistant', 'erdo-cra-compliance' ); ?></button>
			</form>
		</section>
	<?php endif; ?>

	<?php
	Erdo_CRAGuard_Admin_View::disclaimer();
	Erdo_CRAGuard_Admin_View::dialogs();
	?>
</div>
