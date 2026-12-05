<?php
defined( 'ABSPATH' ) || exit;

/**
 * Zamówienia: zapis z płatności Stripe, subskrypcje i ich odnowienia, lista w panelu, statusy, zwroty,
 * eksport CSV, powiadomienia.
 */
class Lejek_Orders {

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'admin_post_lejek_order_update', array( __CLASS__, 'handle_update' ) );
		add_action( 'admin_post_lejek_orders_export', array( __CLASS__, 'handle_export' ) );
	}

	public static function statuses() {
		return array(
			'new'       => 'Nowe – do telefonu',
			'contacted' => 'Po rozmowie',
			'done'      => 'Zrealizowane',
			'refunded'  => 'Zwrot',
		);
	}

	/** Statusy subskrypcji (z Stripe, plus „canceling” = klient zrezygnował, działa do końca okresu). */
	public static function sub_statuses() {
		return array(
			'trialing'           => 'przed pierwszą płatnością cykliczną',
			'active'             => 'aktywna',
			'past_due'           => 'zaległa płatność – Stripe ponawia',
			'unpaid'             => 'nieopłacona',
			'canceling'          => 'rezygnacja – działa do końca okresu',
			'canceled'           => 'zakończona',
			'incomplete'         => 'niedokończona',
			'incomplete_expired' => 'wygasła przed opłaceniem',
			'paused'             => 'wstrzymana',
		);
	}

	public static function sub_status_label( $status ) {
		$l = self::sub_statuses();
		return isset( $l[ $status ] ) ? $l[ $status ] : $status;
	}

	/** „$99.00 co miesiąc” z zapisanej kwoty i okresu zamówienia. */
	public static function recurring_label( $o ) {
		$parts = explode( ':', (string) $o->sub_interval );
		return Lejek_Products::money( (int) $o->recurring_amount, $o->currency ) . ' ' . Lejek_Products::interval_label( $parts[0], isset( $parts[1] ) ? (int) $parts[1] : 1 );
	}

	public static function site_host() {
		return (string) wp_parse_url( home_url(), PHP_URL_HOST );
	}

	/* ---------- Dane ---------- */

	public static function get( $id ) {
		global $wpdb;
		$t = Lejek_DB::orders();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	public static function get_by_session( $session_id ) {
		global $wpdb;
		$t = Lejek_DB::orders();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE stripe_session = %s", $session_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	public static function count_slot( $product_id, $slot, $mode ) {
		global $wpdb;
		$t = Lejek_DB::orders();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE product_id = %d AND slot_month = %s AND mode = %s AND status <> 'refunded'", $product_id, $slot, $mode ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/** Opłacone (niezwrócone) zamówienia produktu – do linków jednorazowych. */
	public static function count_product( $product_id, $mode ) {
		global $wpdb;
		$t = Lejek_DB::orders();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE product_id = %d AND mode = %s AND status <> 'refunded'", $product_id, $mode ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	public static function get_by_subscription( $subscription, $mode ) {
		global $wpdb;
		if ( ! $subscription ) {
			return null;
		}
		$t = Lejek_DB::orders();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE stripe_subscription = %s AND mode = %s", $subscription, $mode ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	public static function payments_for( $order_id ) {
		global $wpdb;
		$t = Lejek_DB::payments();
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE order_id = %d ORDER BY id DESC", $order_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	public static function count_new() {
		global $wpdb;
		$t = Lejek_DB::orders();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE status = 'new' AND mode = %s", Lejek_Settings::mode() ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Tworzy zamówienie z opłaconej sesji Stripe Checkout. Bezpieczne do wielokrotnego wywołania
	 * (webhook i strona podziękowania mogą przyjść w dowolnej kolejności).
	 *
	 * @return object|false
	 */
	public static function create_from_session( $s, $mode ) {
		global $wpdb;
		$meta = isset( $s['metadata'] ) && is_array( $s['metadata'] ) ? $s['metadata'] : array();
		if ( empty( $s['id'] ) || empty( $meta['lejek_product'] ) ) {
			return false; // Płatność spoza wtyczki.
		}
		if ( ! empty( $meta['lejek_site'] ) && $meta['lejek_site'] !== self::site_host() ) {
			return false; // Płatność z innej Twojej domeny na tym samym koncie Stripe.
		}
		if ( 0 !== strpos( (string) $s['id'], 'live' === $mode ? 'cs_live_' : 'cs_test_' ) ) {
			return false; // Numer sesji nie pasuje do trybu zdarzenia.
		}
		if ( Lejek_Products::CPT !== get_post_type( (int) $meta['lejek_product'] ) ) {
			return false; // Metadane wskazują coś, co nie jest produktem Lejka.
		}

		$existing = self::get_by_session( $s['id'] );
		if ( $existing ) {
			return $existing;
		}

		$cd         = isset( $s['customer_details'] ) && is_array( $s['customer_details'] ) ? $s['customer_details'] : array();
		$product_id = (int) $meta['lejek_product'];
		$keys       = Lejek_Products::month_keys();
		$now        = current_time( 'mysql', true );
		$is_sub     = isset( $s['mode'] ) && 'subscription' === $s['mode'];
		$sub        = array(
			'kind'                => $is_sub ? 'subscription' : 'one_time',
			'stripe_subscription' => $is_sub && isset( $s['subscription'] ) && is_string( $s['subscription'] ) ? substr( $s['subscription'], 0, 100 ) : '',
			'stripe_invoice'      => isset( $s['invoice'] ) && is_string( $s['invoice'] ) ? substr( $s['invoice'], 0, 100 ) : '',
			'sub_status'          => '',
			'sub_next'            => null,
			'recurring_amount'    => 0,
			'sub_interval'        => '',
		);
		if ( $is_sub ) {
			// Dokładne daty i status przyjdą w kolejnych zdarzeniach Stripe; do tego czasu liczymy je z produktu.
			$interval   = Lejek_Products::interval( $product_id );
			$count      = Lejek_Products::interval_count( $product_id );
			$trial      = Lejek_Products::trial_days( $product_id );
			$next       = $trial ? strtotime( '+' . $trial . ' days' ) : strtotime( '+' . $count . ' ' . $interval );
			$sub['sub_status']       = $trial ? 'trialing' : 'active';
			$sub['sub_next']         = gmdate( 'Y-m-d H:i:s', $next );
			$sub['recurring_amount'] = Lejek_Products::price( $product_id );
			$sub['sub_interval']     = $interval . ':' . $count;
		}

		$row = array(
			'created_at'            => $now,
			'updated_at'            => $now,
			'mode'                  => 'live' === $mode ? 'live' : 'test',
			'status'                => 'new',
			'product_id'            => $product_id,
			'product_name'          => mb_substr( (string) get_the_title( $product_id ), 0, 190 ),
			'slot_month'            => ( isset( $meta['lejek_slot'] ) && preg_match( '/^\d{4}-\d{2}$/', $meta['lejek_slot'] ) ) ? $meta['lejek_slot'] : $keys[0],
			'amount'                => isset( $s['amount_total'] ) ? (int) $s['amount_total'] : 0,
			'currency'              => isset( $s['currency'] ) ? substr( strtolower( $s['currency'] ), 0, 3 ) : 'usd',
			'email'                 => isset( $cd['email'] ) ? sanitize_email( $cd['email'] ) : '',
			'name'                  => isset( $cd['name'] ) ? mb_substr( sanitize_text_field( $cd['name'] ), 0, 190 ) : '',
			'phone'                 => isset( $cd['phone'] ) ? substr( preg_replace( '/[^0-9+]/', '', $cd['phone'] ), 0, 40 ) : '',
			'country'               => isset( $cd['address']['country'] ) ? substr( sanitize_text_field( $cd['address']['country'] ), 0, 2 ) : '',
			'utm_source'            => isset( $meta['utm_source'] ) ? mb_substr( sanitize_text_field( $meta['utm_source'] ), 0, 100 ) : '',
			'utm_medium'            => isset( $meta['utm_medium'] ) ? mb_substr( sanitize_text_field( $meta['utm_medium'] ), 0, 100 ) : '',
			'utm_campaign'          => isset( $meta['utm_campaign'] ) ? mb_substr( sanitize_text_field( $meta['utm_campaign'] ), 0, 100 ) : '',
			'visitor'               => ( isset( $meta['lejek_vid'] ) && preg_match( '/^[a-f0-9]{32}$/', $meta['lejek_vid'] ) ) ? $meta['lejek_vid'] : '',
			'stripe_session'        => substr( (string) $s['id'], 0, 100 ),
			'stripe_payment_intent' => isset( $s['payment_intent'] ) && is_string( $s['payment_intent'] ) ? substr( $s['payment_intent'], 0, 100 ) : '',
			'stripe_customer'       => isset( $s['customer'] ) && is_string( $s['customer'] ) ? substr( $s['customer'], 0, 100 ) : '',
			'note'                  => '',
		) + $sub;

		$inserted = $wpdb->insert( Lejek_DB::orders(), $row );
		if ( ! $inserted ) {
			return self::get_by_session( $s['id'] ); // Zapisało je równolegle drugie wywołanie.
		}
		$id = (int) $wpdb->insert_id;

		Lejek_Events::log(
			'purchase',
			array(
				'product_id' => $product_id,
				'visitor'    => $row['visitor'],
				'utm_source' => $row['utm_source'],
			)
		);
		if ( $row['mode'] === Lejek_Settings::mode() ) {
			self::notify_admin( $id ); // Bez e-maili o zamówieniach testowych, gdy strona działa na żywo.
		}
		do_action( 'lejek_order_created', $id, $row );

		return self::get( $id );
	}

	/**
	 * Zwrot zrobiony w panelu Stripe (zdarzenie charge.refunded). Szuka zamówienia albo odnowienia subskrypcji:
	 * po płatności, po fakturze, a gdy nowsze API Stripe ich nie podaje – po kliencie i kwocie.
	 */
	public static function refund_from_charge( array $c, $mode ) {
		global $wpdb;
		$ot       = Lejek_DB::orders();
		$pt       = Lejek_DB::payments();
		$pi       = isset( $c['payment_intent'] ) && is_string( $c['payment_intent'] ) ? $c['payment_intent'] : '';
		$invoice  = isset( $c['invoice'] ) && is_string( $c['invoice'] ) ? $c['invoice'] : '';
		$customer = isset( $c['customer'] ) && is_string( $c['customer'] ) ? $c['customer'] : '';
		$refunded = isset( $c['amount_refunded'] ) ? (int) $c['amount_refunded'] : 0;
		$amount   = isset( $c['amount'] ) ? (int) $c['amount'] : 0;
		$currency = isset( $c['currency'] ) ? (string) $c['currency'] : 'usd';

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		// Zawsze tylko w trybie zdarzenia: sekret testowy nie może zmienić prawdziwego zamówienia.
		$order = null;
		if ( $pi ) {
			$order = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$ot} WHERE stripe_payment_intent = %s AND mode = %s", $pi, $mode ) );
		}
		if ( ! $order && $invoice ) {
			$order = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$ot} WHERE stripe_invoice = %s AND mode = %s", $invoice, $mode ) );
		}
		if ( $order ) {
			self::refund_order( $order, $refunded, $amount, $currency );
			return;
		}

		$payment = null;
		if ( $pi ) {
			$payment = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$pt} WHERE stripe_payment_intent = %s AND mode = %s", $pi, $mode ) );
		}
		if ( ! $payment && $invoice ) {
			$payment = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$pt} WHERE stripe_invoice = %s AND mode = %s", $invoice, $mode ) );
		}

		if ( ! $payment && ! $order && $customer && $pi ) {
			$subs = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$ot} WHERE stripe_customer = %s AND mode = %s AND kind = 'subscription' ORDER BY id DESC LIMIT 20", $customer, $mode ) );
			foreach ( $subs as $o ) {
				$payment = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$pt} WHERE order_id = %d AND mode = %s AND amount = %d AND stripe_payment_intent = '' AND refunded = 0 ORDER BY id DESC LIMIT 1", $o->id, $mode, $amount ) );
				if ( $payment ) {
					break;
				}
				if ( (int) $o->amount === $amount && '' === $o->stripe_payment_intent && 'refunded' !== $o->status ) {
					$wpdb->update( $ot, array( 'stripe_payment_intent' => $pi ), array( 'id' => $o->id ) ); // Kolejne zwroty tej płatności znajdą je od razu.
					self::refund_order( $o, $refunded, $amount, $currency );
					return;
				}
			}
			if ( $payment ) {
				$wpdb->update( $pt, array( 'stripe_payment_intent' => $pi ), array( 'id' => $payment->id ) );
			}
		}
		// phpcs:enable

		if ( $payment ) {
			$wpdb->update( $pt, array( 'refunded' => min( $refunded, (int) $payment->amount ) ), array( 'id' => $payment->id ) );
			$o = self::get( $payment->order_id );
			if ( $o ) {
				self::add_note( $o, ( $refunded >= $amount ? 'Zwrot odnowienia ' : 'Częściowy zwrot odnowienia ' ) . Lejek_Products::money( $refunded, $currency ) );
			}
		}
	}

	private static function refund_order( $order, $refunded, $amount, $currency ) {
		global $wpdb;
		$full = $amount > 0 && $refunded >= $amount;
		$text = ( $full ? 'Zwrot całości' : 'Częściowy zwrot' ) . ' ' . Lejek_Products::money( $refunded, $currency );
		if ( $full && 'subscription' === $order->kind && 'canceled' !== $order->sub_status ) {
			$text .= ' (zwrot nie anuluje subskrypcji – anuluj ją w Stripe, jeśli trzeba)';
		}
		$data = array(
			'note'       => self::note_line( $order, $text ),
			'updated_at' => current_time( 'mysql', true ),
		);
		if ( $full ) {
			$data['status'] = 'refunded';
		}
		$wpdb->update( Lejek_DB::orders(), $data, array( 'id' => $order->id ) );
	}

	private static function note_line( $order, $text ) {
		return trim( $order->note . "\n" . wp_date( 'Y-m-d H:i' ) . ': ' . $text );
	}

	private static function add_note( $order, $text, $extra = array() ) {
		global $wpdb;
		$wpdb->update(
			Lejek_DB::orders(),
			array(
				'note'       => self::note_line( $order, $text ),
				'updated_at' => current_time( 'mysql', true ),
			) + $extra,
			array( 'id' => $order->id )
		);
	}

	/* ---------- Subskrypcje (zdarzenia Stripe) ---------- */

	/**
	 * Stripe nie gwarantuje kolejności zdarzeń. Status zmieniamy tylko zdarzeniem nowszym niż ostatnie
	 * zapisane, a zakończonej subskrypcji nic już nie wskrzesza.
	 */
	private static function stale( $o, $created ) {
		return 'canceled' === $o->sub_status || ( $created && $created < (int) $o->sub_event_at );
	}

	/** ID subskrypcji z faktury – w starszych i nowszych wersjach API Stripe leży w innym miejscu. */
	private static function invoice_subscription( array $inv ) {
		if ( isset( $inv['subscription'] ) ) {
			if ( is_string( $inv['subscription'] ) ) {
				return $inv['subscription'];
			}
			if ( isset( $inv['subscription']['id'] ) ) {
				return (string) $inv['subscription']['id'];
			}
		}
		if ( isset( $inv['parent']['subscription_details']['subscription'] ) ) {
			$s = $inv['parent']['subscription_details']['subscription'];
			return is_string( $s ) ? $s : ( isset( $s['id'] ) ? (string) $s['id'] : '' );
		}
		return '';
	}

	/** Koniec okresu opłaconego fakturą = data następnej płatności. */
	private static function invoice_period_end( array $inv ) {
		$end = 0;
		if ( isset( $inv['lines']['data'] ) && is_array( $inv['lines']['data'] ) ) {
			foreach ( $inv['lines']['data'] as $line ) {
				if ( isset( $line['period']['end'] ) ) {
					$end = max( $end, (int) $line['period']['end'] );
				}
			}
		}
		return $end ? gmdate( 'Y-m-d H:i:s', $end ) : null;
	}

	/** Opłacona faktura subskrypcji: odnowienie zapisujemy jako płatność (pierwszą płatność ma już zamówienie). */
	public static function invoice_paid( array $inv, $mode, $created = 0 ) {
		global $wpdb;
		$o = self::get_by_subscription( self::invoice_subscription( $inv ), $mode );
		if ( ! $o || empty( $inv['id'] ) ) {
			return; // Subskrypcja spoza wtyczki albo z innej domeny.
		}
		$stale = self::stale( $o, (int) $created );
		$reason = isset( $inv['billing_reason'] ) ? (string) $inv['billing_reason'] : '';
		$pi     = isset( $inv['payment_intent'] ) && is_string( $inv['payment_intent'] ) ? $inv['payment_intent'] : '';
		$next   = self::invoice_period_end( $inv );
		$update = array( 'updated_at' => current_time( 'mysql', true ) );
		if ( ! $stale ) {
			// Płatność zapisujemy zawsze, ale status tylko ze zdarzenia nowszego niż ostatnie.
			$update['sub_status']   = 'canceling' === $o->sub_status ? 'canceling' : 'active';
			$update['sub_event_at'] = max( (int) $created, (int) $o->sub_event_at );
			if ( $next && 'canceling' !== $o->sub_status ) {
				$update['sub_next'] = $next;
			}
		}

		if ( 'subscription_create' === $reason || $inv['id'] === $o->stripe_invoice ) {
			if ( ! $o->stripe_invoice ) {
				$update['stripe_invoice'] = substr( (string) $inv['id'], 0, 100 );
			}
			if ( $pi && ! $o->stripe_payment_intent ) {
				$update['stripe_payment_intent'] = substr( $pi, 0, 100 );
			}
			$wpdb->update( Lejek_DB::orders(), $update, array( 'id' => $o->id ) );
			return;
		}

		$paid = isset( $inv['amount_paid'] ) ? (int) $inv['amount_paid'] : 0;
		if ( $paid > 0 ) {
			$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare(
					'INSERT IGNORE INTO ' . Lejek_DB::payments() . ' (created_at, mode, order_id, amount, refunded, currency, period_end, stripe_invoice, stripe_payment_intent) VALUES (%s, %s, %d, %d, 0, %s, %s, %s, %s)', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
					current_time( 'mysql', true ),
					$mode,
					$o->id,
					$paid,
					isset( $inv['currency'] ) ? substr( strtolower( (string) $inv['currency'] ), 0, 3 ) : $o->currency,
					$next ? $next : current_time( 'mysql', true ),
					substr( (string) $inv['id'], 0, 100 ),
					substr( $pi, 0, 100 )
				)
			);
		}
		$wpdb->update( Lejek_DB::orders(), $update, array( 'id' => $o->id ) );
	}

	public static function invoice_failed( array $inv, $mode, $created = 0 ) {
		$o = self::get_by_subscription( self::invoice_subscription( $inv ), $mode );
		if ( ! $o ) {
			return;
		}
		$due   = isset( $inv['amount_due'] ) ? (int) $inv['amount_due'] : 0;
		$extra = self::stale( $o, (int) $created ) ? array() : array(
			'sub_status'   => 'past_due',
			'sub_event_at' => max( (int) $created, (int) $o->sub_event_at ),
		);
		self::add_note( $o, 'Nieudana płatność ' . Lejek_Products::money( $due, $o->currency ) . ' – Stripe ponowi ją automatycznie', $extra );
	}

	/** customer.subscription.updated / .deleted */
	public static function subscription_changed( array $sub, $mode, $deleted = false, $created = 0 ) {
		global $wpdb;
		$o = self::get_by_subscription( isset( $sub['id'] ) ? (string) $sub['id'] : '', $mode );
		if ( ! $o || ( ! $deleted && self::stale( $o, (int) $created ) ) ) {
			return;
		}
		$status = isset( $sub['status'] ) ? sanitize_key( $sub['status'] ) : $o->sub_status;
		// Koniec okresu: starsze API – w subskrypcji, nowsze – w jej pozycjach.
		$end = isset( $sub['current_period_end'] ) ? (int) $sub['current_period_end'] : 0;
		if ( ! $end && isset( $sub['items']['data'][0]['current_period_end'] ) ) {
			$end = (int) $sub['items']['data'][0]['current_period_end'];
		}
		if ( 'trialing' === $status && ! empty( $sub['trial_end'] ) ) {
			$end = (int) $sub['trial_end'];
		}
		$cancel_at = ! empty( $sub['cancel_at'] ) ? (int) $sub['cancel_at'] : 0;
		if ( ! $deleted && 'canceled' !== $status && ( ! empty( $sub['cancel_at_period_end'] ) || $cancel_at ) ) {
			$status = 'canceling';
			$end    = $cancel_at ? $cancel_at : $end;
		}
		if ( $deleted ) {
			$status = 'canceled';
		}

		$data = array(
			'sub_status'   => substr( $status, 0, 20 ),
			'sub_event_at' => max( (int) $created, (int) $o->sub_event_at ),
			'updated_at'   => current_time( 'mysql', true ),
		);
		if ( 'canceled' === $status ) {
			$data['sub_next'] = null;
		} elseif ( $end ) {
			$data['sub_next'] = gmdate( 'Y-m-d H:i:s', $end );
		}

		if ( $status !== $o->sub_status && in_array( $status, array( 'canceling', 'canceled' ), true ) ) {
			$text = 'canceled' === $status ? 'Subskrypcja zakończona' : 'Klient zrezygnował – subskrypcja działa do ' . wp_date( 'Y-m-d', $end ? $end : time() );
			$data['note'] = self::note_line( $o, $text );
		}
		$wpdb->update( Lejek_DB::orders(), $data, array( 'id' => $o->id ) );
	}

	private static function notify_admin( $id ) {
		$to = Lejek_Settings::get( 'notify_email' );
		$o  = self::get( $id );
		if ( ! $to || ! $o ) {
			return;
		}
		$test    = 'test' === $o->mode ? '[TEST] ' : '';
		$subject = sprintf( '%sNowe zamówienie #%d – %s – %s', $test, $o->id, $o->product_name, Lejek_Products::money( $o->amount, $o->currency ) );
		$lines   = array(
			'Nowe zamówienie #' . $o->id . ( $test ? ' (tryb testowy)' : '' ),
			'',
			'Produkt: ' . $o->product_name,
			'Kwota: ' . Lejek_Products::money( $o->amount, $o->currency ) . ( 'subscription' === $o->kind ? ' (subskrypcja: ' . self::recurring_label( $o ) . ')' : '' ),
			'Klient: ' . $o->name,
			'E-mail: ' . $o->email,
			'Telefon: ' . ( $o->phone ? $o->phone : 'brak' ),
			'Kraj: ' . ( $o->country ? $o->country : '?' ),
			'Źródło: ' . ( $o->utm_source ? $o->utm_source : 'bezpośrednie' ),
			'',
			'Szczegóły: ' . admin_url( 'admin.php?page=lejek-orders&order=' . $o->id ),
		);
		wp_mail( $to, $subject, implode( "\n", $lines ) );
	}

	/* ---------- REST (odświeżanie listy na żywo) ---------- */

	public static function routes() {
		register_rest_route(
			'lejek/v1',
			'/orders/latest',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_latest' ),
				'permission_callback' => function () {
					return current_user_can( 'manage_options' );
				},
			)
		);
	}

	public static function rest_latest() {
		global $wpdb;
		$t    = Lejek_DB::orders();
		$last = $wpdb->get_row( $wpdb->prepare( "SELECT id, amount, currency, product_name, name FROM {$t} WHERE mode = %s ORDER BY id DESC LIMIT 1", Lejek_Settings::mode() ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return array(
			'latest_id'    => $last ? (int) $last->id : 0,
			'latest_label' => $last ? sprintf( '#%d · %s · %s', $last->id, Lejek_Products::money( $last->amount, $last->currency ), $last->name ) : '',
			'new_count'    => self::count_new(),
		);
	}

	/* ---------- Akcje w panelu ---------- */

	private static function guard( $nonce ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Brak uprawnień.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( $nonce );
	}

	public static function handle_update() {
		self::guard( 'lejek_order_update' );
		global $wpdb;
		$id     = isset( $_POST['order'] ) ? absint( $_POST['order'] ) : 0;
		$status = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '';
		$note   = isset( $_POST['note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['note'] ) ) : '';
		if ( $id && isset( self::statuses()[ $status ] ) ) {
			$wpdb->update(
				Lejek_DB::orders(),
				array(
					'status'     => $status,
					'note'       => $note,
					'updated_at' => current_time( 'mysql', true ),
				),
				array( 'id' => $id )
			);
			Lejek_Admin::flash( 'Zapisano zamówienie #' . $id . '.', 'success' );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=lejek-orders&order=' . $id ) );
		exit;
	}

	public static function handle_export() {
		self::guard( 'lejek_orders_export' );
		global $wpdb;
		$t    = Lejek_DB::orders();
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE mode = %s ORDER BY id DESC", Lejek_Settings::mode() ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=zamowienia-' . gmdate( 'Y-m-d' ) . '.csv' );
		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" );
		fputcsv( $out, array( 'Nr', 'Data', 'Status', 'Produkt', 'Kwota', 'Waluta', 'Imię i nazwisko', 'E-mail', 'Telefon', 'Kraj', 'Źródło', 'Kampania', 'Miesiąc miejsca', 'Notatka' ) );
		$statuses = self::statuses();
		foreach ( $rows as $o ) {
			$cells = array( $o->id, get_date_from_gmt( $o->created_at, 'Y-m-d H:i' ), isset( $statuses[ $o->status ] ) ? $statuses[ $o->status ] : $o->status, $o->product_name, number_format( $o->amount / 100, 2, '.', '' ), strtoupper( $o->currency ), $o->name, $o->email, $o->phone, $o->country, $o->utm_source, $o->utm_campaign, $o->slot_month, $o->note );
			foreach ( $cells as $i => $c ) {
				if ( is_string( $c ) && '' !== $c && in_array( $c[0], array( '=', '+', '-', '@' ), true ) && ! is_numeric( $c ) ) {
					$cells[ $i ] = "'" . $c; // Ochrona przed formułami w Excelu.
				}
			}
			fputcsv( $out, $cells );
		}
		fclose( $out );
		exit;
	}

	/* ---------- Ekrany ---------- */

	private static function phone_link( $phone ) {
		if ( ! $phone ) {
			return '<span class="lejek-muted">brak</span>';
		}
		return '<a href="tel:' . esc_attr( $phone ) . '">' . esc_html( $phone ) . '</a>';
	}

	private static function status_badge( $status ) {
		$labels = self::statuses();
		$label  = isset( $labels[ $status ] ) ? $labels[ $status ] : $status;
		return '<span class="lejek-status lejek-status-' . esc_attr( $status ) . '">' . esc_html( $label ) . '</span>';
	}

	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( ! empty( $_GET['order'] ) ) {
			self::render_detail( absint( $_GET['order'] ) );
			return;
		}

		global $wpdb;
		$t      = Lejek_DB::orders();
		$mode   = Lejek_Settings::mode();
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		if ( ! isset( self::statuses()[ $status ] ) ) {
			$status = '';
		}
		$paged    = max( 1, isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1 );
		$per_page = 50;

		$counts = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT status, COUNT(*) c FROM {$t} WHERE mode = %s GROUP BY status", $mode ) ) as $r ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$counts[ $r->status ] = (int) $r->c;
		}
		$total_all = array_sum( $counts );

		if ( $status ) {
			$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE mode = %s AND status = %s ORDER BY id DESC LIMIT %d OFFSET %d", $mode, $status, $per_page, ( $paged - 1 ) * $per_page ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$total = isset( $counts[ $status ] ) ? $counts[ $status ] : 0;
		} else {
			$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE mode = %s ORDER BY id DESC LIMIT %d OFFSET %d", $mode, $per_page, ( $paged - 1 ) * $per_page ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$total = $total_all;
		}
		$latest = (int) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(id) FROM {$t} WHERE mode = %s", $mode ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$base   = admin_url( 'admin.php?page=lejek-orders' );
		?>
		<div class="wrap lejek-wrap">
			<h1 class="wp-heading-inline">Zamówienia</h1>
			<span class="lejek-live"><span class="lejek-dot" aria-hidden="true"></span> Na żywo – lista sprawdza nowe zamówienia co 20 sekund</span>
			<?php if ( 'test' === $mode ) : ?><span class="lejek-badge-test">tryb testowy</span><?php endif; ?>
			<hr class="wp-header-end">
			<?php Lejek_Admin::render_flash(); ?>

			<div id="lejek-orders-live" class="notice notice-success" data-latest="<?php echo esc_attr( $latest ); ?>" hidden>
				<p><strong class="lejek-live-text">Nowe zamówienie!</strong> <a href="<?php echo esc_url( $base ); ?>">Odśwież listę</a></p>
			</div>

			<ul class="subsubsub">
				<li><a href="<?php echo esc_url( $base ); ?>" <?php echo '' === $status ? 'class="current"' : ''; ?>>Wszystkie <span class="count">(<?php echo (int) $total_all; ?>)</span></a> |</li>
				<?php
				$labels = self::statuses();
				$last   = array_key_last( $labels );
				foreach ( $labels as $key => $label ) :
					?>
					<li><a href="<?php echo esc_url( add_query_arg( 'status', $key, $base ) ); ?>" <?php echo $status === $key ? 'class="current"' : ''; ?>><?php echo esc_html( $label ); ?> <span class="count">(<?php echo (int) ( isset( $counts[ $key ] ) ? $counts[ $key ] : 0 ); ?>)</span></a><?php echo $key !== $last ? ' |' : ''; ?></li>
				<?php endforeach; ?>
			</ul>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="lejek-export">
				<input type="hidden" name="action" value="lejek_orders_export">
				<?php wp_nonce_field( 'lejek_orders_export' ); ?>
				<button type="submit" class="button">Eksport CSV</button>
				<button type="button" class="button" id="lejek-notify">Włącz powiadomienia w przeglądarce</button>
			</form>

			<table class="widefat striped lejek-table">
				<thead><tr><th>Nr</th><th>Data</th><th>Klient</th><th>Telefon</th><th>Produkt</th><th>Kwota</th><th>Źródło</th><th>Status</th></tr></thead>
				<tbody>
				<?php if ( ! $rows ) : ?>
					<tr><td colspan="8">Jeszcze nie ma zamówień<?php echo 'test' === $mode ? ' w trybie testowym. Zapłać kartą 4242 4242 4242 4242, żeby zobaczyć, jak to działa.' : '.'; ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $rows as $o ) : ?>
					<tr>
						<td><a href="<?php echo esc_url( add_query_arg( 'order', $o->id, $base ) ); ?>"><strong>#<?php echo (int) $o->id; ?></strong></a></td>
						<td><?php echo esc_html( get_date_from_gmt( $o->created_at, 'd.m.Y H:i' ) ); ?></td>
						<td><?php echo esc_html( $o->name ); ?><br><span class="lejek-muted"><?php echo esc_html( $o->email ); ?></span></td>
						<td><?php echo wp_kses_post( self::phone_link( $o->phone ) ); ?></td>
						<td><?php echo esc_html( $o->product_name ); ?><?php echo $o->slot_month !== Lejek_Products::month_keys()[0] && $o->slot_month > Lejek_Products::month_keys()[0] ? '<br><span class="lejek-muted">rezerwacja na ' . esc_html( $o->slot_month ) . '</span>' : ''; ?><?php echo 'subscription' === $o->kind ? '<br><span class="lejek-muted">subskrypcja · ' . esc_html( self::sub_status_label( $o->sub_status ) ) . '</span>' : ''; ?></td>
						<td><?php echo esc_html( Lejek_Products::money( $o->amount, $o->currency ) ); ?></td>
						<td><?php echo esc_html( $o->utm_source ? $o->utm_source : 'bezpośrednie' ); ?></td>
						<td><?php echo wp_kses_post( self::status_badge( $o->status ) ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<?php if ( $total > $per_page ) : ?>
				<p class="lejek-pages">
					<?php if ( $paged > 1 ) : ?><a class="button" href="<?php echo esc_url( add_query_arg( 'paged', $paged - 1 ) ); ?>">← Nowsze</a><?php endif; ?>
					<?php if ( $paged * $per_page < $total ) : ?><a class="button" href="<?php echo esc_url( add_query_arg( 'paged', $paged + 1 ) ); ?>">Starsze →</a><?php endif; ?>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	private static function render_detail( $id ) {
		$o = self::get( $id );
		if ( ! $o ) {
			echo '<div class="wrap"><h1>Nie ma takiego zamówienia</h1></div>';
			return;
		}
		?>
		<div class="wrap lejek-wrap">
			<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=lejek-orders' ) ); ?>">← Wszystkie zamówienia</a></p>
			<h1>Zamówienie #<?php echo (int) $o->id; ?> <?php echo wp_kses_post( self::status_badge( $o->status ) ); ?> <?php echo 'test' === $o->mode ? '<span class="lejek-badge-test">test</span>' : ''; ?></h1>
			<?php Lejek_Admin::render_flash(); ?>
			<div class="lejek-cols">
				<div class="lejek-card">
					<h2>Klient</h2>
					<p><strong><?php echo esc_html( $o->name ); ?></strong><br>
						<a href="mailto:<?php echo esc_attr( $o->email ); ?>"><?php echo esc_html( $o->email ); ?></a><br>
						Telefon: <?php echo wp_kses_post( self::phone_link( $o->phone ) ); ?><br>
						Kraj: <?php echo esc_html( $o->country ? $o->country : '?' ); ?></p>
					<h2>Zakup</h2>
					<p><?php echo esc_html( $o->product_name ); ?> · <strong><?php echo esc_html( Lejek_Products::money( $o->amount, $o->currency ) ); ?></strong><br>
						Data: <?php echo esc_html( get_date_from_gmt( $o->created_at, 'd.m.Y H:i' ) ); ?><br>
						Miejsce w miesiącu: <?php echo esc_html( $o->slot_month ); ?><br>
						Źródło: <?php echo esc_html( $o->utm_source ? $o->utm_source : 'bezpośrednie' ); ?><?php echo $o->utm_campaign ? ' · kampania: ' . esc_html( $o->utm_campaign ) : ''; ?></p>
					<?php if ( $o->stripe_payment_intent ) : ?>
						<p><a href="<?php echo esc_url( Lejek_Stripe::dashboard_payment_url( $o->stripe_payment_intent, $o->mode ) ); ?>" target="_blank" rel="noopener">Otwórz płatność w Stripe ↗</a></p>
					<?php endif; ?>
					<?php if ( 'subscription' === $o->kind ) : ?>
						<h2>Subskrypcja</h2>
						<p><strong><?php echo esc_html( self::recurring_label( $o ) ); ?></strong> · <?php echo esc_html( self::sub_status_label( $o->sub_status ) ); ?><br>
							<?php if ( $o->sub_next && 'canceled' !== $o->sub_status ) : ?>
								<?php echo 'canceling' === $o->sub_status ? 'Koniec' : 'Następna płatność'; ?>: <?php echo esc_html( get_date_from_gmt( $o->sub_next, 'd.m.Y' ) ); ?><br>
							<?php endif; ?>
							<?php if ( $o->stripe_subscription ) : ?>
								<a href="<?php echo esc_url( Lejek_Stripe::dashboard_subscription_url( $o->stripe_subscription, $o->mode ) ); ?>" target="_blank" rel="noopener">Otwórz subskrypcję w Stripe ↗</a> (tam ją anulujesz albo zmienisz)
							<?php endif; ?>
						</p>
						<?php $renewals = self::payments_for( $o->id ); ?>
						<?php if ( $renewals ) : ?>
							<table class="widefat striped">
								<thead><tr><th>Odnowienie</th><th>Kwota</th><th>Zwrot</th></tr></thead>
								<tbody>
								<?php foreach ( $renewals as $r ) : ?>
									<tr>
										<td><?php echo esc_html( get_date_from_gmt( $r->created_at, 'd.m.Y' ) ); ?></td>
										<td><?php echo esc_html( Lejek_Products::money( (int) $r->amount, $r->currency ) ); ?></td>
										<td><?php echo $r->refunded ? esc_html( Lejek_Products::money( (int) $r->refunded, $r->currency ) ) : '—'; ?></td>
									</tr>
								<?php endforeach; ?>
								</tbody>
							</table>
						<?php else : ?>
							<p class="lejek-muted">Jeszcze bez odnowień.</p>
						<?php endif; ?>
					<?php endif; ?>
				</div>
				<div class="lejek-card">
					<h2>Obsługa</h2>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="lejek_order_update">
						<input type="hidden" name="order" value="<?php echo (int) $o->id; ?>">
						<?php wp_nonce_field( 'lejek_order_update' ); ?>
						<p><label for="lejek-status"><strong>Status</strong></label><br>
							<select id="lejek-status" name="status">
								<?php foreach ( self::statuses() as $key => $label ) : ?>
									<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $o->status, $key ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select></p>
						<p><label for="lejek-note"><strong>Notatka</strong></label><br>
							<textarea id="lejek-note" name="note" rows="6" class="large-text" placeholder="np. dzwoniliśmy 12:30, oddzwonić jutro"><?php echo esc_textarea( (string) $o->note ); ?></textarea></p>
						<?php submit_button( 'Zapisz', 'primary', 'submit', false ); ?>
					</form>
					<p class="lejek-muted lejek-refund">Zwroty robisz w panelu Stripe (przycisk „Otwórz płatność w Stripe”). Wtyczka sama oznaczy wtedy zamówienie jako zwrot i zwolni miejsce.</p>
				</div>
			</div>
		</div>
		<?php
	}
}
