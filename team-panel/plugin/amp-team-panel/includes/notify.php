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
	$t      = amptp_table( 'outbox' );
	$queued = false;
	foreach ( amptp_recipients( $kind ) as $rcpt ) {
		if ( '' === amptp_chat_for( $rcpt ) ) {
			continue;
		}
		$key = 'marek' === $rcpt ? $akey : $akey . '@' . $rcpt;
		if ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE akey = %s", $key ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			continue;
		}
		$queued = (bool) $wpdb->insert(
			$t,
			array(
				'akey'       => $key,
				'kind'       => $kind,
				'body'       => $body,
				'created_at' => amptp_utc( $now ),
				'sent_at'    => $already_sent ? amptp_utc( $now ) : null,
				'rcpt'       => $rcpt,
			)
		) || $queued;
	}
	return $queued;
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
		$txt = amptp_digest_text( amptp_all_tasks( $now ), $now, $tz, amptp_panel_url() );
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

/**
 * Wydaje czekające wiadomości. Wiadomość zostaje w kolejce, dopóki Make nie potwierdzi wysyłki
 * (`/outbox/ack`). Bez potwierdzenia jest wydawana ponownie po 10 minutach, najwyżej 5 razy.
 * W godzinach ciszy nie wydaje nic.
 */
function amptp_take_messages( $now ) {
	global $wpdb;
	if ( '' === amptp_chat_id() ) {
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
	$rows = $wpdb->get_results( "SELECT id, kind, body, rcpt, tries, tried_at FROM $t WHERE sent_at IS NULL ORDER BY id ASC LIMIT 50" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$out  = array();
	foreach ( $rows as $r ) {
		$chat = amptp_chat_for( $r->rcpt );
		if ( '' === trim( $r->body ) || '' === $chat ) {
			$wpdb->update( $t, array( 'sent_at' => amptp_utc( $now ) ), array( 'id' => (int) $r->id ) );
			continue;
		}
		if ( ! amptp_may_retry( (int) $r->tries, $r->tried_at ? strtotime( $r->tried_at . ' UTC' ) : 0, $now ) || count( $out ) >= 20 ) {
			continue;
		}
		$wpdb->update( $t, array( 'tries' => (int) $r->tries + 1, 'tried_at' => amptp_utc( $now ) ), array( 'id' => (int) $r->id ) );
		$out[] = array(
			'id'      => (int) $r->id,
			'kind'    => $r->kind,
			'chat_id' => $chat,
			'text'    => $r->body,
			'try'     => (int) $r->tries + 1,
		);
	}
	return $out;
}

/** Make potwierdza, że Telegram przyjął wiadomość. */
function amptp_ack_message( $id, $now ) {
	global $wpdb;
	return (bool) $wpdb->query( $wpdb->prepare( 'UPDATE ' . amptp_table( 'outbox' ) . ' SET sent_at = %s WHERE id = %d AND sent_at IS NULL', amptp_utc( $now ), (int) $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
}

/** Wiadomości, których nie udało się dostarczyć: czekające na ponowienie i porzucone po 5 próbach. */
function amptp_outbox_problems() {
	global $wpdb;
	$t = amptp_table( 'outbox' );
	return array(
		'retrying' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t WHERE sent_at IS NULL AND tries BETWEEN 1 AND 4" ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		'failed'   => (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t WHERE sent_at IS NULL AND tries >= 5" ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	);
}
