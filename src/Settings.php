<?php
/**
 * Admin settings page (Settings → MX Cookieless Analytics).
 *
 * Uses the WordPress Settings API for the form fields, plus custom admin-post
 * handlers (Connect.php) for the connect/disconnect flow (which needs to POST
 * to the MetriXs API between save and redirect — not possible in a plain
 * Settings API round-trip).
 */

namespace Mxcoan\Analytics;

defined( 'ABSPATH' ) || exit;

class Settings {

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_styles' ) );
	}

	/**
	 * @return void
	 */
	public function register_menu() {
		add_options_page(
			__( 'MX Cookieless Analytics', 'mx-cookieless-analytics' ),
			__( 'MX Cookieless Analytics', 'mx-cookieless-analytics' ),
			'manage_options',
			'mxcoan-analytics',
			array( $this, 'render_page' )
		);
	}

	/**
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public function enqueue_styles( $hook ) {
		if ( 'settings_page_mxcoan-analytics' !== $hook ) {
			return;
		}
		wp_enqueue_style(
			'mxcoan-admin',
			MXCOAN_PLUGIN_URL . 'assets/css/settings.css',
			array(),
			MXCOAN_VERSION
		);
	}

	/**
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings   = \mxcoan_get_settings();
		$status     = Connect::fetch_status();
		// Flash message after the connect/disconnect redirect. The redirect
		// carries a mxcoan_msg nonce (set by Connect.php) so this GET param
		// can't be forged by a third party.
		$flash      = '';
		if ( isset( $_GET['mxcoan_connect'] ) && isset( $_GET['mxcoan_msg'] ) ) {
			$nonce = sanitize_text_field( wp_unslash( $_GET['mxcoan_msg'] ) );
			if ( wp_verify_nonce( $nonce, 'mxcoan_flash' ) ) {
				$flash = sanitize_key( wp_unslash( $_GET['mxcoan_connect'] ) );
			}
		}
		$connected  = ! empty( $settings['connected'] );
		$dash_url   = trailingslashit( $settings['api_base'] ) . '?utm_source=wordpress';
		// Account creation deep-link: registers the WordPress origin so the
		// dashboard onboarding wizard offers the skip-DNS/plugin flow (the
		// plugin verifies the site itself, no DNS record needed).
		$signup_url = rtrim( (string) $settings['api_base'], '/' ) . '/register?via=wordpress';
		$wc_active  = class_exists( 'WooCommerce' );
		?>
		<div class="wrap mxcoan-settings">
			<h1><?php esc_html_e( 'MX Cookieless Analytics', 'mx-cookieless-analytics' ); ?></h1>

			<?php if ( 'connected' === $flash ) : ?>
				<div class="notice notice-success"><p><?php esc_html_e( 'Site connected. Tracking is live, no consent banner needed (MetriXs sets no cookies).', 'mx-cookieless-analytics' ); ?></p></div>
			<?php elseif ( 'oauth_failed' === $flash ) : ?>
				<div class="notice notice-error"><p><?php esc_html_e( 'One-click connect did not complete (the request expired or was already used). Please try “Connect with MetriXs” again.', 'mx-cookieless-analytics' ); ?></p></div>
			<?php elseif ( 'verify_failed' === $flash ) : ?>
				<div class="notice notice-error"><p><?php esc_html_e( 'Verification failed: MetriXs could not read the challenge token from your site. Check that permalinks are enabled (the REST route /wp-json/mxcoan/v1/challenge must be reachable) and that your site is publicly accessible, then try again.', 'mx-cookieless-analytics' ); ?></p></div>
			<?php elseif ( 'challenge_failed' === $flash ) : ?>
				<div class="notice notice-error"><p><?php esc_html_e( 'Could not request a challenge from the MetriXs API. Check your API key and the API URL.', 'mx-cookieless-analytics' ); ?></p></div>
			<?php elseif ( 'disconnected' === $flash ) : ?>
				<div class="notice notice-warning"><p><?php esc_html_e( 'Site disconnected. Tracking is paused until you connect again.', 'mx-cookieless-analytics' ); ?></p></div>
			<?php endif; ?>

			<p>
				<?php
				printf(
					/* translators: %s: link to the MetriXs dashboard */
					esc_html__( 'Cookieless, privacy-friendly analytics, hosted in the EU. Easiest setup: click “Connect with MetriXs” below, create your account, and the plugin connects + verifies this site automatically. Prefer manual setup? Create a site in your %s, add the domain below, create a site API key (Settings → Sites → API keys) and paste it here.', 'mx-cookieless-analytics' ),
					'<a href="' . esc_url( $signup_url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'MetriXs dashboard', 'mx-cookieless-analytics' ) . '</a>'
				);
				?>
			</p>

			<form method="post" action="options.php">
				<?php settings_fields( 'mxcoan_settings' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Enable tracking', 'mx-cookieless-analytics' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="mxcoan_settings[tracking_enabled]" value="1" <?php checked( ! empty( $settings['tracking_enabled'] ) ); ?> />
								<?php esc_html_e( 'Load the analytics tracker on this site', 'mx-cookieless-analytics' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'Off by default. Nothing is loaded from or sent to MetriXs until this is enabled AND the site is connected below. Connecting also turns this on.', 'mx-cookieless-analytics' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="mxcoan-domain"><?php esc_html_e( 'Site domain', 'mx-cookieless-analytics' ); ?></label></th>
						<td>
							<input type="text" id="mxcoan-domain" name="mxcoan_settings[domain]" value="<?php echo esc_attr( $settings['domain'] ); ?>" class="regular-text" placeholder="example.com" />
							<p class="description"><?php esc_html_e( 'The domain registered in MetriXs. Defaults to this site’s hostname.', 'mx-cookieless-analytics' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="mxcoan-api-base"><?php esc_html_e( 'MetriXs URL', 'mx-cookieless-analytics' ); ?></label></th>
						<td>
							<input type="text" id="mxcoan-api-base" name="mxcoan_settings[api_base]" value="<?php echo esc_attr( $settings['api_base'] ); ?>" class="regular-text" />
							<p class="description"><?php esc_html_e( 'Only change this if you were given a different MetriXs URL.', 'mx-cookieless-analytics' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="mxcoan-api-key"><?php esc_html_e( 'Site API key', 'mx-cookieless-analytics' ); ?></label></th>
						<td>
							<input type="password" id="mxcoan-api-key" name="mxcoan_settings[api_key]" value="<?php echo esc_attr( $settings['api_key'] ); ?>" class="regular-text" autocomplete="off" placeholder="mtx_live_…" />
							<p class="description"><?php esc_html_e( 'Create one in the MetriXs dashboard: Settings → Sites → API keys. Shown once, so copy it right away.', 'mx-cookieless-analytics' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Tracking exclusions', 'mx-cookieless-analytics' ); ?></th>
						<td>
							<fieldset>
								<legend class="screen-reader-text"><span><?php esc_html_e( 'Tracking exclusions', 'mx-cookieless-analytics' ); ?></span></legend>
								<label>
									<input type="checkbox" name="mxcoan_settings[exclude_logged_in]" value="1" <?php checked( ! empty( $settings['exclude_logged_in'] ) ); ?> />
									<?php esc_html_e( 'Exclude all logged-in visitors', 'mx-cookieless-analytics' ); ?>
								</label>
								<p class="description"><?php esc_html_e( 'Or exclude specific roles below (default: administrators).', 'mx-cookieless-analytics' ); ?></p>
								<?php foreach ( get_editable_roles() as $role_key => $role_info ) : ?>
									<label class="mxcoan-role">
										<input type="checkbox" name="mxcoan_settings[exclude_roles][]" value="<?php echo esc_attr( $role_key ); ?>" <?php checked( in_array( $role_key, (array) $settings['exclude_roles'], true ) ); ?> />
										<?php echo esc_html( translate_user_role( $role_info['name'] ) ); ?>
									</label>
								<?php endforeach; ?>
							</fieldset>
						</td>
					</tr>
					<?php if ( $wc_active ) : ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'WooCommerce', 'mx-cookieless-analytics' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="mxcoan_settings[woocommerce]" value="1" <?php checked( ! empty( $settings['woocommerce'] ) ); ?> />
								<?php esc_html_e( 'Track revenue, conversion funnel and top products (checkout_started, payment_submitted, order_completed)', 'mx-cookieless-analytics' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'Fires the events server-side, so redirect-based payment methods (iDEAL, Bancontact) are captured too. Requires the site API key. MetriXs converts revenue to EUR automatically and shows it in your display currency.', 'mx-cookieless-analytics' ); ?></p>
						</td>
					</tr>
					<?php endif; ?>
				</table>
				<?php submit_button(); ?>
			</form>

			<hr />

			<h2><?php esc_html_e( 'Site verification', 'mx-cookieless-analytics' ); ?></h2>
			<?php if ( $connected ) : ?>
				<p>
					<span class="mxcoan-badge mxcoan-badge-ok"><?php esc_html_e( 'Connected', 'mx-cookieless-analytics' ); ?></span>
					<?php
					if ( $status && ! empty( $status['verified'] ) ) {
						echo '<span class="mxcoan-badge mxcoan-badge-ok">' . esc_html__( 'Verified', 'mx-cookieless-analytics' ) . '</span>';
					} elseif ( null !== $status ) {
						echo '<span class="mxcoan-badge mxcoan-badge-warn">' . esc_html__( 'Not verified, reconnect', 'mx-cookieless-analytics' ) . '</span>';
					}
					if ( $status && ! empty( $status['commerce'] ) ) {
						echo ' <span class="mxcoan-badge">' . esc_html__( 'Commerce on', 'mx-cookieless-analytics' ) . '</span>';
					}
					?>
				</p>
			<?php else : ?>
				<p>
					<span class="mxcoan-badge mxcoan-badge-warn"><?php esc_html_e( 'Not connected', 'mx-cookieless-analytics' ); ?></span>
					<?php esc_html_e( 'Save your API key first, then connect. This verifies your site with MetriXs automatically (no DNS records needed).', 'mx-cookieless-analytics' ); ?>
				</p>
			<?php endif; ?>

			<?php if ( ! $connected ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-bottom:6px">
					<input type="hidden" name="action" value="mxcoan_oauth_start" />
					<?php wp_nonce_field( 'mxcoan_oauth_start', 'mxcoan_nonce' ); ?>
					<?php submit_button( __( 'Connect with MetriXs', 'mx-cookieless-analytics' ), 'primary', 'submit', false ); ?>
				</form>
				<p class="description"><?php esc_html_e( 'Recommended. Opens MetriXs to create (or open) your account and connects + verifies this site automatically. No API key copying.', 'mx-cookieless-analytics' ); ?></p>
				<p class="description"><strong><?php esc_html_e( 'Or connect manually with an API key:', 'mx-cookieless-analytics' ); ?></strong></p>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="mxcoan_connect" />
				<input type="hidden" name="mxcoan_domain" value="<?php echo esc_attr( $settings['domain'] ); ?>" />
				<input type="hidden" name="mxcoan_api_key" value="<?php echo esc_attr( $settings['api_key'] ); ?>" />
				<?php wp_nonce_field( Connect::NONCE_ACTION, 'mxcoan_nonce' ); ?>
				<?php submit_button( __( 'Connect & verify site', 'mx-cookieless-analytics' ), 'primary', 'submit', false ); ?>
			</form>

			<?php if ( $connected ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:8px">
				<input type="hidden" name="action" value="mxcoan_disconnect" />
				<?php wp_nonce_field( Connect::NONCE_ACTION, 'mxcoan_nonce' ); ?>
				<?php submit_button( __( 'Disconnect', 'mx-cookieless-analytics' ), 'delete', 'submit', false ); ?>
			</form>
			<?php endif; ?>

			<p class="description">
				<a href="<?php echo esc_url( $dash_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open the MetriXs dashboard', 'mx-cookieless-analytics' ); ?> ↗</a>
				·
				<a href="https://docs.metrixs.eu/features/wordpress/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Documentation', 'mx-cookieless-analytics' ); ?> ↗</a>
			</p>
		</div>
		<?php
	}
}
