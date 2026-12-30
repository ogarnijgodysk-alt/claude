<?php
/**
 * Tabele wtyczki: klienci, filmy, opinie klienta o filmach, paczki materiałów, zdarzenia do webhooka.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function ampcp_table( $name ) {
	global $wpdb;
	return $wpdb->prefix . 'ampcp_' . $name;
}

function ampcp_install_tables() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$charset  = $wpdb->get_charset_collate();
	$clients  = ampcp_table( 'clients' );
	$videos   = ampcp_table( 'videos' );
	$feedback = ampcp_table( 'feedback' );
	$uploads  = ampcp_table( 'uploads' );
	$events   = ampcp_table( 'events' );

	dbDelta(
		"CREATE TABLE {$clients} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  created_at datetime NOT NULL,
  first_name varchar(100) NOT NULL DEFAULT '',
  last_name varchar(100) NOT NULL DEFAULT '',
  ref varchar(100) NOT NULL DEFAULT '',
  folder varchar(190) NOT NULL DEFAULT '',
  token varchar(64) NOT NULL DEFAULT '',
  active tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY  (id),
  UNIQUE KEY token (token)
) {$charset};"
	);
	dbDelta(
		"CREATE TABLE {$videos} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  client_id bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  title varchar(190) NOT NULL DEFAULT '',
  source_url text NOT NULL,
  attachment_id bigint(20) unsigned NOT NULL DEFAULT 0,
  is_pilot tinyint(1) NOT NULL DEFAULT 0,
  aspect varchar(12) NOT NULL DEFAULT '',
  external_id varchar(100) NOT NULL DEFAULT '',
  version int(11) NOT NULL DEFAULT 1,
  status varchar(20) NOT NULL DEFAULT 'review',
  decided_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY client_id (client_id)
) {$charset};"
	);
	dbDelta(
		"CREATE TABLE {$feedback} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  video_id bigint(20) unsigned NOT NULL DEFAULT 0,
  client_id bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  version int(11) NOT NULL DEFAULT 1,
  decision varchar(20) NOT NULL DEFAULT '',
  comment text NOT NULL,
  notes longtext NOT NULL,
  pilot longtext NOT NULL,
  ip varchar(64) NOT NULL DEFAULT '',
  user_agent varchar(255) NOT NULL DEFAULT '',
  PRIMARY KEY  (id),
  KEY video_id (video_id),
  KEY client_id (client_id)
) {$charset};"
	);
	dbDelta(
		"CREATE TABLE {$uploads} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  client_id bigint(20) unsigned NOT NULL DEFAULT 0,
  batch varchar(40) NOT NULL DEFAULT '',
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  status varchar(20) NOT NULL DEFAULT 'open',
  note text NOT NULL,
  files longtext NOT NULL,
  folder_url text NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY batch (batch),
  KEY client_id (client_id)
) {$charset};"
	);
	$scripts = ampcp_table( 'scripts' );
	$sfb     = ampcp_table( 'script_feedback' );
	dbDelta(
		"CREATE TABLE {$scripts} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  client_id bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  batch varchar(100) NOT NULL DEFAULT '',
  external_id varchar(100) NOT NULL DEFAULT '',
  number int(11) NOT NULL DEFAULT 0,
  title varchar(190) NOT NULL DEFAULT '',
  hook text NOT NULL,
  body longtext NOT NULL,
  version int(11) NOT NULL DEFAULT 1,
  status varchar(20) NOT NULL DEFAULT 'review',
  decided_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY client_id (client_id),
  KEY external_id (external_id)
) {$charset};"
	);
	dbDelta(
		"CREATE TABLE {$sfb} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  script_id bigint(20) unsigned NOT NULL DEFAULT 0,
  client_id bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  version int(11) NOT NULL DEFAULT 1,
  decision varchar(20) NOT NULL DEFAULT '',
  comment text NOT NULL,
  approved_all tinyint(1) NOT NULL DEFAULT 0,
  ip varchar(64) NOT NULL DEFAULT '',
  user_agent varchar(255) NOT NULL DEFAULT '',
  PRIMARY KEY  (id),
  KEY script_id (script_id),
  KEY client_id (client_id)
) {$charset};"
	);
	dbDelta(
		"CREATE TABLE {$events} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  created_at datetime NOT NULL,
  client_id bigint(20) unsigned NOT NULL DEFAULT 0,
  type varchar(40) NOT NULL DEFAULT '',
  payload longtext NOT NULL,
  status varchar(20) NOT NULL DEFAULT 'pending',
  attempts int(11) NOT NULL DEFAULT 0,
  next_try datetime DEFAULT NULL,
  last_error varchar(255) NOT NULL DEFAULT '',
  PRIMARY KEY  (id),
  KEY status (status)
) {$charset};"
	);
}

function ampcp_now() {
	return current_time( 'mysql', true );
}

/* ---------- klienci ---------- */

function ampcp_new_token() {
	return wp_generate_password( 28, false, false );
}

function ampcp_clients() {
	global $wpdb;
	return $wpdb->get_results( 'SELECT * FROM ' . ampcp_table( 'clients' ) . ' ORDER BY active DESC, id DESC' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
}

function ampcp_client( $id ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . ampcp_table( 'clients' ) . ' WHERE id = %d', $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
}

/**
 * Klient po tokenie z linku. Tylko aktywni; porównanie dokładne (wielkość liter ma znaczenie).
 */
function ampcp_client_by_token( $token ) {
	global $wpdb;
	$token = (string) $token;
	if ( ! preg_match( '/^[A-Za-z0-9]{20,64}$/', $token ) ) {
		return null;
	}
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . ampcp_table( 'clients' ) . ' WHERE token = %s AND active = 1', $token ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	return ( $row && hash_equals( $row->token, $token ) ) ? $row : null;
}

function ampcp_client_name( $client ) {
	return trim( $client->first_name . ' ' . $client->last_name );
}

/* ---------- filmy ---------- */

function ampcp_videos( $client_id ) {
	global $wpdb;
	// Najpierw film pilotażowy, potem od najnowszych.
	return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . ampcp_table( 'videos' ) . ' WHERE client_id = %d ORDER BY is_pilot DESC, id DESC', $client_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
}

function ampcp_video( $id ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . ampcp_table( 'videos' ) . ' WHERE id = %d', $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
}

function ampcp_feedback_for( $video_id ) {
	global $wpdb;
	return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . ampcp_table( 'feedback' ) . ' WHERE video_id = %d ORDER BY id DESC', $video_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
}

function ampcp_last_feedback( $video_id, $version ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . ampcp_table( 'feedback' ) . ' WHERE video_id = %d AND version = %d ORDER BY id DESC LIMIT 1', $video_id, $version ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
}

/* ---------- materiały ---------- */

function ampcp_uploads( $client_id, $limit = 50 ) {
	global $wpdb;
	return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . ampcp_table( 'uploads' ) . ' WHERE client_id = %d ORDER BY id DESC LIMIT %d', $client_id, $limit ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
}

function ampcp_upload_by_batch( $batch ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . ampcp_table( 'uploads' ) . ' WHERE batch = %s', $batch ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
}
