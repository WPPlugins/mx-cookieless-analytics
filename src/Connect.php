<?php
/**
 * Connect flow: challenge → serve → verify.
 *
 * Talks to the MetriXs API integration routes with the merchant's
 * site-scoped API key (Settings → Sites → API keys in the MetriXs dashboard):
 *
 *   POST /api/integrations/wordpress/challenge  → { challenge }
 *   (this site serves it at /wp-json/mxcoan/v1/challenge — see Rest.php)
 *   POST /api/integrations/wordpress/verify     → site.verified = true
 *
 * The API key never grants dashboard access — it is site-scoped
 * (stats:read + event:write) and can be revoked at any time.
 */

namespace Mxcoan\Analytics;

defined( 'ABSPATH' ) || exit;

class Connect {

	const NONCE_ACTION = 'mxcoan_connect';

	public function __construct() {
		add_action( 'admin_post_mxcoan_connect', array( $this, 'handle_connect' ) );
		add_action( 'admin_post_mxcoan_disconnect', array( $this, 'handle_disconnect' ) );
	}

	/**
	 * POST JSON to a MetriXs API endpoint with the stored API key.
	 *
	 * @param string $path   API path, e.g. '/api/integrations/wordpress/verify'.
	 * @param mixed  $body   JSON-encodable body.
	 * @return array{ok: bool, status: int, data: array<string, mixed>|null}
	 */
	private static function api_post( $path, $body = array() ) {
		$settings = \mxcoan_get_settings();
		$api_key  = (string) ( $settings['api_key'] ?? '' );
		$api_base = rtrim( (string) $settings['api_base'], '/' );

		if ( '' === $api_key ) {
			return array( 'ok' => false, 'status' => 0, 'data' => array( 'error' => 'missing_api_key' ) );
		}

		$response = wp_remote_post(
			$api_base . $path,
			array(
				'timeout' => 15,
				'headers' => array(
					'Content-Type'  => 'application/json',
					'Authorization' => 'Bearer ' . $api_key,
				),
				'body'    => wp_json_encode( $body ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return array( 'ok' => false, 'status' => 0, 'data' => array( 'error' => 'network', 'message' => $response->get_error_message() ) );
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$data   = json_decode( wp_remote_retrieve_body( $response ), true );

		return array(
			'ok'     => $status >= 200 && $status < 300,
			'status' => $status,
			'data'   => is_array( $data ) ? $data : null,
		);
	}

	/**
	 * Handle the "Connect site" button: request a challenge, store it (Rest.php
	 * serves it), then ask the API to verify. Redirects back to the settings
	 * page with a status query arg.
	 *
	 * @return void
	 */
	public function handle_connect() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'mx-cookieless-analytics' ) );
		}
		check_admin_referer( self::NONCE_ACTION, 'mxcoan_nonce' );

		$settings = \mxcoan_get_settings();
		$redirect = add_query_arg(
			array(
				'page'        => 'mxcoan-analytics',
				'mxcoan_msg'     => wp_create_nonce( 'mxcoan_flash' ),
			),
			admin_url( 'options-general.php' )
		);

		// Step 1: challenge.
		$challenge = self::api_post( '/api/integrations/wordpress/challenge' );
		if ( ! $challenge['ok'] || empty( $challenge['data']['challenge'] ) ) {
			wp_safe_redirect( add_query_arg( 'mxcoan_connect', 'challenge_failed', $redirect ) );
			exit;
		}

		// Store the challenge so /wp-json/mxcoan/v1/challenge serves it.
		$settings['challenge']         = (string) $challenge['data']['challenge'];
		$settings['connected']         = false;
		$settings['api_key']           = isset( $_POST['mxcoan_api_key'] ) ? preg_replace( '/[^A-Za-z0-9_\-]/', '', sanitize_text_field( wp_unslash( $_POST['mxcoan_api_key'] ) ) ) : $settings['api_key'];
		$settings['domain']            = isset( $_POST['mxcoan_domain'] ) ? preg_replace( '/[^a-z0-9.\-]/', '', sanitize_text_field( wp_unslash( $_POST['mxcoan_domain'] ) ) ) : $settings['domain'];
		// Preserve the admin's explicit tracking opt-in (the connect form does
		// not carry the settings form fields).
		$settings['tracking_enabled'] = ! empty( $settings['tracking_enabled'] );
		update_option( 'mxcoan_settings', $settings );

		// Step 2+3: verify (the API fetches the challenge from this domain).
		$verify = self::api_post(
			'/api/integrations/wordpress/verify',
			array( 'enableCommerce' => ! empty( $settings['woocommerce'] ) )
		);
		if ( ! $verify['ok'] ) {
			wp_safe_redirect( add_query_arg( 'mxcoan_connect', 'verify_failed', $redirect ) );
			exit;
		}

		$settings['connected'] = true;
		// Clicking "Connect & verify site" is the explicit opt-in that turns
		// tracking on (an admin action, never a default).
		$settings['tracking_enabled'] = true;
		update_option( 'mxcoan_settings', $settings );

		wp_safe_redirect( add_query_arg( 'mxcoan_connect', 'connected', $redirect ) );
		exit;
	}

	/**
	 * Handle the "Disconnect" button: mark the site unverified in MetriXs.
	 *
	 * @return void
	 */
	public function handle_disconnect() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'mx-cookieless-analytics' ) );
		}
		check_admin_referer( self::NONCE_ACTION, 'mxcoan_nonce' );

		$settings = \mxcoan_get_settings();
		// Best-effort: the key may already be revoked server-side.
		if ( '' !== $settings['api_key'] ) {
			self::api_post( '/api/integrations/wordpress/uninstall' );
		}

		$settings['connected']        = false;
		$settings['challenge']        = '';
		$settings['tracking_enabled'] = false;
		update_option( 'mxcoan_settings', $settings );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'            => 'mxcoan-analytics',
					'mxcoan_connect'     => 'disconnected',
					'mxcoan_msg'         => wp_create_nonce( 'mxcoan_flash' ),
				),
				admin_url( 'options-general.php' )
			)
		);
		exit;
	}

	/**
	 * Fetch live connection status from the API (used by the settings page).
	 *
	 * @return array{verified: bool, commerce: bool, domain: string}|null
	 */
	public static function fetch_status() {
		$result = self::api_post( '/api/integrations/wordpress/status' );
		if ( ! $result['ok'] || empty( $result['data']['site'] ) ) {
			return null;
		}
		$site = $result['data']['site'];
		return array(
			'verified'  => ! empty( $site['verified'] ),
			'commerce'  => ! empty( $site['commerce'] ),
			'domain'    => (string) ( $site['domain'] ?? '' ),
		);
	}
}
