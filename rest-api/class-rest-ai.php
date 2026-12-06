<?php
/**
 * REST endpoints for the AI features.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Rest_Ai
 *
 * Namespace erdo-craguard/v1, administrators only (manage_options), used
 * by the admin screens:
 *   GET  /ai/status    availability, provider, usage
 *   GET  /ai/models    models the configured key can use
 *   POST /ai/preview   { feature, args } → the exact text that would be sent
 *   POST /ai/run       { feature, args } → the AI result
 */
class Erdo_CRAGuard_Rest_Ai {

	const NAMESPACE_V1 = 'erdo-craguard/v1';

	/**
	 * Register routes.
	 */
	public function register_routes() {
		$admin = array( $this, 'can_use' );

		register_rest_route(
			self::NAMESPACE_V1,
			'/ai/status',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'status' ),
				'permission_callback' => $admin,
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/ai/models',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'models' ),
				'permission_callback' => $admin,
			)
		);

		$feature_args = array(
			'feature' => array(
				'type'     => 'string',
				'enum'     => Erdo_CRAGuard_Ai_Prompts::FEATURES,
				'required' => true,
			),
			'args'    => array(
				'type'    => 'object',
				'default' => array(),
			),
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/ai/preview',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'preview' ),
				'permission_callback' => $admin,
				'args'                => $feature_args,
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/ai/run',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'run' ),
				'permission_callback' => $admin,
				'args'                => $feature_args,
			)
		);
	}

	/**
	 * Permission: administrators only.
	 *
	 * @return bool
	 */
	public function can_use() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * GET /ai/status.
	 *
	 * @return WP_REST_Response
	 */
	public function status() {
		$settings  = Erdo_CRAGuard_Ai_Settings::get();
		$provider  = Erdo_CRAGuard_Ai_Settings::provider();
		$available = Erdo_CRAGuard_Ai_Service::availability();

		return rest_ensure_response(
			array(
				'available'   => true === $available,
				'reason'      => true === $available ? '' : $available,
				'enabled'     => ! empty( $settings['enabled'] ),
				'consent'     => Erdo_CRAGuard_Ai_Settings::has_consent( $settings ),
				'provider'    => $provider ? $provider->get_label() : '',
				'destination' => $provider ? $provider->describe_destination() : '',
				'model'       => $settings['model'],
				'usage'       => Erdo_CRAGuard_Ai_Service::usage(),
			)
		);
	}

	/**
	 * GET /ai/models.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function models() {
		$provider = Erdo_CRAGuard_Ai_Settings::provider();
		if ( ! $provider ) {
			return new WP_Error( 'erdo_craguard_ai_provider', __( 'No AI provider is selected.', 'erdo-cra-compliance' ), array( 'status' => 400 ) );
		}
		$models = $provider->list_models();
		return is_wp_error( $models ) ? $models : rest_ensure_response( array( 'models' => $models ) );
	}

	/**
	 * POST /ai/preview.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function preview( WP_REST_Request $request ) {
		$result = Erdo_CRAGuard_Ai_Service::preview( (string) $request['feature'], self::args( $request ) );
		return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
	}

	/**
	 * POST /ai/run.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function run( WP_REST_Request $request ) {
		$result = Erdo_CRAGuard_Ai_Service::run( (string) $request['feature'], self::args( $request ) );
		return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
	}

	/**
	 * Feature arguments as a plain array (each feature validates its own).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array
	 */
	private static function args( WP_REST_Request $request ) {
		$args = $request->get_param( 'args' );
		// REST parameters are already unslashed by core; do not unslash twice.
		return is_array( $args ) ? $args : array();
	}
}
