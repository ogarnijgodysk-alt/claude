<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function amptp_admin_menu() {
	add_menu_page( 'Team Panel', 'Team Panel', AMPTP_CAP, 'amptp', 'amptp_render_page', 'dashicons-groups', 3 );
}
add_action( 'admin_menu', 'amptp_admin_menu' );

function amptp_admin_assets( $hook ) {
	if ( 'toplevel_page_amptp' !== $hook ) {
		return;
	}
	wp_enqueue_style( 'amptp-admin', plugins_url( 'assets/admin.css', AMPTP_FILE ), array(), AMPTP_VERSION );
}
add_action( 'admin_enqueue_scripts', 'amptp_admin_assets' );

function amptp_tabs() {
	$tabs = array(
		'today'   => 'Dziś',
		'clients' => 'Klienci',
		'month'   => 'Miesiąc',
		'results' => 'Wyniki',
	);
	if ( current_user_can( 'manage_options' ) ) {
		$tabs['settings'] = 'Ustawienia';
	}
	return $tabs;
}

function amptp_render_page() {
	if ( ! current_user_can( AMPTP_CAP ) ) {
		wp_die( 'Brak uprawnień.', 403 );
	}
	$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'today'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$tabs = amptp_tabs();
	if ( 'client' !== $tab && ! isset( $tabs[ $tab ] ) ) {
		$tab = 'today';
	}
	echo '<div class="wrap amptp">';
	echo '<h1 class="amptp-title">Team Panel</h1>';
	echo '<nav class="amptp-tabs">';
	foreach ( $tabs as $key => $label ) {
		$current = ( $key === $tab || ( 'client' === $tab && 'clients' === $key ) );
		printf( '<a class="amptp-tab%s" href="%s">%s</a>', $current ? ' is-current' : '', esc_url( amptp_panel_url( array( 'tab' => $key ) ) ), esc_html( $label ) );
	}
	echo '</nav>';
	amptp_render_sync_note();
	switch ( $tab ) {
		case 'clients':
			amptp_render_clients();
			break;
		case 'client':
			amptp_render_client( isset( $_GET['id'] ) ? (int) $_GET['id'] : 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			break;
		case 'month':
			amptp_render_month();
			break;
		case 'results':
			amptp_render_results();
			break;
		case 'settings':
			amptp_render_settings();
			break;
		default:
			amptp_render_today();
	}
	echo '</div>';
}

function amptp_local_time( $ts ) {
	$dt = new DateTime( '@' . (int) $ts );
	$dt->setTimezone( amptp_tz() );
	return $dt->format( 'd.m.Y H:i' );
}

function amptp_render_sync_note() {
	$last = get_option( 'amptp_last_sync', array() );
	if ( empty( $last['ts'] ) ) {
		echo '<p class="amptp-note is-warn" data-amptp="sync-note">Brak danych: panel nie dostał jeszcze żadnej synchronizacji z arkusza. Sprawdź scenariusz Make i sekret w Ustawieniach.</p>';
		return;
	}
	$age  = amptp_now() - (int) $last['ts'];
	$text = 'Dane z arkusza: ' . amptp_local_time( $last['ts'] ) . ' (klienci: ' . (int) $last['clients'] . ', filmy: ' . (int) $last['films'] . ').';
	if ( $age > 3 * HOUR_IN_SECONDS ) {
		$text .= ' Uwaga: ostatnia synchronizacja była ponad 3 godziny temu.';
	}
	printf( '<p class="amptp-note%s" data-amptp="sync-note">%s</p>', $age > 3 * HOUR_IN_SECONDS ? ' is-warn' : '', esc_html( $text ) );
	amptp_render_refresh();
}

/** Przycisk „Odśwież teraz” i wynik ostatniego kliknięcia. Widoczny tylko, gdy w Ustawieniach jest adres webhooka. */
function amptp_render_refresh() {
	$state = isset( $_GET['refreshed'] ) ? sanitize_key( wp_unslash( $_GET['refreshed'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$notes = array(
		'ok'   => array( '', 'Odświeżone: dane z arkusza są aktualne.' ),
		'sent' => array( '', 'Prośba o odświeżenie wysłana do Make. Dane pojawią się za chwilę – odśwież stronę.' ),
		'fail' => array( ' is-warn', 'Nie udało się wywołać Make. Sprawdź adres webhooka w Ustawieniach i czy scenariusz jest włączony.' ),
		'off'  => array( ' is-warn', 'Odświeżanie na żądanie nie jest ustawione (brak adresu webhooka w Ustawieniach).' ),
	);
	if ( isset( $notes[ $state ] ) ) {
		printf( '<p class="amptp-note%s" data-amptp="refresh-note">%s</p>', esc_attr( $notes[ $state ][0] ), esc_html( $notes[ $state ][1] ) );
	}
	if ( '' === amptp_refresh_url() ) {
		return;
	}
	printf( '<form method="post" action="%s" class="amptp-refresh"><input type="hidden" name="action" value="amptp_refresh">', esc_url( admin_url( 'admin-post.php' ) ) );
	wp_nonce_field( 'amptp_refresh' );
	echo '<button class="button" data-amptp="refresh">Odśwież teraz</button></form>';
}

function amptp_badge( $status, $extra = '' ) {
	return sprintf( '<span class="amptp-badge is-%s">%s%s</span>', esc_attr( $status ), esc_html( amptp_status_label( $status ) ), '' !== $extra ? ' · ' . esc_html( $extra ) : '' );
}

function amptp_who_chip( $who ) {
	$who = '' !== $who ? $who : 'inne';
	return sprintf( '<span class="amptp-who is-%s">%s</span>', esc_attr( amptp_header_key( $who ) ), esc_html( 'inne' === $who ? 'nieprzypisane' : $who ) );
}

function amptp_limit_text( array $e ) {
	if ( $e['limit'] <= 0 ) {
		return 'bez limitu';
	}
	return 'limit ' . amptp_days_label( $e['limit'] ) . ( $e['limit_tbd'] ? ' (do ustalenia)' : '' );
}

function amptp_due_text( array $e ) {
	if ( '' === $e['due_ymd'] ) {
		return $e['due_invalid'] ? 'nieczytelna data w kolumnie „Termin”' : 'brak';
	}
	return amptp_date_label( $e['due_ymd'], $e['due_time'] ) . ( 'limit' === $e['due_source'] ? ' (z limitu etapu)' : '' );
}

/** e) Dziś do zrobienia. */
function amptp_render_today() {
	$now   = amptp_now();
	$tz    = amptp_tz();
	$tasks = amptp_all_tasks( $now );
	$main  = amptp_group_tasks( $tasks, array( 'late', 'today' ) );
	echo '<h2 class="amptp-h2">Dziś do zrobienia <span class="amptp-muted">' . esc_html( amptp_date_label( amptp_today( $now, $tz ) ) ) . '</span></h2>';
	if ( ! $main ) {
		echo '<p class="amptp-empty" data-amptp="today-empty">Nic na dziś i nic zaległego.</p>';
	}
	foreach ( $main as $person => $list ) {
		amptp_render_task_group( $person, $list );
	}
	foreach ( array( 'nodate' => 'Bez terminu', 'later' => 'Później' ) as $bucket => $title ) {
		$groups = amptp_group_tasks( $tasks, array( $bucket ) );
		if ( ! $groups ) {
			continue;
		}
		$count = 0;
		foreach ( $groups as $list ) {
			$count += count( $list );
		}
		printf( '<details class="amptp-more" data-amptp="bucket-%s"><summary>%s (%d)</summary>', esc_attr( $bucket ), esc_html( $title ), (int) $count );
		foreach ( $groups as $person => $list ) {
			amptp_render_task_group( $person, $list );
		}
		echo '</details>';
	}
}

function amptp_render_task_group( $person, array $list ) {
	printf( '<section class="amptp-group" data-amptp-person="%s"><h3 class="amptp-h3">%s <span class="amptp-count">%d</span></h3>', esc_attr( $person ), esc_html( 'klient' === $person ? 'Czekamy na klienta' : ( 'inne' === $person ? 'Nieprzypisane' : $person ) ), count( $list ) );
	foreach ( $list as $t ) {
		printf(
			'<a class="amptp-card amptp-task is-%1$s" href="%2$s"><span class="amptp-task-top"><strong>%3$s</strong><span class="amptp-badge is-%1$s">%4$s</span></span><span class="amptp-task-what">%5$s</span><span class="amptp-muted">%6$s</span></a>',
			esc_attr( $t['bucket'] ),
			esc_url( amptp_panel_url( array( 'tab' => 'client', 'id' => $t['client_id'] ) ) ),
			esc_html( $t['client'] ),
			esc_html( amptp_task_due_label( $t ) ),
			esc_html( $t['what'] ),
			esc_html( preg_match( '/^\d/', $t['stage'] ) ? 'Etap ' . $t['stage'] : ucfirst( $t['stage'] ) )
		);
	}
	echo '</section>';
}

/** Znaczek sygnału: kolor zawsze z ikoną i słowem, nigdy sam. */
function amptp_signal_chip( array $sig ) {
	$icons  = array( 'red' => '!', 'orange' => '↻', 'green' => '✓' );
	$labels = amptp_signal_colors();
	return sprintf( '<span class="amptp-sig is-%1$s" data-amptp="signal" data-signal="%1$s"><span class="amptp-sig-ico" aria-hidden="true">%2$s</span>%3$s</span>', esc_attr( $sig['color'] ), esc_html( $icons[ $sig['color'] ] ), esc_html( $labels[ $sig['color'] ] ) );
}

/** Pasek dziesięciu kroków realizacji. */
function amptp_steps_bar( $step_no ) {
	$out = '<span class="amptp-steps" role="img" aria-label="' . esc_attr( 'Krok ' . (int) $step_no . ' z 10' ) . '">';
	for ( $i = 1; $i <= 10; $i++ ) {
		$out .= '<i class="' . ( $i < $step_no ? 'is-done' : ( $i === $step_no ? 'is-now' : '' ) ) . '"></i>';
	}
	return $out . '</span>';
}

/** a) Lista klientów: sygnał kolorem, krok realizacji, dni w etapie, następny krok i kto go robi. */
function amptp_render_clients() {
	$rows   = amptp_clients_serviced();
	$filter = isset( $_GET['signal'] ) ? sanitize_key( wp_unslash( $_GET['signal'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$colors = amptp_signal_colors();
	$filter = isset( $colors[ $filter ] ) ? $filter : '';
	$counts = array( 'red' => 0, 'orange' => 0, 'green' => 0 );
	foreach ( $rows as $i => $row ) {
		$rows[ $i ]['signal'] = amptp_row_signal( $row );
		$counts[ $rows[ $i ]['signal']['color'] ]++;
	}
	echo '<h2 class="amptp-h2">Klienci <span class="amptp-count">' . count( $rows ) . '</span></h2>';
	if ( ! $rows ) {
		echo '<p class="amptp-empty">Brak klientów w zakładce „Klienci”.</p>';
		return;
	}
	echo '<nav class="amptp-filters" data-amptp="filters" aria-label="Filtr klientów">';
	printf( '<a class="amptp-filter is-attention%s" data-amptp="filter-attention" href="%s"><span class="amptp-sig-ico" aria-hidden="true">!</span>Wymaga mojej uwagi <b>%d</b></a>', 'red' === $filter ? ' is-current' : '', esc_url( amptp_panel_url( array( 'tab' => 'clients', 'signal' => 'red' ) ) ), (int) $counts['red'] );
	printf( '<a class="amptp-filter%s" data-amptp="filter-all" href="%s">Wszyscy <b>%d</b></a>', '' === $filter ? ' is-current' : '', esc_url( amptp_panel_url( array( 'tab' => 'clients' ) ) ), count( $rows ) );
	foreach ( array( 'orange', 'green' ) as $c ) {
		printf( '<a class="amptp-filter is-%1$s%2$s" data-amptp="filter-%1$s" href="%3$s"><span class="amptp-dotc is-%1$s" aria-hidden="true"></span>%4$s <b>%5$d</b></a>', esc_attr( $c ), $c === $filter ? ' is-current' : '', esc_url( amptp_panel_url( array( 'tab' => 'clients', 'signal' => $c ) ) ), esc_html( $colors[ $c ] ), (int) $counts[ $c ] );
	}
	echo '</nav>';
	printf( '<p class="amptp-muted amptp-counts" data-amptp="counts">Czerwone: %d · pomarańczowe: %d · zielone: %d</p>', (int) $counts['red'], (int) $counts['orange'], (int) $counts['green'] );

	$rank = array( 'red' => 0, 'orange' => 1, 'green' => 2 );
	usort(
		$rows,
		function ( $a, $b ) use ( $rank ) {
			$d = $rank[ $a['signal']['color'] ] - $rank[ $b['signal']['color'] ];
			if ( 0 !== $d ) {
				return $d;
			}
			$d = $b['eval']['late_days'] - $a['eval']['late_days'];
			return 0 !== $d ? $d : strcmp( $a['name'], $b['name'] );
		}
	);
	$shown = 0;
	echo '<div class="amptp-list amptp-clients">';
	foreach ( $rows as $row ) {
		$e   = $row['eval'];
		$sig = $row['signal'];
		if ( '' !== $filter && $filter !== $sig['color'] ) {
			continue;
		}
		$shown++;
		$group    = amptp_stage_group( $e['stage_no'] );
		$industry = amptp_client_cell( $row['client'], 'branza' );
		$doer     = amptp_doer_label( $e['who'] );
		printf( '<a class="amptp-card amptp-client is-%s is-sig-%s" href="%s" data-amptp-client="%d">', esc_attr( $e['status'] ), esc_attr( $sig['color'] ), esc_url( amptp_panel_url( array( 'tab' => 'client', 'id' => $row['id'] ) ) ), (int) $row['id'] );
		printf( '<span class="amptp-task-top"><span class="amptp-id"><strong class="amptp-name">%s</strong><span class="amptp-industry">%s</span></span>%s</span>', esc_html( $row['name'] ), esc_html( '' !== $industry ? $industry : 'branża: brak' ), amptp_signal_chip( $sig ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		if ( 'green' !== $sig['color'] || 'api' === $sig['source'] ) {
			printf( '<span class="amptp-reason is-%s" data-amptp="reason">%s%s</span>', esc_attr( $sig['color'] ), esc_html( $sig['reason'] ), '' !== $sig['since'] && 'orange' !== $sig['color'] ? ' <span class="amptp-muted">· od ' . esc_html( amptp_date_label( $sig['since'] ) ) . '</span>' : '' );
		}
		echo '<span class="amptp-stepline">' . amptp_steps_bar( $group[0] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		printf( '<span class="amptp-step"><strong>%s</strong> <span class="amptp-muted">%s</span></span></span>', esc_html( '' !== $group[1] ? $group[1] : 'etap nieznany' ), esc_html( $group[0] ? 'krok ' . $group[0] . ' z 10' : '' ) );
		printf( '<span class="amptp-stage">%s</span>', esc_html( ( $e['stage_no'] ? $e['stage_no'] . '. ' : '' ) . ( '' !== $e['stage_name'] ? $e['stage_name'] : 'etap nieznany' ) ) );
		echo '<span class="amptp-facts">';
		printf( '<span><em>W etapie</em> %s · %s</span>', esc_html( null !== $e['days'] ? amptp_days_label( $e['days'] ) : '–' ), esc_html( amptp_limit_text( $e ) ) );
		printf( '<span><em>Od</em> %s</span>', esc_html( '' !== $e['since'] ? amptp_date_label( $e['since'] ) : 'brak daty' ) );
		echo '</span>';
		printf( '<span class="amptp-next"><em>Następny krok</em> %s</span>', esc_html( $e['next_step'] ) );
		echo '<span class="amptp-facts">';
		printf( '<span data-amptp="doer"><em>Robi</em> <span class="amptp-who is-%s">%s</span></span>', esc_attr( amptp_fold( $doer ) ), esc_html( $doer ) );
		printf( '<span><em>Termin</em> %s</span>', esc_html( amptp_due_text( $e ) ) );
		echo '</span>';
		echo '<span class="amptp-phaseline">' . amptp_phase_chip( $row['service'] ) . ' <span class="amptp-muted">' . esc_html( $row['service']['phase_detail'] ) . '</span></span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '</a>';
	}
	echo '</div>';
	if ( ! $shown ) {
		echo '<p class="amptp-empty" data-amptp="filter-empty">' . ( 'red' === $filter ? 'Nic nie wymaga Twojej uwagi.' : 'Brak klientów z tym statusem.' ) . '</p>';
	}
}

function amptp_linkify( $text ) {
	$out  = '';
	$last = 0;
	if ( preg_match_all( '#https?://[^\s<>"\']+#i', (string) $text, $m, PREG_OFFSET_CAPTURE ) ) {
		foreach ( $m[0] as $hit ) {
			$url  = rtrim( $hit[0], '.,;)' );
			$out .= esc_html( substr( $text, $last, $hit[1] - $last ) );
			$out .= sprintf( '<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>', esc_url( $url ), esc_html( strlen( $url ) > 48 ? substr( $url, 0, 45 ) . '…' : $url ) );
			$last = $hit[1] + strlen( $url );
		}
	}
	return $out . esc_html( substr( (string) $text, $last ) );
}

/** b) Karta klienta. */
function amptp_render_client( $id ) {
	$client = amptp_get_client( $id );
	if ( ! $client ) {
		echo '<p class="amptp-empty">Nie ma takiego klienta.</p>';
		return;
	}
	$e      = amptp_client_eval( $client );
	$cells  = json_decode( $client->data, true );
	$cells  = is_array( $cells ) ? $cells : array();
	$stages = amptp_stages();

	printf( '<p><a href="%s">← Klienci</a></p>', esc_url( amptp_panel_url( array( 'tab' => 'clients' ) ) ) );
	$films_arr = array_map( 'amptp_film_array', amptp_get_films( $client->id ) );
	$svc       = amptp_client_service( $client, $films_arr );
	$sig       = amptp_row_signal( array( 'client' => $client, 'eval' => $e, 'service' => $svc ) );
	$industry  = amptp_client_cell( $client, 'branza' );
	printf( '<h2 class="amptp-h2" data-amptp="client-name">%s %s</h2>', esc_html( $client->name ), amptp_signal_chip( $sig ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	if ( '' !== $industry ) {
		printf( '<p class="amptp-industry amptp-industry-card">%s</p>', esc_html( $industry ) );
	}
	printf( '<div class="amptp-sigbox is-%s" data-amptp="sigbox"><span>%s%s</span></div>', esc_attr( $sig['color'] ), esc_html( $sig['reason'] ), '' !== $sig['since'] ? ' <span class="amptp-muted">· od ' . esc_html( amptp_date_label( $sig['since'] ) ) . '</span>' : '' );
	if ( ! $client->active ) {
		echo '<p class="amptp-note is-warn">Tego klienta nie ma już w zakładce „Klienci”. Poniżej ostatni znany stan.</p>';
	}

	echo '<div class="amptp-card amptp-summary">';
	printf( '<span class="amptp-stage">%s</span>', esc_html( ( $e['stage_no'] ? $e['stage_no'] . '. ' : '' ) . $e['stage_name'] ) );
	echo '<span class="amptp-facts">';
	printf( '<span><em>Od</em> %s</span>', esc_html( '' !== $e['since'] ? amptp_date_label( $e['since'] ) : 'brak daty' ) );
	printf( '<span><em>W etapie</em> %s · %s</span>', esc_html( null !== $e['days'] ? amptp_days_label( $e['days'] ) : '–' ), esc_html( amptp_limit_text( $e ) ) );
	printf( '<span><em>Czeka na</em> %s %s</span>', amptp_who_chip( $e['who'] ), esc_html( $client->waiting !== $e['who'] ? $client->waiting : '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	echo '</span>';
	printf( '<span class="amptp-next"><em>Następny krok</em> %s</span>', esc_html( $e['next_step'] ) );
	printf( '<span class="amptp-muted"><em>Termin</em> %s</span>', esc_html( amptp_due_text( $e ) ) );
	echo '</div>';

	amptp_render_goals( $client );
	amptp_render_metrics( $client );
	echo '<h3 class="amptp-h3">Obsługa</h3>';
	amptp_render_service( $svc );

	// Linki: wszystkie adresy z kolumn „Folder klienta”, „Brief”, „Strona klienta”.
	$links = array();
	foreach ( $cells as $cell ) {
		if ( in_array( amptp_header_key( $cell[0] ), array( 'folderklienta', 'brief', 'stronaklienta' ), true ) ) {
			foreach ( amptp_urls( $cell[1] ) as $i => $url ) {
				$links[] = array( $cell[0] . ( $i ? ' (' . ( $i + 1 ) . ')' : '' ), $url );
			}
		}
	}
	echo '<h3 class="amptp-h3">Linki</h3>';
	if ( $links ) {
		echo '<p class="amptp-links">';
		foreach ( $links as $l ) {
			printf( '<a class="button" href="%s" target="_blank" rel="noopener noreferrer">%s</a> ', esc_url( $l[1] ), esc_html( $l[0] ) );
		}
		echo '</p>';
	} else {
		echo '<p class="amptp-muted">W karcie nie ma jeszcze linków (kolumny „Folder klienta”, „Brief”, „Strona klienta”).</p>';
	}

	// Oś 21 etapów z datami wejścia.
	$history = amptp_get_history( $client->id );
	$entered = array();
	foreach ( $history as $h ) {
		$entered[ (int) $h->stage_no ] = $h->entered_on;
	}
	echo '<h3 class="amptp-h3">Etapy</h3><ol class="amptp-timeline">';
	foreach ( $stages as $no => $s ) {
		$state = $no < $e['stage_no'] ? 'done' : ( $no === $e['stage_no'] ? 'current' : 'todo' );
		printf(
			'<li class="is-%s" data-amptp-stage="%d"><span class="amptp-dot">%d</span><span class="amptp-tl-body"><strong>%s</strong> <span class="amptp-muted">%s</span><span class="amptp-tl-date">%s</span></span></li>',
			esc_attr( $state ),
			(int) $no,
			(int) $no,
			esc_html( $s['name'] ),
			esc_html( $s['owner'] ),
			esc_html( isset( $entered[ $no ] ) ? 'od ' . amptp_date_label( $entered[ $no ] ) : ( 'done' === $state ? 'brak daty (sprzed panelu)' : '' ) )
		);
	}
	echo '</ol>';

	echo '<h3 class="amptp-h3">Historia zmian etapu</h3>';
	if ( $history ) {
		echo '<ul class="amptp-history">';
		foreach ( array_reverse( $history ) as $h ) {
			printf( '<li><strong>%s</strong> – %s <span class="amptp-muted">(%s)</span></li>', esc_html( amptp_date_label( $h->entered_on ) ), esc_html( ( $h->stage_no ? $h->stage_no . '. ' : '' ) . $h->stage_label ), esc_html( 'arkusz' === $h->source ? 'data z arkusza' : 'zauważone przez panel' ) );
		}
		echo '</ul>';
	}

	// Filmy klienta.
	$films = amptp_get_films( $client->id );
	echo '<h3 class="amptp-h3">Filmy <span class="amptp-count">' . count( $films ) . '</span></h3>';
	if ( ! $films ) {
		echo '<p class="amptp-muted">Brak filmów tego klienta w zakładce „Filmy”.</p>';
	} else {
		echo '<div class="amptp-list">';
		foreach ( $films as $f ) {
			echo '<div class="amptp-card amptp-film">';
			printf( '<span class="amptp-task-top"><strong>%s</strong><span class="amptp-muted">%s</span></span>', esc_html( trim( ( '' !== $f->num ? 'Film ' . $f->num : 'Film' ) . ( '' !== $f->title ? ' – ' . $f->title : '' ) ) ), esc_html( $f->month ) );
			echo '<span class="amptp-facts">';
			printf( '<span><em>Scenariusz</em> %s</span>', esc_html( '' !== $f->script_status ? $f->script_status : '–' ) );
			printf( '<span><em>Film</em> %s</span>', esc_html( '' !== $f->film_status ? $f->film_status : '–' ) );
			foreach ( array( 'Wysłany' => $f->sent_on, 'Zaakceptowany' => $f->accepted_on, 'Opublikowany' => $f->published_on ) as $label => $value ) {
				if ( '' !== $value ) {
					printf( '<span><em>%s</em> %s</span>', esc_html( $label ), esc_html( $value ) );
				}
			}
			echo '</span>';
			if ( '' !== $f->link ) {
				echo '<span>' . amptp_linkify( $f->link ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			$pack = amptp_film_array( $f )['extra'];
			if ( ! empty( $pack['paczka'] ) ) {
				printf( '<span class="amptp-muted">Paczka %s</span>', esc_html( $pack['paczka'] ) );
			}
			if ( '' !== $f->notes ) {
				printf( '<span class="amptp-muted">%s</span>', esc_html( $f->notes ) );
			}
			echo '</div>';
		}
		echo '</div>';
	}

	echo '<h3 class="amptp-h3">Dane z karty</h3><dl class="amptp-data">';
	foreach ( $cells as $cell ) {
		if ( '' === $cell[1] ) {
			continue;
		}
		printf( '<dt>%s</dt><dd>%s</dd>', esc_html( $cell[0] ), amptp_linkify( $cell[1] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
	echo '</dl>';
	printf( '<p class="amptp-muted">Wiersz %d w zakładce „Klienci”. Dane zmienia się w arkuszu, panel tylko je pokazuje.</p>', (int) $client->row_num );
}

function amptp_render_settings() {
	if ( ! current_user_can( 'manage_options' ) ) {
		echo '<p class="amptp-empty">Ustawienia są dostępne tylko dla administratora.</p>';
		return;
	}
	$saved = isset( $_GET['saved'] ) ? sanitize_key( wp_unslash( $_GET['saved'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( '' !== $saved ) {
		printf( '<p class="amptp-note is-ok" data-amptp="saved">%s</p>', esc_html( 'secret' === $saved ? 'Nowy sekret wygenerowany. Wklej go w Make, stary przestał działać.' : 'Zapisano.' ) );
	}
	$limits = amptp_limits();
	$tbd    = amptp_limits_tbd();
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="amptp-form">';
	echo '<input type="hidden" name="action" value="amptp_save_settings">';
	wp_nonce_field( 'amptp_settings' );

	echo '<h2 class="amptp-h2">Połączenie z Make</h2><div class="amptp-card">';
	printf( '<label>Adres synchronizacji<input type="text" readonly value="%s" onfocus="this.select()"></label>', esc_attr( rest_url( 'amptp/v1/sync' ) ) );
	printf( '<label>Adres wiadomości na Telegram<input type="text" readonly value="%s" onfocus="this.select()"></label>', esc_attr( rest_url( 'amptp/v1/outbox' ) ) );
	printf( '<label>Sekret (nagłówek <code>X-AMPTP-Secret</code>)<input type="text" readonly name="amptp_secret_view" value="%s" onfocus="this.select()"></label>', esc_attr( (string) get_option( 'amptp_secret' ) ) );
	printf( '<label>Adres webhooka Make dla „Odśwież teraz” (puste = bez przycisku)<input type="url" name="amptp_refresh_url" value="%s" placeholder="https://hook.eu1.make.com/…"></label>', esc_attr( amptp_refresh_url() ) );
	echo '<p><button class="button" name="amptp_new_secret" value="1" onclick="return confirm(\'Wygenerować nowy sekret? Stary przestanie działać, trzeba go podmienić w Make.\')">Wygeneruj nowy sekret</button></p>';
	echo '</div>';

	echo '<h2 class="amptp-h2">Telegram</h2><div class="amptp-card">';
	printf( '<label>Identyfikator rozmowy Marka (chat ID)<input type="text" inputmode="numeric" name="amptp_tg_chat" value="%s" placeholder="puste = nic nie jest wysyłane"></label>', esc_attr( amptp_chat_id() ) );
	printf( '<label>Identyfikator rozmowy Michała (tylko „nowy klient”; puste = nie wysyłaj)<input type="text" inputmode="numeric" name="amptp_tg_chat_michal" value="%s"></label>', esc_attr( amptp_chat_id_michal() ) );
	printf( '<label>Poranne zestawienie od godziny (czas polski)<input type="number" min="0" max="23" name="amptp_digest_hour" value="%d"></label>', (int) amptp_digest_hour() );
	printf( '<label>Cisza od godziny (do porannego zestawienia)<input type="number" min="1" max="24" name="amptp_quiet_from" value="%d"></label>', (int) amptp_quiet_from() );
	$prob = amptp_outbox_problems();
	if ( $prob['retrying'] || $prob['failed'] ) {
		printf( '<p class="amptp-note is-warn" data-amptp="outbox-problems">Wiadomości bez potwierdzenia wysyłki: %d czeka na ponowienie, %d porzuconych po 5 próbach. Sprawdź scenariusz Telegrama w Make.</p>', (int) $prob['retrying'], (int) $prob['failed'] );
	}
	echo '<p class="amptp-muted">Dopóki pole z identyfikatorem rozmowy Marka jest puste, panel nie przygotowuje żadnych wiadomości. Wiadomość bez potwierdzenia z Make jest wydawana ponownie po 10 minutach, najwyżej 5 razy.</p></div>';

	echo '<h2 class="amptp-h2">Limity dni na etap</h2><div class="amptp-card"><p class="amptp-muted">0 = bez limitu. Odznaczone „ustalone” pokazuje w panelu dopisek „do ustalenia”.</p><table class="amptp-limits"><thead><tr><th>Etap</th><th>Dni</th><th>Ustalone</th></tr></thead><tbody>';
	foreach ( amptp_stages() as $no => $s ) {
		printf(
			'<tr><td>%d. %s <span class="amptp-muted">(%s)</span></td><td><input type="number" min="0" max="365" name="limit[%d]" value="%d"></td><td><input type="checkbox" name="agreed[%d]" value="1"%s></td></tr>',
			(int) $no,
			esc_html( $s['name'] ),
			esc_html( $s['owner'] ),
			(int) $no,
			(int) $limits[ $no ],
			(int) $no,
			in_array( $no, $tbd, true ) ? '' : ' checked'
		);
	}
	echo '</tbody></table></div>';

	echo '<h2 class="amptp-h2">Dostęp</h2><div class="amptp-card"><p class="amptp-muted">Administratorzy mają dostęp zawsze. Pozostałym kontom można go nadać tutaj (uprawnienie <code>' . esc_html( AMPTP_CAP ) . '</code>).</p>';
	$others = 0;
	foreach ( get_users( array( 'fields' => 'all', 'orderby' => 'display_name' ) ) as $user ) {
		if ( in_array( 'administrator', (array) $user->roles, true ) ) {
			continue;
		}
		$others++;
		printf( '<label class="amptp-check"><input type="checkbox" name="access[%d]" value="1"%s> %s <span class="amptp-muted">(%s)</span></label>', (int) $user->ID, $user->has_cap( AMPTP_CAP ) ? ' checked' : '', esc_html( $user->display_name ), esc_html( $user->user_login ) );
	}
	if ( ! $others ) {
		echo '<p class="amptp-muted">Nie ma kont innych niż administratorzy. Żeby dodać Michała: Użytkownicy → Dodaj nowego (rola np. Subskrybent), potem zaznacz go tutaj.</p>';
	}
	echo '</div>';

	echo '<p><button class="button button-primary button-hero" name="amptp_save" value="1">Zapisz ustawienia</button></p></form>';
}

function amptp_phase_chip( array $svc ) {
	return sprintf( '<span class="amptp-phase is-p%d%s" data-amptp="phase">%s</span>', (int) $svc['phase_no'], $svc['phase_late'] ? ' is-late' : '', esc_html( ( $svc['phase_no'] ? 'Faza ' . $svc['phase_no'] . ' · ' : '' ) . $svc['phase'] ) );
}

function amptp_dec( $n ) {
	return str_replace( '.', ',', (string) ( floor( $n ) == $n ? (int) $n : round( $n, 1 ) ) ); // phpcs:ignore Universal.Operators.StrictComparisons
}

/** Obraz obsługi jednego klienta: faza, pakiet, rozliczenie tygodniowe, miesiące. Wspólne dla karty i widoku „Miesiąc”. */
function amptp_render_service( array $svc ) {
	$w = $svc['weekly'];
	$b = $svc['bought'];
	echo '<div class="amptp-card amptp-service" data-amptp="service">';
	echo '<span class="amptp-task-top">' . amptp_phase_chip( $svc ) . '<span class="amptp-muted">' . esc_html( $svc['phase_detail'] ) . '</span></span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	echo '<span class="amptp-facts">';
	if ( null === $b ) {
		printf( '<span data-amptp="bought"><em>Kupione</em> <strong class="amptp-warn">brak danych – uzupełnia Michał</strong>%s</span>', '' !== $svc['bought_raw'] ? ' <span class="amptp-muted">(w karcie: ' . esc_html( $svc['bought_raw'] ) . ')</span>' : '' );
	} else {
		printf( '<span data-amptp="bought"><em>Kupione</em> %d filmów / mies. · %s / tydz.</span>', (int) $b, esc_html( amptp_dec( $b / 4 ) ) );
	}
	if ( $svc['billing_range'] ) {
		printf( '<span><em>Miesiąc od zakupu</em> %d (%s – %s)</span>', (int) $svc['billing_month'], esc_html( amptp_date_label( $svc['billing_range'][0] ) ), esc_html( amptp_date_label( $svc['billing_range'][1] ) ) );
	} else {
		echo '<span><em>Miesiąc od zakupu</em> brak daty zakupu</span>';
	}
	echo '</span>';

	// Rozliczenie tygodniowe.
	if ( null !== $w['buffer_weeks'] && ( $w['ready'] || $w['buffer'] > 0 ) ) {
		$low = $w['buffer_weeks'] < 1;
		printf(
			'<span class="amptp-weekly" data-amptp="buffer"><em>Zapas</em> <strong class="%s">%s tyg.</strong> <span class="amptp-muted">(%d zaakceptowanych, nieopublikowanych; cel: co najmniej 1 tydzień)</span></span>',
			$low && $w['ready'] ? 'amptp-warn' : '',
			esc_html( amptp_dec( $w['buffer_weeks'] ) ),
			(int) $w['buffer']
		);
	}
	if ( $w['ready'] ) {
		printf(
			'<span class="amptp-weekly" data-amptp="arrears"><em>Publikacje</em> %d z %d wymaganych do końca zeszłego tygodnia%s</span>',
			(int) $w['published'],
			(int) $w['required'],
			$w['arrears'] > 0 ? ' · <strong class="amptp-warn">zaległe ' . (int) $w['arrears'] . '</strong>' : ''
		);
		if ( '' !== $w['cause'] ) {
			printf( '<span class="amptp-weekly" data-amptp="cause"><em>Przyczyna</em> %s</span>', esc_html( $w['cause'] ) );
		}
		echo '<span class="amptp-weeks" data-amptp="weeks">';
		foreach ( $w['weeks'] as $wk ) {
			$need = $w['quota'];
			$cls  = $wk['current'] ? 'is-current' : ( $wk['published'] + 0.0001 >= $need ? 'is-ok' : 'is-miss' );
			printf( '<span class="amptp-week %s" title="%s – %s"><em>tydz. %d</em>%d</span>', esc_attr( $cls ), esc_attr( amptp_date_label( $wk['from'] ) ), esc_attr( amptp_date_label( $wk['to'] ) ), (int) $wk['n'], (int) $wk['published'] );
		}
		echo '</span>';
	} elseif ( '' !== $w['why'] ) {
		printf( '<span class="amptp-muted" data-amptp="weekly-why">%s</span>', esc_html( $w['why'] ) );
	}

	// Miesiące z zakładki „Filmy”.
	if ( ! $svc['months'] ) {
		echo '<span class="amptp-muted" data-amptp="no-months">Brak filmów tego klienta w zakładce „Filmy”.</span>';
	} else {
		$of = null === $b ? '' : ' / ' . (int) $b;
		echo '<div class="amptp-months">';
		echo '<div class="amptp-mrow is-head"><span>Miesiąc</span><span>Scen.</span><span>Wysł.</span><span>Akc.</span><span>Publ.</span></div>';
		$labels = array( 'past' => 'zakończony', 'current' => 'trwa', 'future' => 'przyszły', 'unknown' => '' );
		foreach ( $svc['months'] as $label => $m ) {
			printf(
				'<div class="amptp-mrow%s" data-amptp-month="%s"><span><strong>%s</strong> <span class="amptp-muted">%s</span></span><span>%d%s</span><span>%d%s</span><span>%d%s</span><span>%d%s</span></div>',
				$m['overdue'] ? ' is-late' : '',
				esc_attr( $label ),
				esc_html( $label ),
				esc_html( $labels[ $m['state'] ] ),
				(int) $m['scripts_ok'],
				esc_html( $of ),
				(int) $m['sent'],
				esc_html( $of ),
				(int) $m['accepted'],
				esc_html( $of ),
				(int) $m['published'],
				esc_html( $of )
			);
			if ( $m['gaps'] ) {
				printf( '<div class="amptp-mgaps%s" data-amptp="gaps">%s %s</div>', $m['overdue'] ? ' is-late' : '', $m['overdue'] ? '<strong>Po terminie:</strong>' : 'Do zrobienia:', esc_html( implode( '; ', $m['gaps'] ) ) );
			}
		}
		echo '</div>';
	}
	echo '</div>';
}

/** c) Obsługa miesięczna: każdy klient i jego miesiące. */
function amptp_render_month() {
	$rows = amptp_clients_serviced();
	echo '<h2 class="amptp-h2">Obsługa miesięczna</h2>';
	echo '<p class="amptp-muted">Kupione z karty klienta („Filmy / mies.”), reszta z zakładki „Filmy”. Miesiące i tygodnie liczymy od daty zakupu. Scen. = scenariusze zaakceptowane, Wysł. = filmy wysłane do akceptacji, Akc. = zaakceptowane, Publ. = opublikowane.</p>';
	if ( ! $rows ) {
		echo '<p class="amptp-empty">Brak klientów. Uruchom synchronizację.</p>';
		return;
	}
	// Najpierw zaległości, potem niski zapas, potem reszta.
	$rank = function ( $row ) {
		$s    = $row['service'];
		$late = false;
		foreach ( $s['months'] as $m ) {
			$late = $late || $m['overdue'];
		}
		if ( $s['weekly']['arrears'] > 0 || $late ) {
			return 0;
		}
		return $s['weekly']['ready'] && $s['weekly']['buffer_weeks'] < 1 ? 1 : ( null === $s['bought'] ? 2 : 3 );
	};
	usort(
		$rows,
		function ( $a, $b ) use ( $rank ) {
			return $rank( $a ) !== $rank( $b ) ? $rank( $a ) - $rank( $b ) : strcmp( $a['name'], $b['name'] );
		}
	);
	foreach ( $rows as $row ) {
		printf( '<h3 class="amptp-h3" data-amptp-svc="%d"><a href="%s">%s</a></h3>', (int) $row['id'], esc_url( amptp_panel_url( array( 'tab' => 'client', 'id' => $row['id'] ) ) ), esc_html( $row['name'] ) );
		amptp_render_service( $row['service'] );
	}
}

/** d) Wyniki: publikacje, zasięgi, zapytania. Liczby wpisuje się ręcznie w zakładce „Filmy”. */
function amptp_render_results() {
	$rows = amptp_clients_serviced();
	echo '<h2 class="amptp-h2">Wyniki</h2>';
	echo '<p class="amptp-muted">Liczby wpisuje się ręcznie w zakładce „Filmy” (kolumny „Wyświetlenia 48h”, „Wyświetlenia 7 dni”, „Zasięg”, „Zapytania”). Puste pole to brak danych, nie zero.</p>';
	if ( ! $rows ) {
		echo '<p class="amptp-empty">Brak klientów. Uruchom synchronizację.</p>';
		return;
	}
	$sum = array( 'published' => 0, 'reach' => null, 'views7' => null, 'inquiries' => null );
	foreach ( $rows as $row ) {
		$r                 = $row['service']['results'];
		$sum['published'] += $r['published'];
		foreach ( array( 'reach', 'views7', 'inquiries' ) as $k ) {
			if ( null !== $r[ $k ] ) {
				$sum[ $k ] = (int) $sum[ $k ] + $r[ $k ];
			}
		}
	}
	$tiles = function ( array $r, $mark ) {
		printf( '<div class="amptp-tiles" data-amptp="%s">', esc_attr( $mark ) );
		foreach ( array( 'Publikacje' => $r['published'], 'Zasięg' => $r['reach'], 'Wyświetlenia 7 dni' => $r['views7'], 'Zapytania' => $r['inquiries'] ) as $label => $value ) {
			printf( '<span class="amptp-tile"><em>%s</em><strong>%s</strong></span>', esc_html( $label ), esc_html( amptp_num( $value ) ) );
		}
		echo '</div>';
	};
	echo '<h3 class="amptp-h3">Razem</h3>';
	$tiles( $sum, 'results-total' );
	foreach ( $rows as $row ) {
		$r = $row['service']['results'];
		printf( '<h3 class="amptp-h3" data-amptp-res="%d"><a href="%s">%s</a></h3>', (int) $row['id'], esc_url( amptp_panel_url( array( 'tab' => 'client', 'id' => $row['id'] ) ) ), esc_html( $row['name'] ) );
		if ( ! $r['published'] ) {
			echo '<p class="amptp-muted">Brak publikacji.</p>';
			continue;
		}
		$tiles( $r, 'results-client' );
		if ( $r['filled'] < $r['published'] ) {
			printf( '<p class="amptp-muted" data-amptp="results-missing">Liczby wpisane dla %d z %d opublikowanych filmów.</p>', (int) $r['filled'], (int) $r['published'] );
		}
		echo '<details class="amptp-more"><summary>Filmy (' . (int) $r['published'] . ')</summary><div class="amptp-list">';
		foreach ( $r['films'] as $f ) {
			echo '<div class="amptp-card amptp-film">';
			printf( '<span class="amptp-task-top"><strong>%s</strong><span class="amptp-muted">%s</span></span>', esc_html( $f['title'] ), esc_html( $f['date'] ) );
			printf( '<span class="amptp-facts"><span><em>48 h</em> %s</span><span><em>7 dni</em> %s</span><span><em>Zasięg</em> %s</span><span><em>Zapytania</em> %s</span></span>', esc_html( amptp_num( $f['views48'] ) ), esc_html( amptp_num( $f['views7'] ) ), esc_html( amptp_num( $f['reach'] ) ), esc_html( amptp_num( $f['inquiries'] ) ) );
			if ( '' !== $f['link'] ) {
				echo '<span>' . amptp_linkify( $f['link'] ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			echo '</div>';
		}
		echo '</div></details>';
	}
}

/* ---------- 0.4: cele minimalne i cele zasięgowe na karcie klienta ---------- */

/** Liczba bez zbędnych zer: 8 zamiast 8.00, 2,5 zamiast 2.50. */
function amptp_qty( $n ) {
	return str_replace( '.', ',', rtrim( rtrim( number_format( (float) $n, 2, '.', '' ), '0' ), '.' ) );
}

/** 3a) Cele minimalne z umowy: lista z paskiem postępu i formularz edycji. */
function amptp_render_goals( $client ) {
	$goals = amptp_get_goals( $client->id );
	$today = amptp_today( amptp_now(), amptp_tz() );
	echo '<h3 class="amptp-h3">Cele minimalne z umowy <span class="amptp-count">' . count( $goals ) . '</span></h3>';
	if ( isset( $_GET['goals'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		echo '<p class="amptp-note is-ok" data-amptp="goals-saved">Cele zapisane.</p>';
	}
	if ( ! $goals ) {
		echo '<p class="amptp-muted" data-amptp="goals-empty">Brak celów. Dodaj je poniżej albo przez API – panel nie zakłada żadnych liczb z góry.</p>';
	} else {
		echo '<div class="amptp-list amptp-goals" data-amptp="goals">';
		$states = array( 'done' => 'wykonany', 'late' => 'po terminie', 'open' => 'w toku', 'none' => 'brak wartości docelowej' );
		foreach ( $goals as $g ) {
			$p = amptp_goal_progress( $g, $today );
			printf( '<div class="amptp-card amptp-goal is-%s" data-amptp-goal="%s">', esc_attr( $p['state'] ), esc_attr( $g['name'] ) );
			printf( '<span class="amptp-task-top"><strong>%s</strong><span class="amptp-goal-num">%s / %s</span></span>', esc_html( $g['name'] ), esc_html( amptp_qty( $g['done'] ) ), esc_html( amptp_qty( $g['target'] ) ) );
			printf( '<span class="amptp-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="%1$d" aria-label="%2$s"><i style="width:%1$d%%"></i></span>', (int) $p['pct'], esc_attr( $g['name'] ) );
			printf( '<span class="amptp-facts"><span>%d%% · %s</span><span><em>Termin</em> %s</span></span>', (int) $p['pct'], esc_html( $states[ $p['state'] ] ), esc_html( '' !== $g['due'] ? amptp_date_label( $g['due'] ) : 'bez terminu' ) );
			echo '</div>';
		}
		echo '</div>';
	}
	printf( '<details class="amptp-more amptp-goals-edit" data-amptp="goals-edit"><summary>Edytuj cele</summary><form method="post" action="%s" class="amptp-card amptp-form">', esc_url( admin_url( 'admin-post.php' ) ) );
	echo '<input type="hidden" name="action" value="amptp_save_goals">';
	printf( '<input type="hidden" name="client_id" value="%d">', (int) $client->id );
	wp_nonce_field( 'amptp_goals_' . (int) $client->id );
	echo '<p class="amptp-muted">Pusty „Cel” usuwa wiersz. Ostatnie wiersze są na nowe cele.</p>';
	$rows = array_merge( $goals, array_fill( 0, 2, array( 'name' => '', 'target' => '', 'done' => '', 'due' => '' ) ) );
	foreach ( $rows as $i => $g ) {
		echo '<fieldset class="amptp-goalrow">';
		printf( '<label>Cel<input type="text" name="goal[%d][name]" value="%s" placeholder="np. filmy w miesiącu"></label>', (int) $i, esc_attr( $g['name'] ) );
		printf( '<label>Wartość docelowa<input type="text" inputmode="decimal" name="goal[%d][target]" value="%s"></label>', (int) $i, esc_attr( '' === $g['target'] ? '' : amptp_qty( $g['target'] ) ) );
		printf( '<label>Wykonano<input type="text" inputmode="decimal" name="goal[%d][done]" value="%s"></label>', (int) $i, esc_attr( '' === $g['done'] ? '' : amptp_qty( $g['done'] ) ) );
		printf( '<label>Termin<input type="date" name="goal[%d][due]" value="%s"></label>', (int) $i, esc_attr( $g['due'] ) );
		echo '</fieldset>';
	}
	echo '<p><button class="button button-primary" name="amptp_goals_save" value="1">Zapisz cele</button></p></form></details>';
}

function amptp_save_goals_form() {
	$id = isset( $_POST['client_id'] ) ? (int) $_POST['client_id'] : 0;
	if ( ! current_user_can( AMPTP_CAP ) ) {
		wp_die( 'Brak uprawnień.', 403 );
	}
	check_admin_referer( 'amptp_goals_' . $id );
	if ( ! amptp_get_client( $id ) ) {
		wp_die( 'Nie ma takiego klienta.', 404 );
	}
	$goals = isset( $_POST['goal'] ) && is_array( $_POST['goal'] ) ? map_deep( wp_unslash( $_POST['goal'] ), 'sanitize_text_field' ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	amptp_save_goals( $id, $goals, true, amptp_now() );
	wp_safe_redirect( amptp_panel_url( array( 'tab' => 'client', 'id' => $id, 'goals' => 'saved' ) ) );
	exit;
}
add_action( 'admin_post_amptp_save_goals', 'amptp_save_goals_form' );

/** Wykres słupkowy wyświetleń dzień po dniu (30 dni), jedna seria; wartości także w tabeli pod spodem. */
function amptp_views_chart( array $series ) {
	$w    = 600;
	$h    = 210;
	$top  = 26;
	$base = 176;
	$max  = 0;
	foreach ( $series as $d ) {
		$max = max( $max, $d['views'] );
	}
	$n    = count( $series );
	$slot = $w / max( 1, $n );
	$bw   = max( 2, $slot - 4 );
	$svg  = sprintf( '<svg class="amptp-chart" data-amptp="chart" viewBox="0 0 %d %d" role="img" aria-label="Wyświetlenia dzień po dniu, ostatnie 30 dni"><line class="amptp-chart-base" x1="0" y1="%d" x2="%d" y2="%d"/>', $w, $h, $base, $w, $base );
	$i    = 0;
	$peak = null;
	foreach ( $series as $day => $d ) {
		$x  = $i * $slot + ( $slot - $bw ) / 2;
		$bh = $max > 0 ? round( ( $base - $top ) * $d['views'] / $max, 1 ) : 0;
		if ( $d['views'] > 0 ) {
			$bh   = max( 2, $bh );
			$svg .= sprintf( '<rect class="amptp-chart-bar" x="%s" y="%s" width="%s" height="%s" rx="2"><title>%s: %s wyświetleń</title></rect>', round( $x, 1 ), $base - $bh, round( $bw, 1 ), $bh, esc_html( amptp_date_label( $day ) ), esc_html( amptp_num( $d['views'] ) ) );
			if ( $max === $d['views'] && null === $peak ) {
				$peak = array( min( $w - 40, max( 40, $x + $bw / 2 ) ), $base - $bh - 7, $d['views'] );
			}
		}
		if ( 0 === ( $n - 1 - $i ) % 7 ) {
			$svg .= sprintf( '<text class="amptp-chart-tick" x="%s" y="%d" text-anchor="%s">%s</text>', round( $x + $bw / 2, 1 ), $h - 8, $n - 1 === $i ? 'end' : 'middle', esc_html( substr( amptp_date_label( $day ), 0, 5 ) ) );
		}
		$i++;
	}
	if ( $peak ) {
		$svg .= sprintf( '<text class="amptp-chart-peak" x="%s" y="%s" text-anchor="middle">%s</text>', round( $peak[0], 1 ), max( 16, $peak[1] ), esc_html( amptp_num( $peak[2] ) ) );
	}
	return $svg . '</svg>';
}

/** 3b) Cele zasięgowe: wyświetlenia, zaangażowanie, publikacje z 7 i 30 dni, zmiana, trend. */
function amptp_render_metrics( $client ) {
	$today = amptp_today( amptp_now(), amptp_tz() );
	$sum   = amptp_metrics_summary( amptp_get_metrics( $client->id, amptp_add_days( $today, -59 ) ), $today );
	echo '<h3 class="amptp-h3">Zasięgi</h3>';
	if ( ! $sum['has_data'] ) {
		echo '<p class="amptp-muted" data-amptp="metrics-empty">Brak wyników z ostatnich 60 dni. Dane wysyła automat przez API (panel nie łączy się z Metricoolem).</p>';
		return;
	}
	echo '<div class="amptp-reach" data-amptp="reach">';
	foreach ( array( 'views' => 'Wyświetlenia', 'engagement' => 'Zaangażowanie', 'posts' => 'Publikacje' ) as $k => $label ) {
		printf( '<div class="amptp-card amptp-reach-card" data-amptp-metric="%s"><span class="amptp-reach-label">%s</span>', esc_attr( $k ), esc_html( $label ) );
		foreach ( array( 7 => 'cur7', 30 => 'cur30' ) as $days => $key ) {
			$chg = $sum[ 'change' . $days ][ $k ];
			printf(
				'<span class="amptp-reach-row"><em>%d dni</em><strong>%s</strong><span class="amptp-chg %s">%s</span></span>',
				(int) $days,
				esc_html( amptp_num( $sum[ $key ][ $k ] ) ),
				null === $chg ? 'is-none' : ( $chg > 0 ? 'is-up' : ( $chg < 0 ? 'is-down' : 'is-flat' ) ),
				esc_html( amptp_change_label( $chg ) )
			);
		}
		if ( 'engagement' === $k ) {
			printf( '<span class="amptp-muted amptp-reach-parts">30 dni: polubienia %s · komentarze %s · udostępnienia %s · zapisy %s</span>', esc_html( amptp_num( $sum['cur30']['likes'] ) ), esc_html( amptp_num( $sum['cur30']['comments'] ) ), esc_html( amptp_num( $sum['cur30']['shares'] ) ), esc_html( amptp_num( $sum['cur30']['saves'] ) ) );
		}
		echo '</div>';
	}
	echo '</div>';
	echo '<div class="amptp-card amptp-chartbox"><span class="amptp-reach-label">Wyświetlenia dzień po dniu, ostatnie 30 dni</span>' . amptp_views_chart( $sum['series'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	printf( '<span class="amptp-muted">Zmiana liczona względem poprzednich 7 i 30 dni. Ostatni dzień z danymi: %s.</span></div>', esc_html( amptp_date_label( $sum['last_day'] ) ) );
	echo '<details class="amptp-more" data-amptp="metrics-table"><summary>Kanały i dane dzienne</summary><div class="amptp-card"><table class="amptp-limits"><thead><tr><th>Kanał (30 dni)</th><th>Wyświetlenia</th><th>Zaangażowanie</th><th>Publikacje</th></tr></thead><tbody>';
	foreach ( $sum['channels'] as $ch => $v ) {
		printf( '<tr><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>', esc_html( $ch ), esc_html( amptp_num( $v['views'] ) ), esc_html( amptp_num( $v['engagement'] ) ), esc_html( amptp_num( $v['posts'] ) ) );
	}
	echo '</tbody></table><table class="amptp-limits"><thead><tr><th>Dzień</th><th>Wyświetlenia</th><th>Zaangażowanie</th><th>Publikacje</th></tr></thead><tbody>';
	foreach ( array_reverse( $sum['series'], true ) as $day => $v ) {
		if ( $v['views'] || $v['engagement'] || $v['posts'] ) {
			printf( '<tr><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>', esc_html( amptp_date_label( $day ) ), esc_html( amptp_num( $v['views'] ) ), esc_html( amptp_num( $v['engagement'] ) ), esc_html( amptp_num( $v['posts'] ) ) );
		}
	}
	echo '</tbody></table></div></details>';
}
