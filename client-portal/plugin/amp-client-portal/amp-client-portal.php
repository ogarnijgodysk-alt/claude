<?php
/**
 * Plugin Name:       AI Models Partners – Client Portal
 * Description:       Strony klienta pod stałym, prywatnym linkiem: „Your videos” (akceptacja filmów i uwagi) oraz „Send us your footage” (wysyłka materiałów na Dysk Google). Panel obsługi: Portal klienta.
 * Version:           0.1.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            AI Models Partners
 * License:           GPL-2.0-or-later
 * Text Domain:       amp-client-portal
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'AMPCP_VERSION', '0.1.0' );
define( 'AMPCP_FILE', __FILE__ );
define( 'AMPCP_DIR', plugin_dir_path( __FILE__ ) );

require_once AMPCP_DIR . 'includes/db.php';
require_once AMPCP_DIR . 'includes/settings.php';
require_once AMPCP_DIR . 'includes/events.php';
require_once AMPCP_DIR . 'includes/api.php';
require_once AMPCP_DIR . 'includes/admin.php';

/**
 * Adresy klienta: /client/<token>/videos i /client/<token>/footage.
 */
function ampcp_pages() {
	return array( 'videos', 'footage' );
}

function ampcp_add_rewrite_rules() {
	add_rewrite_rule( '^client/([A-Za-z0-9]{20,64})/(videos|footage)/?$', 'index.php?ampcp_page=$matches[2]&ampcp_key=$matches[1]', 'top' );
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
	if ( ! preg_match( '#^client/([A-Za-z0-9]{20,64})/(videos|footage)$#', $path, $m ) ) {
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
 * a link do Dysku Google w ramce podglądu Dysku (mniej pewne na telefonach).
 */
function ampcp_video_source( $video ) {
	$out = array(
		'kind'   => 'file',
		'src'    => '',
		'open'   => '',
		'poster' => '',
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
	$url      = (string) $video->source_url;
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
	} else {
		$config['scriptUrl'] = ampcp_script_url();
		$config['maxBytes']  = ampcp_max_bytes();
		$config['maxFiles']  = AMPCP_MAX_FILES;
		$ampcp_title         = 'Send us your footage';
	}
	$ampcp_client = $client;
	$ampcp_page   = $page;
	$ampcp_config = $config;
	$ampcp_assets = $assets;
	$ampcp_other  = ampcp_client_url( $client, 'videos' === $page ? 'footage' : 'videos' );
	include AMPCP_DIR . 'templates/page.php';
	exit;
}
add_action( 'template_redirect', 'ampcp_render_page', 0 );

function ampcp_action_links( $links ) {
	array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=ampcp' ) ) . '">Klienci</a>', '<a href="' . esc_url( admin_url( 'admin.php?page=ampcp-settings' ) ) . '">Ustawienia</a>' );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'ampcp_action_links' );
