<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Przyjmuje stan zakładek „Klienci” i „Filmy” i zapisuje kopię. Arkusz jest źródłem prawdy:
 * klient, którego nie ma już w arkuszu, znika z list (historia zostaje), a filmy są zastępowane w całości.
 * Zmianę etapu wtyczka zapisuje sama w historii.
 *
 * @return array|WP_Error
 */
function amptp_sync( $payload ) {
	global $wpdb;
	$tables = amptp_payload_tables( $payload );
	if ( ! isset( $tables['klienci'] ) || empty( $tables['klienci'] ) ) {
		return new WP_Error( 'amptp_no_clients_table', 'Brak zakładki „Klienci” w przesłanych danych.', array( 'status' => 422 ) );
	}
	$header = array_map( 'amptp_header_key', array_map( 'strval', array_filter( (array) $tables['klienci'][0], 'is_scalar' ) ) );
	if ( ! in_array( 'etap', $header, true ) || ( ! in_array( 'imie', $header, true ) && ! in_array( 'nazwisko', $header, true ) ) ) {
		return new WP_Error( 'amptp_bad_header', 'Zakładka „Klienci” nie ma kolumn „Etap” i „Imię”/„Nazwisko” w pierwszym wierszu.', array( 'status' => 422 ) );
	}

	$now     = amptp_now();
	$tz      = amptp_tz();
	$today   = amptp_today( $now, $tz );
	$t       = amptp_table( 'clients' );
	$seen     = array();
	$last     = get_option( 'amptp_last_sync', array() );
	$had_sync = ! empty( $last['ts'] );
	$by_name = array();
	$by_tel  = array();
	$stats   = array(
		'clients'       => 0,
		'films'         => 0,
		'new_clients'   => 0,
		'stage_changes' => 0,
		'queued'        => 0,
	);

	foreach ( amptp_table_rows( $tables['klienci'] ) as $row ) {
		$cells = $row['cells'];
		$ckey  = amptp_client_key( $cells );
		if ( '' === $ckey ) {
			continue;
		}
		$n = 2;
		$base = $ckey;
		while ( isset( $seen[ $ckey ] ) ) {
			$ckey = $base . '#' . $n++;
		}
		$seen[ $ckey ] = true;

		list( $stage_no, $stage_label ) = amptp_parse_stage( isset( $cells['etap'] ) ? $cells['etap'] : '' );
		$since   = isset( $cells['etapod'] ) ? $cells['etapod'] : '';
		$waiting = isset( $cells['nakogoczeka'] ) ? $cells['nakogoczeka'] : '';
		$who     = amptp_who( $waiting );
		$name    = amptp_client_name( $cells );
		$ordered = array();
		foreach ( $row['labels'] as $key => $label ) {
			$ordered[] = array( $label, isset( $cells[ $key ] ) ? $cells[ $key ] : '' );
		}
		$data = array(
			'row_num'     => (int) $row['row'],
			'name'        => '' !== $name ? $name : '(bez nazwiska)',
			'stage_no'    => $stage_no,
			'stage_label' => $stage_label,
			'stage_since' => $since,
			'waiting'     => $waiting,
			'who'         => $who,
			'next_step'   => isset( $cells['nastepnykrok'] ) ? $cells['nastepnykrok'] : '',
			'due'         => isset( $cells['termin'] ) ? $cells['termin'] : '',
			'data'        => wp_json_encode( $ordered ),
			'active'      => 1,
			'updated_at'  => amptp_utc( $now ),
		);

		$old       = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE ckey = %s", $ckey ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$since_ymd = amptp_parse_date( $since, $tz );
		if ( ! $old ) {
			$data['ckey']       = $ckey;
			$data['first_seen'] = amptp_utc( $now );
			$wpdb->insert( $t, $data );
			$id = (int) $wpdb->insert_id;
			amptp_add_history( $id, $stage_no, $stage_label, $since_ymd ? $since_ymd['ymd'] : $today, $since_ymd ? 'arkusz' : 'panel', $now );
			$wpdb->update( $t, array( 'who_since' => $since_ymd ? $since_ymd['ymd'] : $today ), array( 'id' => $id ) );
			$stats['new_clients']++;
			$was_who = '';
			// Pierwsza synchronizacja wczytuje całą listę naraz – wtedy nie zgłaszamy „nowych”.
			if ( $had_sync ) {
				$text = "🆕 Nowy klient w panelu: {$data['name']}\nEtap: " . ( $stage_no ? $stage_no . '. ' : '' ) . $stage_label
					. "\n" . amptp_panel_url( array( 'tab' => 'client', 'id' => $id ) );
				if ( amptp_queue_message( 'new:' . $id, 'new', $text, $now ) ) {
					$stats['queued']++;
				}
			}
		} else {
			$id = (int) $old->id;
			// Klient założony przez API i potem wpisany do arkusza przechodzi pod arkusz.
			$data['source'] = 'arkusz';
			if ( $old->who !== $who || '' === $old->who_since ) {
				$data['who_since'] = $today;
			}
			$stage_changed = (int) $old->stage_no !== $stage_no || ( 0 === $stage_no && $old->stage_label !== $stage_label );
			if ( $stage_changed ) {
				// Status ustawiony ręcznie dotyczył poprzedniego etapu.
				$data = array_merge( $data, array( 'm_status' => '', 'm_reason' => '', 'm_since' => '' ) );
			}
			$wpdb->update( $t, $data, array( 'id' => $id ) );
			if ( $stage_changed ) {
				// Data wejścia: „Etap od” z arkusza, jeśli ktoś ją zmienił razem z etapem; inaczej dzień synchronizacji.
				$use_sheet = $since_ymd && $since !== $old->stage_since;
				amptp_add_history( $id, $stage_no, $stage_label, $use_sheet ? $since_ymd['ymd'] : $today, $use_sheet ? 'arkusz' : 'panel', $now );
				$stats['stage_changes']++;
			}
			$was_who = $old->active ? $old->who : '';
		}
		if ( 'Marek' === $who && 'Marek' !== $was_who ) {
			$text = "🔔 Czeka na Marka: {$data['name']}\nEtap: " . ( $stage_no ? $stage_no . '. ' : '' ) . $stage_label
				. "\nNa kogo czeka: $waiting"
				. ( '' !== $data['next_step'] ? "\nNastępny krok: {$data['next_step']}" : '' )
				. ( '' !== $data['due'] ? "\nTermin: {$data['due']}" : '' )
				. "\n" . amptp_panel_url( array( 'tab' => 'client', 'id' => $id ) );
			if ( amptp_queue_message( 'wait:' . $id . ':' . $now, 'wait', $text, $now ) ) {
				$stats['queued']++;
			}
		}
		$stats['clients']++;
		$by_name[ amptp_header_key( $name ) ] = $id;
		$digits                              = preg_replace( '/\D+/', '', isset( $cells['telefon'] ) ? $cells['telefon'] : '' );
		if ( strlen( $digits ) >= 7 ) {
			$by_tel[ substr( $digits, -10 ) ] = $id;
		}
	}

	// Klienci usunięci z arkusza przestają być widoczni; ich historia zostaje w bazie.
	foreach ( $wpdb->get_results( "SELECT id, ckey FROM $t WHERE active = 1 AND source <> 'api'" ) as $c ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! isset( $seen[ $c->ckey ] ) ) {
			$wpdb->update( $t, array( 'active' => 0 ), array( 'id' => (int) $c->id ) );
		}
	}

	if ( isset( $tables['filmy'] ) ) {
		$f = amptp_table( 'films' );
		$wpdb->query( "DELETE FROM $f" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		foreach ( amptp_table_rows( $tables['filmy'] ) as $row ) {
			$cells  = $row['cells'];
			$client = isset( $cells['klient'] ) ? $cells['klient'] : '';
			if ( '' === $client ) {
				continue;
			}
			$cid    = 0;
			$digits = preg_replace( '/\D+/', '', $client );
			if ( isset( $by_name[ amptp_header_key( $client ) ] ) ) {
				$cid = $by_name[ amptp_header_key( $client ) ];
			} elseif ( strlen( $digits ) >= 7 && isset( $by_tel[ substr( $digits, -10 ) ] ) ) {
				$cid = $by_tel[ substr( $digits, -10 ) ];
			}
			$ordered = array();
			foreach ( $row['labels'] as $key => $label ) {
				$ordered[] = array( $label, isset( $cells[ $key ] ) ? $cells[ $key ] : '' );
			}
			$get = function ( $key ) use ( $cells ) {
				return isset( $cells[ $key ] ) ? $cells[ $key ] : '';
			};
			$wpdb->insert(
				$f,
				array(
					'client_id'     => $cid,
					'client_name'   => $client,
					'month'         => substr( $get( 'miesiac' ), 0, 10 ),
					'num'           => substr( $get( 'nr' ), 0, 20 ),
					'title'         => $get( 'tytul' ),
					'script_status' => $get( 'statusscenariusza' ),
					'film_status'   => $get( 'statusfilmu' ),
					'sent_on'       => $get( 'wyslany' ),
					'accepted_on'   => $get( 'zaakceptowany' ),
					'published_on'  => $get( 'opublikowany' ),
					'link'          => $get( 'link' ),
					'notes'         => $get( 'uwagi' ),
					'data'          => wp_json_encode( $ordered ),
				)
			);
			$stats['films']++;
		}
	}

	update_option( 'amptp_last_sync', array_merge( $stats, array( 'ts' => $now, 'has_films' => isset( $tables['filmy'] ) ) ), false );
	return $stats;
}

function amptp_add_history( $client_id, $stage_no, $stage_label, $entered_on, $source, $now ) {
	global $wpdb;
	$wpdb->insert(
		amptp_table( 'history' ),
		array(
			'client_id'   => (int) $client_id,
			'stage_no'    => (int) $stage_no,
			'stage_label' => $stage_label,
			'entered_on'  => $entered_on,
			'source'      => $source,
			'recorded_at' => amptp_utc( $now ),
		)
	);
}
