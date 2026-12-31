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
		source varchar(10) NOT NULL DEFAULT 'arkusz',
		who_since varchar(10) NOT NULL DEFAULT '',
		m_status varchar(10) NOT NULL DEFAULT '',
		m_reason varchar(255) NOT NULL DEFAULT '',
		m_since varchar(10) NOT NULL DEFAULT '',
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

	// Cele minimalne z umowy: jedna pozycja na wiersz. Wartości wpisuje się w panelu albo przez API.
	dbDelta(
		'CREATE TABLE ' . amptp_table( 'goals' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		client_id bigint(20) unsigned NOT NULL,
		name varchar(190) NOT NULL DEFAULT '',
		target decimal(12,2) NOT NULL DEFAULT 0,
		done decimal(12,2) NOT NULL DEFAULT 0,
		due varchar(10) NOT NULL DEFAULT '',
		pos int(11) NOT NULL DEFAULT 0,
		updated_at datetime NOT NULL,
		PRIMARY KEY  (id),
		KEY client_id (client_id)
	) $charset;"
	);

	// Wyniki dzienne na kanał (wysyła je zewnętrzny automat; panel sam niczego nie pobiera).
	dbDelta(
		'CREATE TABLE ' . amptp_table( 'metrics' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		client_id bigint(20) unsigned NOT NULL,
		day varchar(10) NOT NULL,
		channel varchar(30) NOT NULL DEFAULT 'wszystkie',
		views bigint(20) unsigned NOT NULL DEFAULT 0,
		likes bigint(20) unsigned NOT NULL DEFAULT 0,
		comments bigint(20) unsigned NOT NULL DEFAULT 0,
		shares bigint(20) unsigned NOT NULL DEFAULT 0,
		saves bigint(20) unsigned NOT NULL DEFAULT 0,
		posts bigint(20) unsigned NOT NULL DEFAULT 0,
		updated_at datetime NOT NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY client_day_channel (client_id,day,channel)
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
		rcpt varchar(10) NOT NULL DEFAULT 'marek',
		tries int(11) NOT NULL DEFAULT 0,
		tried_at datetime DEFAULT NULL,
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
			'heygen' => amptp_client_cell( $c, 'kontoheygen' ),
			'eval'   => amptp_client_eval( $c, $now ),
		);
	}
	return $out;
}

/** Wartość komórki z karty klienta po kluczu nagłówka (np. „datazakupu”). */
function amptp_client_cell( $client, $key ) {
	$cells = json_decode( $client->data, true );
	foreach ( is_array( $cells ) ? $cells : array() as $cell ) {
		if ( amptp_header_key( $cell[0] ) === $key ) {
			return (string) $cell[1];
		}
	}
	return '';
}

/** Wiersz filmu z bazy → tablica dla logiki; „extra” to wszystkie kolumny po kluczu nagłówka. */
function amptp_film_array( $f ) {
	$extra = array();
	$cells = json_decode( $f->data, true );
	foreach ( is_array( $cells ) ? $cells : array() as $cell ) {
		$extra[ amptp_header_key( $cell[0] ) ] = (string) $cell[1];
	}
	return array_merge( get_object_vars( $f ), array( 'extra' => $extra ) );
}

/** Filmy pogrupowane po kliencie: client_id → lista tablic. */
function amptp_films_by_client() {
	$out = array();
	foreach ( amptp_get_films() as $f ) {
		$out[ (int) $f->client_id ][] = amptp_film_array( $f );
	}
	return $out;
}

function amptp_client_service( $client, array $films, $now = null ) {
	return amptp_service(
		array(
			'stage_no' => (int) $client->stage_no,
			'purchase' => amptp_client_cell( $client, 'datazakupu' ),
			'bought'   => amptp_client_cell( $client, 'filmymies' ),
		),
		$films,
		amptp_limits(),
		null === $now ? amptp_now() : $now,
		amptp_tz()
	);
}

/** Aktywni klienci z oceną etapu i obrazem obsługi: jak amptp_clients_evaluated() + „service”. */
function amptp_clients_serviced( $now = null ) {
	$now   = null === $now ? amptp_now() : $now;
	$films = amptp_films_by_client();
	$rows  = amptp_clients_evaluated( $now );
	foreach ( $rows as $i => $row ) {
		$rows[ $i ]['service'] = amptp_client_service( $row['client'], isset( $films[ $row['id'] ] ) ? $films[ $row['id'] ] : array(), $now );
	}
	return $rows;
}

/** Wszystkie zadania: z etapów i z rozliczenia tygodniowego. */
function amptp_all_tasks( $now ) {
	$tz    = amptp_tz();
	$rows  = amptp_clients_serviced( $now );
	$tasks = amptp_tasks( $rows, $now, $tz );
	foreach ( $rows as $row ) {
		$tasks = array_merge( $tasks, amptp_weekly_tasks( $row, $row['service']['weekly'], amptp_today( $now, $tz ) ) );
	}
	return amptp_merge_heygen( $tasks );
}

/* ---------- 0.4: cele, wyniki dzienne, sygnał, klienci z API ---------- */

function amptp_get_goals( $client_id ) {
	global $wpdb;
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, name, target, done, due FROM ' . amptp_table( 'goals' ) . ' WHERE client_id = %d ORDER BY pos ASC, id ASC', $client_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	foreach ( $rows as $i => $r ) {
		$rows[ $i ]['id']     = (int) $r['id'];
		$rows[ $i ]['target'] = (float) $r['target'];
		$rows[ $i ]['done']   = (float) $r['done'];
	}
	return $rows;
}

/**
 * Zapis celów. $replace = true: lista zastępuje wszystkie cele klienta (formularz w panelu).
 * $replace = false: cel o tej samej nazwie jest aktualizowany, nowy dopisywany (API).
 */
function amptp_save_goals( $client_id, array $goals, $replace, $now ) {
	global $wpdb;
	$t     = amptp_table( 'goals' );
	$tz    = amptp_tz();
	$saved = 0;
	if ( $replace ) {
		$wpdb->delete( $t, array( 'client_id' => (int) $client_id ) );
	}
	$pos = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(MAX(pos), 0) FROM $t WHERE client_id = %d", $client_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	foreach ( $goals as $raw ) {
		$g = amptp_clean_goal( $raw, $tz );
		if ( ! $g ) {
			continue;
		}
		$row = array( 'target' => $g['target'], 'done' => $g['done'], 'due' => $g['due'], 'updated_at' => amptp_utc( $now ) );
		$old = $replace ? null : $wpdb->get_row( $wpdb->prepare( "SELECT id, target, done, due FROM $t WHERE client_id = %d AND name = %s", $client_id, $g['name'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $old ) {
			// Przy aktualizacji pole pominięte w żądaniu zostaje bez zmian.
			foreach ( array( 'target', 'done', 'due' ) as $f ) {
				if ( ! is_array( $raw ) || ! array_key_exists( $f, $raw ) ) {
					unset( $row[ $f ] );
				}
			}
			$wpdb->update( $t, $row, array( 'id' => (int) $old->id ) );
		} else {
			$wpdb->insert( $t, array_merge( $row, array( 'client_id' => (int) $client_id, 'name' => $g['name'], 'pos' => ++$pos ) ) );
		}
		$saved++;
	}
	return $saved;
}

function amptp_get_metrics( $client_id, $from = '' ) {
	global $wpdb;
	return $wpdb->get_results( $wpdb->prepare( 'SELECT day, channel, views, likes, comments, shares, saves, posts FROM ' . amptp_table( 'metrics' ) . ' WHERE client_id = %d AND day >= %s ORDER BY day ASC, channel ASC', $client_id, $from ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
}

/** Zapis wyników dziennych: jeden wiersz na (klient, dzień, kanał); ponowne wysłanie nadpisuje podane pola. */
function amptp_save_metrics( $client_id, array $rows, $now ) {
	global $wpdb;
	$t     = amptp_table( 'metrics' );
	$saved = 0;
	foreach ( $rows as $raw ) {
		$m = amptp_clean_metric( $raw );
		if ( ! $m ) {
			continue;
		}
		$values = array( 'updated_at' => amptp_utc( $now ) );
		foreach ( array_keys( amptp_metric_fields() ) as $f ) {
			if ( null !== $m[ $f ] ) {
				$values[ $f ] = $m[ $f ];
			}
		}
		$id = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE client_id = %d AND day = %s AND channel = %s", $client_id, $m['day'], $m['channel'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $id ) {
			$wpdb->update( $t, $values, array( 'id' => (int) $id ) );
		} else {
			$wpdb->insert( $t, array_merge( $values, array( 'client_id' => (int) $client_id, 'day' => $m['day'], 'channel' => $m['channel'] ) ) );
		}
		$saved++;
	}
	return $saved;
}

/** Klient po numerze z panelu, telefonie, e-mailu albo imieniu i nazwisku. */
function amptp_find_client( $ref ) {
	global $wpdb;
	$t   = amptp_table( 'clients' );
	$ref = trim( (string) $ref );
	if ( '' === $ref ) {
		return null;
	}
	if ( preg_match( '/^\d{1,9}$/', $ref ) ) {
		return amptp_get_client( (int) $ref );
	}
	$digits = preg_replace( '/\D+/', '', $ref );
	$keys   = array( 'mail:' . strtolower( $ref ), 'name:' . amptp_header_key( $ref ) );
	if ( strlen( $digits ) >= 7 && false === strpos( $ref, '@' ) ) {
		array_unshift( $keys, 'tel:' . substr( $digits, -10 ) );
	}
	foreach ( $keys as $key ) {
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE ckey = %s", $key ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $row ) {
			return $row;
		}
	}
	foreach ( $wpdb->get_results( "SELECT * FROM $t ORDER BY active DESC, id ASC" ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( amptp_header_key( $row->name ) === amptp_header_key( $ref ) ) {
			return $row;
		}
	}
	return null;
}

/** Sygnał kolorem dla wiersza z amptp_clients_serviced(). */
function amptp_row_signal( array $row ) {
	$c = $row['client'];
	$w = isset( $row['service'] ) ? $row['service']['weekly'] : array( 'arrears' => 0, 'cause' => '' );
	return amptp_signal(
		$row['eval'],
		array( 'status' => $c->m_status, 'reason' => $c->m_reason, 'since' => $c->m_since ),
		array( 'who_since' => $c->who_since, 'arrears' => $w['arrears'], 'arrears_cause' => $w['cause'] )
	);
}

/** Zmiana etapu poza arkuszem (API): zapis, historia, skasowanie ręcznego statusu. */
function amptp_set_stage( $client, $stage_text, $since, $now ) {
	global $wpdb;
	list( $no, $label ) = amptp_parse_stage( $stage_text );
	$tz    = amptp_tz();
	$today = amptp_today( $now, $tz );
	$d     = amptp_parse_date( $since, $tz );
	$ymd   = $d ? $d['ymd'] : $today;
	$same  = (int) $client->stage_no === $no && ( $no > 0 || $client->stage_label === $label );
	$data  = array( 'stage_no' => $no, 'stage_label' => $label, 'stage_since' => $same && ! $d ? $client->stage_since : $ymd, 'updated_at' => amptp_utc( $now ) );
	if ( ! $same ) {
		$data = array_merge( $data, array( 'm_status' => '', 'm_reason' => '', 'm_since' => '' ) );
		amptp_add_history( (int) $client->id, $no, $label, $ymd, 'api', $now );
	}
	$wpdb->update( amptp_table( 'clients' ), $data, array( 'id' => (int) $client->id ) );
	return ! $same;
}
