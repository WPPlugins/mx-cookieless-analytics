<?php
/**
 * WooCommerce commerce events (server-side).
 *
 * Fires the three generic commerce custom events documented at
 * docs.metrixs.eu / features/commerce:
 *
 *   checkout_started   — visitor enters checkout (client-reachable page load)
 *   payment_submitted  — order created / payment submitted
 *   order_completed    — order reaches processing or completed status
 *
 * All three POST to /api/event with the site-scoped API key (the existing
 * server-side ingest path: bot detection is skipped for key-authenticated
 * requests). Revenue is normalized to EUR by the MetriXs API using the
 * `currency` prop, so any WooCommerce currency works.
 */

namespace Mxcoan\Analytics;

defined( 'ABSPATH' ) || exit;

class Woo {

	public function __construct() {
		add_action( 'init', array( $this, 'maybe_register_hooks' ) );
	}

	/**
	 * Register WooCommerce hooks only when WooCommerce is active and the
	 * merchant enabled commerce tracking in the plugin settings.
	 *
	 * @return void
	 */
	public function maybe_register_hooks() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		$settings = \mxcoan_get_settings();
		if ( empty( $settings['woocommerce'] ) || '' === $settings['api_key'] ) {
			return;
		}

		// checkout_started: first checkout page view per session.
		add_action( 'template_redirect', array( $this, 'checkout_started' ) );

		// payment_submitted: classic checkout order creation (payment submitted
		// to the gateway; the gateway may still redirect away and back).
		add_action( 'woocommerce_checkout_order_processed', array( $this, 'payment_submitted' ) );
		// Store API (block-based) checkout equivalent.
		add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'payment_submitted' ) );

		// order_completed: order reaches a paid status (processing|completed).
		// Covers gateway webhooks for redirect-based payments (iDEAL, etc.).
		$action = function ( $order_id ) {
			$this->order_completed( (int) $order_id );
		};
		add_action( 'woocommerce_order_status_processing', $action );
		add_action( 'woocommerce_order_status_completed', $action );
	}

	/**
	 * POST an event to /api/event (server-side path, Bearer key).
	 *
	 * @param string                $name Event name.
	 * @param array<string, mixed>  $props Event properties.
	 * @param string|null           $url Page URL (optional).
	 * @return void
	 */
	private function send_event( $name, $props = array(), $url = null ) {
		$settings = \mxcoan_get_settings();
		$domain   = (string) ( $settings['domain'] ?? '' );
		$api_key  = (string) ( $settings['api_key'] ?? '' );
		$api_base = rtrim( (string) ( $settings['api_base'] ?? '' ), '/' );

		if ( '' === $domain || '' === $api_key ) {
			return;
		}

		// Body shape mirrors the tracker payload (`n`, `u`, `d`, `p`).
		$body = array(
			'n' => $name,
			'u' => $url ?? home_url( '/' ),
			'd' => $domain,
			'p' => $props,
		);

		wp_remote_post(
			$api_base . '/api/event',
			array(
				'timeout'  => 8,
				'blocking' => false, // Fire-and-forget: never slow the checkout.
				'headers'  => array(
					// text/plain matches the tracker and avoids CORS preflight.
					'Content-Type'  => 'text/plain',
					'Authorization' => 'Bearer ' . $api_key,
				),
				'body'     => wp_json_encode( $body ),
			)
		);
	}

	/**
	 * checkout_started — fires once per session on the checkout page.
	 *
	 * @return void
	 */
	public function checkout_started() {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() ) {
			return;
		}
		if ( is_order_received_page() ) {
			return;
		}

		// Once per session (a visitor may reload the checkout freely).
		if ( WC()->session ) {
			if ( WC()->session->get( 'mxcoan_checkout_started' ) ) {
				return;
			}
			WC()->session->set( 'mxcoan_checkout_started', 1 );
		}

		$total    = 0.0;
		$currency = get_woocommerce_currency();
		if ( function_exists( 'WC' ) && WC()->cart ) {
			$total = (float) WC()->cart->get_total( 'edit' );
		}

		$this->send_event(
			'checkout_started',
			array(
				'total'    => $total,
				'currency' => $currency,
			),
			wc_get_checkout_url()
		);
	}

	/**
	 * payment_submitted — the visitor submitted the checkout form.
	 *
	 * @param int $order_id Order id.
	 * @return void
	 */
	public function payment_submitted( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof \WC_Order ) {
			return;
		}

		$this->send_event(
			'payment_submitted',
			array(
				'order_id' => (string) $order->get_id(),
			),
			$order->get_checkout_order_received_url()
		);
	}

	/**
	 * order_completed — a paid status was reached. Deduped per order + status
	 * via order meta so webhooks + status flips never double-count.
	 *
	 * @param int $order_id Order id.
	 * @return void
	 */
	public function order_completed( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof \WC_Order ) {
			return;
		}

		// Dedupe: only the first paid transition per order fires.
		if ( $order->get_meta( '_mxcoan_order_completed' ) ) {
			return;
		}

		$items = array();
		foreach ( $order->get_items() as $item ) {
			if ( ! $item instanceof \WC_Order_Item_Product ) {
				continue;
			}
			$items[] = array(
				'title'    => $item->get_name(),
				'quantity' => (int) $item->get_quantity(),
				'price'    => (float) $order->get_item_total( $item, true ),
			);
		}

		$this->send_event(
			'order_completed',
			array(
				'total'    => (float) $order->get_total(),
				'currency' => $order->get_currency(),
				'order_id' => (string) $order->get_id(),
				'items'    => wp_json_encode( $items ),
			),
			$order->get_checkout_order_received_url()
		);

		$order->update_meta_data( '_mxcoan_order_completed', 1 );
		$order->save();
	}
}
