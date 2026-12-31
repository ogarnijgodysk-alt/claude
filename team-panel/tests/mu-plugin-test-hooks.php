<?php
/**
 * Tylko do testów lokalnych (nie wchodzi do zipa): pozwala ustawić zegar wtyczki i wyczyścić dane.
 */
add_filter(
	'amptp_now',
	function ( $now ) {
		$fake = (int) get_option( 'amptp_test_now', 0 );
		return $fake > 0 ? $fake : $now;
	}
);
// Zamiast prawdziwego webhooka Make: adresy hook.test.example są przechwytywane i liczone.
add_filter(
	'amptp_refresh_url_ok',
	function ( $ok, $url ) {
		return $ok || 0 === strpos( $url, 'https://hook.test.example/' );
	},
	10,
	2
);
add_filter(
	'pre_http_request',
	function ( $pre, $args, $url ) {
		if ( 0 !== strpos( $url, 'https://hook.test.example/' ) ) {
			return $pre;
		}
		update_option( 'amptp_test_hook_calls', (int) get_option( 'amptp_test_hook_calls', 0 ) + 1, false );
		if ( false !== strpos( $url, 'resync' ) ) {
			$last       = get_option( 'amptp_last_sync', array() );
			$last['ts'] = amptp_now();
			update_option( 'amptp_last_sync', $last, false );
		}
		return array( 'response' => array( 'code' => false !== strpos( $url, 'fail' ) ? 500 : 200, 'message' => '' ), 'body' => 'Accepted', 'headers' => array(), 'cookies' => array() );
	},
	10,
	3
);
add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'amptp-test/v1',
			'/now',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => function ( $r ) {
					update_option( 'amptp_test_now', (int) $r->get_param( 'ts' ), false );
					return array( 'now' => (int) get_option( 'amptp_test_now' ) );
				},
			)
		);
		register_rest_route(
			'amptp-test/v1',
			'/reset',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => function () {
					global $wpdb;
					foreach ( array( 'clients', 'history', 'films', 'outbox' ) as $t ) {
						$wpdb->query( 'DELETE FROM ' . amptp_table( $t ) );
					}
					foreach ( array( 'amptp_last_sync', 'amptp_tg_chat', 'amptp_limits', 'amptp_limits_tbd', 'amptp_test_now', 'amptp_digest_hour', 'amptp_quiet_from', 'amptp_tg_chat_michal', 'amptp_refresh_url', 'amptp_test_hook_calls' ) as $o ) {
						delete_option( $o );
					}
					foreach ( array( 'goals', 'metrics' ) as $t ) {
						$wpdb->query( 'DELETE FROM ' . amptp_table( $t ) );
					}
					// Starsze testy liczą na limitach z wersji 0.1–0.3; domyślne z 0.4 włącza /limits-default.
					update_option( 'amptp_limits', array( 1 => 1, 2 => 1, 3 => 1, 4 => 2, 5 => 7, 6 => 1, 7 => 1, 8 => 1, 9 => 7, 10 => 1, 11 => 1, 12 => 7, 13 => 2, 14 => 7, 15 => 3, 16 => 2, 17 => 2, 18 => 1, 19 => 7, 20 => 2, 21 => 7 ), false );
					update_option( 'amptp_limits_tbd', array( 1, 2, 3, 4, 6, 7, 8, 10, 11, 18, 20 ), false );
					$u = get_user_by( 'login', 'michal' );
					if ( $u ) {
						$u->remove_cap( AMPTP_CAP );
					}
					return array( 'ok' => true, 'secret' => get_option( 'amptp_secret' ) );
				},
			)
		);
		register_rest_route(
			'amptp-test/v1',
			'/limits-default',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => function () {
					delete_option( 'amptp_limits' );
					delete_option( 'amptp_limits_tbd' );
					return array( 'limits' => amptp_limits(), 'tbd' => amptp_limits_tbd() );
				},
			)
		);
		register_rest_route(
			'amptp-test/v1',
			'/state',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => function () {
					global $wpdb;
					return array(
						'secret'  => get_option( 'amptp_secret' ),
						'hooks'   => (int) get_option( 'amptp_test_hook_calls', 0 ),
						'history' => $wpdb->get_results( 'SELECT h.*, c.name FROM ' . amptp_table( 'history' ) . ' h JOIN ' . amptp_table( 'clients' ) . ' c ON c.id = h.client_id ORDER BY h.id' ),
						'outbox'  => $wpdb->get_results( 'SELECT * FROM ' . amptp_table( 'outbox' ) . ' ORDER BY id' ),
						'clients' => $wpdb->get_results( 'SELECT id, name, stage_no, who, active, source, who_since, m_status FROM ' . amptp_table( 'clients' ) . ' ORDER BY id' ),
					);
				},
			)
		);
	}
);
