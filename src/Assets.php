<?php
/**
 * Front-end tracker script injection.
 *
 * Injects <script defer data-domain="…" src="…/tracker.js?v=…"> into <head>,
 * but ONLY after the site owner opts in: tracking is enabled in the settings
 * AND the site is connected (API key + Connect & verify). Activation alone
 * injects nothing and makes no remote requests.
 * The tracker itself sets no cookies and needs no consent banner.
 *
 * Why wp_head instead of wp_enqueue_script: the tracker is configured via a
 * data-domain attribute on the script tag, which wp_enqueue_script cannot
 * emit. The output is fully escaped and passed through a filter, matching the
 * snippet the MetriXs dashboard shows (so plugin + snippet stay in sync; the
 * tracker's own load-once guard also prevents double counting if both are
 * present).
 */

namespace Mxcoan\Analytics;

defined( 'ABSPATH' ) || exit;

class Assets {

	public function __construct() {
		add_action( 'wp_head', array( $this, 'inject_tracker' ), 1 );
	}

	/**
	 * True when the current visitor should NOT be tracked.
	 *
	 * @return bool
	 */
	private function is_excluded() {
		$settings = \mxcoan_get_settings();

		if ( ! empty( $settings['exclude_logged_in'] ) && is_user_logged_in() ) {
			return true;
		}

		if ( is_user_logged_in() && ! empty( $settings['exclude_roles'] ) ) {
			$user = wp_get_current_user();
			// phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition -- WP style for foreach + break.
			foreach ( (array) $settings['exclude_roles'] as $role ) {
				if ( in_array( $role, (array) $user->roles, true ) ) {
					return true;
				}
			}
		}

		/**
		 * Filter whether the current visitor is excluded from tracking.
		 *
		 * @param bool $excluded Whether the visitor is excluded.
		 */
		return (bool) apply_filters( 'mxcoan_exclude_visitor', false );
	}

	/**
	 * Echo the tracker script tag.
	 *
	 * @return void
	 */
	public function inject_tracker() {
		$settings = \mxcoan_get_settings();
		$domain   = $settings['domain'];

		if ( empty( $domain ) ) {
			return;
		}

		// Opt-in gate. Nothing is loaded from or sent to MetriXs until the site
		// owner has explicitly enabled tracking AND connected the site (pasted
		// an API key and completed Connect & verify). This also means activating
		// the plugin alone never makes a remote request.
		if (
			empty( $settings['tracking_enabled'] )
			|| empty( $settings['api_key'] )
			|| empty( $settings['connected'] )
		) {
			return;
		}

		if ( defined( 'MXCOAN_DISABLE_TRACKING' ) && MXCOAN_DISABLE_TRACKING ) {
			return;
		}

		if ( $this->is_excluded() ) {
			return;
		}

		$src = sprintf(
			'%s/tracker.js?v=%s',
			rtrim( $settings['api_base'], '/' ),
			esc_js( MXCOAN_TRACKER_VERSION )
		);

		$attributes = array(
			'defer'       => true,
			'data-domain' => $domain,
			'src'         => $src,
		);

		/**
		 * Filter the tracker <script> attributes before rendering.
		 *
		 * @param array<string, mixed> $attributes The script attributes.
		 */
		$attributes = apply_filters( 'mxcoan_script_attributes', $attributes );

		// Rebuild the attributes defensively — filter consumers may add any key.
		$html = '<script';
		foreach ( $attributes as $key => $value ) {
			$key = sanitize_key( $key );
			if ( '' === $key ) {
				continue;
			}
			if ( is_bool( $value ) ) {
				$html .= $value ? ' ' . $key : '';
				continue;
			}
			$html .= sprintf( ' %s="%s"', $key, esc_attr( (string) $value ) );
		}
		$html .= '></script>' . "\n";

		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with esc_attr above.
	}
}
