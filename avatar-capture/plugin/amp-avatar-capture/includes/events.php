<?php
/**
 * Powiadomienia (webhook): gdy klient skończy nagranie albo zdjęcia, aplikacja zgłasza to
 * WordPressowi, a WordPress wysyła zdarzenie na adres z Ustawienia → Avatar Capture.
 * Adres webhooka nie trafia do przeglądarki klienta. Pusty adres = nic nie jest wysyłane.
 *
 * Format zdarzenia: patrz WEBHOOK.md w katalogu wtyczki.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function ampac_get_webhook_url() {
	return (string) get_option( 'ampac_webhook_url', '' );
}

function ampac_sanitize_webhook_url( $value ) {
	$value = trim( (string) $value );
	if ( '' === $value ) {
		return '';
	}
	$clean = esc_url_raw( $value, array( 'https' ) );
	if ( '' === $clean || 0 !== strpos( $clean, 'https://' ) ) {
		add_settings_error( 'ampac_webhook_url', 'ampac_bad_webhook', 'Adres webhooka musi zaczynać się od https://' );
		return ampac_get_webhook_url();
	}
	return $clean;
}

function ampac_event_types() {
	return array( 'recording_completed', 'photos_uploaded', 'photos_skipped', 'photos_ai_looks', 'test' );
}

/**
 * Adres, na który aplikacja klienta zgłasza zdarzenia. Pusty, gdy webhook nie jest ustawiony.
 */
function ampac_event_endpoint() {
	if ( '' === ampac_get_webhook_url() ) {
		return '';
	}
	return admin_url( 'admin-ajax.php?action=ampac_event', is_ssl() ? 'https' : 'admin' );
}

function ampac_event_text( $value, $max = 200 ) {
	if ( ! is_scalar( $value ) ) {
		return '';
	}
	$value = sanitize_text_field( (string) $value );
	return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $max ) : substr( $value, 0, $max );
}

/** Przepuszcza tylko linki do Dysku Google. */
function ampac_event_drive_link( $value ) {
	$value = is_scalar( $value ) ? trim( (string) $value ) : '';
	if ( strlen( $value ) > 300 || ! preg_match( '#^https://(drive|docs)\.google\.com/[A-Za-z0-9_\-./?=&%]+$#', $value ) ) {
		return '';
	}
	return $value;
}

/**
 * Buduje zdarzenie z danych zgłoszonych przez aplikację – tylko znane pola, przycięte i oczyszczone.
 *
 * @param array $in Dane z aplikacji.
 * @return array|null Zdarzenie albo null, gdy typ jest nieznany.
 */
function ampac_build_event( $in ) {
	$event = isset( $in['event'] ) ? sanitize_key( (string) $in['event'] ) : '';
	if ( ! in_array( $event, ampac_event_types(), true ) ) {
		return null;
	}
	$profiles = array(
		'real-estate'   => 'Real estate',
		'home-services' => 'Home services',
	);
	$path = isset( $in['profile'] ) ? sanitize_key( (string) $in['profile'] ) : '';
	if ( ! isset( $profiles[ $path ] ) ) {
		$path = 'real-estate';
	}
	$client_id = isset( $in['clientId'] ) && is_scalar( $in['clientId'] ) ? (string) $in['clientId'] : '';
	if ( ! preg_match( '/^[A-Za-z0-9_-]{1,40}$/', $client_id ) ) {
		$client_id = '';
	}

	$up     = ( isset( $in['uploaded'] ) && is_array( $in['uploaded'] ) ) ? $in['uploaded'] : array();
	$videos = array();
	if ( isset( $up['videos'] ) && is_array( $up['videos'] ) ) {
		foreach ( array_slice( $up['videos'], 0, 4 ) as $v ) {
			if ( ! is_array( $v ) ) {
				continue;
			}
			$videos[] = array(
				'shot'         => ampac_event_text( isset( $v['shot'] ) ? $v['shot'] : '', 40 ),
				'file'         => ampac_event_text( isset( $v['file'] ) ? $v['file'] : '', 160 ),
				'duration_sec' => isset( $v['duration_sec'] ) ? max( 0, min( 7200, (int) $v['duration_sec'] ) ) : 0,
				'link'         => ampac_event_drive_link( isset( $v['link'] ) ? $v['link'] : '' ),
				'check'        => ampac_event_text( isset( $v['check'] ) ? $v['check'] : '', 80 ),
			);
		}
	}
	$photo_files = array();
	$ph          = ( isset( $up['photos'] ) && is_array( $up['photos'] ) ) ? $up['photos'] : array();
	if ( isset( $ph['files'] ) && is_array( $ph['files'] ) ) {
		foreach ( array_slice( $ph['files'], 0, 40 ) as $f ) {
			$name = ampac_event_text( $f, 160 );
			if ( '' !== $name ) {
				$photo_files[] = $name;
			}
		}
	}
	$details = isset( $up['details'] ) ? sanitize_key( (string) $up['details'] ) : '';
	if ( ! in_array( $details, array( 'saved', 'skipped' ), true ) ) {
		$details = 'unknown';
	}

	$choice = isset( $in['photosChoice'] ) ? sanitize_key( (string) $in['photosChoice'] ) : '';
	if ( ! in_array( $choice, array( 'photos_now', 'photos_later', 'ai_looks' ), true ) ) {
		$choice = 'unknown';
	}

	$links_in = ( isset( $in['links'] ) && is_array( $in['links'] ) ) ? $in['links'] : array();
	$links    = array();
	foreach ( array( 'client_folder', 'clone_folder', 'photos_folder', 'questionnaire_folder' ) as $key ) {
		$links[ $key ] = ampac_event_drive_link( isset( $links_in[ $key ] ) ? $links_in[ $key ] : '' );
	}

	return array(
		'event'      => $event,
		'event_id'   => wp_generate_uuid4(),
		'sent_at'    => gmdate( 'c' ),
		'test'       => ! empty( $in['test'] ) || 'test' === $event,
		'source'     => 'amp-avatar-capture',
		'version'    => AMPAC_VERSION,
		'site'       => home_url( '/' ),
		'client'     => array(
			'id'          => $client_id,
			'name'        => ampac_event_text( isset( $in['clientName'] ) ? $in['clientName'] : '', 80 ),
			'folder_name' => ampac_event_text( isset( $in['folderName'] ) ? $in['folderName'] : '', 120 ),
		),
		'path'       => $path,
		'path_label' => $profiles[ $path ],
		'photos_choice' => $choice,
		'uploaded'   => array(
			'videos'       => $videos,
			'videos_count' => count( $videos ),
			'photos_count' => count( $photo_files ),
			'photos'       => $photo_files,
			'details_form' => $details,
		),
		'links'      => $links,
	);
}

/**
 * Wysyła zdarzenie na webhook. Zwraca true, gdy odbiornik odpowiedział kodem 2xx.
 */
function ampac_send_event( $event ) {
	$url = ampac_get_webhook_url();
	if ( '' === $url ) {
		return false;
	}
	$resp = wp_remote_post(
		$url,
		array(
			'timeout'     => 10,
			'redirection' => 2,
			'headers'     => array( 'Content-Type' => 'application/json; charset=utf-8' ),
			'body'        => wp_json_encode( $event ),
		)
	);
	if ( is_wp_error( $resp ) ) {
		return false;
	}
	$code = (int) wp_remote_retrieve_response_code( $resp );
	return $code >= 200 && $code < 300;
}

/**
 * Odbiera zgłoszenie z aplikacji klienta (bez logowania) i przekazuje je na webhook.
 */
function ampac_ajax_event() {
	nocache_headers();
	if ( '' === ampac_get_webhook_url() ) {
		wp_send_json( array( 'ok' => true, 'sent' => false ) );
	}
	$raw = file_get_contents( 'php://input' );
	if ( ! is_string( $raw ) || '' === $raw || strlen( $raw ) > 20000 ) {
		wp_send_json( array( 'ok' => false, 'error' => 'bad request' ), 400 );
	}
	$in = json_decode( $raw, true );
	if ( ! is_array( $in ) ) {
		wp_send_json( array( 'ok' => false, 'error' => 'bad json' ), 400 );
	}
	$event = ampac_build_event( $in );
	if ( null === $event ) {
		wp_send_json( array( 'ok' => false, 'error' => 'unknown event' ), 400 );
	}
	// Zdarzenie testowe może wysłać tylko administrator (przycisk w ustawieniach).
	if ( 'test' === $event['event'] && ! current_user_can( 'manage_options' ) ) {
		wp_send_json( array( 'ok' => false, 'error' => 'forbidden' ), 403 );
	}
	// Bezpiecznik przed zalewaniem webhooka: najwyżej 30 zdarzeń na 10 minut z jednego adresu.
	$ip    = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$key   = 'ampac_ev_' . md5( $ip );
	$count = (int) get_transient( $key );
	if ( $count >= 30 ) {
		wp_send_json( array( 'ok' => false, 'error' => 'too many events' ), 429 );
	}
	set_transient( $key, $count + 1, 10 * MINUTE_IN_SECONDS );

	$sent = ampac_send_event( $event );
	wp_send_json( array( 'ok' => $sent, 'sent' => $sent ), $sent ? 200 : 502 );
}
add_action( 'wp_ajax_ampac_event', 'ampac_ajax_event' );
add_action( 'wp_ajax_nopriv_ampac_event', 'ampac_ajax_event' );
