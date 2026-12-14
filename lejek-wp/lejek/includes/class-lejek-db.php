<?php
defined( 'ABSPATH' ) || exit;

/**
 * Tabele wtyczki: zamówienia, odnowienia subskrypcji, zdarzenia (wejścia, płatności), leady z ankiet i rezerwacje spotkań.
 */
class Lejek_DB {

	const VERSION = '9';

	public static function orders() {
		global $wpdb;
		return $wpdb->prefix . 'lejek_orders';
	}

	public static function events() {
		global $wpdb;
		return $wpdb->prefix . 'lejek_events';
	}

	public static function leads() {
		global $wpdb;
		return $wpdb->prefix . 'lejek_leads';
	}

	public static function bookings() {
		global $wpdb;
		return $wpdb->prefix . 'lejek_bookings';
	}

	public static function payments() {
		global $wpdb;
		return $wpdb->prefix . 'lejek_payments';
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$orders   = self::orders();
		$events   = self::events();
		$payments = self::payments();

		dbDelta(
			"CREATE TABLE {$orders} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  mode varchar(4) NOT NULL DEFAULT 'test',
  status varchar(20) NOT NULL DEFAULT 'new',
  product_id bigint(20) unsigned NOT NULL DEFAULT 0,
  product_name varchar(190) NOT NULL DEFAULT '',
  slot_month varchar(7) NOT NULL DEFAULT '',
  amount int(11) NOT NULL DEFAULT 0,
  currency varchar(3) NOT NULL DEFAULT 'usd',
  email varchar(190) NOT NULL DEFAULT '',
  name varchar(190) NOT NULL DEFAULT '',
  phone varchar(40) NOT NULL DEFAULT '',
  country varchar(2) NOT NULL DEFAULT '',
  utm_source varchar(100) NOT NULL DEFAULT '',
  utm_medium varchar(100) NOT NULL DEFAULT '',
  utm_campaign varchar(100) NOT NULL DEFAULT '',
  visitor varchar(32) NOT NULL DEFAULT '',
  stripe_session varchar(100) NOT NULL DEFAULT '',
  stripe_payment_intent varchar(100) NOT NULL DEFAULT '',
  stripe_customer varchar(100) NOT NULL DEFAULT '',
  note text NULL,
  kind varchar(12) NOT NULL DEFAULT 'one_time',
  stripe_subscription varchar(100) NOT NULL DEFAULT '',
  stripe_invoice varchar(100) NOT NULL DEFAULT '',
  sub_status varchar(20) NOT NULL DEFAULT '',
  sub_next datetime NULL,
  recurring_amount int(11) NOT NULL DEFAULT 0,
  sub_interval varchar(12) NOT NULL DEFAULT '',
  sub_event_at bigint(20) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY stripe_session (stripe_session),
  KEY created_at (created_at),
  KEY product_slot (product_id,slot_month),
  KEY payment_intent (stripe_payment_intent),
  KEY subscription (stripe_subscription)
) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$payments} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  created_at datetime NOT NULL,
  mode varchar(4) NOT NULL DEFAULT 'test',
  order_id bigint(20) unsigned NOT NULL DEFAULT 0,
  amount int(11) NOT NULL DEFAULT 0,
  refunded int(11) NOT NULL DEFAULT 0,
  currency varchar(3) NOT NULL DEFAULT 'usd',
  period_end datetime NULL,
  stripe_invoice varchar(100) NOT NULL DEFAULT '',
  stripe_payment_intent varchar(100) NOT NULL DEFAULT '',
  PRIMARY KEY  (id),
  UNIQUE KEY stripe_invoice (stripe_invoice),
  KEY order_id (order_id),
  KEY created_at (created_at),
  KEY payment_intent (stripe_payment_intent)
) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$events} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  created_at datetime NOT NULL,
  type varchar(20) NOT NULL DEFAULT 'view',
  page_id bigint(20) unsigned NOT NULL DEFAULT 0,
  product_id bigint(20) unsigned NOT NULL DEFAULT 0,
  visitor varchar(32) NOT NULL DEFAULT '',
  utm_source varchar(100) NOT NULL DEFAULT '',
  utm_campaign varchar(100) NOT NULL DEFAULT '',
  referrer varchar(100) NOT NULL DEFAULT '',
  PRIMARY KEY  (id),
  KEY type_date (type,created_at),
  KEY visitor (visitor)
) {$charset};"
		);

		$leads    = self::leads();
		$bookings = self::bookings();
		dbDelta(
			"CREATE TABLE {$leads} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  form_id bigint(20) unsigned NOT NULL DEFAULT 0,
  token varchar(32) NOT NULL DEFAULT '',
  status varchar(12) NOT NULL DEFAULT 'started',
  last_step smallint(5) unsigned NOT NULL DEFAULT 0,
  first_name varchar(100) NOT NULL DEFAULT '',
  last_name varchar(100) NOT NULL DEFAULT '',
  email varchar(190) NOT NULL DEFAULT '',
  phone varchar(40) NOT NULL DEFAULT '',
  answers longtext NULL,
  qualified tinyint(1) NOT NULL DEFAULT 0,
  spam tinyint(1) NOT NULL DEFAULT 0,
  visitor varchar(32) NOT NULL DEFAULT '',
  utm_source varchar(100) NOT NULL DEFAULT '',
  utm_medium varchar(100) NOT NULL DEFAULT '',
  utm_campaign varchar(100) NOT NULL DEFAULT '',
  page_url varchar(255) NOT NULL DEFAULT '',
  submitted_at datetime NULL,
  booking_start datetime NULL,
  booking_changes tinyint(3) unsigned NOT NULL DEFAULT 0,
  asap_at datetime NULL,
  hook_status varchar(20) NOT NULL DEFAULT '',
  hook_log text NULL,
  note varchar(255) NOT NULL DEFAULT '',
  zoom_id varchar(40) NOT NULL DEFAULT '',
  zoom_url varchar(255) NOT NULL DEFAULT '',
  kind varchar(20) NOT NULL DEFAULT '',
  asap_done_at datetime NULL,
  fu_asked_at datetime NULL,
  tag varchar(40) NOT NULL DEFAULT '',
  outcome varchar(12) NOT NULL DEFAULT '',
  call_tries tinyint(3) unsigned NOT NULL DEFAULT 0,
  call_tried_at datetime NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY token (token),
  KEY created_at (created_at),
  KEY form_status (form_id,status),
  KEY booking_start (booking_start)
) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$bookings} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  created_at datetime NOT NULL,
  slot_start datetime NOT NULL,
  seat tinyint(3) unsigned NOT NULL DEFAULT 1,
  lead_id bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY slot_seat (slot_start,seat),
  KEY lead_id (lead_id)
) {$charset};"
		);

		// 0.6.1: ankiety wysłane, a cofnięte do „niedokończonych” przez spóźniony zapis kroku – wracają do „wysłanych”.
		$wpdb->query( "UPDATE {$leads} SET status = 'complete' WHERE status = 'partial' AND submitted_at IS NOT NULL" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		update_option( 'lejek_db_version', self::VERSION, false );
	}

	/**
	 * Wtyczki cache'ujące zapytania do bazy (np. W3 Total Cache „Database Cache”) nie odświeżają wyników po dodaniu
	 * nowego wiersza i przez kilka minut podają stare dane. Dla zapytań Lejka (kasa, ankiety, kalendarz, Claude,
	 * strona podziękowania, panel osoby dzwoniącej) wyłączamy ten cache na czas zapytania (stała DONOTCACHEDB).
	 */
	public static function bypass_query_cache() {
		// phpcs:disable WordPress.Security.NonceVerification
		$uri   = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$route = isset( $_GET['rest_route'] ) && is_string( $_GET['rest_route'] ) ? (string) $_GET['rest_route'] : '';
		$ours  = false !== strpos( $uri, '/lejek/v1/' ) || 0 === strpos( ltrim( $route, '/' ), 'lejek/v1' );
		foreach ( array( 'session_id', 'lejek_lead', 'lejek_team', 'lejek_form', 'lejek_checkout' ) as $param ) {
			$ours = $ours || isset( $_GET[ $param ] );
		}
		$ours = $ours || false !== stripos( $uri, '/kalendarzmichal' );
		// phpcs:enable
		if ( $ours && ! defined( 'DONOTCACHEDB' ) ) {
			define( 'DONOTCACHEDB', true );
		}
	}

	/**
	 * Ustawienie prosto z bazy, z pominięciem pamięci podręcznej obiektów (Redis / W3 Total Cache). Zmiana zapisana
	 * w panelu bywała widoczna na stronie dopiero po kilku minutach – link do kalendarza „był nieaktualny”, a bot
	 * nie widział nowego klucza. Dla małych ustawień kalendarza i bota czytamy więc zawsze z bazy.
	 */
	public static function opt( $name, $default = array() ) {
		global $wpdb;
		$raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", $name ) );
		return null === $raw ? $default : maybe_unserialize( $raw );
	}

	/** Zapis ustawienia z wyczyszczeniem pamięci podręcznej (także przy wartości takiej jak nieaktualna w cache). */
	public static function opt_set( $name, $value ) {
		self::forget_opt( $name );
		update_option( $name, $value, false );
		self::forget_opt( $name );
	}

	public static function opt_delete( $name ) {
		self::forget_opt( $name );
		delete_option( $name );
		self::forget_opt( $name );
	}

	private static function forget_opt( $name ) {
		wp_cache_delete( $name, 'options' );
		$not = wp_cache_get( 'notoptions', 'options' );
		if ( is_array( $not ) && isset( $not[ $name ] ) ) {
			unset( $not[ $name ] );
			wp_cache_set( 'notoptions', $not, 'options' );
		}
	}

	/** Po zapisie: wyczyść cache zapytań i obiektów, żeby kolejne odczyty (także u odwiedzających) były świeże. */
	public static function flush_after_write( $post_id = 0 ) {
		if ( function_exists( 'w3tc_dbcache_flush' ) ) {
			w3tc_dbcache_flush();
		}
		if ( $post_id ) {
			wp_cache_delete( $post_id, 'post_meta' );
			clean_post_cache( $post_id );
		}
	}

	/** Zmiana, którą widać na stronach (np. pytania ankiety): wyczyść też cache stron, jeśli jest. */
	public static function flush_pages( $post_id = 0 ) {
		if ( $post_id && function_exists( 'w3tc_flush_post' ) ) {
			w3tc_flush_post( $post_id );
		}
		if ( function_exists( 'w3tc_pgcache_flush' ) ) {
			w3tc_pgcache_flush();
		} elseif ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
		} elseif ( has_action( 'litespeed_purge_all' ) ) {
			do_action( 'litespeed_purge_all' );
		}
	}

	/** Ostatni błąd bazy przy zapisie ustawień wpisu (do ostrzeżeń dla Claude i w panelu). */
	public static $meta_error = '';

	/**
	 * Zapis ustawienia wpisu (post meta) ze sprawdzeniem w bazie. Na niektórych serwerach baza czasem odrzuca
	 * nowe wiersze (np. przestawiony licznik AUTO_INCREMENT w tabeli wp_postmeta) i WordPress tego nie zgłasza.
	 * Wtedy próbujemy ponownie (każda nieudana próba przesuwa licznik), najwyżej 6 razy.
	 *
	 * @return bool Czy wartość jest zapisana w bazie.
	 */
	public static function set_meta( $post_id, $key, $value ) {
		global $wpdb;
		$stored = maybe_serialize( $value );
		for ( $i = 0; $i < 6; $i++ ) {
			update_post_meta( $post_id, $key, is_string( $value ) ? wp_slash( $value ) : $value );
			self::flush_after_write( $post_id );
			$db = $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s ORDER BY meta_id DESC LIMIT 1", $post_id, $key ) );
			if ( null !== $db && (string) $db === (string) $stored ) {
				return true;
			}
			if ( $wpdb->last_error ) {
				self::$meta_error = $wpdb->last_error;
			}
			wp_cache_delete( $post_id, 'post_meta' );
		}
		return false;
	}

	/** Usunięcie ustawienia wpisu ze sprawdzeniem. */
	public static function delete_meta( $post_id, $key ) {
		global $wpdb;
		delete_post_meta( $post_id, $key );
		$left = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s", $post_id, $key ) );
		if ( $left ) {
			$wpdb->delete(
				$wpdb->postmeta,
				array(
					'post_id'  => $post_id,
					'meta_key' => $key, // phpcs:ignore WordPress.DB.SlowDBQuery
				)
			);
		}
		self::flush_after_write( $post_id );
		return true;
	}

	/**
	 * Stan licznika tabeli wp_postmeta. Gdy licznik jest mniejszy niż największy numer wiersza, baza odrzuca
	 * część nowych zapisów (typowe po przeniesieniu strony między serwerami).
	 */
	public static function postmeta_counter() {
		global $wpdb;
		$max    = (int) $wpdb->get_var( "SELECT MAX(meta_id) FROM {$wpdb->postmeta}" );
		$status = $wpdb->get_row( $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $wpdb->postmeta ) );
		$auto   = $status && isset( $status->Auto_increment ) ? (int) $status->Auto_increment : 0; // phpcs:ignore WordPress.NamingConventions.ValidVariableName
		$col    = $wpdb->get_row( $wpdb->prepare( "SHOW COLUMNS FROM {$wpdb->postmeta} LIKE %s", 'meta_id' ) );
		return array(
			'max_id'         => $max,
			'auto_increment' => $auto,
			'has_auto'       => $col && isset( $col->Extra ) && false !== stripos( $col->Extra, 'auto_increment' ), // phpcs:ignore WordPress.NamingConventions.ValidVariableName
			'behind'         => $auto > 0 && $auto <= $max,
		);
	}

	/** Ustawia licznik wp_postmeta za największym numerem wiersza. */
	public static function repair_postmeta_counter() {
		global $wpdb;
		$max = (int) $wpdb->get_var( "SELECT MAX(meta_id) FROM {$wpdb->postmeta}" );
		$wpdb->query( "ALTER TABLE {$wpdb->postmeta} AUTO_INCREMENT = " . ( $max + 1 ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange
		return self::postmeta_counter();
	}

	public static function maybe_upgrade() {
		if ( get_option( 'lejek_db_version' ) !== self::VERSION ) {
			self::install();
		}
		// Nowa wersja wtyczki: strony w pamięci podręcznej mają jeszcze stare skrypty (?ver=...). Czyścimy raz po aktualizacji.
		if ( get_option( 'lejek_plugin_version' ) !== LEJEK_VERSION ) {
			update_option( 'lejek_plugin_version', LEJEK_VERSION, true );
			add_action( 'init', array( __CLASS__, 'flush_pages' ), 20, 0 );
		}
	}
}
