<?php
/**
 * Ustawienia: adres skryptu Google (odbiór plików na Dysk), wspólny sekret, webhook, limity plików.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'AMPCP_MAX_FILES', 30 );            // plików w jednej paczce
define( 'AMPCP_MATERIALS_FOLDER', '04_Materials' );
define( 'AMPCP_ROOT_FOLDER', 'Client Uploads' );
define( 'AMPCP_TICKET_TTL', 6 * HOUR_IN_SECONDS );

function ampcp_capability() {
	return apply_filters( 'ampcp_capability', 'manage_options' );
}

function ampcp_ensure_secret() {
	if ( ! get_option( 'ampcp_secret' ) ) {
		add_option( 'ampcp_secret', wp_generate_password( 48, false, false ), '', false );
	}
	if ( ! get_option( 'ampcp_api_key' ) ) {
		add_option( 'ampcp_api_key', wp_generate_password( 48, false, false ), '', false );
	}
	if ( ! get_option( 'ampcp_webhook_secret' ) ) {
		add_option( 'ampcp_webhook_secret', wp_generate_password( 40, false, false ), '', false );
	}
}

function ampcp_secret() {
	return (string) get_option( 'ampcp_secret', '' );
}

function ampcp_script_url() {
	$url = trim( (string) get_option( 'ampcp_script_url', '' ) );
	return preg_match( '#^https://script\.google\.com/macros/s/[A-Za-z0-9_-]+/exec$#', $url ) ? $url : '';
}

function ampcp_webhook_url() {
	$url = trim( (string) get_option( 'ampcp_webhook_url', '' ) );
	return ( 0 === strpos( $url, 'https://' ) && wp_parse_url( $url, PHP_URL_HOST ) ) ? esc_url_raw( $url, array( 'https' ) ) : '';
}

function ampcp_max_bytes() {
	$mb = (int) get_option( 'ampcp_max_mb', 2048 );
	$mb = max( 10, min( 3072, $mb ) );
	return $mb * 1024 * 1024;
}

/**
 * Dozwolone pliki od klienta: zdjęcia, nagrania wideo i dźwięk. Typ sprawdzany po rozszerzeniu
 * (telefony często nie podają typu albo podają błędny), a typ wysyłany na Dysk ustala serwer.
 */
function ampcp_allowed_types() {
	return array(
		'jpg'  => 'image/jpeg',
		'jpeg' => 'image/jpeg',
		'png'  => 'image/png',
		'webp' => 'image/webp',
		'gif'  => 'image/gif',
		'heic' => 'image/heic',
		'heif' => 'image/heif',
		'mp4'  => 'video/mp4',
		'm4v'  => 'video/x-m4v',
		'mov'  => 'video/quicktime',
		'webm' => 'video/webm',
		'3gp'  => 'video/3gpp',
		'm4a'  => 'audio/mp4',
		'mp3'  => 'audio/mpeg',
		'aac'  => 'audio/aac',
		'wav'  => 'audio/wav',
		'ogg'  => 'audio/ogg',
		'weba' => 'audio/webm',
	);
}

function ampcp_clean_filename( $name ) {
	$name = wp_basename( str_replace( '\\', '/', (string) $name ) );
	$name = preg_replace( '/[\x00-\x1f\\\\\/:*?"<>|]+/u', ' ', $name );
	$name = trim( preg_replace( '/\s+/u', ' ', (string) $name ), " ." );
	if ( function_exists( 'mb_substr' ) ) {
		$ext  = pathinfo( $name, PATHINFO_EXTENSION );
		$base = mb_substr( pathinfo( $name, PATHINFO_FILENAME ), 0, 80 );
		$name = '' !== $ext ? $base . '.' . $ext : $base;
	}
	return $name;
}

/* ---------- bilety wysyłki (podpis HMAC wspólnym sekretem ze skryptem Google) ---------- */

function ampcp_b64url( $data ) {
	return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
}

function ampcp_b64url_decode( $data ) {
	return base64_decode( strtr( (string) $data, '-_', '+/' ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
}

/**
 * Bilet mówi skryptowi Google, do którego folderu, pod jaką nazwą i jak duży plik wolno przyjąć.
 * Bez ważnego biletu skrypt nie przyjmie niczego, więc sam adres skryptu nie wystarcza do wgrywania.
 */
function ampcp_make_ticket( $folder, $name, $mime, $size, $kind = 'file' ) {
	$body = ampcp_b64url(
		wp_json_encode(
			array(
				'f' => $folder,
				'n' => $name,
				'm' => $mime,
				's' => (int) $size,
				'k' => $kind,
				'e' => time() + AMPCP_TICKET_TTL,
			)
		)
	);
	return $body . '.' . hash_hmac( 'sha256', $body, ampcp_secret() );
}

function ampcp_read_ticket( $ticket ) {
	$parts = explode( '.', (string) $ticket );
	if ( 2 !== count( $parts ) || ! hash_equals( hash_hmac( 'sha256', $parts[0], ampcp_secret() ), $parts[1] ) ) {
		return null;
	}
	$data = json_decode( (string) ampcp_b64url_decode( $parts[0] ), true );
	return is_array( $data ) ? $data : null;
}

/**
 * Pokwitowanie ze skryptu: dowód, że plik z tego biletu naprawdę trafił na Dysk pod tym identyfikatorem.
 */
function ampcp_check_receipt( $ticket, $file_id, $receipt ) {
	$parts = explode( '.', (string) $ticket );
	if ( 2 !== count( $parts ) ) {
		return false;
	}
	return hash_equals( hash_hmac( 'sha256', 'done|' . $file_id . '|' . $parts[1], ampcp_secret() ), (string) $receipt );
}
