<?php
defined( 'ABSPATH' ) || exit;

/**
 * Webhook Stripe: zapisuje opłacone zamówienia, odnowienia i zmiany subskrypcji oraz zwroty.
 * Każde zdarzenie jest weryfikowane podpisem, a sekret musi pasować do trybu zdarzenia (test / na żywo).
 */
class Lejek_Webhook {

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes() {
		register_rest_route(
			'lejek/v1',
			'/stripe/webhook',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'handle' ),
				'permission_callback' => '__return_true', // Autoryzacja = podpis Stripe poniżej.
			)
		);
	}

	public static function handle( WP_REST_Request $request ) {
		$payload  = $request->get_body();
		$header   = $request->get_header( 'stripe-signature' );
		$verified = '';
		foreach ( array( 'live', 'test' ) as $secret_mode ) {
			$secret = Lejek_Settings::webhook_secret( $secret_mode );
			if ( $secret && Lejek_Stripe::verify_signature( $payload, $header, $secret ) ) {
				$verified = $secret_mode;
				break;
			}
		}
		if ( ! $verified ) {
			return new WP_REST_Response( array( 'error' => 'invalid_signature' ), 400 );
		}

		$event = json_decode( $payload, true );
		if ( ! is_array( $event ) || empty( $event['type'] ) ) {
			return new WP_REST_Response( array( 'error' => 'invalid_payload' ), 400 );
		}
		$mode = empty( $event['livemode'] ) ? 'test' : 'live';
		if ( $mode !== $verified ) {
			// Np. ktoś zna sekret testowy i podszywa się pod prawdziwą płatność albo sekrety są zamienione miejscami.
			// Odrzucamy; Stripe ponawia webhooki przez 3 dni, więc po poprawce nic nie przepadnie.
			Lejek_Security::raise( 'webhook', sprintf( 'Odrzucono zdarzenie Stripe w trybie „%s” podpisane sekretem webhooka z trybu „%s”. Sprawdź w Ustawieniach, czy sekrety webhooków nie są zamienione miejscami.', $mode, $verified ) );
			return new WP_REST_Response( array( 'error' => 'mode_mismatch' ), 400 );
		}
		$object  = isset( $event['data']['object'] ) && is_array( $event['data']['object'] ) ? $event['data']['object'] : array();
		$created = isset( $event['created'] ) ? (int) $event['created'] : 0;

		switch ( $event['type'] ) {
			case 'checkout.session.completed':
			case 'checkout.session.async_payment_succeeded':
				$paid = isset( $object['payment_status'] ) && in_array( $object['payment_status'], array( 'paid', 'no_payment_required' ), true );
				if ( $paid ) {
					Lejek_Orders::create_from_session( $object, $mode );
				}
				break;

			case 'charge.refunded':
				Lejek_Orders::refund_from_charge( $object, $mode );
				break;

			case 'invoice.paid':
				Lejek_Orders::invoice_paid( $object, $mode, $created );
				Lejek_Checkout::describe_invoice_payment( $object, $mode );
				break;

			case 'invoice.payment_failed':
				Lejek_Orders::invoice_failed( $object, $mode, $created );
				Lejek_Checkout::describe_invoice_payment( $object, $mode );
				break;

			case 'customer.subscription.updated':
				Lejek_Orders::subscription_changed( $object, $mode, false, $created );
				break;

			case 'customer.subscription.deleted':
				Lejek_Orders::subscription_changed( $object, $mode, true, $created );
				break;
		}

		return new WP_REST_Response( array( 'received' => true ), 200 );
	}
}
