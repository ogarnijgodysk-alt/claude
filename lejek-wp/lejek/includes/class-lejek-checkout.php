<?php
defined( 'ABSPATH' ) || exit;

/**
 * Kasa: link /?lejek_checkout=adres-produktu tworzy sesję Stripe Checkout i przekierowuje do płatności.
 * Endpoint REST z liczbą wolnych miejsc dla licznika na stronie sprzedażowej.
 */
class Lejek_Checkout {

	/** Ile razy na godzinę jeden klient może otworzyć kasę (zwykły klient: 1–3 razy). */
	const LIMIT_PER_HOUR = 20;

	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'maybe_start' ), 1 );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes() {
		register_rest_route(
			'lejek/v1',
			'/availability/(?P<slug>[a-z0-9-]+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'availability' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	public static function availability( WP_REST_Request $request ) {
		$product = Lejek_Products::get_by_slug( $request['slug'] );
		if ( ! $product ) {
			return new WP_REST_Response( array( 'error' => 'not_found' ), 404 );
		}
		$a   = Lejek_Products::availability( $product->ID );
		$res = new WP_REST_Response(
			array(
				'capacity'     => $a['capacity'],
				'sold'         => $a['sold'],
				'left'         => $a['left'],
				'open'         => null !== $a['slot'],
				'reservation'  => null !== $a['slot'] && $a['slot'] !== $a['month'],
				'month'        => $a['month'],
				'next_month'   => $a['next_month'],
				'checkout_url' => Lejek_Products::buy_url( $product->ID ),
			)
		);
		$res->header( 'Cache-Control', 'no-store, max-age=0' );
		return $res;
	}

	public static function maybe_start() {
		if ( empty( $_GET['lejek_checkout'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		if ( ! is_string( $_GET['lejek_checkout'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			wp_die( esc_html__( 'This product is not available.', 'lejek' ), '', array( 'response' => 404 ) );
		}
		nocache_headers();

		// Przeglądarki i komunikatory czasem „podglądają” linki z wyprzedzeniem; nie zakładamy wtedy płatności.
		$purpose = strtolower( ( isset( $_SERVER['HTTP_SEC_PURPOSE'] ) ? $_SERVER['HTTP_SEC_PURPOSE'] : '' ) . ( isset( $_SERVER['HTTP_PURPOSE'] ) ? $_SERVER['HTTP_PURPOSE'] : '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( false !== strpos( $purpose, 'prefetch' ) ) {
			status_header( 204 );
			exit;
		}

		$slug    = sanitize_title( wp_unslash( $_GET['lejek_checkout'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$product = Lejek_Products::get_by_slug( $slug );
		if ( ! $product ) {
			wp_die( esc_html__( 'This product is not available.', 'lejek' ), '', array( 'response' => 404 ) );
		}

		$back = wp_get_referer();
		if ( ! $back ) {
			$back = home_url( '/' );
		}

		$av = Lejek_Products::availability( $product->ID );
		if ( null === $av['slot'] ) {
			wp_safe_redirect( add_query_arg( 'lejek_soldout', empty( $av['single_use'] ) ? '1' : 'used', $back ) );
			exit;
		}

		// Boty testujące skradzione karty otwierają setki kas. Klient poprawia błędy w karcie na stronie Stripe,
		// więc ten limit go nie dotyczy.
		if ( Lejek_Security::over_limit( 'checkout', (int) apply_filters( 'lejek_checkout_limit', self::LIMIT_PER_HOUR ), HOUR_IN_SECONDS, 300 ) ) {
			wp_die( esc_html__( 'Too many attempts. Please try again in a few minutes.', 'lejek' ), '', array( 'response' => 429, 'back_link' => true ) );
		}

		$session = self::create_session( $product->ID, $av['slot'], $back );
		if ( is_wp_error( $session ) ) {
			error_log( 'Lejek checkout: ' . $session->get_error_message() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
			wp_die( esc_html__( 'Checkout is temporarily unavailable. Please try again in a few minutes.', 'lejek' ), '', array( 'response' => 503, 'back_link' => true ) );
		}

		$utm = Lejek_Frontend::utm();
		Lejek_Events::log(
			'checkout_start',
			array(
				'product_id'   => $product->ID,
				'visitor'      => Lejek_Frontend::visitor(),
				'utm_source'   => $utm['source'],
				'utm_campaign' => $utm['campaign'],
			)
		);

		wp_redirect( $session['url'], 303 ); // phpcs:ignore WordPress.Security.SafeRedirect -- adres płatności Stripe.
		exit;
	}

	/**
	 * @return array|WP_Error Sesja Stripe Checkout.
	 */
	public static function create_session( $product_id, $slot, $back, $retry = true ) {
		$price = Lejek_Products::ensure_stripe_price( $product_id );
		if ( is_wp_error( $price ) ) {
			return $price;
		}

		$setup = Lejek_Products::ensure_setup_price( $product_id );
		if ( is_wp_error( $setup ) ) {
			return $setup;
		}

		$thanks = Lejek_Products::thankyou_url( $product_id );
		$utm    = Lejek_Frontend::utm();
		$site   = Lejek_Orders::site_host();
		$desc   = self::stripe_description( $product_id );
		$tags   = array(
			'lejek_product' => $product_id,
			'lejek_site'    => $site,
			'lejek_name'    => mb_substr( $desc, 0, 450 ),
		);

		$items = array(
			array(
				'price'    => $price,
				'quantity' => 1,
			),
		);
		if ( $setup ) {
			$items[] = array(
				'price'    => $setup,
				'quantity' => 1,
			);
		}

		$params = array(
			'line_items'                 => $items,
			'success_url'                => $thanks . ( false === strpos( $thanks, '?' ) ? '?' : '&' ) . 'session_id={CHECKOUT_SESSION_ID}',
			'cancel_url'                 => $back,
			'phone_number_collection'    => array( 'enabled' => true ),
			'billing_address_collection' => 'auto',
			'locale'                     => 'auto',
			'client_reference_id'        => 'lejek-' . $product_id,
			'metadata'                   => array(
				'lejek_product' => $product_id,
				'lejek_name'    => mb_substr( $desc, 0, 450 ),
				'lejek_slot'    => $slot,
				'lejek_site'    => $site,
				'lejek_vid'     => Lejek_Frontend::visitor(),
				'utm_source'    => $utm['source'],
				'utm_medium'    => $utm['medium'],
				'utm_campaign'  => $utm['campaign'],
			),
		);
		if ( Lejek_Products::is_subscription( $product_id ) ) {
			// Subskrypcja: Stripe sam zakłada klienta, zapisuje kartę i pobiera kolejne płatności.
			$params['mode']              = 'subscription';
			$params['subscription_data'] = array(
				'description' => $desc,
				'metadata'    => $tags,
			);
			$trial                       = Lejek_Products::trial_days( $product_id );
			if ( $trial ) {
				$params['subscription_data']['trial_period_days'] = $trial;
			}
		} else {
			$params['mode']              = 'payment';
			$params['customer_creation'] = 'always';
			// Zapisana karta pozwoli na upsell jednym kliknięciem zaraz po zakupie.
			$params['payment_intent_data'] = array(
				'setup_future_usage' => 'off_session',
				'description'        => $desc,
				'metadata'           => $tags,
			);
		}
		$params = apply_filters( 'lejek_checkout_params', $params, $product_id );

		$session = Lejek_Stripe::request( 'POST', 'checkout/sessions', $params );
		if ( is_wp_error( $session ) && $retry && false !== stripos( $session->get_error_message(), 'No such price' ) ) {
			// Np. po zmianie konta Stripe albo usunięciu ceny w Stripe: zakładamy ceny od nowa.
			Lejek_Products::reset_stripe( $product_id );
			return self::create_session( $product_id, $slot, $back, false );
		}
		if ( ! is_wp_error( $session ) && empty( $session['url'] ) ) {
			return new WP_Error( 'lejek_stripe', 'Stripe nie zwrócił adresu płatności.' );
		}
		return $session;
	}

	/**
	 * Opis płatności w Stripe (kolumna „Description” w Płatnościach): nazwa produktu,
	 * np. „AI Marketing Growth – Starter – Royce Howard”, żeby od razu było widać, czyj to link.
	 */
	public static function stripe_description( $product_id ) {
		$name = trim( wp_strip_all_tags( html_entity_decode( (string) get_post_field( 'post_title', $product_id, 'raw' ), ENT_QUOTES, 'UTF-8' ) ) );
		if ( '' === $name ) {
			$name = 'Lejek #' . (int) $product_id;
		}
		return mb_substr( $name, 0, 300 );
	}

	/**
	 * Abonament: kasa Stripe nie pozwala ustawić opisu płatności faktury, więc dopisujemy go po zdarzeniu faktury
	 * (opłaconej albo nieudanej próby). Dotyczy tylko subskrypcji z tej wtyczki i tej domeny; błąd niczego nie psuje.
	 */
	public static function describe_invoice_payment( array $inv, $mode ) {
		$meta = array();
		if ( isset( $inv['parent']['subscription_details']['metadata'] ) && is_array( $inv['parent']['subscription_details']['metadata'] ) ) {
			$meta = $inv['parent']['subscription_details']['metadata'];
		} elseif ( isset( $inv['subscription_details']['metadata'] ) && is_array( $inv['subscription_details']['metadata'] ) ) {
			$meta = $inv['subscription_details']['metadata'];
		}
		if ( empty( $meta['lejek_product'] ) || empty( $inv['id'] ) ) {
			return;
		}
		if ( isset( $meta['lejek_site'] ) && Lejek_Orders::site_host() !== (string) $meta['lejek_site'] ) {
			return;
		}
		$product_id = (int) $meta['lejek_product'];
		if ( Lejek_Products::CPT !== get_post_type( $product_id ) ) {
			return;
		}
		$desc = ! empty( $meta['lejek_name'] ) ? sanitize_text_field( (string) $meta['lejek_name'] ) : self::stripe_description( $product_id );

		$intents = array();
		if ( ! empty( $inv['payment_intent'] ) && is_string( $inv['payment_intent'] ) ) {
			$intents[] = $inv['payment_intent']; // Starsze wersje API Stripe.
		} else {
			$list = Lejek_Stripe::request( 'GET', 'invoice_payments', array( 'invoice' => (string) $inv['id'], 'limit' => 5 ), $mode, null, false );
			if ( ! is_wp_error( $list ) && isset( $list['data'] ) && is_array( $list['data'] ) ) {
				foreach ( $list['data'] as $row ) {
					if ( isset( $row['payment']['payment_intent'] ) && is_string( $row['payment']['payment_intent'] ) ) {
						$intents[] = $row['payment']['payment_intent'];
					}
				}
			}
		}
		foreach ( array_unique( $intents ) as $pi ) {
			if ( ! preg_match( '/^pi_[A-Za-z0-9]+$/', $pi ) ) {
				continue;
			}
			$res = Lejek_Stripe::request( 'POST', 'payment_intents/' . $pi, array( 'description' => $desc ), $mode, null, false );
			if ( is_wp_error( $res ) ) {
				error_log( 'Lejek: nie udało się dopisać opisu płatności ' . $pi . ': ' . $res->get_error_message() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
			}
		}
	}
}
