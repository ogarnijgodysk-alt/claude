<?php
/**
 * Plugin Name:       AI Models Partners – Client Portal
 * Description:       Strony klienta pod stałym, prywatnym linkiem: „Your scripts” (akceptacja scenariuszy), „Your videos” (akceptacja filmów i uwagi) oraz „Send us your footage” (wysyłka materiałów na Dysk Google). Panel obsługi: Portal klienta.
 * Version:           0.3.2
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            AI Models Partners
 * License:           GPL-2.0-or-later
 * Text Domain:       amp-client-portal
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'AMPCP_VERSION', '0.3.2' );
define( 'AMPCP_FILE', __FILE__ );
define( 'AMPCP_DIR', plugin_dir_path( __FILE__ ) );

require_once AMPCP_DIR . 'includes/db.php';
require_once AMPCP_DIR . 'includes/settings.php';
require_once AMPCP_DIR . 'includes/events.php';
require_once AMPCP_DIR . 'includes/api.php';
require_once AMPCP_DIR . 'includes/scripts.php';
require_once AMPCP_DIR . 'includes/automation.php';
require_once AMPCP_DIR . 'includes/admin.php';

/**
 * Adresy klienta: /client/<token>/scripts, /client/<token>/videos i /client/<token>/footage.
 */
function ampcp_pages() {
	return array( 'scripts', 'videos', 'footage' );
}

function ampcp_add_rewrite_rules() {
	add_rewrite_rule( '^client/([A-Za-z0-9]{20,64})/(scripts|videos|footage)/?$', 'index.php?ampcp_page=$matches[2]&ampcp_key=$matches[1]', 'top' );
}
add_action( 'init', 'ampcp_add_rewrite_rules' );

function ampcp_maybe_upgrade() {
	if ( get_option( 'ampcp_version' ) !== AMPCP_VERSION ) {
		ampcp_install_tables();
		ampcp_ensure_secret();
		flush_rewrite_rules( false );
		update_option( 'ampcp_version', AMPCP_VERSION );
	}
}
add_action( 'init', 'ampcp_maybe_upgrade', 20 );

function ampcp_query_vars( $vars ) {
	$vars[] = 'ampcp_page';
	$vars[] = 'ampcp_key';
	return $vars;
}
add_filter( 'query_vars', 'ampcp_query_vars' );

/**
 * Zapas na wypadek nieodświeżonych reguł adresów: rozpoznaje adres po ścieżce.
 */
function ampcp_request_fallback( $qv ) {
	if ( ! empty( $qv['ampcp_page'] ) || empty( $_SERVER['REQUEST_URI'] ) ) {
		return $qv;
	}
	$path = trim( (string) wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH ), '/' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	$home = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
	if ( '' !== $home && 0 === strpos( $path, $home . '/' ) ) {
		$path = substr( $path, strlen( $home ) + 1 );
	}
	if ( ! preg_match( '#^client/([A-Za-z0-9]{20,64})/(scripts|videos|footage)$#', $path, $m ) ) {
		return $qv;
	}
	return array(
		'ampcp_page' => $m[2],
		'ampcp_key'  => $m[1],
	);
}
add_filter( 'request', 'ampcp_request_fallback' );

function ampcp_activate() {
	ampcp_install_tables();
	ampcp_ensure_secret();
	ampcp_add_rewrite_rules();
	flush_rewrite_rules();
	update_option( 'ampcp_version', AMPCP_VERSION );
}
register_activation_hook( __FILE__, 'ampcp_activate' );

function ampcp_deactivate() {
	flush_rewrite_rules();
	delete_option( 'ampcp_version' );
	wp_clear_scheduled_hook( 'ampcp_retry_events' );
	wp_clear_scheduled_hook( 'ampcp_sweep_batches' );
}
register_deactivation_hook( __FILE__, 'ampcp_deactivate' );

/**
 * Stały link klienta – działa z ładnymi linkami i bez nich.
 */
function ampcp_client_url( $client, $page ) {
	$token = is_object( $client ) ? $client->token : (string) $client;
	if ( get_option( 'permalink_structure' ) ) {
		return home_url( '/client/' . $token . '/' . $page . '/' );
	}
	return add_query_arg(
		array(
			'ampcp_page' => $page,
			'ampcp_key'  => $token,
		),
		home_url( '/' )
	);
}

function ampcp_clock( $seconds ) {
	$seconds = max( 0, (int) round( $seconds ) );
	return sprintf( '%d:%02d', floor( $seconds / 60 ), $seconds % 60 );
}

/**
 * Dane filmu w postaci dla strony klienta (bez pól wewnętrznych).
 */
function ampcp_video_view( $video ) {
	$src = ampcp_video_source( $video );
	$fb  = ampcp_last_feedback( $video->id, (int) $video->version );
	return array(
		'id'       => (int) $video->id,
		'title'    => $video->title,
		'pilot'    => (bool) $video->is_pilot,
		'version'  => (int) $video->version,
		'status'   => $video->status,
		'kind'     => $src['kind'],
		'vertical' => $src['vertical'],
		'src'      => $src['src'],
		'open'     => $src['open'],
		'poster'   => $src['poster'],
		'decided'  => $video->decided_at ? mysql2date( 'M j, Y', $video->decided_at ) : '',
		'feedback' => $fb ? array(
			'comment' => $fb->comment,
			'notes'   => json_decode( $fb->notes, true ) ?: array(),
		) : null,
	);
}

/**
 * Skąd odtwarzać film: plik MP4 (biblioteka mediów albo bezpośredni adres) w odtwarzaczu telefonu,
 * link YouTube'a w odtwarzaczu YouTube'a (youtube-nocookie.com), a link do Dysku Google w ramce podglądu Dysku
 * (mniej pewne na telefonach).
 */
function ampcp_video_source( $video ) {
	$out = array(
		'kind'       => 'file',
		'src'        => '',
		'open'       => '',
		'poster'     => '',
		'vertical'   => false,
		'youtube_id' => '',
	);
	if ( $video->attachment_id ) {
		$url = wp_get_attachment_url( (int) $video->attachment_id );
		if ( $url ) {
			$out['src']  = $url;
			$out['open'] = $url;
			$thumb       = get_the_post_thumbnail_url( (int) $video->attachment_id, 'large' );
			if ( $thumb ) {
				$out['poster'] = $thumb;
			}
			return $out;
		}
	}
	$url = (string) $video->source_url;
	$yt  = ampcp_youtube_parse( $url );
	if ( $yt ) {
		$aspect            = isset( $video->aspect ) ? (string) $video->aspect : '';
		$out['kind']       = 'youtube';
		$out['youtube_id'] = $yt['id'];
		// Pion: wybór obsługi w panelu, a przy „automatycznie” link do Shortsa.
		$out['vertical'] = 'vertical' === $aspect || ( 'horizontal' !== $aspect && $yt['shorts'] );
		$out['src']      = 'https://www.youtube-nocookie.com/embed/' . $yt['id'] . '?' . http_build_query(
			array(
				'playsinline'    => 1,
				'rel'            => 0,
				'modestbranding' => 1,
				'enablejsapi'    => 1,
				'origin'         => ampcp_origin(),
			)
		);
		$out['open']     = $yt['shorts'] ? 'https://www.youtube.com/shorts/' . $yt['id'] : 'https://www.youtube.com/watch?v=' . $yt['id'];
		return $out;
	}
	$drive_id = ampcp_drive_id( $url );
	if ( $drive_id ) {
		$out['kind'] = 'drive';
		$out['src']  = 'https://drive.google.com/file/d/' . $drive_id . '/preview';
		$out['open'] = 'https://drive.google.com/file/d/' . $drive_id . '/view';
		return $out;
	}
	$out['src']  = $url;
	$out['open'] = $url;
	return $out;
}

/**
 * Adres strony bez ścieżki (schemat + host + port): tyle wolno zdradzić odtwarzaczowi YouTube'a.
 */
function ampcp_origin() {
	$p = wp_parse_url( home_url() );
	return ( isset( $p['scheme'] ) ? $p['scheme'] : 'https' ) . '://' . ( isset( $p['host'] ) ? $p['host'] : '' ) . ( isset( $p['port'] ) ? ':' . $p['port'] : '' );
}

function ampcp_is_youtube_url( $url ) {
	$host = strtolower( (string) wp_parse_url( (string) $url, PHP_URL_HOST ) );
	return in_array( $host, array( 'youtube.com', 'www.youtube.com', 'm.youtube.com', 'music.youtube.com', 'youtu.be', 'www.youtu.be', 'youtube-nocookie.com', 'www.youtube-nocookie.com' ), true );
}

/**
 * Rozpoznaje link YouTube'a: watch?v=, youtu.be/, /shorts/, /embed/, /live/.
 * Zwraca identyfikator filmu (11 znaków) i informację, czy to Shorts, albo null.
 */
function ampcp_youtube_parse( $url ) {
	$url = trim( (string) $url );
	if ( 0 !== strpos( $url, 'https://' ) || ! ampcp_is_youtube_url( $url ) ) {
		return null;
	}
	$host   = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
	$path   = (string) wp_parse_url( $url, PHP_URL_PATH );
	$id     = '';
	$shorts = false;
	if ( false !== strpos( $host, 'youtu.be' ) ) {
		$id = strtok( ltrim( $path, '/' ), '/' );
	} elseif ( preg_match( '#^/(shorts|embed|live|v)/([^/?&]+)#', $path, $m ) ) {
		$id     = $m[2];
		$shorts = 'shorts' === $m[1];
	} elseif ( '/watch' === rtrim( $path, '/' ) ) {
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $q );
		$id = isset( $q['v'] ) && is_string( $q['v'] ) ? $q['v'] : '';
	}
	if ( ! is_string( $id ) || ! preg_match( '/^[A-Za-z0-9_-]{11}$/', $id ) ) {
		return null;
	}
	return array(
		'id'     => $id,
		'shorts' => $shorts,
	);
}

function ampcp_drive_id( $url ) {
	if ( ! preg_match( '#^https://(drive|docs)\.google\.com/#', $url ) ) {
		return '';
	}
	if ( preg_match( '#/d/([A-Za-z0-9_-]{10,})#', $url, $m ) || preg_match( '#[?&]id=([A-Za-z0-9_-]{10,})#', $url, $m ) ) {
		return $m[1];
	}
	return '';
}

/**
 * Wyświetla stronę klienta bez motywu WordPressa.
 */
function ampcp_render_page() {
	$page = (string) get_query_var( 'ampcp_page' );
	if ( '' === $page ) {
		return;
	}
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true );
	}
	nocache_headers();
	header( 'Content-Type: text/html; charset=utf-8' );
	header( 'X-Robots-Tag: noindex, nofollow', true );
	// Token jest w adresie: nie przekazujemy go dalej w nagłówku Referer.
	header( 'Referrer-Policy: no-referrer' );
	header( 'Permissions-Policy: microphone=(self)' );

	$client = in_array( $page, ampcp_pages(), true ) ? ampcp_client_by_token( (string) get_query_var( 'ampcp_key' ) ) : null;
	$assets = plugins_url( 'assets/', AMPCP_FILE );
	if ( ! $client ) {
		status_header( 404 );
		$ampcp_title = 'Link not found';
		include AMPCP_DIR . 'templates/notfound.php';
		exit;
	}
	status_header( 200 );

	$config = array(
		'version' => AMPCP_VERSION,
		'api'     => esc_url_raw( rest_url( 'ampcp/v1/' ) ),
		'token'   => $client->token,
	);
	if ( 'videos' === $page ) {
		$config['videos'] = array_map( 'ampcp_video_view', ampcp_videos( $client->id ) );
		$ampcp_title      = 'Your videos';
	} elseif ( 'scripts' === $page ) {
		$config['scripts'] = array_map( 'ampcp_script_view', ampcp_scripts( $client->id ) );
		$ampcp_title       = 'Your scripts';
	} else {
		// Klient bez folderu na Dysku (np. założony automatem): strona pokazuje uprzejmy komunikat zamiast formularza.
		$config['scriptUrl'] = '' !== $client->folder ? ampcp_script_url() : '';
		$config['maxBytes']  = ampcp_max_bytes();
		$config['maxFiles']  = AMPCP_MAX_FILES;
		$ampcp_title         = 'Send us your footage';
	}
	$ampcp_client = $client;
	$ampcp_page   = $page;
	$ampcp_config = $config;
	$ampcp_assets = $assets;
	$ampcp_tabs   = array();
	foreach ( array( 'scripts' => 'Scripts', 'videos' => 'Videos', 'footage' => 'Send footage' ) as $key => $label ) {
		if ( 'footage' === $key && '' === $client->folder && 'footage' !== $page ) {
			continue; // bez folderu nie ma dokąd wysyłać, więc nie kusimy zakładką
		}
		$ampcp_tabs[ $key ] = array( $label, ampcp_client_url( $client, $key ) );
	}
	include AMPCP_DIR . 'templates/page.php';
	exit;
}
add_action( 'template_redirect', 'ampcp_render_page', 0 );

function ampcp_action_links( $links ) {
	array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=ampcp' ) ) . '">Klienci</a>', '<a href="' . esc_url( admin_url( 'admin.php?page=ampcp-settings' ) ) . '">Ustawienia</a>' );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'ampcp_action_links' );
