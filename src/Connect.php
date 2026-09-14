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

	/** One-click connect: TTL of the `state` token generated before the admin
	 *  is redirected to the MetriXs dashboard (docs/mobile-onboarding-plan.md). */
	const OAUTH_STATE_TTL = 900; // 15 minutes

	public function __construct() {
		add_action( 'admin_post_mxcoan_connect', array( $this, 'handle_connect' ) );
		add_action( 'admin_post_mxcoan_oauth_start', array( $this, 'handle_oauth_start' ) );
		// GET callback from the MetriXs dashboard (admin-post.php handles both
		// verbs; the dashboard can't carry our nonce, `state` is the proof).
		add_action( 'admin_post_mxcoan_oauth', array( $this, 'handle_oauth' ) );
		add_action( 'admin_post_mxcoan_disconnect', array( $this, 'handle_disconnect' ) );
	}

	/**
	 * POST JSON to a MetriXs API endpoint with the stored API key.
	 *
	 * @param string $path     API path, e.g. '/api/integrations/wordpress/verify'.
	 * @param mixed  $body     JSON-encodable body.
	 * @param bool   $with_key Whether to send the stored API key as Bearer
	 *                         (false for the one-click exchange — there is no
	 *                         key yet; the { code, state } pair is the proof).
	 * @return array{ok: bool, status: int, data: array<string, mixed>|null}
	 */
	private static function api_post( $path, $body = array(), $with_key = true ) {
		$settings = \mxcoan_get_settings();
		$api_key  = (string) ( $settings['api_key'] ?? '' );
		$api_base = rtrim( (string) $settings['api_base'], '/' );

		if ( $with_key && '' === $api_key ) {
			return array( 'ok' => false, 'status' => 0, 'data' => array( 'error' => 'missing_api_key' ) );
		}

		$headers = array( 'Content-Type' => 'application/json' );
		if ( $with_key && '' !== $api_key ) {
			$headers['Authorization'] = 'Bearer ' . $api_key;
		}

		$response = wp_remote_post(
			$api_base . $path,
			array(
				'timeout' => 15,
				'headers' => $headers,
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
	 * Handle the "Connect site" button (manual API-key flow): request a
	 * challenge, store it (Rest.php serves it), then ask the API to verify.
	 * Redirects back to the settings page with a status query arg.
	 *
	 * @return void
	 */
	public function handle_connect() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'mx-cookieless-analytics' ) );
		}
		check_admin_referer( self::NONCE_ACTION, 'mxcoan_nonce' );

		$settings = \mxcoan_get_settings();
		$redirect = self::flash_redirect_url();

		$settings['api_key'] = isset( $_POST['mxcoan_api_key'] ) ? preg_replace( '/[^A-Za-z0-9_\-]/', '', sanitize_text_field( wp_unslash( $_POST['mxcoan_api_key'] ) ) ) : $settings['api_key'];
		$settings['domain']  = isset( $_POST['mxcoan_domain'] ) ? preg_replace( '/[^a-z0-9.\-]/', '', sanitize_text_field( wp_unslash( $_POST['mxcoan_domain'] ) ) ) : $settings['domain'];
		update_option( 'mxcoan_settings', $settings );

		wp_safe_redirect( add_query_arg( 'mxcoan_connect', self::perform_handshake(), $redirect ) );
		exit;
	}

	/**
	 * URL of the plugin settings page carrying a signed flash-message slot.
	 *
	 * @return string
	 */
	private static function flash_redirect_url() {
		return add_query_arg(
			array(
				'page'       => 'mxcoan-analytics',
				'mxcoan_msg' => wp_create_nonce( 'mxcoan_flash' ),
			),
			admin_url( 'options-general.php' )
		);
	}

	/**
	 * The challenge → serve → verify handshake, shared by the manual connect
	 * and the one-click OAuth callback. Assumes the API key is already stored.
	 * Clicking any connect button is the explicit opt-in that turns tracking
	 * on (an admin action, never a default).
	 *
	 * @return string Flash key: 'connected' | 'challenge_failed' | 'verify_failed'.
	 */
	private static function perform_handshake() {
		$settings = \mxcoan_get_settings();

		// Step 1: challenge.
		$challenge = self::api_post( '/api/integrations/wordpress/challenge' );
		if ( ! $challenge['ok'] || empty( $challenge['data']['challenge'] ) ) {
			return 'challenge_failed';
		}

		// Store the challenge so /wp-json/mxcoan/v1/challenge serves it.
		$settings['challenge']         = (string) $challenge['data']['challenge'];
		$settings['connected']         = false;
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
			return 'verify_failed';
		}

		$settings['connected']        = true;
		$settings['tracking_enabled'] = true;
		update_option( 'mxcoan_settings', $settings );
		return 'connected';
	}

	/**
	 * One-click connect, step 1: generate the one-time `state` token and send
	 * the admin to the MetriXs dashboard's /connect/wordpress page. The
	 * dashboard (after inline login/register) creates the site + a one-time
	 * exchange code and redirects back here with ?code=…&state=….
	 *
	 * @return void
	 */
	public function handle_oauth_start() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'mx-cookieless-analytics' ) );
		}
		check_admin_referer( 'mxcoan_oauth_start', 'mxcoan_nonce' );

		$settings = \mxcoan_get_settings();
		$api_base = rtrim( (string) $settings['api_base'], '/' );
		$domain   = (string) $settings['domain'];
		if ( '' === $domain ) {
			$domain = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		}

		// One-time state: CSRF token AND the secret the exchange must present
		// back. Single-use (cleared in the callback before any use), 15-min TTL.
		$state = wp_generate_password( 32, false, false );
		$settings['oauth_state']  = $state;
		$settings['oauth_expires'] = time() + self::OAUTH_STATE_TTL;
		update_option( 'mxcoan_settings', $settings );

		$back        = add_query_arg( 'action', 'mxcoan_oauth', admin_url( 'admin-post.php' ) );
		$connect_url = add_query_arg(
			array(
				'state' => $state,
				'site'  => $domain,
				'wc'    => ! empty( $settings['woocommerce'] ) ? '1' : '0',
				'back'  => rawurlencode( $back ),
			),
			$api_base . '/connect/wordpress'
		);

		// wp_redirect, not wp_safe_redirect: the dashboard is an external host
		// (same pattern as the marketing-site deep links). Admin-initiated,
		// admin-only, https URL built from the admin-configured api_base.
		wp_redirect( $connect_url );
		exit;
	}

	/**
	 * One-click connect, step 2 (GET callback from the MetriXs dashboard):
	 * validate the state, exchange { code, state } for a site-scoped API key
	 * (single-use, returned once), store it, then run the normal
	 * challenge → verify handshake. No admin nonce is possible here — this
	 * request arrives via a cross-site redirect; the stored `state` IS the
	 * CSRF token and is cleared before any use.
	 *
	 * @return void
	 */
	public function handle_oauth() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'mx-cookieless-analytics' ) );
		}

		$settings = \mxcoan_get_settings();
		$redirect = self::flash_redirect_url();

		$code  = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '';
		$state = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';

		$stored_state = (string) ( $settings['oauth_state'] ?? '' );
		$expires      = (int) ( $settings['oauth_expires'] ?? 0 );
		// Clear BEFORE any use — the state is single-use.
		$settings['oauth_state']  = '';
		$settings['oauth_expires'] = 0;
		update_option( 'mxcoan_settings', $settings );

		if ( '' === $code || '' === $stored_state || ! hash_equals( $stored_state, $state ) || time() > $expires ) {
			wp_safe_redirect( add_query_arg( 'mxcoan_connect', 'oauth_failed', $redirect ) );
			exit;
		}

		// Exchange { code, state } → full API key (returned once).
		$exchange = self::api_post(
			'/api/integrations/wordpress/exchange',
			array(
				'code'  => $code,
				'state' => $state,
			),
			false
		);
		if ( ! $exchange['ok'] || empty( $exchange['data']['apiKey'] ) ) {
			wp_safe_redirect( add_query_arg( 'mxcoan_connect', 'oauth_failed', $redirect ) );
			exit;
		}

		$settings['api_key'] = preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $exchange['data']['apiKey'] );
		update_option( 'mxcoan_settings', $settings );

		wp_safe_redirect( add_query_arg( 'mxcoan_connect', self::perform_handshake(), $redirect ) );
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
