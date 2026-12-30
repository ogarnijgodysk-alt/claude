<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function amptp_ensure_secret() {
	if ( ! get_option( 'amptp_secret' ) ) {
		update_option( 'amptp_secret', wp_generate_password( 40, false, false ), false );
	}
}

function amptp_tz() {
	$name = (string) get_option( 'amptp_tz', 'Europe/Warsaw' );
	try {
		return new DateTimeZone( $name );
	} catch ( Exception $e ) {
		return new DateTimeZone( 'Europe/Warsaw' );
	}
}

/** Limity dni na etap: ustawienia nadpisują wartości domyślne z PROCES.md. */
function amptp_limits() {
	$limits = amptp_default_limits();
	$saved  = get_option( 'amptp_limits', array() );
	if ( is_array( $saved ) ) {
		foreach ( $saved as $no => $days ) {
			if ( isset( $limits[ (int) $no ] ) ) {
				$limits[ (int) $no ] = max( 0, (int) $days );
			}
		}
	}
	return $limits;
}

/** Numery etapów, których limit jest nadal „do ustalenia”. */
function amptp_limits_tbd() {
	$saved = get_option( 'amptp_limits_tbd', null );
	if ( is_array( $saved ) ) {
		return array_values( array_map( 'intval', $saved ) );
	}
	$out = array();
	foreach ( amptp_stages() as $no => $s ) {
		if ( $s['tbd'] ) {
			$out[] = $no;
		}
	}
	return $out;
}

function amptp_chat_id() {
	return trim( (string) get_option( 'amptp_tg_chat', '' ) );
}

function amptp_chat_id_michal() {
	return trim( (string) get_option( 'amptp_tg_chat_michal', '' ) );
}

/** Identyfikator rozmowy odbiorcy: „marek” albo „michal”. */
function amptp_chat_for( $rcpt ) {
	return 'michal' === $rcpt ? amptp_chat_id_michal() : amptp_chat_id();
}

/** Adres webhooka Make, który uruchamia synchronizację na żądanie. Pusty = brak przycisku „Odśwież teraz”. */
function amptp_refresh_url() {
	return trim( (string) get_option( 'amptp_refresh_url', '' ) );
}

function amptp_refresh_url_ok( $url ) {
	return (bool) apply_filters( 'amptp_refresh_url_ok', 1 === preg_match( '#^https://hook\.[a-z0-9.]+\.make\.com/[A-Za-z0-9]+$#', $url ), $url );
}

function amptp_digest_hour() {
	return min( 23, max( 0, (int) get_option( 'amptp_digest_hour', 7 ) ) );
}

function amptp_quiet_from() {
	return min( 24, max( 1, (int) get_option( 'amptp_quiet_from', 22 ) ) );
}

function amptp_panel_url( $args = array() ) {
	return add_query_arg( array_merge( array( 'page' => 'amptp' ), $args ), admin_url( 'admin.php' ) );
}

function amptp_save_settings() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Brak uprawnień.', 403 );
	}
	check_admin_referer( 'amptp_settings' );

	if ( isset( $_POST['amptp_new_secret'] ) ) {
		update_option( 'amptp_secret', wp_generate_password( 40, false, false ), false );
		wp_safe_redirect( amptp_panel_url( array( 'tab' => 'settings', 'saved' => 'secret' ) ) );
		exit;
	}

	$stages = amptp_stages();
	$limits = array();
	$tbd    = array();
	$posted = isset( $_POST['limit'] ) && is_array( $_POST['limit'] ) ? wp_unslash( $_POST['limit'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	$agreed = isset( $_POST['agreed'] ) && is_array( $_POST['agreed'] ) ? array_map( 'intval', array_keys( wp_unslash( $_POST['agreed'] ) ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	foreach ( $stages as $no => $s ) {
		$limits[ $no ] = isset( $posted[ $no ] ) ? min( 365, max( 0, (int) $posted[ $no ] ) ) : (int) $s['limit'];
		if ( ! in_array( $no, $agreed, true ) ) {
			$tbd[] = $no;
		}
	}
	update_option( 'amptp_limits', $limits, false );
	update_option( 'amptp_limits_tbd', $tbd, false );

	$chat = isset( $_POST['amptp_tg_chat'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['amptp_tg_chat'] ) ) ) : '';
	update_option( 'amptp_tg_chat', preg_match( '/^-?\d{4,20}$/', $chat ) ? $chat : '', false );
	$chat2 = isset( $_POST['amptp_tg_chat_michal'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['amptp_tg_chat_michal'] ) ) ) : '';
	update_option( 'amptp_tg_chat_michal', preg_match( '/^-?\d{4,20}$/', $chat2 ) ? $chat2 : '', false );
	$hook = isset( $_POST['amptp_refresh_url'] ) ? trim( esc_url_raw( wp_unslash( $_POST['amptp_refresh_url'] ) ) ) : '';
	update_option( 'amptp_refresh_url', amptp_refresh_url_ok( $hook ) ? $hook : '', false );
	update_option( 'amptp_digest_hour', isset( $_POST['amptp_digest_hour'] ) ? min( 23, max( 0, (int) $_POST['amptp_digest_hour'] ) ) : 7, false );
	update_option( 'amptp_quiet_from', isset( $_POST['amptp_quiet_from'] ) ? min( 24, max( 1, (int) $_POST['amptp_quiet_from'] ) ) : 22, false );

	// Dostęp dla osób, które nie są administratorami (np. Michał): uprawnienie nadawane wybranym kontom.
	$allowed = isset( $_POST['access'] ) && is_array( $_POST['access'] ) ? array_map( 'intval', array_keys( wp_unslash( $_POST['access'] ) ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	foreach ( get_users( array( 'fields' => 'all' ) ) as $user ) {
		if ( in_array( 'administrator', (array) $user->roles, true ) ) {
			continue;
		}
		if ( in_array( (int) $user->ID, $allowed, true ) ) {
			$user->add_cap( AMPTP_CAP );
		} else {
			$user->remove_cap( AMPTP_CAP );
		}
	}

	wp_safe_redirect( amptp_panel_url( array( 'tab' => 'settings', 'saved' => '1' ) ) );
	exit;
}
add_action( 'admin_post_amptp_save_settings', 'amptp_save_settings' );

/** Przycisk „Odśwież teraz”: woła webhook Make, a Make od razu przysyła świeży stan arkusza. */
function amptp_refresh_now() {
	if ( ! current_user_can( AMPTP_CAP ) ) {
		wp_die( 'Brak uprawnień.', 403 );
	}
	check_admin_referer( 'amptp_refresh' );
	$url    = amptp_refresh_url();
	$result = 'off';
	if ( '' !== $url && amptp_refresh_url_ok( $url ) ) {
		$before = get_option( 'amptp_last_sync', array() );
		$resp   = wp_remote_post(
			$url,
			array(
				'timeout' => 25,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( array( 'source' => 'team-panel', 'action' => 'refresh' ) ),
			)
		);
		$code   = is_wp_error( $resp ) ? 0 : (int) wp_remote_retrieve_response_code( $resp );
		$result = $code >= 200 && $code < 300 ? 'sent' : 'fail';
		if ( 'sent' === $result ) {
			wp_cache_delete( 'amptp_last_sync', 'options' );
			$after = get_option( 'amptp_last_sync', array() );
			if ( ! empty( $after['ts'] ) && ( empty( $before['ts'] ) || $after['ts'] > $before['ts'] ) ) {
				$result = 'ok';
			}
		}
	}
	wp_safe_redirect( amptp_panel_url( array( 'refreshed' => $result ) ) );
	exit;
}
add_action( 'admin_post_amptp_refresh', 'amptp_refresh_now' );
