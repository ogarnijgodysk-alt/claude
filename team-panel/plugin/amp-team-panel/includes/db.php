<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function amptp_table( $name ) {
	global $wpdb;
	return $wpdb->prefix . 'amptp_' . $name;
}

function amptp_install_tables() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$charset = $wpdb->get_charset_collate();

	// Kopia zakładki „Klienci”. `data` trzyma cały wiersz (nagłówek → wartość) w kolejności kolumn.
	dbDelta(
		'CREATE TABLE ' . amptp_table( 'clients' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		ckey varchar(120) NOT NULL,
		row_num int(11) NOT NULL DEFAULT 0,
		name varchar(190) NOT NULL DEFAULT '',
		stage_no int(11) NOT NULL DEFAULT 0,
		stage_label varchar(190) NOT NULL DEFAULT '',
		stage_since varchar(40) NOT NULL DEFAULT '',
		waiting varchar(255) NOT NULL DEFAULT '',
		who varchar(30) NOT NULL DEFAULT '',
		next_step text NOT NULL,
		due varchar(40) NOT NULL DEFAULT '',
		data longtext NOT NULL,
		active tinyint(1) NOT NULL DEFAULT 1,
		first_seen datetime NOT NULL,
		updated_at datetime NOT NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY ckey (ckey)
	) $charset;"
	);

	// Historia zmian etapu – zapisuje ją wtyczka przy każdej synchronizacji, w której etap się zmienił.
	dbDelta(
		'CREATE TABLE ' . amptp_table( 'history' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		client_id bigint(20) unsigned NOT NULL,
		stage_no int(11) NOT NULL DEFAULT 0,
		stage_label varchar(190) NOT NULL DEFAULT '',
		entered_on varchar(20) NOT NULL DEFAULT '',
		source varchar(20) NOT NULL DEFAULT '',
		recorded_at datetime NOT NULL,
		PRIMARY KEY  (id),
		KEY client_id (client_id)
	) $charset;"
	);

	// Kopia zakładki „Filmy” – przy każdej synchronizacji zastępowana w całości.
	dbDelta(
		'CREATE TABLE ' . amptp_table( 'films' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		client_id bigint(20) unsigned NOT NULL DEFAULT 0,
		client_name varchar(190) NOT NULL DEFAULT '',
		month varchar(10) NOT NULL DEFAULT '',
		num varchar(20) NOT NULL DEFAULT '',
		title varchar(255) NOT NULL DEFAULT '',
		script_status varchar(60) NOT NULL DEFAULT '',
		film_status varchar(60) NOT NULL DEFAULT '',
		sent_on varchar(40) NOT NULL DEFAULT '',
		accepted_on varchar(40) NOT NULL DEFAULT '',
		published_on varchar(40) NOT NULL DEFAULT '',
		link text NOT NULL,
		notes text NOT NULL,
		data longtext NOT NULL,
		PRIMARY KEY  (id),
		KEY client_id (client_id)
	) $charset;"
	);

	// Wiadomości na Telegram czekające na odbiór przez Make. `akey` pilnuje, żeby ta sama nie poszła dwa razy.
	dbDelta(
		'CREATE TABLE ' . amptp_table( 'outbox' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		akey varchar(190) NOT NULL,
		kind varchar(20) NOT NULL DEFAULT '',
		body text NOT NULL,
		created_at datetime NOT NULL,
		sent_at datetime DEFAULT NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY akey (akey)
	) $charset;"
	);
}

function amptp_utc( $ts = null ) {
	return gmdate( 'Y-m-d H:i:s', null === $ts ? amptp_now() : (int) $ts );
}

function amptp_get_clients( $only_active = true ) {
	global $wpdb;
	$sql = 'SELECT * FROM ' . amptp_table( 'clients' ) . ( $only_active ? ' WHERE active = 1' : '' ) . ' ORDER BY row_num ASC, id ASC';
	return $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
}

function amptp_get_client( $id ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . amptp_table( 'clients' ) . ' WHERE id = %d', $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
}

function amptp_get_history( $client_id ) {
	global $wpdb;
	return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . amptp_table( 'history' ) . ' WHERE client_id = %d ORDER BY id ASC', $client_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
}

function amptp_get_films( $client_id = null ) {
	global $wpdb;
	if ( null === $client_id ) {
		return $wpdb->get_results( 'SELECT * FROM ' . amptp_table( 'films' ) . ' ORDER BY client_name ASC, month ASC, id ASC' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}
	return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . amptp_table( 'films' ) . ' WHERE client_id = %d ORDER BY month ASC, id ASC', $client_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
}

/** Klient z bazy → tablica dla amptp_evaluate(). */
function amptp_client_eval( $client, $now = null ) {
	return amptp_evaluate(
		array(
			'stage_no'    => (int) $client->stage_no,
			'stage_label' => $client->stage_label,
			'stage_since' => $client->stage_since,
			'waiting'     => $client->waiting,
			'next_step'   => $client->next_step,
			'due'         => $client->due,
		),
		amptp_limits(),
		amptp_limits_tbd(),
		null === $now ? amptp_now() : $now,
		amptp_tz()
	);
}

/** Wszyscy aktywni klienci z oceną: lista array( 'id', 'name', 'client', 'eval' ). */
function amptp_clients_evaluated( $now = null ) {
	$out = array();
	foreach ( amptp_get_clients() as $c ) {
		$out[] = array(
			'id'     => (int) $c->id,
			'name'   => $c->name,
			'client' => $c,
			'eval'   => amptp_client_eval( $c, $now ),
		);
	}
	return $out;
}
