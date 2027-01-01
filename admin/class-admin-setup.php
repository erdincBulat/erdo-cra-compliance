<?php
/**
 * Setup wizard: applicability questions, self-declarations, products.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Admin_Setup
 *
 * One form, saved through admin-post.php with a nonce and the
 * erdo_craguard_manage_settings capability.
 */
class Erdo_CRAGuard_Admin_Setup {

	const PAGE_SLUG       = 'erdo-craguard-setup';
	const ACTION          = 'erdo_craguard_save_setup';
	const PRODUCTS_OPTION = 'erdo_craguard_products';

	/**
	 * Register hooks.
	 */
	public function register() {
		add_action( 'erdo_craguard_admin_menu', array( $this, 'add_page' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle_save' ) );
		add_action( 'admin_notices', array( $this, 'maybe_prompt' ) );
	}

	/**
	 * Add the Setup submenu page.
	 *
	 * @param string $parent_slug Parent menu slug.
	 */
	public function add_page( $parent_slug ) {
		$hook = add_submenu_page(
			$parent_slug,
			__( 'Setup — Erdo EU Compliance', 'erdo-cra-compliance' ),
			__( 'Setup', 'erdo-cra-compliance' ),
			'erdo_craguard_manage_settings',
			self::PAGE_SLUG,
			array( $this, 'render' )
		);

		add_filter(
			'erdo_craguard_admin_page_hooks',
			function ( $hooks ) use ( $hook ) {
				return array_merge( (array) $hooks, array( $hook ) );
			}
		);
	}

	/**
	 * Remind admins on the plugin's own screens until the wizard is done.
	 */
	public function maybe_prompt() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || false === strpos( (string) $screen->id, 'erdo-craguard' ) || false !== strpos( (string) $screen->id, self::PAGE_SLUG ) ) {
			return;
		}
		if ( ! current_user_can( 'erdo_craguard_manage_settings' ) || Erdo_CRAGuard_Site_Profile::current()->is_completed() ) {
			return;
		}
		printf(
			'<div class="notice notice-info"><p>%s <a href="%s">%s</a></p></div>',
			esc_html__( 'Answer a few questions so the scanner only checks the rules that apply to your site.', 'erdo-cra-compliance' ),
			esc_url( admin_url( 'admin.php?page=' . self::PAGE_SLUG ) ),
			esc_html__( 'Open setup', 'erdo-cra-compliance' )
		);
	}

	/**
	 * Question texts: key => [ label, help, options( value => label ) ].
	 *
	 * @return array
	 */
	private function questions() {
		return array(
			'eu_presence'          => array(
				__( 'Is your organisation based in the EU, or does the site offer goods or services to people in the EU?', 'erdo-cra-compliance' ),
				__( 'Also "yes" if you track or profile visitors from the EU.', 'erdo-cra-compliance' ),
				array(
					'yes' => __( 'Yes', 'erdo-cra-compliance' ),
					'no'  => __( 'No', 'erdo-cra-compliance' ),
				),
			),
			'sells_online'         => array(
				__( 'Does the site sell goods or services online?', 'erdo-cra-compliance' ),
				__( 'Selling to consumers brings consumer-law and accessibility duties.', 'erdo-cra-compliance' ),
				array(
					'none'      => __( 'No online sales', 'erdo-cra-compliance' ),
					'consumers' => __( 'Yes, to consumers (B2C)', 'erdo-cra-compliance' ),
					'business'  => __( 'Yes, only to businesses (B2B)', 'erdo-cra-compliance' ),
				),
			),
			'eaa_service'          => array(
				__( 'Do you offer consumers banking, e-books, telecoms, passenger transport or access to TV and video services?', 'erdo-cra-compliance' ),
				__( 'The European Accessibility Act covers these services as well as online shops.', 'erdo-cra-compliance' ),
				array(
					'no'  => __( 'No', 'erdo-cra-compliance' ),
					'yes' => __( 'Yes', 'erdo-cra-compliance' ),
				),
			),
			'employees'            => array(
				__( 'How many people work for your organisation?', 'erdo-cra-compliance' ),
				'',
				array(
					'lt10'    => __( 'Fewer than 10', 'erdo-cra-compliance' ),
					'10_49'   => __( '10–49', 'erdo-cra-compliance' ),
					'50_249'  => __( '50–249', 'erdo-cra-compliance' ),
					'250plus' => __( '250 or more', 'erdo-cra-compliance' ),
				),
			),
			'turnover'             => array(
				__( 'Annual turnover?', 'erdo-cra-compliance' ),
				'',
				array(
					'le2m'   => __( 'Up to EUR 2 million', 'erdo-cra-compliance' ),
					'2_10m'  => __( 'EUR 2–10 million', 'erdo-cra-compliance' ),
					'10_50m' => __( 'EUR 10–50 million', 'erdo-cra-compliance' ),
					'gt50m'  => __( 'More than EUR 50 million', 'erdo-cra-compliance' ),
				),
			),
			'nis2_sector'          => array(
				__( 'Is your organisation in one of these sectors?', 'erdo-cra-compliance' ),
				__( 'NIS2 covers these sectors (Annex I and II). Web agencies that manage clients\' sites or servers usually count as managed service providers.', 'erdo-cra-compliance' ),
				array(
					'none'                   => __( 'None of these', 'erdo-cra-compliance' ),
					'digital_infrastructure' => __( 'Digital infrastructure (hosting, cloud, data centres, DNS, CDN)', 'erdo-cra-compliance' ),
					'ict_services'           => __( 'Managed IT or security services for other businesses', 'erdo-cra-compliance' ),
					'digital_providers'      => __( 'Online marketplace, search engine or social network', 'erdo-cra-compliance' ),
					'other_annex'            => __( 'Energy, transport, banking, health, water, public administration, postal, waste, chemicals, food, manufacturing or research', 'erdo-cra-compliance' ),
				),
			),
			'distributes_software' => array(
				__( 'Do you sell or distribute software — WordPress plugins, themes or apps?', 'erdo-cra-compliance' ),
				__( 'The Cyber Resilience Act applies to software makers, not to ordinary website operators.', 'erdo-cra-compliance' ),
				array(
					'no'  => __( 'No', 'erdo-cra-compliance' ),
					'yes' => __( 'Yes', 'erdo-cra-compliance' ),
				),
			),
			'ai_chatbot'           => array(
				__( 'Does the site have a chatbot or assistant powered by AI?', 'erdo-cra-compliance' ),
				'',
				array(
					'no'  => __( 'No', 'erdo-cra-compliance' ),
					'yes' => __( 'Yes', 'erdo-cra-compliance' ),
				),
			),
			'ai_content'           => array(
				__( 'Do you publish text, images, audio or video generated with AI?', 'erdo-cra-compliance' ),
				'',
				array(
					'no'  => __( 'No', 'erdo-cra-compliance' ),
					'yes' => __( 'Yes', 'erdo-cra-compliance' ),
				),
			),
		);
	}

	/**
	 * Render the page.
	 */
	public function render() {
		if ( ! current_user_can( 'erdo_craguard_manage_settings' ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'erdo-cra-compliance' ) );
		}

		$profile  = Erdo_CRAGuard_Site_Profile::current();
		$answers  = $profile->get_answers();
		$assumed  = $profile->get_assumed();
		$labels   = Erdo_CRAGuard_Check_Registry::get_frameworks();
		$declared = Erdo_CRAGuard_Attestations::get_all();
		$products = (array) get_option( self::PRODUCTS_OPTION, array() );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only flag after redirect.
		$saved = isset( $_GET['saved'] );
		?>
		<div class="wrap erdo-craguard">
			<?php Erdo_CRAGuard_Admin_View::header( __( 'Setup', 'erdo-cra-compliance' ), __( 'These answers decide which EU rules the scanner checks. They stay on this site and are never sent anywhere.', 'erdo-cra-compliance' ) ); ?>
			<?php if ( $saved ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Saved. The next scan uses these answers.', 'erdo-cra-compliance' ); ?> <a href="<?php echo esc_url( Erdo_CRAGuard_Admin_View::url() ); ?>"><?php esc_html_e( 'Go to the overview and scan', 'erdo-cra-compliance' ); ?></a></p></div>
			<?php endif; ?>
			<h2><?php esc_html_e( 'What applies to you', 'erdo-cra-compliance' ); ?></h2>
			<table class="widefat striped">
				<tbody>
				<?php foreach ( $profile->get_applicability() as $fw => $row ) : ?>
					<tr>
						<td><strong><?php echo esc_html( isset( $labels[ $fw ] ) ? $labels[ $fw ] : $fw ); ?></strong></td>
						<td><?php echo $row['applies'] ? esc_html__( 'Applies', 'erdo-cra-compliance' ) : esc_html__( 'Does not apply', 'erdo-cra-compliance' ); ?></td>
						<td><?php echo esc_html( $row['reason'] ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php if ( ! $profile->is_completed() ) : ?>
				<p><em><?php esc_html_e( 'Not confirmed yet: these are guesses from your installed plugins. Answer the questions below and save.', 'erdo-cra-compliance' ); ?></em></p>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
				<?php wp_nonce_field( self::ACTION ); ?>

				<h2><?php esc_html_e( 'About your organisation', 'erdo-cra-compliance' ); ?></h2>
				<table class="form-table" role="presentation"><tbody>
				<?php foreach ( $this->questions() as $key => $q ) : ?>
					<tr>
						<th scope="row"><label for="erdo-craguard-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $q[0] ); ?></label></th>
						<td>
							<select id="erdo-craguard-<?php echo esc_attr( $key ); ?>" name="profile[<?php echo esc_attr( $key ); ?>]">
								<?php foreach ( $q[2] as $value => $label ) : ?>
									<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $answers[ $key ], $value ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
							<?php if ( in_array( $key, $assumed, true ) ) : ?>
								<span class="description"><?php esc_html_e( '(guessed from your installed plugins)', 'erdo-cra-compliance' ); ?></span>
							<?php endif; ?>
							<?php if ( '' !== $q[1] ) : ?>
								<p class="description"><?php echo esc_html( $q[1] ); ?></p>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody></table>

				<h2><?php esc_html_e( 'Measures you have in place', 'erdo-cra-compliance' ); ?></h2>
				<p><?php esc_html_e( 'These cannot be detected technically. Tick only what is actually in place; results based on them are marked as self-declared.', 'erdo-cra-compliance' ); ?></p>
				<?php
				$shown = 0;
				foreach ( array( 'nis2', 'cra', 'ai_act' ) as $fw ) :
					$items = Erdo_CRAGuard_Attestations::for_framework( $fw, $profile );
					if ( ! $profile->has_framework( $fw ) || empty( $items ) ) {
						continue;
					}
					++$shown;
					?>
					<h3><?php echo esc_html( isset( $labels[ $fw ] ) ? $labels[ $fw ] : $fw ); ?></h3>
					<input type="hidden" name="sections[]" value="<?php echo esc_attr( $fw ); ?>">
					<?php foreach ( $items as $key => $def ) : ?>
						<p><label>
							<input type="checkbox" name="attestations[]" value="<?php echo esc_attr( $key ); ?>" <?php checked( ! empty( $declared[ $key ] ) ); ?>>
							<?php echo esc_html( $def[1] ); ?> <span class="description">(<?php echo esc_html( $def[2] ); ?>)</span>
						</label></p>
					<?php endforeach; ?>
				<?php endforeach; ?>
				<?php if ( 0 === $shown ) : ?>
					<p class="description"><?php esc_html_e( 'Nothing to declare for the rules that apply to you.', 'erdo-cra-compliance' ); ?></p>
				<?php endif; ?>

				<?php if ( $profile->has_framework( 'cra' ) ) : ?>
					<h2><?php esc_html_e( 'Your software products', 'erdo-cra-compliance' ); ?></h2>
					<p><?php esc_html_e( 'Select the plugins and themes on this site that you make yourself. Their bundled dependencies are checked for known vulnerabilities.', 'erdo-cra-compliance' ); ?></p>
					<input type="hidden" name="sections[]" value="products">
					<?php foreach ( Erdo_CRAGuard_Environment::get_installed_plugins() as $plugin ) : ?>
						<?php $id = 'plugin:' . $plugin['slug']; ?>
						<p><label><input type="checkbox" name="products[]" value="<?php echo esc_attr( $id ); ?>" <?php checked( in_array( $id, $products, true ) ); ?>> <?php echo esc_html( $plugin['name'] . ' ' . $plugin['version'] ); ?></label></p>
					<?php endforeach; ?>
					<?php foreach ( Erdo_CRAGuard_Environment::get_installed_themes() as $theme ) : ?>
						<?php $id = 'theme:' . $theme['slug']; ?>
						<p><label><input type="checkbox" name="products[]" value="<?php echo esc_attr( $id ); ?>" <?php checked( in_array( $id, $products, true ) ); ?>> <?php echo esc_html( $theme['name'] . ' ' . $theme['version'] ); ?> <span class="description"><?php esc_html_e( '(theme)', 'erdo-cra-compliance' ); ?></span></label></p>
					<?php endforeach; ?>
				<?php endif; ?>

				<?php submit_button( __( 'Save and apply', 'erdo-cra-compliance' ) ); ?>
			</form>
			<?php Erdo_CRAGuard_Admin_View::disclaimer(); ?>
		</div>
		<?php
	}

	/**
	 * Save the form.
	 */
	public function handle_save() {
		if ( ! current_user_can( 'erdo_craguard_manage_settings' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'erdo-cra-compliance' ), 403 );
		}
		check_admin_referer( self::ACTION );

		$profile = isset( $_POST['profile'] ) && is_array( $_POST['profile'] )
			? array_map( 'sanitize_key', wp_unslash( $_POST['profile'] ) )
			: array();
		Erdo_CRAGuard_Site_Profile::save( $profile );

		// Only sections that were on the form are updated; the rest keep their values.
		$sections = isset( $_POST['sections'] ) && is_array( $_POST['sections'] )
			? array_map( 'sanitize_key', wp_unslash( $_POST['sections'] ) )
			: array();

		$declared = isset( $_POST['attestations'] ) && is_array( $_POST['attestations'] )
			? array_map( 'sanitize_key', wp_unslash( $_POST['attestations'] ) )
			: array();
		Erdo_CRAGuard_Attestations::save( $declared, array_intersect( $sections, array( 'nis2', 'cra', 'ai_act' ) ) );

		if ( in_array( 'products', $sections, true ) ) {
			$products = isset( $_POST['products'] ) && is_array( $_POST['products'] )
				? array_map( 'sanitize_text_field', wp_unslash( $_POST['products'] ) )
				: array();
			self::save_products( $products );
		}

		wp_safe_redirect( add_query_arg( 'saved', '1', admin_url( 'admin.php?page=' . self::PAGE_SLUG ) ) );
		exit;
	}

	/**
	 * Store the product list, keeping only installed plugins/themes.
	 *
	 * @param string[] $products "plugin:slug" / "theme:slug" entries.
	 */
	public static function save_products( array $products ) {
		$valid = array();
		foreach ( Erdo_CRAGuard_Environment::get_installed_plugins() as $plugin ) {
			$valid[] = 'plugin:' . $plugin['slug'];
		}
		foreach ( Erdo_CRAGuard_Environment::get_installed_themes() as $theme ) {
			$valid[] = 'theme:' . $theme['slug'];
		}
		update_option( self::PRODUCTS_OPTION, array_values( array_intersect( $products, $valid ) ), false );
	}
}
