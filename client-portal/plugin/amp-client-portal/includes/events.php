<?php
/**
 * Zdarzenia wysyłane na webhook (Make): akceptacja filmu, uwagi do filmu, nowe materiały.
 * Każde zdarzenie jest najpierw zapisane w tabeli, potem wysyłane; nieudane wysyłki są ponawiane
 * (po 2, 10 i 30 minutach), a potem czekają w panelu na ręczne „Wyślij ponownie”.
 * Format: WEBHOOK.md w katalogu wtyczki.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function ampcp_client_payload( $client ) {
	return array(
		'id'          => (int) $client->id,
		'ref'         => $client->ref,
		'first_name'  => $client->first_name,
		'last_name'   => $client->last_name,
		'folder'      => $client->folder,
		'videos_url'  => ampcp_client_url( $client, 'videos' ),
		'footage_url' => ampcp_client_url( $client, 'footage' ),
		'scripts_url' => ampcp_client_url( $client, 'scripts' ),
	);
}

function ampcp_iso( $mysql_gmt ) {
	return gmdate( 'Y-m-d\TH:i:s\Z', strtotime( $mysql_gmt . ' UTC' ) );
}

/**
 * Zapisuje zdarzenie i od razu próbuje je wysłać.
 */
function ampcp_emit( $type, $client, array $data, $defer = false ) {
	global $wpdb;
	$payload = array_merge(
		array(
			'event'    => $type,
			'event_id' => 'evt_' . wp_generate_password( 20, false, false ),
			'sent_at'  => gmdate( 'Y-m-d\TH:i:s\Z' ),
			'site'     => home_url( '/' ),
			'client'   => ampcp_client_payload( $client ),
		),
		$data
	);
	$wpdb->insert(
		ampcp_table( 'events' ),
		array(
			'created_at' => ampcp_now(),
			'client_id'  => (int) $client->id,
			'type'       => $type,
			'payload'    => wp_json_encode( $payload ),
			'status'     => ampcp_webhook_url() ? 'pending' : 'off',
		)
	);
	$id = (int) $wpdb->insert_id;
	if ( $id && ampcp_webhook_url() ) {
		if ( $defer ) {
			// Kilka zdarzeń naraz (np. „Approve all”): klient dostaje odpowiedź od razu, wysyłka idzie tuż po niej.
			ampcp_deferred_events( $id );
			// Zabezpieczenie: gdyby proces padł przed wysyłką, zdarzenie pójdzie przy najbliższym ponawianiu.
			$wpdb->update( ampcp_table( 'events' ), array( 'next_try' => gmdate( 'Y-m-d H:i:s', time() + 120 ) ), array( 'id' => $id ) );
			if ( ! wp_next_scheduled( 'ampcp_retry_events' ) ) {
				wp_schedule_single_event( time() + 120, 'ampcp_retry_events' );
			}
		} else {
			ampcp_send_event( $id );
		}
	}
	return $id;
}

function ampcp_deferred_events( $id = 0 ) {
	static $ids = array();
	if ( $id ) {
		if ( ! $ids ) {
			add_action( 'shutdown', 'ampcp_flush_deferred_events' );
		}
		$ids[] = (int) $id;
	}
	return $ids;
}

function ampcp_flush_deferred_events() {
	if ( function_exists( 'fastcgi_finish_request' ) ) {
		fastcgi_finish_request();
	}
	foreach ( ampcp_deferred_events() as $id ) {
		ampcp_send_event( $id );
	}
}

function ampcp_send_event( $id ) {
	global $wpdb;
	$table = ampcp_table( 'events' );
	$event = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$url   = ampcp_webhook_url();
	if ( ! $event || ! $url ) {
		return false;
	}
	$body = $event->payload;
	$resp = wp_remote_post(
		$url,
		array(
			'timeout' => 10,
			'headers' => array(
				'Content-Type'      => 'application/json; charset=utf-8',
				'X-AMPCP-Event'     => $event->type,
				'X-AMPCP-Signature' => 'sha256=' . hash_hmac( 'sha256', $body, (string) get_option( 'ampcp_webhook_secret', '' ) ),
			),
			'body'    => $body,
		)
	);
	$code     = is_wp_error( $resp ) ? 0 : (int) wp_remote_retrieve_response_code( $resp );
	$attempts = (int) $event->attempts + 1;
	if ( $code >= 200 && $code < 300 ) {
		$wpdb->update(
			$table,
			array(
				'status'     => 'sent',
				'attempts'   => $attempts,
				'next_try'   => null,
				'last_error' => '',
			),
			array( 'id' => $id )
		);
		return true;
	}
	$delays = array( 1 => 2, 2 => 10, 3 => 30 ); // minuty do kolejnej próby
	$error  = is_wp_error( $resp ) ? $resp->get_error_message() : 'HTTP ' . $code;
	$next   = isset( $delays[ $attempts ] ) ? gmdate( 'Y-m-d H:i:s', time() + $delays[ $attempts ] * 60 ) : null;
	$wpdb->update(
		$table,
		array(
			'status'     => $next ? 'pending' : 'failed',
			'attempts'   => $attempts,
			'next_try'   => $next,
			'last_error' => substr( $error, 0, 250 ),
		),
		array( 'id' => $id )
	);
	if ( $next && ! wp_next_scheduled( 'ampcp_retry_events' ) ) {
		wp_schedule_single_event( time() + $delays[ $attempts ] * 60, 'ampcp_retry_events' );
	}
	return false;
}

function ampcp_retry_events() {
	global $wpdb;
	$table = ampcp_table( 'events' );
	$ids   = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$table} WHERE status = 'pending' AND next_try IS NOT NULL AND next_try <= %s ORDER BY id ASC LIMIT 20", ampcp_now() ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	foreach ( $ids as $id ) {
		ampcp_send_event( (int) $id );
	}
	$left = $wpdb->get_var( "SELECT MIN(next_try) FROM {$table} WHERE status = 'pending' AND next_try IS NOT NULL" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( $left && ! wp_next_scheduled( 'ampcp_retry_events' ) ) {
		wp_schedule_single_event( max( time() + 60, strtotime( $left . ' UTC' ) ), 'ampcp_retry_events' );
	}
}
add_action( 'ampcp_retry_events', 'ampcp_retry_events' );

/* ---------- treść zdarzeń ---------- */

function ampcp_video_payload( $video ) {
	$src = ampcp_video_source( $video );
	return array(
		'id'         => (int) $video->id,
		'title'      => $video->title,
		'is_pilot'   => (bool) $video->is_pilot,
		'version'    => (int) $video->version,
		'status'     => $video->status,
		'source'     => $src['kind'],
		'youtube_id' => 'youtube' === $src['kind'] ? $src['youtube_id'] : null,
		'url'        => $src['open'],
	);
}

function ampcp_emit_feedback( $client, $video, $feedback ) {
	$approved = 'approved' === $feedback['decision'];
	return ampcp_emit(
		$approved ? 'video.approved' : 'video.changes_requested',
		$client,
		array(
			'video'    => ampcp_video_payload( $video ),
			'feedback' => array(
				'decision'           => $feedback['decision'],
				'consent_to_publish' => $approved,
				'comment'            => $feedback['comment'],
				'timed_notes'        => $feedback['notes'],
				'pilot_answers'      => $feedback['pilot'] ? $feedback['pilot'] : null,
				'decided_at'         => ampcp_iso( $feedback['created_at'] ),
			),
		)
	);
}

/**
 * Zamyka paczkę materiałów i wysyła jedno zdarzenie „materials.uploaded”.
 * $complete = false: klient zamknął stronę przed końcem, ale część plików jest już na Dysku.
 */
function ampcp_close_batch( $batch, $complete = true ) {
	global $wpdb;
	$table = ampcp_table( 'uploads' );
	$row   = ampcp_upload_by_batch( $batch );
	if ( ! $row || 'open' !== $row->status ) {
		return false;
	}
	// Zmiana statusu z warunkiem: dwa równoległe wywołania nie wyślą zdarzenia dwa razy.
	$claimed = $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET status = %s, updated_at = %s WHERE id = %d AND status = 'open'", $complete ? 'done' : 'partial', ampcp_now(), $row->id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( ! $claimed ) {
		return false;
	}
	$files = json_decode( $row->files, true ) ?: array();
	if ( ! $files && '' === trim( $row->note ) ) {
		return false; // pusta paczka: nic do zgłoszenia
	}
	$client = ampcp_client( $row->client_id );
	if ( ! $client ) {
		return false;
	}
	$bytes = 0;
	$voice = false;
	foreach ( $files as $f ) {
		$bytes += (int) $f['size'];
		$voice  = $voice || 'voice' === $f['kind'];
	}
	ampcp_emit(
		'materials.uploaded',
		$client,
		array(
			'upload' => array(
				'batch_id'       => $row->batch,
				'complete'       => (bool) $complete,
				'note'           => $row->note,
				'has_voice_note' => $voice,
				'file_count'     => count( $files ),
				'total_bytes'    => $bytes,
				'folder_path'    => AMPCP_ROOT_FOLDER . '/' . $client->folder . '/' . AMPCP_MATERIALS_FOLDER,
				'folder_url'     => $row->folder_url,
				'files'          => array_values( $files ),
				'started_at'     => ampcp_iso( $row->created_at ),
			),
		)
	);
	return true;
}

/**
 * Paczka, której klient nie dokończył (zamknął stronę), zamyka się sama po 30 minutach bez nowych plików.
 */
function ampcp_sweep_batches() {
	global $wpdb;
	$table = ampcp_table( 'uploads' );
	$rows  = $wpdb->get_col( $wpdb->prepare( "SELECT batch FROM {$table} WHERE status = 'open' AND updated_at < %s LIMIT 20", gmdate( 'Y-m-d H:i:s', time() - 30 * MINUTE_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	foreach ( $rows as $batch ) {
		ampcp_close_batch( $batch, false );
	}
	if ( $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE status = 'open'" ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		ampcp_schedule_sweep();
	}
}
add_action( 'ampcp_sweep_batches', 'ampcp_sweep_batches' );

function ampcp_schedule_sweep() {
	if ( ! wp_next_scheduled( 'ampcp_sweep_batches' ) ) {
		wp_schedule_single_event( time() + 35 * MINUTE_IN_SECONDS, 'ampcp_sweep_batches' );
	}
}
