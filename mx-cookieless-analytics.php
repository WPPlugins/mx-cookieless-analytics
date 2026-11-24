<?php
/**
 * Plugin Name:       MX Cookieless Analytics
 * Plugin URI:        https://metrixs.eu
 * Description:       Cookieless, privacy-friendly web analytics for WordPress. Opt-in tracking (off until you connect), GDPR-friendly, EU-hosted. Includes WooCommerce revenue tracking.
 * Version:           1.2.4
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            davidmetrixs
 * Author URI:        https://metrixs.eu/about
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       mx-cookieless-analytics
 */

defined( 'ABSPATH' ) || exit;

define( 'MXCOAN_VERSION', '1.2.4' );
// Tracker script version — MUST match TRACKER_VERSION in @metrixs/types
// (cache-bust key; bump together with a tracker release).
define( 'MXCOAN_TRACKER_VERSION', '1.2.0' );
define( 'MXCOAN_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'MXCOAN_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once MXCOAN_PLUGIN_DIR . 'src/Settings.php';
require_once MXCOAN_PLUGIN_DIR . 'src/Assets.php';
require_once MXCOAN_PLUGIN_DIR . 'src/Rest.php';
require_once MXCOAN_PLUGIN_DIR . 'src/Connect.php';
require_once MXCOAN_PLUGIN_DIR . 'src/Woo.php';

/**
 * Default option values.
 *
 * @return array<string, mixed>
 */
function mxcoan_default_settings() {
	return array(
		'domain'            => wp_parse_url( home_url(), PHP_URL_HOST ),
		'api_key'           => '',
		'api_base'          => 'https://app.metrixs.eu',
		'tracking_enabled'  => false,
		'exclude_roles'     => array( 'administrator' ),
		'woocommerce'       => false,
		'connected'         => false,
		'challenge'         => '',
		'oauth_state'       => '',
		'oauth_expires'     => 0,
		'exclude_logged_in' => false,
	);
}

/**
 * Get the plugin settings (merged with defaults).
 *
 * @return array<string, mixed>
 */
function mxcoan_get_settings() {
	$settings = get_option( 'mxcoan_settings', array() );
	if ( ! is_array( $settings ) ) {
		$settings = array();
	}
	$settings = array_merge( mxcoan_default_settings(), $settings );

	/**
	 * Filter the MetriXs plugin settings.
	 *
	 * @param array<string, mixed> $settings The plugin settings.
	 */
	return apply_filters( 'mxcoan_settings', $settings );
}

/**
 * Sanitize the settings on save.
 *
 * @param mixed $input Raw settings input.
 * @return array<string, mixed>
 */
function mxcoan_sanitize_settings( $input ) {
	$defaults = mxcoan_default_settings();
	$input    = is_array( $input ) ? $input : array();

	$domain = isset( $input['domain'] ) ? (string) $input['domain'] : $defaults['domain'];
	$domain = strtolower( trim( $domain ) );
	$domain = preg_replace( '#^https?://#i', '', $domain );
	$domain = preg_replace( '#^www\.#', '', $domain );
	$domain = preg_replace( '#/.*$#', '', $domain );
	// Allow only hostname characters.
	$domain = preg_replace( '/[^a-z0-9.\-]/', '', $domain );

	$api_base = isset( $input['api_base'] ) ? (string) $input['api_base'] : $defaults['api_base'];
	$api_base = esc_url_raw( untrailingslashit( trim( $api_base ) ) );
	if ( ! preg_match( '#^https?://#i', $api_base ) ) {
		$api_base = $defaults['api_base'];
	}

	$api_key = isset( $input['api_key'] ) ? (string) $input['api_key'] : '';
	$api_key = preg_replace( '/[^A-Za-z0-9_\-]/', '', trim( $api_key ) );

	$roles = isset( $input['exclude_roles'] ) && is_array( $input['exclude_roles'] )
		? array_values( array_map( 'sanitize_text_field', array_map( 'strval', $input['exclude_roles'] ) ) )
		: array();

	// Connection state is managed by the connect flow (Connect.php writes the
	// option programmatically), not by the settings form. The sanitize callback
	// runs on EVERY update_option of a registered setting — including those
	// programmatic writes — so we must carry the incoming values through, not
	// re-read the stored option (which is the OLD state during a connect run
	// and would wipe the freshly stored challenge before verify reads it).
	$stored  = mxcoan_get_settings();
	$connect = is_bool( $input['connected'] ?? null ) ? $input['connected'] : $stored['connected'];
	$challenged = is_string( $input['challenge'] ?? null ) ? preg_replace( '/[^0-9a-f]/', '', $input['challenge'] ) : $stored['challenge'];

	// One-click connect (Phase 1) state — carried through like connected/
	// challenge above: this sanitizer runs on EVERY update_option() of the
	// registered setting, including the programmatic writes from the connect
	// flow. Dropping these keys here made every handshake fail with
	// "the request expired or was already used".
	$oauth_state  = isset( $input['oauth_state'] ) ? preg_replace( '/[^A-Za-z0-9]/', '', (string) $input['oauth_state'] ) : $stored['oauth_state'];
	$oauth_expires = isset( $input['oauth_expires'] ) ? (int) $input['oauth_expires'] : (int) $stored['oauth_expires'];

	return array(
		'domain'            => $domain,
		'api_key'           => $api_key,
		'api_base'          => $api_base,
		'tracking_enabled'  => ! empty( $input['tracking_enabled'] ),
		'exclude_roles'     => $roles,
		'woocommerce'       => ! empty( $input['woocommerce'] ),
		'exclude_logged_in' => ! empty( $input['exclude_logged_in'] ),
		'connected'         => $connect,
		'challenge'         => $challenged,
		'oauth_state'       => $oauth_state,
		'oauth_expires'     => $oauth_expires,
	);
}

// Register the option with the Settings API (sanitized on save).
add_action(
	'init',
	function () {
		register_setting(
			'mxcoan_settings',
			'mxcoan_settings',
			array(
				'type'              => 'array',
				'sanitize_callback' => 'mxcoan_sanitize_settings',
				'default'           => mxcoan_default_settings(),
			)
		);
	}
);

new Mxcoan\Analytics\Settings();
new Mxcoan\Analytics\Assets();
new Mxcoan\Analytics\Rest();
new Mxcoan\Analytics\Connect();
new Mxcoan\Analytics\Woo();
