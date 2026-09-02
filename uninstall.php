<?php
/**
 * WordPress uninstall hook.
 *
 * Best-effort: tell the MetriXs API the site is uninstalled so ingestion is
 * suspended (the API key may already be revoked server-side, in which case
 * this is a no-op). Never deletes options on other plugins or MetriXs data —
 * historical analytics stay in the merchant's MetriXs account.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$mxcoan_settings = get_option( 'mxcoan_settings', array() );
$mxcoan_api_key  = is_array( $mxcoan_settings ) && isset( $mxcoan_settings['api_key'] ) ? (string) $mxcoan_settings['api_key'] : '';
$mxcoan_api_base = is_array( $mxcoan_settings ) && isset( $mxcoan_settings['api_base'] ) ? (string) $mxcoan_settings['api_base'] : 'https://app.metrixs.eu';

if ( '' !== $mxcoan_api_key ) {
	wp_remote_post(
		rtrim( $mxcoan_api_base, '/' ) . '/api/integrations/wordpress/uninstall',
		array(
			'timeout' => 5,
			'headers' => array(
				'Content-Type'  => 'application/json',
				'Authorization' => 'Bearer ' . $mxcoan_api_key,
			),
			'body'    => '{}',
		)
	);
}

delete_option( 'mxcoan_settings' );
