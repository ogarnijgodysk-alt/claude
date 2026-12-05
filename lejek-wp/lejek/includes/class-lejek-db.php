<?php
defined( 'ABSPATH' ) || exit;

/**
 * Tabele wtyczki: zamówienia, odnowienia subskrypcji, zdarzenia (wejścia, płatności), leady z ankiet i rezerwacje spotkań.
 */
class Lejek_DB {

	const VERSION = '4';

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

		update_option( 'lejek_db_version', self::VERSION, false );
	}

	public static function maybe_upgrade() {
		if ( get_option( 'lejek_db_version' ) !== self::VERSION ) {
			self::install();
		}
	}
}
