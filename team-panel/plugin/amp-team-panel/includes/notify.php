<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Wiadomości na Telegram. Wtyczka sama niczego nie wysyła: układa wiadomości w kolejce, a scenariusz Make
 * odbiera je z `/outbox` i przekazuje botowi. Dopóki w ustawieniach nie ma identyfikatora rozmowy,
 * nic nie trafia do kolejki i nic nie jest wydawane.
 */
function amptp_queue_message( $akey, $kind, $body, $now, $already_sent = false ) {
	global $wpdb;
	if ( '' === amptp_chat_id() ) {
		return false;
	}
	$t = amptp_table( 'outbox' );
	if ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE akey = %s", $akey ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return false;
	}
	return (bool) $wpdb->insert(
		$t,
		array(
			'akey'       => $akey,
			'kind'       => $kind,
			'body'       => $body,
			'created_at' => amptp_utc( $now ),
			'sent_at'    => $already_sent ? amptp_utc( $now ) : null,
		)
	);
}

function amptp_late_key( $row ) {
	$e = $row['eval'];
	return 'late:' . $row['id'] . ':' . $e['stage_no'] . ':' . $e['due_ymd'] . $e['due_time'];
}

/** Dokłada do kolejki to, co wynika z zegara: poranne zestawienie i terminy z godziną, które właśnie minęły. */
function amptp_prepare_messages( $now ) {
	if ( '' === amptp_chat_id() ) {
		return;
	}
	$tz    = amptp_tz();
	$local = new DateTime( '@' . $now );
	$local->setTimezone( $tz );
	$hour  = (int) $local->format( 'G' );
	$rows  = amptp_clients_evaluated( $now );

	if ( $hour >= amptp_digest_hour() ) {
		$key = 'digest:' . $local->format( 'Y-m-d' );
		$txt = amptp_digest_text( amptp_tasks( $rows, $now, $tz ), $now, $tz, amptp_panel_url() );
		if ( amptp_queue_message( $key, 'digest', $txt, $now ) ) {
			// Zaległości są już w zestawieniu – nie wysyłamy ich drugi raz osobno.
			global $wpdb;
			$wpdb->query( $wpdb->prepare( 'UPDATE ' . amptp_table( 'outbox' ) . " SET sent_at = %s WHERE kind = 'late' AND sent_at IS NULL", amptp_utc( $now ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			foreach ( $rows as $row ) {
				if ( 'late' === $row['eval']['status'] ) {
					amptp_queue_message( amptp_late_key( $row ), 'late', '', $now, true );
				}
			}
		}
	}

	// Termin z godziną mija w ciągu dnia – powiadomienie od razu. Terminy „na dzień” i limity etapów
	// mijają o północy, więc trafiają do porannego zestawienia.
	foreach ( $rows as $row ) {
		$e = $row['eval'];
		if ( 'termin' !== $e['due_source'] || '' === $e['due_time'] || $now <= $e['due_ts'] ) {
			continue;
		}
		$text = "⏰ Termin minął: {$row['name']}\n" . $e['next_step']
			. "\nTermin: " . amptp_date_label( $e['due_ymd'], $e['due_time'] )
			. "\nEtap: " . ( $e['stage_no'] ? $e['stage_no'] . '. ' : '' ) . $e['stage_name']
			. "\nNa kogo czeka: " . ( '' !== $row['client']->waiting ? $row['client']->waiting : $e['who'] )
			. "\n" . amptp_panel_url( array( 'tab' => 'client', 'id' => $row['id'] ) );
		amptp_queue_message( amptp_late_key( $row ), 'late', $text, $now );
	}
}

/** Wydaje czekające wiadomości i oznacza je jako wysłane. W godzinach ciszy nie wydaje nic. */
function amptp_take_messages( $now ) {
	global $wpdb;
	$chat = amptp_chat_id();
	if ( '' === $chat ) {
		return array();
	}
	amptp_prepare_messages( $now );
	$local = new DateTime( '@' . $now );
	$local->setTimezone( amptp_tz() );
	$hour = (int) $local->format( 'G' );
	if ( $hour < amptp_digest_hour() || $hour >= amptp_quiet_from() ) {
		return array();
	}
	$t    = amptp_table( 'outbox' );
	$rows = $wpdb->get_results( "SELECT id, kind, body FROM $t WHERE sent_at IS NULL ORDER BY id ASC LIMIT 20" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$out  = array();
	foreach ( $rows as $r ) {
		$wpdb->update( $t, array( 'sent_at' => amptp_utc( $now ) ), array( 'id' => (int) $r->id ) );
		if ( '' === trim( $r->body ) ) {
			continue;
		}
		$out[] = array(
			'id'      => (int) $r->id,
			'kind'    => $r->kind,
			'chat_id' => $chat,
			'text'    => $r->body,
		);
	}
	return $out;
}
