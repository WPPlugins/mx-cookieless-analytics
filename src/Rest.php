<?php
/**
 * REST endpoint: GET /wp-json/mxcoan/v1/challenge
 *
 * Serves the verification challenge token during the connect flow. Public and
 * read-only: the token is a random one-time value with no other purpose than
 * proving to the MetriXs API that this plugin runs on this domain.
 */

namespace Mxcoan\Analytics;

defined( 'ABSPATH' ) || exit;

class Rest {

	const ROUTE = '/mxcoan/v1/challenge';

	public function __construct() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			'mxcoan/v1',
			'/challenge',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_challenge' ),
				'permission_callback' => '__return_true', // Public by design (see class doc).
			)
		);
	}

	/**
	 * @return \WP_REST_Response
	 */
	public function get_challenge() {
		$settings  = \mxcoan_get_settings();
		$challenge = is_string( $settings['challenge'] ?? '' ) ? $settings['challenge'] : '';

		return rest_ensure_response(
			array(
				'challenge' => $challenge,
				'plugin'    => 'mx-cookieless-analytics',
				'version'   => MXCOAN_VERSION,
			)
		);
	}
}
