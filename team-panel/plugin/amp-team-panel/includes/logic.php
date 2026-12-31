<?php
/**
 * Logika panelu bez zależności od WordPressa: etapy, daty, status względem planu, zadania, treść wiadomości.
 * Dzięki temu da się ją sprawdzić zwykłym `php tests/logic-test.php`.
 */

/**
 * 21 etapów z PROCES.md. `limit` to domyślna liczba dni na etap, `tbd` = wartość do ustalenia
 * (PROCES.md jej nie podaje), `done` = co kończy etap.
 */
function amptp_stages() {
	return array(
		1  => array( 'name' => 'Zakup', 'owner' => 'klient', 'limit' => 2, 'tbd' => false, 'done' => 'Płatność zaksięgowana' ),
		2  => array( 'name' => 'Karta klienta', 'owner' => 'Claude', 'limit' => 2, 'tbd' => false, 'done' => 'Wiersz w „Klienci” wypełniony, Michał potwierdził pakiet' ),
		3  => array( 'name' => 'Zapowiedź', 'owner' => 'Michał', 'limit' => 2, 'tbd' => false, 'done' => 'Michał napisał, że odezwie się Marek' ),
		4  => array( 'name' => 'Powitanie', 'owner' => 'Claude', 'limit' => 2, 'tbd' => false, 'done' => 'SMS 1 wysłany, klient odpisał, SMS 2 z linkiem wysłany' ),
		5  => array( 'name' => 'Nagranie i zdjęcia', 'owner' => 'klient', 'limit' => 2, 'tbd' => false, 'done' => 'Nagranie i zdjęcia w folderze klienta' ),
		6  => array( 'name' => 'Brief klienta', 'owner' => 'Claude', 'limit' => 2, 'tbd' => false, 'done' => 'brief.md w folderze klienta' ),
		7  => array( 'name' => 'Wybór zdjęć', 'owner' => 'Marek', 'limit' => 2, 'tbd' => false, 'done' => 'Wskazane zdjęcia do klona' ),
		8  => array( 'name' => 'Klon i głos', 'owner' => 'Claude', 'limit' => 2, 'tbd' => false, 'done' => 'Klon i głos utworzone, konto HeyGen zapisane w karcie' ),
		9  => array( 'name' => 'Zgoda', 'owner' => 'klient', 'limit' => 2, 'tbd' => false, 'done' => 'Klient kliknął link ze zgodą' ),
		10 => array( 'name' => 'Próbki', 'owner' => 'Claude', 'limit' => 2, 'tbd' => false, 'done' => 'Kilka wersji próbek gotowych' ),
		11 => array( 'name' => 'Kontrola próbek', 'owner' => 'Marek', 'limit' => 2, 'tbd' => false, 'done' => 'Próbki zatwierdzone do wysyłki' ),
		12 => array( 'name' => 'Wybór klona', 'owner' => 'klient', 'limit' => 2, 'tbd' => false, 'done' => 'Wybrany obraz i głos' ),
		13 => array( 'name' => 'Scenariusze', 'owner' => 'Claude', 'limit' => 2, 'tbd' => false, 'done' => 'Scenariusze sprawdzone i wysłane' ),
		14 => array( 'name' => 'Akceptacja scenariuszy', 'owner' => 'klient', 'limit' => 3, 'tbd' => false, 'done' => 'Zaakceptowane albo uwagi naniesione' ),
		15 => array( 'name' => 'Konta do publikacji', 'owner' => 'klient', 'limit' => 2, 'tbd' => false, 'done' => 'Konta podpięte w Metricoolu' ),
		16 => array( 'name' => 'Film pilotażowy', 'owner' => 'Claude', 'limit' => 2, 'tbd' => false, 'done' => 'Jeden film, klient ocenił treść i styl' ),
		17 => array( 'name' => 'Paczka filmów', 'owner' => 'Claude', 'limit' => 2, 'tbd' => false, 'done' => 'Reszta pierwszej paczki w ustalonym stylu' ),
		18 => array( 'name' => 'Kontrola filmów', 'owner' => 'Marek', 'limit' => 2, 'tbd' => false, 'done' => 'Filmy zatwierdzone' ),
		19 => array( 'name' => 'Akceptacja filmów', 'owner' => 'klient', 'limit' => 2, 'tbd' => false, 'done' => 'Klient zaakceptował filmy' ),
		20 => array( 'name' => 'Dostawa', 'owner' => 'Claude', 'limit' => 2, 'tbd' => false, 'done' => 'Publikacja albo pliki z opisami w folderze klienta' ),
		21 => array( 'name' => 'Wyniki', 'owner' => 'Claude', 'limit' => 0, 'tbd' => false, 'done' => 'Wyniki po 48 godzinach i 7 dniach zapisane' ),
	);
}

function amptp_people() {
	return array( 'Marek', 'Michał', 'Claude', 'Grok', 'klient' );
}

function amptp_fold( $text ) {
	$text = strtr(
		(string) $text,
		array(
			'ą' => 'a', 'ć' => 'c', 'ę' => 'e', 'ł' => 'l', 'ń' => 'n', 'ó' => 'o', 'ś' => 's', 'ź' => 'z', 'ż' => 'z',
			'Ą' => 'a', 'Ć' => 'c', 'Ę' => 'e', 'Ł' => 'l', 'Ń' => 'n', 'Ó' => 'o', 'Ś' => 's', 'Ź' => 'z', 'Ż' => 'z',
		)
	);
	return strtolower( $text );
}

/** Nagłówek kolumny → klucz: „Filmy / mies.” → `filmymies`. */
function amptp_header_key( $header ) {
	return preg_replace( '/[^a-z0-9]+/', '', amptp_fold( $header ) );
}

/**
 * Tabela z arkusza (pierwszy wiersz = nagłówki) → lista wierszy. Każdy wiersz: `cells` (klucz → wartość),
 * `labels` (klucz → oryginalny nagłówek), `row` (numer wiersza w arkuszu). Puste wiersze są pomijane.
 */
function amptp_table_rows( $values ) {
	if ( ! is_array( $values ) || empty( $values ) || ! is_array( $values[0] ) ) {
		return array();
	}
	$keys   = array();
	$labels = array();
	foreach ( array_values( $values[0] ) as $i => $h ) {
		$h   = trim( (string) $h );
		$key = amptp_header_key( $h );
		if ( '' === $key || isset( $labels[ $key ] ) ) {
			continue;
		}
		$keys[ $i ]     = $key;
		$labels[ $key ] = $h;
	}
	$out   = array();
	$count = count( $values );
	for ( $r = 1; $r < $count; $r++ ) {
		if ( ! is_array( $values[ $r ] ) ) {
			continue;
		}
		$line  = array_values( $values[ $r ] );
		$cells = array();
		$any   = false;
		foreach ( $keys as $i => $key ) {
			$v = isset( $line[ $i ] ) && is_scalar( $line[ $i ] ) ? trim( (string) $line[ $i ] ) : '';
			if ( '' !== $v ) {
				$any = true;
			}
			$cells[ $key ] = $v;
		}
		if ( $any ) {
			$out[] = array(
				'cells'  => $cells,
				'labels' => $labels,
				'row'    => $r + 1,
			);
		}
	}
	return $out;
}

/**
 * Wyciąga zakładki z ładunku synchronizacji. Przyjmuje odpowiedź Google `values:batchGet`
 * (`valueRanges[].range` + `values`) albo prostą postać `{ "klienci": [[...]], "filmy": [[...]] }`.
 */
function amptp_payload_tables( $payload ) {
	$out = array();
	if ( ! is_array( $payload ) ) {
		return $out;
	}
	if ( isset( $payload['valueRanges'] ) && is_array( $payload['valueRanges'] ) ) {
		foreach ( $payload['valueRanges'] as $vr ) {
			if ( ! is_array( $vr ) || empty( $vr['range'] ) ) {
				continue;
			}
			$name = (string) $vr['range'];
			$pos  = strrpos( $name, '!' );
			if ( false !== $pos ) {
				$name = substr( $name, 0, $pos );
			}
			$name          = str_replace( "''", "'", trim( $name, "'" ) );
			$key           = amptp_header_key( $name );
			$out[ $key ] = isset( $vr['values'] ) && is_array( $vr['values'] ) ? $vr['values'] : array();
		}
		return $out;
	}
	foreach ( $payload as $name => $values ) {
		if ( is_array( $values ) ) {
			$out[ amptp_header_key( $name ) ] = $values;
		}
	}
	return $out;
}

/** „13. Scenariusze” → array( 13, 'Scenariusze' ). Gdy brak numeru, szuka po nazwie. Nieznany etap: nr 0. */
function amptp_parse_stage( $text ) {
	$text   = trim( (string) $text );
	$stages = amptp_stages();
	if ( preg_match( '/^\s*(\d{1,2})\s*[\.\):\-–]?\s*(.*)$/u', $text, $m ) ) {
		$no = (int) $m[1];
		if ( isset( $stages[ $no ] ) ) {
			return array( $no, $stages[ $no ]['name'] );
		}
	}
	$folded = amptp_fold( $text );
	if ( '' !== $folded ) {
		foreach ( $stages as $no => $s ) {
			if ( 0 === strpos( $folded, amptp_fold( $s['name'] ) ) ) {
				return array( $no, $s['name'] );
			}
		}
	}
	return array( 0, $text );
}

/**
 * Data z arkusza → array( 'ymd' => 'RRRR-MM-DD', 'time' => 'GG:MM' albo '', 'ts' => chwila, w której termin mija ).
 * Rozumie `2026-12-29`, `2026-12-29 14:30`, `29.12.2026`, `29.12.2026 14:30`, `29/12/2026`. Sama data mija z końcem dnia.
 */
function amptp_parse_date( $text, DateTimeZone $tz ) {
	$text = trim( (string) $text );
	if ( '' === $text ) {
		return null;
	}
	$y = 0;
	$m = 0;
	$d = 0;
	$t = '';
	if ( preg_match( '/^(\d{4})-(\d{1,2})-(\d{1,2})(?:[ T]+(\d{1,2}):(\d{2}))?/', $text, $x ) ) {
		$y = (int) $x[1];
		$m = (int) $x[2];
		$d = (int) $x[3];
		$t = isset( $x[4] ) ? sprintf( '%02d:%02d', $x[4], $x[5] ) : '';
	} elseif ( preg_match( '/^(\d{1,2})[\.\/](\d{1,2})[\.\/](\d{4})(?:,?\s+(\d{1,2}):(\d{2}))?/', $text, $x ) ) {
		$d = (int) $x[1];
		$m = (int) $x[2];
		$y = (int) $x[3];
		$t = isset( $x[4] ) ? sprintf( '%02d:%02d', $x[4], $x[5] ) : '';
	} else {
		return null;
	}
	if ( ! checkdate( $m, $d, $y ) ) {
		return null;
	}
	$ymd = sprintf( '%04d-%02d-%02d', $y, $m, $d );
	$dt  = new DateTime( $ymd . ' ' . ( '' !== $t ? $t . ':00' : '23:59:59' ), $tz );
	return array(
		'ymd'  => $ymd,
		'time' => $t,
		'ts'   => $dt->getTimestamp(),
	);
}

function amptp_today( $now, DateTimeZone $tz ) {
	$dt = new DateTime( '@' . (int) $now );
	$dt->setTimezone( $tz );
	return $dt->format( 'Y-m-d' );
}

/** Liczba dni kalendarzowych od $from do $to (obie RRRR-MM-DD). */
function amptp_days_between( $from, $to ) {
	$a = new DateTime( $from . ' 00:00:00', new DateTimeZone( 'UTC' ) );
	$b = new DateTime( $to . ' 00:00:00', new DateTimeZone( 'UTC' ) );
	return (int) round( ( $b->getTimestamp() - $a->getTimestamp() ) / 86400 );
}

function amptp_add_days( $ymd, $days ) {
	$a = new DateTime( $ymd . ' 00:00:00', new DateTimeZone( 'UTC' ) );
	$a->modify( ( $days >= 0 ? '+' : '' ) . (int) $days . ' days' );
	return $a->format( 'Y-m-d' );
}

/** „Claude (klient: odpowiedź na powitanie)” → „Claude”. Liczy się pierwsza wymieniona osoba. */
function amptp_who( $text ) {
	$folded = amptp_fold( $text );
	if ( '' === trim( $folded ) ) {
		return '';
	}
	$words = array(
		'Marek'  => array( 'marek', 'marka', 'markowi', 'mark ' ),
		'Michał' => array( 'michal', 'michala' ),
		'Claude' => array( 'claude' ),
		'Grok'   => array( 'grok' ),
		'klient' => array( 'klient' ),
	);
	$best     = '';
	$best_pos = PHP_INT_MAX;
	foreach ( $words as $person => $needles ) {
		foreach ( $needles as $needle ) {
			$pos = strpos( $folded . ' ', $needle );
			if ( false !== $pos && $pos < $best_pos ) {
				$best_pos = $pos;
				$best     = $person;
			}
		}
	}
	return '' !== $best ? $best : 'inne';
}

function amptp_default_limits() {
	$out = array();
	foreach ( amptp_stages() as $no => $s ) {
		$out[ $no ] = (int) $s['limit'];
	}
	return $out;
}

function amptp_days_label( $n ) {
	$n = (int) $n;
	return $n . ' ' . ( 1 === abs( $n ) ? 'dzień' : 'dni' );
}

function amptp_date_label( $ymd, $time = '' ) {
	if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', (string) $ymd, $m ) ) {
		return (string) $ymd;
	}
	return $m[3] . '.' . $m[2] . '.' . $m[1] . ( '' !== $time ? ' ' . $time : '' );
}

/**
 * Ocena klienta względem planu.
 *
 * @param array $c       stage_no, stage_since, waiting, next_step, due (surowe wartości z arkusza).
 * @param array $limits  nr etapu → dni (0 = bez limitu).
 * @param array $tbd     numery etapów, których limit jest „do ustalenia”.
 * @param int   $now     znacznik czasu.
 */
function amptp_evaluate( array $c, array $limits, array $tbd, $now, DateTimeZone $tz ) {
	$stages = amptp_stages();
	$no     = isset( $c['stage_no'] ) ? (int) $c['stage_no'] : 0;
	$stage  = isset( $stages[ $no ] ) ? $stages[ $no ] : null;
	$today  = amptp_today( $now, $tz );
	$since  = amptp_parse_date( isset( $c['stage_since'] ) ? $c['stage_since'] : '', $tz );
	$due    = amptp_parse_date( isset( $c['due'] ) ? $c['due'] : '', $tz );
	$limit  = $stage && isset( $limits[ $no ] ) ? max( 0, (int) $limits[ $no ] ) : 0;
	$who    = amptp_who( isset( $c['waiting'] ) ? $c['waiting'] : '' );
	if ( '' === $who && $stage ) {
		$who = $stage['owner'];
	}
	$days = $since ? max( 0, amptp_days_between( $since['ymd'], $today ) ) : null;

	$out = array(
		'stage_no'    => $no,
		'stage_name'  => $stage ? $stage['name'] : ( isset( $c['stage_label'] ) ? (string) $c['stage_label'] : '' ),
		'since'       => $since ? $since['ymd'] : '',
		'days'        => $days,
		'limit'       => $limit,
		'limit_tbd'   => $limit > 0 && in_array( $no, $tbd, true ),
		'who'         => $who,
		'next_step'   => isset( $c['next_step'] ) ? trim( (string) $c['next_step'] ) : '',
		'next_auto'   => false,
		'due_ymd'     => '',
		'due_time'    => '',
		'due_ts'      => 0,
		'due_source'  => '',
		'due_invalid' => ( ! $due && '' !== trim( isset( $c['due'] ) ? (string) $c['due'] : '' ) ),
		'status'      => 'none',
		'late_days'   => 0,
	);
	if ( '' === $out['next_step'] && $stage ) {
		$out['next_step'] = 'Doprowadzić do: ' . $stage['done'];
		$out['next_auto'] = true;
	}

	// Termin następnego kroku: z kolumny „Termin”, a gdy pusta – z limitu dni na etap.
	if ( $due ) {
		$out['due_ymd']    = $due['ymd'];
		$out['due_time']   = $due['time'];
		$out['due_ts']     = $due['ts'];
		$out['due_source'] = 'termin';
	} elseif ( $since && $limit > 0 ) {
		$ymd               = amptp_add_days( $since['ymd'], $limit );
		$end               = new DateTime( $ymd . ' 23:59:59', $tz );
		$out['due_ymd']    = $ymd;
		$out['due_ts']     = $end->getTimestamp();
		$out['due_source'] = 'limit';
	}

	// Status: po terminie, gdy minął termin kroku albo limit etapu; zagrożone w ostatnim dniu.
	$late = false;
	$risk = false;
	if ( $due ) {
		if ( $now > $due['ts'] ) {
			$late = true;
		} elseif ( $due['ymd'] === $today ) {
			$risk = true;
		}
	}
	if ( null !== $days && $limit > 0 ) {
		if ( $days > $limit ) {
			$late = true;
		} elseif ( $days === $limit ) {
			$risk = true;
		}
	}
	if ( $late ) {
		$out['status'] = 'late';
		$candidates    = array();
		if ( $due && $now > $due['ts'] ) {
			$candidates[] = max( 0, amptp_days_between( $due['ymd'], $today ) );
		}
		if ( null !== $days && $limit > 0 && $days > $limit ) {
			$candidates[] = $days - $limit;
		}
		$out['late_days'] = $candidates ? max( $candidates ) : 0;
	} elseif ( $risk ) {
		$out['status'] = 'risk';
	} elseif ( $due || ( null !== $days && $limit > 0 ) ) {
		$out['status'] = 'ok';
	}
	return $out;
}

function amptp_status_label( $status ) {
	$labels = array(
		'ok'   => 'w terminie',
		'risk' => 'zagrożone',
		'late' => 'po terminie',
		'none' => 'brak terminu',
	);
	return isset( $labels[ $status ] ) ? $labels[ $status ] : $status;
}

/**
 * Zadania wynikające z kart klientów. Każde: client_id, client, who, what, due_ymd, due_time, bucket
 * (`late`, `today`, `later`, `nodate`), late_days, stage.
 *
 * @param array $rows lista array( 'id', 'name', 'eval' => wynik amptp_evaluate ).
 */
function amptp_tasks( array $rows, $now, DateTimeZone $tz ) {
	$today = amptp_today( $now, $tz );
	$tasks = array();
	foreach ( $rows as $row ) {
		$e     = $row['eval'];
		$stage = $e['stage_no'] ? $e['stage_no'] . '. ' . $e['stage_name'] : $e['stage_name'];
		$task  = array(
			'client_id' => $row['id'],
			'client'    => $row['name'],
			'who'       => '' !== $e['who'] ? $e['who'] : 'inne',
			'what'      => $e['next_step'],
			'stage'     => $stage,
			'due_ymd'   => $e['due_ymd'],
			'due_time'  => $e['due_time'],
			'bucket'    => 'nodate',
			'late_days' => 0,
			'today'     => $today,
		);
		if ( amptp_is_heygen_switch( $e['next_step'] ) ) {
			$task['type']    = 'heygen';
			$task['account'] = isset( $row['heygen'] ) ? trim( (string) $row['heygen'] ) : '';
		}
		if ( '' !== $e['due_ymd'] ) {
			if ( $e['due_ts'] && $now > $e['due_ts'] ) {
				$task['bucket']    = 'late';
				$task['late_days'] = max( 0, amptp_days_between( $e['due_ymd'], $today ) );
			} elseif ( $e['due_ymd'] === $today ) {
				$task['bucket'] = 'today';
			} else {
				$task['bucket'] = 'later';
			}
		}
		// Sprawa czeka na kogoś z nas i nie ma wpisanego terminu: jest do zrobienia teraz, nie „kiedyś”.
		// Limit etapu mówi wtedy tylko, do kiedy najpóźniej. Na liście „później” zostają sprawy z terminem
		// wpisanym w arkuszu i te, w których czekamy na klienta.
		if ( 'klient' !== $task['who'] && 'termin' !== $e['due_source'] && 'late' !== $task['bucket'] ) {
			$task['bucket'] = 'today';
		}
		$tasks[] = $task;

		// Zasady z sekcji „Przypomnienia” w PROCES.md: klient milczy 2 i 5 dni → przypomnienie, 7 dni → telefon Michała.
		if ( 'klient' === $e['who'] && null !== $e['days'] ) {
			if ( 2 === $e['days'] || 5 === $e['days'] ) {
				$tasks[] = array_merge(
					$task,
					array(
						'who'       => 'Claude',
						'what'      => 'Przypomnienie do klienta (' . amptp_days_label( $e['days'] ) . ' bez reakcji)',
						'due_ymd'   => $today,
						'due_time'  => '',
						'bucket'    => 'today',
						'late_days' => 0,
					)
				);
			} elseif ( $e['days'] >= 7 ) {
				$tasks[] = array_merge(
					$task,
					array(
						'who'       => 'Michał',
						'what'      => 'Zadzwoń do klienta (' . amptp_days_label( $e['days'] ) . ' bez reakcji)',
						'due_ymd'   => amptp_add_days( $e['since'], 7 ),
						'due_time'  => '',
						'bucket'    => 7 === $e['days'] ? 'today' : 'late',
						'late_days' => $e['days'] - 7,
					)
				);
			}
		}
	}
	return $tasks;
}

/** Grupuje zadania po osobie w stałej kolejności; w grupie najpierw zaległe, potem dzisiejsze. */
function amptp_group_tasks( array $tasks, array $buckets ) {
	$order  = array_merge( amptp_people(), array( 'inne' ) );
	$rank   = array( 'late' => 0, 'today' => 1, 'later' => 2, 'nodate' => 3 );
	$groups = array();
	foreach ( $order as $person ) {
		$groups[ $person ] = array();
	}
	foreach ( $tasks as $t ) {
		if ( ! in_array( $t['bucket'], $buckets, true ) ) {
			continue;
		}
		$who = isset( $groups[ $t['who'] ] ) ? $t['who'] : 'inne';
		$groups[ $who ][] = $t;
	}
	foreach ( $groups as $person => $list ) {
		usort(
			$list,
			function ( $a, $b ) use ( $rank ) {
				if ( $rank[ $a['bucket'] ] !== $rank[ $b['bucket'] ] ) {
					return $rank[ $a['bucket'] ] - $rank[ $b['bucket'] ];
				}
				if ( $a['late_days'] !== $b['late_days'] ) {
					return $b['late_days'] - $a['late_days'];
				}
				return strcmp( ( '' !== $a['due_ymd'] ? $a['due_ymd'] : '9999' ) . $a['client'], ( '' !== $b['due_ymd'] ? $b['due_ymd'] : '9999' ) . $b['client'] );
			}
		);
		$groups[ $person ] = $list;
	}
	return array_filter( $groups );
}

function amptp_task_due_label( array $t ) {
	if ( isset( $t['label'] ) ) {
		return $t['label'];
	}
	if ( 'late' === $t['bucket'] ) {
		return $t['late_days'] > 0 ? 'zaległe ' . amptp_days_label( $t['late_days'] ) : 'termin minął dziś';
	}
	if ( 'today' === $t['bucket'] ) {
		if ( '' === $t['due_ymd'] ) {
			return 'bez terminu';
		}
		if ( ! empty( $t['today'] ) && $t['due_ymd'] !== $t['today'] ) {
			return 'najpóźniej ' . amptp_date_label( $t['due_ymd'] );
		}
		return 'dziś' . ( '' !== $t['due_time'] ? ' do ' . $t['due_time'] : '' );
	}
	if ( 'later' === $t['bucket'] ) {
		return 'termin ' . amptp_date_label( $t['due_ymd'], $t['due_time'] );
	}
	return 'bez terminu';
}

function amptp_person_heading( $person ) {
	if ( 'klient' === $person ) {
		return 'CZEKAMY NA KLIENTA';
	}
	if ( 'inne' === $person ) {
		return 'NIEPRZYPISANE';
	}
	return function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $person, 'UTF-8' ) : strtoupper( $person );
}

/** Poranna wiadomość „Dziś do zrobienia” (zwykły tekst, do 4000 znaków). */
function amptp_digest_text( array $tasks, $now, DateTimeZone $tz, $panel_url = '' ) {
	$groups = amptp_group_tasks( $tasks, array( 'late', 'today' ) );
	$lines  = array( '📋 Dziś do zrobienia – ' . amptp_date_label( amptp_today( $now, $tz ) ) );
	if ( ! $groups ) {
		$lines[] = '';
		$lines[] = 'Nic na dziś i nic zaległego.';
	}
	foreach ( $groups as $person => $list ) {
		$lines[] = '';
		$lines[] = amptp_person_heading( $person );
		foreach ( $list as $t ) {
			$lines[] = ( 'late' === $t['bucket'] ? '⚠️ ' : '• ' ) . $t['client'] . ' – ' . $t['what']
				. ' [' . $t['stage'] . '; ' . amptp_task_due_label( $t ) . ']';
		}
	}
	$nodate = amptp_group_tasks( $tasks, array( 'nodate' ) );
	$count  = 0;
	foreach ( $nodate as $list ) {
		$count += count( $list );
	}
	if ( $count ) {
		$lines[] = '';
		$lines[] = 'Bez terminu: ' . $count . ' (szczegóły w panelu).';
	}
	if ( '' !== $panel_url ) {
		$lines[] = '';
		$lines[] = 'Panel: ' . $panel_url;
	}
	$text = implode( "\n", $lines );
	if ( strlen( $text ) > 3900 ) {
		$text = function_exists( 'mb_strcut' ) ? mb_strcut( $text, 0, 3800, 'UTF-8' ) : substr( $text, 0, 3800 );
		$text .= "\n… (reszta w panelu)";
	}
	return $text;
}

/** Wyciąga adresy http(s) z komórki arkusza. */
function amptp_urls( $text ) {
	if ( ! preg_match_all( '#https?://[^\s<>"\']+#i', (string) $text, $m ) ) {
		return array();
	}
	$out = array();
	foreach ( $m[0] as $u ) {
		$out[] = rtrim( $u, '.,;)' );
	}
	return array_values( array_unique( $out ) );
}

function amptp_client_key( array $cells ) {
	$digits = preg_replace( '/\D+/', '', isset( $cells['telefon'] ) ? $cells['telefon'] : '' );
	if ( strlen( $digits ) >= 7 ) {
		return 'tel:' . substr( $digits, -10 );
	}
	$email = strtolower( trim( isset( $cells['email'] ) ? $cells['email'] : '' ) );
	if ( '' !== $email ) {
		return 'mail:' . $email;
	}
	$name = amptp_client_name( $cells );
	return '' !== $name ? 'name:' . amptp_header_key( $name ) : '';
}

function amptp_client_name( array $cells ) {
	return trim( ( isset( $cells['imie'] ) ? $cells['imie'] : '' ) . ' ' . ( isset( $cells['nazwisko'] ) ? $cells['nazwisko'] : '' ) );
}

/* ---------- 0.2: fazy, obsługa miesięczna, rozliczenie tygodniowe, wyniki ---------- */

/** „8” albo „8 filmów” → 8. Tekst bez liczby („do potwierdzenia”) → null: brak danych, nie zero. */
function amptp_bought( $text ) {
	return preg_match( '/^\s*(\d{1,3})\b/', (string) $text, $m ) ? (int) $m[1] : null;
}

function amptp_int( $text ) {
	$digits = preg_replace( '/[^\d]/', '', (string) $text );
	return '' === $digits ? null : (int) $digits;
}

/**
 * Gdzie jest film. Daty mają pierwszeństwo, status je uzupełnia.
 *
 * @param array $f script_status, film_status, sent_on, accepted_on, published_on.
 */
function amptp_film_flags( array $f ) {
	$script    = amptp_fold( isset( $f['script_status'] ) ? $f['script_status'] : '' );
	$film      = amptp_fold( isset( $f['film_status'] ) ? $f['film_status'] : '' );
	$has       = function ( $key ) use ( $f ) {
		return isset( $f[ $key ] ) && '' !== trim( (string) $f[ $key ] );
	};
	$published = $has( 'published_on' ) || false !== strpos( $film, 'opublik' );
	$accepted  = $published || $has( 'accepted_on' ) || false !== strpos( $film, 'zaakcept' );
	$sent      = $accepted || $has( 'sent_on' ) || false !== strpos( $film, 'wyslan' ) || false !== strpos( $film, 'poprawk' );
	$script_ok = $sent || false !== strpos( $script, 'zaakcept' );
	return array(
		'script_ok'   => $script_ok,
		'script_sent' => ! $script_ok && false !== strpos( $script, 'wyslan' ),
		'sent'        => $sent,
		'accepted'    => $accepted,
		'published'   => $published,
		'at_client'   => $sent && ! $accepted && false === strpos( $film, 'poprawk' ),
		'at_marek'    => ! $sent && false !== strpos( $film, 'kontrola' ),
	);
}

/** Liczniki filmów po miesiącu: miesiąc → films, scripts_ok, sent, accepted, published. */
function amptp_month_stats( array $films ) {
	$out = array();
	foreach ( $films as $f ) {
		$month = isset( $f['month'] ) && '' !== trim( (string) $f['month'] ) ? trim( (string) $f['month'] ) : '(bez miesiąca)';
		if ( ! isset( $out[ $month ] ) ) {
			$out[ $month ] = array( 'films' => 0, 'scripts_ok' => 0, 'sent' => 0, 'accepted' => 0, 'published' => 0 );
		}
		$fl = amptp_film_flags( $f );
		$out[ $month ]['films']++;
		foreach ( array( 'scripts_ok' => 'script_ok', 'sent' => 'sent', 'accepted' => 'accepted', 'published' => 'published' ) as $k => $flag ) {
			if ( $fl[ $flag ] ) {
				$out[ $month ][ $k ]++;
			}
		}
	}
	uksort( $out, 'strnatcmp' );
	return $out;
}

/** Co zalega w miesiącu względem liczby kupionej. Zwraca listę zdań; pusta = komplet. */
function amptp_month_gaps( array $s, $bought ) {
	$out = array();
	if ( null === $bought ) {
		return array( 'brak liczby kupionych filmów w karcie (Michał)' );
	}
	if ( $s['scripts_ok'] < $bought ) {
		$out[] = 'scenariusze do akceptacji: ' . ( $bought - $s['scripts_ok'] );
	}
	if ( $s['sent'] < $bought ) {
		$out[] = 'filmy do wysłania: ' . ( $bought - $s['sent'] );
	}
	if ( $s['accepted'] < $s['sent'] ) {
		$out[] = 'czekają na akceptację klienta: ' . ( $s['sent'] - $s['accepted'] );
	}
	if ( $s['published'] < $s['accepted'] ) {
		$out[] = 'zaakceptowane do publikacji: ' . ( $s['accepted'] - $s['published'] );
	}
	return $out;
}

/** Numer miesiąca rozliczeniowego liczonego od daty zakupu (1 = pierwszy). */
function amptp_billing_month( $purchase_ymd, $today ) {
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $purchase_ymd ) || $today < $purchase_ymd ) {
		return null;
	}
	$a = new DateTime( $purchase_ymd, new DateTimeZone( 'UTC' ) );
	$b = new DateTime( $today, new DateTimeZone( 'UTC' ) );
	$d = $a->diff( $b );
	return $d->y * 12 + $d->m + 1;
}

/**
 * Trzy fazy z PROCES.md: 1. Wdrożenie (etapy 1–16), 2. Pierwsza paczka (do opublikowania tylu filmów,
 * ile klient kupił na pierwszy miesiąc), 3. Obsługa miesięczna.
 */
function amptp_phase( $stage_no, $bought, $published_total, $billing_month ) {
	if ( $stage_no >= 1 && $stage_no <= 16 ) {
		return array( 1, 'Wdrożenie' );
	}
	if ( $stage_no < 1 ) {
		return array( 0, 'faza nieznana' );
	}
	if ( null !== $bought ? $published_total < $bought : ( null === $billing_month || $billing_month <= 1 ) ) {
		return array( 2, 'Pierwsza paczka' );
	}
	return array( 3, 'Obsługa miesięczna' );
}

/**
 * Rozliczenie tygodniowe. Tygodnie liczymy od daty zakupu, obowiązek tygodniowy = kupione / 4.
 * Obowiązek publikacji zaczyna się w tygodniu pierwszej akceptacji filmu przez klienta
 * (wcześniej trwa wdrożenie i nie ma czego publikować).
 */
function amptp_weekly( $purchase_ymd, $bought, array $films, $today, DateTimeZone $tz ) {
	$out = array(
		'ready'        => false,
		'why'          => '',
		'quota'        => 0,
		'weeks'        => array(),
		'required'     => 0,
		'published'    => 0,
		'arrears'      => 0,
		'buffer'       => 0,
		'buffer_weeks' => null,
		'at_client'    => 0,
		'at_marek'     => 0,
		'cause'        => '',
	);
	$first = '';
	$dates = array();
	foreach ( $films as $f ) {
		$fl = amptp_film_flags( $f );
		if ( $fl['published'] ) {
			$out['published']++;
			$p = amptp_parse_date( isset( $f['published_on'] ) ? $f['published_on'] : '', $tz );
			if ( $p ) {
				$dates[] = $p['ymd'];
			}
		} elseif ( $fl['accepted'] ) {
			$out['buffer']++;
		}
		if ( $fl['at_client'] || $fl['script_sent'] ) {
			$out['at_client']++;
		}
		if ( $fl['at_marek'] ) {
			$out['at_marek']++;
		}
		$a = amptp_parse_date( isset( $f['accepted_on'] ) ? $f['accepted_on'] : '', $tz );
		if ( $a && ( '' === $first || $a['ymd'] < $first ) ) {
			$first = $a['ymd'];
		}
	}
	if ( null === $bought || $bought < 1 ) {
		$out['why'] = 'Brak liczby kupionych filmów w karcie (kolumna „Filmy / mies.”, uzupełnia Michał).';
		return $out;
	}
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $purchase_ymd ) ) {
		$out['why'] = 'Brak daty zakupu w karcie.';
		return $out;
	}
	$out['quota']        = $bought / 4;
	$out['buffer_weeks'] = round( $out['buffer'] / $out['quota'], 1 );
	if ( '' === $first ) {
		$out['why'] = 'Klient nie zaakceptował jeszcze żadnego filmu – obowiązek publikacji nie biegnie.';
		return $out;
	}
	$out['ready'] = true;
	$week_of      = function ( $ymd ) use ( $purchase_ymd ) {
		return (int) floor( amptp_days_between( $purchase_ymd, $ymd ) / 7 ) + 1;
	};
	$start   = max( 1, $week_of( $first ) );
	$current = max( $start, $week_of( $today ) );
	for ( $n = max( $start, $current - 7 ); $n <= $current; $n++ ) {
		$from  = amptp_add_days( $purchase_ymd, 7 * ( $n - 1 ) );
		$to    = amptp_add_days( $purchase_ymd, 7 * $n - 1 );
		$count = 0;
		foreach ( $dates as $d ) {
			if ( $d >= $from && $d <= $to ) {
				$count++;
			}
		}
		$out['weeks'][] = array( 'n' => $n, 'from' => $from, 'to' => $to, 'published' => $count, 'current' => $n === $current );
	}
	// Zaległość narasta: liczą się tylko tygodnie już zakończone, a niedobór przechodzi na kolejne.
	$out['required'] = (int) floor( $out['quota'] * ( $current - $start ) + 0.0001 );
	$out['arrears']  = max( 0, $out['required'] - $out['published'] );
	if ( $out['arrears'] > 0 || $out['buffer_weeks'] < 1 ) {
		if ( $out['buffer'] > 0 && $out['arrears'] > 0 ) {
			$out['cause'] = 'na nas: zaakceptowane filmy czekają na publikację';
		} elseif ( $out['at_client'] > 0 ) {
			$out['cause'] = 'czeka na klienta: materiały do akceptacji';
		} elseif ( $out['at_marek'] > 0 ) {
			$out['cause'] = 'czeka na Marka: kontrola filmów';
		} else {
			$out['cause'] = 'na nas: brak nowej paczki';
		}
	}
	return $out;
}

/** Zadania z rozliczenia tygodniowego: zapas poniżej tygodnia i zaległe publikacje. */
function amptp_weekly_tasks( array $row, array $w, $today ) {
	$tasks = array();
	if ( ! $w['ready'] ) {
		return $tasks;
	}
	$base = array(
		'client_id' => $row['id'],
		'client'    => $row['name'],
		'stage'     => 'rozliczenie tygodniowe',
		'due_ymd'   => $today,
		'due_time'  => '',
		'bucket'    => 'today',
		'late_days' => 0,
		'today'     => $today,
	);
	$who = 0 === strpos( $w['cause'], 'czeka na Marka' ) ? 'Marek' : 'Claude';
	if ( $w['arrears'] > 0 ) {
		$tasks[] = array_merge( $base, array( 'who' => $who, 'bucket' => 'late', 'label' => 'zaległe', 'what' => 'Zaległe publikacje: ' . $w['arrears'] . ' (' . $w['cause'] . ')' ) );
	}
	if ( $w['buffer_weeks'] < 1 ) {
		$what    = $w['at_client'] > 0 ? 'Przypomnienie klientowi: materiały czekają na akceptację' : ( $w['at_marek'] > 0 ? 'Kontrola filmów (paczka czeka)' : 'Nowa paczka do akceptacji' );
		$tasks[] = array_merge( $base, array( 'who' => $w['at_client'] < 1 && $w['at_marek'] > 0 ? 'Marek' : 'Claude', 'what' => $what . ' – zapas ' . str_replace( '.', ',', (string) $w['buffer_weeks'] ) . ' tyg.' ) );
	}
	return $tasks;
}

/** Wyniki klienta: lista opublikowanych filmów z liczbami i sumy. Puste liczby zostają puste (null). */
function amptp_results( array $films ) {
	$out = array( 'films' => array(), 'published' => 0, 'reach' => null, 'views7' => null, 'inquiries' => null, 'filled' => 0 );
	foreach ( $films as $f ) {
		if ( ! amptp_film_flags( $f )['published'] ) {
			continue;
		}
		$extra = isset( $f['extra'] ) && is_array( $f['extra'] ) ? $f['extra'] : array();
		$item  = array(
			'title'     => trim( ( isset( $f['num'] ) && '' !== $f['num'] ? 'Film ' . $f['num'] : 'Film' ) . ( ! empty( $f['title'] ) ? ' – ' . $f['title'] : '' ) ),
			'month'     => isset( $f['month'] ) ? $f['month'] : '',
			'date'      => isset( $f['published_on'] ) ? $f['published_on'] : '',
			'link'      => isset( $f['link'] ) ? $f['link'] : '',
			'views48'   => amptp_int( isset( $extra['wyswietlenia48h'] ) ? $extra['wyswietlenia48h'] : '' ),
			'views7'    => amptp_int( isset( $extra['wyswietlenia7dni'] ) ? $extra['wyswietlenia7dni'] : '' ),
			'reach'     => amptp_int( isset( $extra['zasieg'] ) ? $extra['zasieg'] : '' ),
			'inquiries' => amptp_int( isset( $extra['zapytania'] ) ? $extra['zapytania'] : '' ),
		);
		$out['published']++;
		$any = false;
		foreach ( array( 'reach', 'views7', 'inquiries' ) as $k ) {
			if ( null !== $item[ $k ] ) {
				$out[ $k ] = (int) $out[ $k ] + $item[ $k ];
				$any       = true;
			}
		}
		if ( $any || null !== $item['views48'] ) {
			$out['filled']++;
		}
		$out['films'][] = $item;
	}
	return $out;
}

function amptp_num( $n ) {
	return null === $n ? '–' : number_format( (int) $n, 0, ',', ' ' );
}

/** Stan miesiąca z zakładki „Filmy”: numer miesiąca rozliczeniowego (1, 2, 3…) albo RRRR-MM. */
function amptp_month_state( $label, $billing_month, $today ) {
	$label = trim( (string) $label );
	if ( preg_match( '/^\d{1,3}$/', $label ) && null !== $billing_month ) {
		$n = (int) $label;
		return $n < $billing_month ? 'past' : ( $n === $billing_month ? 'current' : 'future' );
	}
	if ( preg_match( '/^(\d{4})-(\d{1,2})$/', $label, $m ) ) {
		$ym  = sprintf( '%04d-%02d', $m[1], $m[2] );
		$now = substr( $today, 0, 7 );
		return $ym < $now ? 'past' : ( $ym === $now ? 'current' : 'future' );
	}
	return 'unknown';
}

/** Zakres dat miesiąca rozliczeniowego nr n (od daty zakupu). */
function amptp_billing_range( $purchase_ymd, $n ) {
	$tz = new DateTimeZone( 'UTC' );
	$a  = new DateTime( $purchase_ymd, $tz );
	$b  = new DateTime( $purchase_ymd, $tz );
	$a->modify( '+' . ( $n - 1 ) . ' month' );
	$b->modify( '+' . $n . ' month' )->modify( '-1 day' );
	return array( $a->format( 'Y-m-d' ), $b->format( 'Y-m-d' ) );
}

/**
 * Cały obraz obsługi jednego klienta: faza, miesiące, rozliczenie tygodniowe, wyniki.
 *
 * @param array $c     stage_no, purchase (tekst z karty), bought (tekst z karty).
 * @param array $films Filmy klienta jako tablice (pola jak w amptp_film_flags + month, num, title, link, extra).
 */
function amptp_service( array $c, array $films, array $limits, $now, DateTimeZone $tz ) {
	$today    = amptp_today( $now, $tz );
	$p        = amptp_parse_date( isset( $c['purchase'] ) ? $c['purchase'] : '', $tz );
	$purchase = $p ? $p['ymd'] : '';
	$bought   = amptp_bought( isset( $c['bought'] ) ? $c['bought'] : '' );
	$bm       = amptp_billing_month( $purchase, $today );
	$totals   = array( 'films' => 0, 'scripts_ok' => 0, 'sent' => 0, 'accepted' => 0, 'published' => 0 );
	$months   = array();
	foreach ( amptp_month_stats( $films ) as $label => $s ) {
		foreach ( $totals as $k => $v ) {
			$totals[ $k ] += $s[ $k ];
		}
		$state = amptp_month_state( $label, $bm, $today );
		$gaps  = 'future' === $state ? array() : amptp_month_gaps( $s, $bought );
		$months[ $label ] = array_merge( $s, array( 'state' => $state, 'gaps' => $gaps, 'overdue' => 'past' === $state && $gaps ) );
	}
	$stage = (int) $c['stage_no'];
	$phase = amptp_phase( $stage, $bought, $totals['published'], $bm );
	$plan  = 0;
	for ( $i = 1; $i <= 16; $i++ ) {
		$plan += isset( $limits[ $i ] ) ? (int) $limits[ $i ] : 0;
	}
	$day = '' !== $purchase && $today >= $purchase ? amptp_days_between( $purchase, $today ) : null;
	if ( 1 === $phase[0] ) {
		$detail = null === $day ? 'brak daty zakupu w karcie' : 'dzień ' . $day . ' od zakupu, plan ' . $plan . ' dni';
	} elseif ( 2 === $phase[0] ) {
		$detail = null === $bought ? 'brak liczby kupionych filmów' : 'zaakceptowane ' . $totals['accepted'] . ' z ' . $bought . ', opublikowane ' . $totals['published'] . ' z ' . $bought;
	} elseif ( 3 === $phase[0] ) {
		$detail = null === $bm ? '' : 'miesiąc ' . $bm . ' od zakupu';
	} else {
		$detail = '';
	}
	return array(
		'purchase'      => $purchase,
		'bought'        => $bought,
		'bought_raw'    => isset( $c['bought'] ) ? trim( (string) $c['bought'] ) : '',
		'billing_month' => $bm,
		'billing_range' => null !== $bm ? amptp_billing_range( $purchase, $bm ) : null,
		'phase_no'      => $phase[0],
		'phase'         => $phase[1],
		'phase_detail'  => $detail,
		'phase_late'    => 1 === $phase[0] && null !== $day && $day > $plan,
		'months'        => $months,
		'totals'        => $totals,
		'weekly'        => amptp_weekly( $purchase, $bought, $films, $today, $tz ),
		'results'       => amptp_results( $films ),
	);
}

/* ---------- 0.3: przełączenie konta HeyGen (zasada 16), odbiorcy powiadomień (zasada 17) ---------- */

/** Czy „Następny krok” to prośba o przełączenie konta HeyGen. */
function amptp_is_heygen_switch( $text ) {
	$t = amptp_fold( $text );
	return false !== strpos( $t, 'heygen' ) && false !== strpos( $t, 'przelacz' );
}

/**
 * Zadania „przełącz HeyGen” dla tego samego konta i tej samej osoby łączy w jedno,
 * żeby konto przełączać jak najrzadziej. Zostaje najpilniejszy termin.
 */
function amptp_merge_heygen( array $tasks ) {
	$rank  = array( 'late' => 0, 'today' => 1, 'later' => 2, 'nodate' => 3 );
	$out   = array();
	$index = array();
	foreach ( $tasks as $t ) {
		if ( ! isset( $t['type'] ) || 'heygen' !== $t['type'] ) {
			$out[] = $t;
			continue;
		}
		$key = $t['who'] . '|' . amptp_fold( $t['account'] );
		if ( ! isset( $index[ $key ] ) ) {
			$t['clients']  = array( $t['client'] );
			$t['what']     = '🔁 Przełącz HeyGen na ' . ( '' !== $t['account'] ? $t['account'] : 'konto klienta (brak „Konto HeyGen” w karcie)' );
			$t['stage']    = 'konto HeyGen';
			$index[ $key ] = count( $out );
			$out[]         = $t;
			continue;
		}
		$i                    = $index[ $key ];
		$out[ $i ]['clients'][] = $t['client'];
		$out[ $i ]['client']    = implode( ', ', $out[ $i ]['clients'] );
		if ( $rank[ $t['bucket'] ] < $rank[ $out[ $i ]['bucket'] ] || ( $t['bucket'] === $out[ $i ]['bucket'] && $t['late_days'] > $out[ $i ]['late_days'] ) ) {
			foreach ( array( 'bucket', 'late_days', 'due_ymd', 'due_time' ) as $k ) {
				$out[ $i ][ $k ] = $t[ $k ];
			}
		}
	}
	return $out;
}

/**
 * Kto dostaje wiadomość danego rodzaju (zasada 17 z PROCES.md). W panelu są tylko klienci po zakupie,
 * więc zadania, terminy i zestawienia idą do Marka; „nowy klient” dostają obaj.
 */
function amptp_recipients( $kind ) {
	return 'new' === $kind ? array( 'marek', 'michal' ) : array( 'marek' );
}

/** Czy niedostarczoną wiadomość można wydać ponownie: najwyżej 5 prób, nie częściej niż co 10 minut. */
function amptp_may_retry( $tries, $tried_ts, $now ) {
	return $tries < 5 && ( ! $tried_ts || $now - $tried_ts >= 600 );
}

/* ---------- 0.4: grupy etapów, sygnał kolorem, cele, wyniki dzienne ---------- */

/** Dziesięć kroków realizacji widocznych na liście klientów; każdy obejmuje kilka z 21 etapów. */
function amptp_stage_groups() {
	return array(
		1  => array( 'Przywitanie', 1, 4 ),
		2  => array( 'Nagranie i zdjęcia', 5, 8 ),
		3  => array( 'Zgoda', 9, 9 ),
		4  => array( 'Wersje klona', 10, 11 ),
		5  => array( 'Wybór klona', 12, 12 ),
		6  => array( 'Scenariusze do akceptacji', 13, 14 ),
		7  => array( 'Produkcja filmów', 15, 18 ),
		8  => array( 'Akceptacja filmów', 19, 19 ),
		9  => array( 'Publikacja', 20, 20 ),
		10 => array( 'Wyniki', 21, 21 ),
	);
}

/** Etap 1–21 → array( numer kroku 1–10, nazwa ); nieznany etap → array( 0, '' ). */
function amptp_stage_group( $stage_no ) {
	foreach ( amptp_stage_groups() as $i => $g ) {
		if ( $stage_no >= $g[1] && $stage_no <= $g[2] ) {
			return array( $i, $g[0] );
		}
	}
	return array( 0, '' );
}

/** Kto robi następny krok, słowami z panelu: automat / Marek / Michał / klient. */
function amptp_doer_label( $who ) {
	if ( 'Claude' === $who || 'Grok' === $who ) {
		return 'automat';
	}
	return '' !== $who && 'inne' !== $who ? $who : 'nieprzypisane';
}

function amptp_signal_colors() {
	return array( 'red' => 'Wymaga uwagi', 'orange' => 'W toku', 'green' => 'Na bieżąco' );
}

/**
 * Sygnał kolorem dla klienta.
 * Czerwony: opóźnienie względem planu albo coś czeka na człowieka. Pomarańczowy: praca w toku.
 * Zielony: wszystko na bieżąco. Opóźnienie wygrywa ze statusem ustawionym przez API.
 *
 * @param array $e      Wynik amptp_evaluate().
 * @param array $manual status ('' = brak), reason, since (RRRR-MM-DD) – ustawione przez API.
 * @param array $ctx    who_since (RRRR-MM-DD), arrears (int), arrears_cause.
 */
function amptp_signal( array $e, array $manual, array $ctx ) {
	$stage = ( $e['stage_no'] ? $e['stage_no'] . '. ' : '' ) . $e['stage_name'];
	if ( 'late' === $e['status'] ) {
		$over_limit = null !== $e['days'] && $e['limit'] > 0 && $e['days'] > $e['limit'];
		if ( $over_limit ) {
			$reason = 'Opóźnienie: etap „' . $e['stage_name'] . '” trwa ' . amptp_days_label( $e['days'] ) . ', limit ' . amptp_days_label( $e['limit'] );
			$since  = amptp_add_days( $e['since'], $e['limit'] + 1 );
		} else {
			$reason = 'Termin minął: ' . $e['next_step'];
			$since  = $e['due_ymd'];
		}
		return array( 'color' => 'red', 'reason' => $reason, 'since' => $since, 'source' => 'late' );
	}
	if ( ! empty( $ctx['arrears'] ) ) {
		return array( 'color' => 'red', 'reason' => 'Zaległe publikacje: ' . (int) $ctx['arrears'] . ( ! empty( $ctx['arrears_cause'] ) ? ' (' . $ctx['arrears_cause'] . ')' : '' ), 'since' => '', 'source' => 'arrears' );
	}
	$status = isset( $manual['status'] ) ? (string) $manual['status'] : '';
	if ( isset( amptp_signal_colors()[ $status ] ) ) {
		return array( 'color' => $status, 'reason' => isset( $manual['reason'] ) ? (string) $manual['reason'] : '', 'since' => isset( $manual['since'] ) ? (string) $manual['since'] : '', 'source' => 'api' );
	}
	if ( 'Marek' === $e['who'] || 'Michał' === $e['who'] ) {
		$gen   = 'Marek' === $e['who'] ? 'Marka' : 'Michała';
		$since = ! empty( $ctx['who_since'] ) ? $ctx['who_since'] : $e['since'];
		return array( 'color' => 'red', 'reason' => 'Czeka na ' . $gen . ': ' . $e['next_step'], 'since' => $since, 'source' => 'human' );
	}
	if ( $e['stage_no'] >= 20 ) {
		return array( 'color' => 'green', 'reason' => 'Filmy dostarczone, nic nie czeka', 'since' => $e['since'], 'source' => 'auto' );
	}
	$doer = amptp_doer_label( $e['who'] );
	return array( 'color' => 'orange', 'reason' => $stage . ' – ' . ( 'klient' === $doer ? 'czekamy na klienta' : 'robi ' . $doer ), 'since' => $e['since'], 'source' => 'auto' );
}

/** Liczba z API: „12”, 12, „12,5”, „1 200” → float; puste albo nie-liczba → null. */
function amptp_number( $v ) {
	if ( is_int( $v ) || is_float( $v ) ) {
		return (float) $v;
	}
	$t = str_replace( array( ' ', "\xc2\xa0", ',' ), array( '', '', '.' ), trim( (string) $v ) );
	return is_numeric( $t ) ? (float) $t : null;
}

/** Cel z formularza albo z API → czysty wiersz; null, gdy brak nazwy. */
function amptp_clean_goal( $g, DateTimeZone $tz ) {
	if ( ! is_array( $g ) ) {
		return null;
	}
	$name = trim( preg_replace( '/\s+/', ' ', isset( $g['name'] ) ? (string) $g['name'] : '' ) );
	if ( '' === $name ) {
		return null;
	}
	$target = amptp_number( isset( $g['target'] ) ? $g['target'] : '' );
	$done   = amptp_number( isset( $g['done'] ) ? $g['done'] : '' );
	$due    = amptp_parse_date( isset( $g['due'] ) ? $g['due'] : '', $tz );
	return array(
		'name'   => function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 190 ) : substr( $name, 0, 190 ),
		'target' => null === $target ? 0.0 : max( 0.0, $target ),
		'done'   => null === $done ? 0.0 : max( 0.0, $done ),
		'due'    => $due ? $due['ymd'] : '',
	);
}

/** Postęp celu: procent 0–100 i stan (done / late / open / none, gdy brak wartości docelowej). */
function amptp_goal_progress( array $g, $today ) {
	$target = (float) $g['target'];
	$done   = (float) $g['done'];
	if ( $target <= 0 ) {
		return array( 'pct' => 0, 'state' => 'none' );
	}
	$pct = (int) floor( min( 100, 100 * $done / $target ) );
	if ( $done >= $target ) {
		return array( 'pct' => 100, 'state' => 'done' );
	}
	return array( 'pct' => $pct, 'state' => ! empty( $g['due'] ) && $g['due'] < $today ? 'late' : 'open' );
}

function amptp_metric_fields() {
	return array( 'views' => 'Wyświetlenia', 'likes' => 'Polubienia', 'comments' => 'Komentarze', 'shares' => 'Udostępnienia', 'saves' => 'Zapisy', 'posts' => 'Publikacje' );
}

/** Dzienny wynik z API → czysty wiersz; null, gdy brak poprawnej daty. Pola pominięte zostają null (nie nadpisują). */
function amptp_clean_metric( $m ) {
	if ( ! is_array( $m ) || empty( $m['day'] ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $m['day'] ) || ! checkdate( (int) substr( $m['day'], 5, 2 ), (int) substr( $m['day'], 8, 2 ), (int) substr( $m['day'], 0, 4 ) ) ) {
		return null;
	}
	$channel = strtolower( preg_replace( '/[^A-Za-z0-9_-]/', '', isset( $m['channel'] ) ? (string) $m['channel'] : '' ) );
	$out     = array( 'day' => (string) $m['day'], 'channel' => '' !== $channel ? substr( $channel, 0, 30 ) : 'wszystkie' );
	foreach ( amptp_metric_fields() as $f => $label ) {
		$n         = array_key_exists( $f, $m ) ? amptp_number( $m[ $f ] ) : null;
		$out[ $f ] = null === $n ? null : (int) max( 0, round( $n ) );
	}
	return $out;
}

/** Zmiana procentowa względem poprzedniego okresu; null, gdy poprzedni okres był pusty. */
function amptp_change_pct( $cur, $prev ) {
	return $prev > 0 ? (int) round( 100 * ( $cur - $prev ) / $prev ) : null;
}

/**
 * Podsumowanie wyników dziennych: ostatnie 7 i 30 dni (z dniem dzisiejszym), poprzednie okresy, zmiana,
 * seria dzienna z 30 dni i sumy po kanałach.
 *
 * @param array $rows Wiersze: day, channel, views, likes, comments, shares, saves, posts.
 */
function amptp_metrics_summary( array $rows, $today ) {
	$keys   = array( 'views', 'engagement', 'posts', 'likes', 'comments', 'shares', 'saves' );
	$zero   = array_fill_keys( $keys, 0 );
	$out    = array( 'has_data' => false, 'last_day' => '', 'series' => array(), 'channels' => array() );
	$starts = array(
		'cur7'   => amptp_add_days( $today, -6 ),
		'prev7'  => amptp_add_days( $today, -13 ),
		'cur30'  => amptp_add_days( $today, -29 ),
		'prev30' => amptp_add_days( $today, -59 ),
	);
	foreach ( array_keys( $starts ) as $w ) {
		$out[ $w ] = $zero;
	}
	for ( $i = 29; $i >= 0; $i-- ) {
		$out['series'][ amptp_add_days( $today, -$i ) ] = array( 'views' => 0, 'engagement' => 0, 'posts' => 0 );
	}
	foreach ( $rows as $r ) {
		$day = (string) $r['day'];
		if ( $day > $today || $day < $starts['prev30'] ) {
			continue;
		}
		$v = array();
		foreach ( array( 'views', 'posts', 'likes', 'comments', 'shares', 'saves' ) as $f ) {
			$v[ $f ] = isset( $r[ $f ] ) ? (int) $r[ $f ] : 0;
		}
		$v['engagement']  = $v['likes'] + $v['comments'] + $v['shares'] + $v['saves'];
		$out['has_data']  = true;
		$out['last_day']  = max( $out['last_day'], $day );
		$windows          = array( $day >= $starts['cur30'] ? 'cur30' : 'prev30' );
		if ( $day >= $starts['cur7'] ) {
			$windows[] = 'cur7';
		} elseif ( $day >= $starts['prev7'] ) {
			$windows[] = 'prev7';
		}
		foreach ( $windows as $w ) {
			foreach ( $keys as $k ) {
				$out[ $w ][ $k ] += $v[ $k ];
			}
		}
		if ( isset( $out['series'][ $day ] ) ) {
			foreach ( array( 'views', 'engagement', 'posts' ) as $k ) {
				$out['series'][ $day ][ $k ] += $v[ $k ];
			}
			$ch = (string) $r['channel'];
			if ( ! isset( $out['channels'][ $ch ] ) ) {
				$out['channels'][ $ch ] = array( 'views' => 0, 'engagement' => 0, 'posts' => 0 );
			}
			foreach ( array( 'views', 'engagement', 'posts' ) as $k ) {
				$out['channels'][ $ch ][ $k ] += $v[ $k ];
			}
		}
	}
	ksort( $out['channels'] );
	$out['change7']  = array();
	$out['change30'] = array();
	foreach ( array( 'views', 'engagement', 'posts' ) as $k ) {
		$out['change7'][ $k ]  = amptp_change_pct( $out['cur7'][ $k ], $out['prev7'][ $k ] );
		$out['change30'][ $k ] = amptp_change_pct( $out['cur30'][ $k ], $out['prev30'][ $k ] );
	}
	return $out;
}

function amptp_change_label( $pct ) {
	if ( null === $pct ) {
		return 'brak danych z poprzedniego okresu';
	}
	return ( $pct > 0 ? '▲ +' : ( $pct < 0 ? '▼ −' : '= ' ) ) . abs( $pct ) . '%';
}
