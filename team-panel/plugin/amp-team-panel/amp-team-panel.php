<?php
/**
 * Plugin Name:       AI Models Partners – Team Panel
 * Description:       Wewnętrzny panel obsługi klientów: etap każdego klienta, terminy, zadania na dziś, obsługa miesięczna. Dane przychodzą z arkusza „CRM Michała” przez Make.
 * Version:           0.2.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            AI Models Partners
 * License:           GPL-2.0-or-later
 * Text Domain:       amp-team-panel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'AMPTP_VERSION', '0.2.0' );
define( 'AMPTP_FILE', __FILE__ );
define( 'AMPTP_DIR', plugin_dir_path( __FILE__ ) );
define( 'AMPTP_CAP', 'amptp_view' );

require_once AMPTP_DIR . 'includes/logic.php';
require_once AMPTP_DIR . 'includes/db.php';
require_once AMPTP_DIR . 'includes/settings.php';
require_once AMPTP_DIR . 'includes/sync.php';
require_once AMPTP_DIR . 'includes/notify.php';
require_once AMPTP_DIR . 'includes/api.php';
require_once AMPTP_DIR . 'includes/admin.php';

/** Bieżący czas; filtr pozwala testom ustawić zegar. */
function amptp_now() {
	return (int) apply_filters( 'amptp_now', time() );
}

function amptp_setup() {
	amptp_install_tables();
	amptp_ensure_secret();
	$role = get_role( 'administrator' );
	if ( $role && ! $role->has_cap( AMPTP_CAP ) ) {
		$role->add_cap( AMPTP_CAP );
	}
	update_option( 'amptp_version', AMPTP_VERSION );
}
register_activation_hook( __FILE__, 'amptp_setup' );

function amptp_maybe_upgrade() {
	if ( get_option( 'amptp_version' ) !== AMPTP_VERSION ) {
		amptp_setup();
	}
}
add_action( 'init', 'amptp_maybe_upgrade', 20 );

function amptp_deactivate() {
	delete_option( 'amptp_version' );
}
register_deactivation_hook( __FILE__, 'amptp_deactivate' );
