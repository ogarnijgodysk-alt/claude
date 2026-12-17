<?php
/**
 * Plugin Name:       Lejek
 * Description:       Produkty z płatnością Stripe (jednorazowo i subskrypcje), ankiety jak Fillout, kalendarz rozmów z botem Telegram i Zoom, zamówienia i leady na żywo, statystyki lejka i połączenie z Claude.
 * Version:           0.6.10
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Text Domain:       lejek
 * License:           GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

define( 'LEJEK_VERSION', '0.6.10' );
define( 'LEJEK_FILE', __FILE__ );
define( 'LEJEK_DIR', plugin_dir_path( __FILE__ ) );
define( 'LEJEK_URL', plugin_dir_url( __FILE__ ) );

foreach ( array( 'crypto', 'security', 'db', 'settings', 'stripe', 'products', 'orders', 'events', 'checkout', 'webhook', 'frontend', 'forms', 'leads', 'calendar', 'team', 'team-panel', 'telegram', 'admin', 'agent', 'redirects' ) as $lejek_part ) {
	require_once LEJEK_DIR . 'includes/class-lejek-' . $lejek_part . '.php';
}
unset( $lejek_part );

// Przekierowania starych adresów: zanim załadują się OptimizePress, WooCommerce i motyw (krótsze czekanie).
Lejek_Redirects::maybe_redirect();

register_activation_hook( __FILE__, array( 'Lejek_DB', 'install' ) );
register_deactivation_hook(
	__FILE__,
	function () {
		wp_clear_scheduled_hook( 'lejek_cleanup' );
	}
);

add_action(
	'plugins_loaded',
	function () {
		Lejek_DB::bypass_query_cache();
		Lejek_DB::maybe_upgrade();
		Lejek_Security::init();
		Lejek_Settings::init();
		Lejek_Products::init();
		Lejek_Orders::init();
		Lejek_Events::init();
		Lejek_Checkout::init();
		Lejek_Webhook::init();
		Lejek_Frontend::init();
		Lejek_Forms::init();
		Lejek_Leads::init();
		Lejek_Calendar::init();
		Lejek_Team::init();
		Lejek_Team_Panel::init();
		Lejek_Telegram::init();
		Lejek_Admin::init();
		Lejek_Agent::init();
		Lejek_Redirects::init();
	}
);
