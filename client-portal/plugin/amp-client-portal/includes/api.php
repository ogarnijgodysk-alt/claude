<?php
/**
 * API dla stron klienta. Bez logowania: każde wywołanie niesie token z linku klienta
 * i działa wyłącznie na danych tego jednego klienta.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function ampcp_register_routes() {
	$routes = array(
		'feedback'       => 'ampcp_api_feedback',
		'upload/tickets' => 'ampcp_api_tickets',
		'upload/file'    => 'ampcp_api_file',
		'upload/finish'  => 'ampcp_api_finish',
	);
	foreach ( $routes as $path => $callback ) {
		register_rest_route(
			'ampcp/v1',
			'/' . $path,
			array(
				'methods'             => 'POST',
				'callback'            => $callback,
				'permission_callback' => '__return_true', // Autoryzacja = token klienta, sprawdzany w ampcp_api_client().
			)
		);
	}
}
add_action( 'rest_api_init', 'ampcp_register_routes' );

function ampcp_api_error( $code, $message, $status = 400, $extra = array() ) {
	return new WP_REST_Response(
		array_merge(
			array(
				'ok'      => false,
				'code'    => $code,
				'message' => $message,
			),
			$extra
		),
		$status
	);
}

function ampcp_api_ok( $data = array() ) {
	$resp = new WP_REST_Response( array_merge( array( 'ok' => true ), $data ), 200 );
	$resp->header( 'Cache-Control', 'no-store' );
	return $resp;
}

/**
 * Klient z tokenu albo null. Token ma 28 losowych znaków (ponad 160 bitów), więc zgadywanie jest nierealne;
 * blokady po adresie IP celowo nie ma, bo za wspólnym adresem (sieć komórkowa, CDN) odcinałaby prawdziwych klientów.
 */
function ampcp_api_client( WP_REST_Request $request ) {
	return ampcp_client_by_token( (string) $request->get_param( 'token' ) );
}

function ampcp_text( $value, $max ) {
	$value = sanitize_textarea_field( (string) ( is_scalar( $value ) ? $value : '' ) );
	return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $max ) : substr( $value, 0, $max );
}

/* ---------- akceptacja i uwagi ---------- */

function ampcp_pilot_questions() {
	return array(
		'sounds'  => array( 'yes', 'mostly', 'no' ),
		'content' => array( 'yes', 'mostly', 'no' ),
		'style'   => array( 'love', 'ok', 'change' ),
	);
}

function ampcp_api_feedback( WP_REST_Request $request ) {
	global $wpdb;
	$client = ampcp_api_client( $request );
	if ( ! $client ) {
		return ampcp_api_error( 'bad_link', 'This link is not valid.', 403 );
	}
	$video = ampcp_video( (int) $request->get_param( 'video_id' ) );
	// Film musi należeć do klienta z tokenu: cudzy identyfikator filmu nic nie da.
	if ( ! $video || (int) $video->client_id !== (int) $client->id ) {
		return ampcp_api_error( 'no_video', 'Video not found.', 404 );
	}
	$decision = (string) $request->get_param( 'decision' );
	if ( ! in_array( $decision, array( 'approved', 'changes' ), true ) ) {
		return ampcp_api_error( 'bad_decision', 'Please choose Approve or Request changes.' );
	}
	if ( 'review' !== $video->status || (int) $request->get_param( 'version' ) !== (int) $video->version ) {
		return ampcp_api_error( 'stale', 'This video was updated. Please reload the page.', 409 );
	}

	$comment = ampcp_text( $request->get_param( 'comment' ), 4000 );
	$notes   = array();
	$raw     = $request->get_param( 'notes' );
	if ( is_array( $raw ) ) {
		foreach ( array_slice( $raw, 0, 40 ) as $n ) {
			$text = is_array( $n ) && isset( $n['text'] ) ? ampcp_text( $n['text'], 1000 ) : '';
			if ( '' === $text ) {
				continue;
			}
			$sec     = max( 0, min( 86400, (int) round( (float) ( $n['seconds'] ?? 0 ) ) ) );
			$notes[] = array(
				'seconds' => $sec,
				'time'    => ampcp_clock( $sec ),
				'text'    => $text,
			);
		}
	}
	if ( 'changes' === $decision && '' === $comment && ! $notes ) {
		return ampcp_api_error( 'empty', 'Please tell us what to change.' );
	}

	$pilot = array();
	if ( $video->is_pilot ) {
		$raw = $request->get_param( 'pilot' );
		$raw = is_array( $raw ) ? $raw : array();
		foreach ( ampcp_pilot_questions() as $key => $options ) {
			if ( empty( $raw[ $key ] ) || ! in_array( $raw[ $key ], $options, true ) ) {
				return ampcp_api_error( 'pilot', 'Please answer the quick questions about your first video.' );
			}
			$pilot[ $key ] = $raw[ $key ];
		}
		$pilot['always_never'] = ampcp_text( $raw['always_never'] ?? '', 2000 );
	}

	// Zmiana statusu z warunkiem: podwójne kliknięcie albo dwie karty nie zapiszą dwóch decyzji.
	$now     = ampcp_now();
	$status  = 'approved' === $decision ? 'approved' : 'changes';
	$videos  = ampcp_table( 'videos' );
	$claimed = $wpdb->query( $wpdb->prepare( "UPDATE {$videos} SET status = %s, decided_at = %s, updated_at = %s WHERE id = %d AND status = 'review' AND version = %d", $status, $now, $now, $video->id, $video->version ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( ! $claimed ) {
		return ampcp_api_error( 'stale', 'This video was updated. Please reload the page.', 409 );
	}
	$feedback = array(
		'video_id'   => (int) $video->id,
		'client_id'  => (int) $client->id,
		'created_at' => $now,
		'version'    => (int) $video->version,
		'decision'   => $decision,
		'comment'    => $comment,
		'notes'      => $notes,
		'pilot'      => $pilot,
	);
	$wpdb->insert(
		ampcp_table( 'feedback' ),
		array_merge(
			$feedback,
			array(
				'notes'      => wp_json_encode( $notes ),
				'pilot'      => wp_json_encode( $pilot ),
				// Akceptacja jest zgodą na publikację: zapisujemy, skąd przyszła.
				'ip'         => isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '',
				'user_agent' => substr( sanitize_text_field( (string) $request->get_header( 'user_agent' ) ), 0, 250 ),
			)
		)
	);
	$video = ampcp_video( $video->id );
	ampcp_emit_feedback( $client, $video, $feedback );
	return ampcp_api_ok( array( 'video' => ampcp_video_view( $video ) ) );
}

/* ---------- materiały: bilety, pliki, zakończenie ---------- */

function ampcp_file_kind( $mime ) {
	if ( 0 === strpos( $mime, 'image/' ) ) {
		return 'photo';
	}
	return 0 === strpos( $mime, 'video/' ) ? 'video' : 'audio';
}

function ampcp_api_tickets( WP_REST_Request $request ) {
	global $wpdb;
	$client = ampcp_api_client( $request );
	if ( ! $client ) {
		return ampcp_api_error( 'bad_link', 'This link is not valid.', 403 );
	}
	if ( ! ampcp_script_url() || ! ampcp_secret() || '' === $client->folder ) {
		return ampcp_api_error( 'not_ready', 'Uploads are not available right now. Please text Marek.', 503 );
	}
	$files = $request->get_param( 'files' );
	$files = is_array( $files ) ? array_values( $files ) : array();
	$note  = ampcp_text( $request->get_param( 'note' ), 5000 );
	if ( ! $files && '' === $note && ! $request->get_param( 'batch' ) ) {
		return ampcp_api_error( 'empty', 'Please add at least one file or a note.' );
	}
	if ( count( $files ) > AMPCP_MAX_FILES + 1 ) {
		return ampcp_api_error( 'too_many', sprintf( 'Please send up to %d files at a time.', AMPCP_MAX_FILES ) );
	}
	// Limit na klienta: 300 plików na godzinę.
	$rate_key = 'ampcp_rate_' . (int) $client->id;
	$used     = (int) get_transient( $rate_key );
	if ( $used + count( $files ) > 300 ) {
		return ampcp_api_error( 'rate', 'That is a lot of files. Please try again in an hour.', 429 );
	}
	set_transient( $rate_key, $used + count( $files ), HOUR_IN_SECONDS );

	$types   = ampcp_allowed_types();
	$max     = ampcp_max_bytes();
	$stamp   = gmdate( 'Y-m-d Hi' );
	$tickets = array();
	$seen    = array();
	foreach ( $files as $i => $f ) {
		$f    = is_array( $f ) ? $f : array();
		$name = ampcp_clean_filename( $f['name'] ?? '' );
		$size = isset( $f['size'] ) ? (float) $f['size'] : 0;
		$ext  = strtolower( (string) pathinfo( $name, PATHINFO_EXTENSION ) );
		if ( '' === $name || ! isset( $types[ $ext ] ) ) {
			$tickets[] = array( 'error' => 'type', 'message' => 'This file type is not supported. Please send photos or videos.' );
			continue;
		}
		if ( $size < 1 || $size > $max ) {
			$tickets[] = array( 'error' => 'size', 'message' => $size < 1 ? 'This file is empty.' : sprintf( 'This file is too large (max %s).', size_format( $max ) ) );
			continue;
		}
		$mime  = $types[ $ext ];
		$voice = ! empty( $f['voice'] ) && 0 === strpos( $mime, 'audio/' );
		$final = $stamp . ' ' . ( $voice ? 'voice-note.' . $ext : $name );
		// Dwa pliki o tej samej nazwie w jednej paczce: dopisujemy numer.
		$n = 2;
		while ( isset( $seen[ strtolower( $final ) ] ) ) {
			$final = $stamp . ' ' . pathinfo( $name, PATHINFO_FILENAME ) . ' (' . $n++ . ').' . $ext;
		}
		$seen[ strtolower( $final ) ] = true;
		$tickets[]                    = array(
			'ticket' => ampcp_make_ticket( $client->folder, $final, $mime, (int) $size, $voice ? 'voice' : 'file' ),
			'name'   => $final,
			'mime'   => $mime,
		);
	}

	// Ponowienie wysyłki dopisuje pliki do tej samej paczki; inaczej zakładamy nową.
	$now = ampcp_now();
	$row = ampcp_api_batch( $client, $request );
	if ( $row ) {
		$batch  = $row->batch;
		$update = array( 'updated_at' => $now );
		if ( '' !== $note ) {
			$update['note'] = $note;
		}
		$wpdb->update( ampcp_table( 'uploads' ), $update, array( 'id' => $row->id ) );
	} else {
		$batch = 'b_' . wp_generate_password( 24, false, false );
		$wpdb->insert(
			ampcp_table( 'uploads' ),
			array(
				'client_id'  => (int) $client->id,
				'batch'      => $batch,
				'created_at' => $now,
				'updated_at' => $now,
				'status'     => 'open',
				'note'       => $note,
				'files'      => '[]',
				'folder_url' => '',
			)
		);
	}
	ampcp_schedule_sweep();

	$out = array(
		'batch'   => $batch,
		'tickets' => $tickets,
	);
	if ( '' !== $note ) {
		// Notka trafia też na Dysk jako plik tekstowy obok materiałów.
		$out['note'] = array(
			'ticket' => ampcp_make_ticket( $client->folder, $stamp . ' note.txt', 'text/plain', strlen( $note ), 'note' ),
			'text'   => $note,
		);
	}
	return ampcp_api_ok( $out );
}

/**
 * Paczka tego klienta, do której wolno jeszcze dopisywać, albo null.
 * Paczka zamknięta jako niedokończona (klient wrócił po przerwie albo plik szedł bardzo długo)
 * otwiera się z powrotem; po zakończeniu pójdzie drugie zdarzenie z pełną listą plików.
 */
function ampcp_api_batch( $client, WP_REST_Request $request ) {
	global $wpdb;
	$batch = (string) $request->get_param( 'batch' );
	$row   = '' !== $batch ? ampcp_upload_by_batch( $batch ) : null;
	if ( ! $row || (int) $row->client_id !== (int) $client->id || ! in_array( $row->status, array( 'open', 'partial' ), true ) ) {
		return null;
	}
	if ( 'partial' === $row->status ) {
		$wpdb->update( ampcp_table( 'uploads' ), array( 'status' => 'open' ), array( 'id' => $row->id ) );
		$row->status = 'open';
		ampcp_schedule_sweep();
	}
	return $row;
}

function ampcp_api_file( WP_REST_Request $request ) {
	global $wpdb;
	$client = ampcp_api_client( $request );
	if ( ! $client ) {
		return ampcp_api_error( 'bad_link', 'This link is not valid.', 403 );
	}
	$row = ampcp_api_batch( $client, $request );
	if ( ! $row ) {
		return ampcp_api_error( 'no_batch', 'Upload session not found.', 404 );
	}
	$ticket  = (string) $request->get_param( 'ticket' );
	$file_id = (string) $request->get_param( 'file_id' );
	$data    = ampcp_read_ticket( $ticket );
	if ( ! $data || $data['f'] !== $client->folder || ! preg_match( '/^[A-Za-z0-9_-]{10,100}$/', $file_id )
		|| ! ampcp_check_receipt( $ticket, $file_id, (string) $request->get_param( 'receipt' ) ) ) {
		return ampcp_api_error( 'bad_receipt', 'Could not confirm this file.', 400 );
	}
	$files = json_decode( $row->files, true ) ?: array();
	if ( ! isset( $files[ $file_id ] ) && 'note' !== $data['k'] ) {
		$files[ $file_id ] = array(
			'name'          => $data['n'],
			'mime'          => $data['m'],
			'size'          => (int) $data['s'],
			'kind'          => 'voice' === $data['k'] ? 'voice' : ampcp_file_kind( $data['m'] ),
			'drive_file_id' => $file_id,
			'drive_url'     => 'https://drive.google.com/file/d/' . $file_id . '/view',
		);
	}
	$update     = array(
		'files'      => wp_json_encode( $files ),
		'updated_at' => ampcp_now(),
	);
	$folder_url = (string) $request->get_param( 'folder_url' );
	if ( preg_match( '#^https://drive\.google\.com/[A-Za-z0-9_\-/?=&.%]+$#', $folder_url ) ) {
		$update['folder_url'] = $folder_url;
	}
	$wpdb->update( ampcp_table( 'uploads' ), $update, array( 'id' => $row->id ) );
	return ampcp_api_ok( array( 'count' => count( $files ) ) );
}

function ampcp_api_finish( WP_REST_Request $request ) {
	$client = ampcp_api_client( $request );
	if ( ! $client ) {
		return ampcp_api_error( 'bad_link', 'This link is not valid.', 403 );
	}
	$row = ampcp_api_batch( $client, $request );
	if ( ! $row ) {
		return ampcp_api_error( 'no_batch', 'Upload session not found.', 404 );
	}
	ampcp_close_batch( $row->batch, true );
	return ampcp_api_ok();
}
