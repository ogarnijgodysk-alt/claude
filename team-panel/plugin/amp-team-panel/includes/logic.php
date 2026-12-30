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
		1  => array( 'name' => 'Zakup', 'owner' => 'klient', 'limit' => 1, 'tbd' => true, 'done' => 'Płatność zaksięgowana' ),
		2  => array( 'name' => 'Karta klienta', 'owner' => 'Claude', 'limit' => 1, 'tbd' => true, 'done' => 'Wiersz w „Klienci” wypełniony, Michał potwierdził pakiet' ),
		3  => array( 'name' => 'Zapowiedź', 'owner' => 'Michał', 'limit' => 1, 'tbd' => true, 'done' => 'Michał napisał, że odezwie się Marek' ),
		4  => array( 'name' => 'Powitanie', 'owner' => 'Claude', 'limit' => 2, 'tbd' => true, 'done' => 'SMS 1 wysłany, klient odpisał, SMS 2 z linkiem wysłany' ),
		5  => array( 'name' => 'Nagranie i zdjęcia', 'owner' => 'klient', 'limit' => 7, 'tbd' => false, 'done' => 'Nagranie i zdjęcia w folderze klienta' ),
		6  => array( 'name' => 'Brief klienta', 'owner' => 'Claude', 'limit' => 1, 'tbd' => true, 'done' => 'brief.md w folderze klienta' ),
		7  => array( 'name' => 'Wybór zdjęć', 'owner' => 'Marek', 'limit' => 1, 'tbd' => true, 'done' => 'Wskazane zdjęcia do klona' ),
		8  => array( 'name' => 'Klon i głos', 'owner' => 'Claude', 'limit' => 1, 'tbd' => true, 'done' => 'Klon i głos utworzone, konto HeyGen zapisane w karcie' ),
		9  => array( 'name' => 'Zgoda', 'owner' => 'klient', 'limit' => 7, 'tbd' => false, 'done' => 'Klient kliknął link ze zgodą' ),
		10 => array( 'name' => 'Próbki', 'owner' => 'Claude', 'limit' => 1, 'tbd' => true, 'done' => 'Kilka wersji próbek gotowych' ),
		11 => array( 'name' => 'Kontrola próbek', 'owner' => 'Marek', 'limit' => 1, 'tbd' => true, 'done' => 'Próbki zatwierdzone do wysyłki' ),
		12 => array( 'name' => 'Wybór klona', 'owner' => 'klient', 'limit' => 7, 'tbd' => false, 'done' => 'Wybrany obraz i głos' ),
		13 => array( 'name' => 'Scenariusze', 'owner' => 'Claude', 'limit' => 2, 'tbd' => false, 'done' => 'Scenariusze sprawdzone i wysłane' ),
		14 => array( 'name' => 'Akceptacja scenariuszy', 'owner' => 'klient', 'limit' => 7, 'tbd' => false, 'done' => 'Zaakceptowane albo uwagi naniesione' ),
		15 => array( 'name' => 'Konta do publikacji', 'owner' => 'klient', 'limit' => 3, 'tbd' => false, 'done' => 'Konta podpięte w Metricoolu' ),
		16 => array( 'name' => 'Film pilotażowy', 'owner' => 'Claude', 'limit' => 2, 'tbd' => false, 'done' => 'Jeden film, klient ocenił treść i styl' ),
		17 => array( 'name' => 'Paczka filmów', 'owner' => 'Claude', 'limit' => 2, 'tbd' => false, 'done' => 'Reszta pierwszej paczki w ustalonym stylu' ),
		18 => array( 'name' => 'Kontrola filmów', 'owner' => 'Marek', 'limit' => 1, 'tbd' => true, 'done' => 'Filmy zatwierdzone' ),
		19 => array( 'name' => 'Akceptacja filmów', 'owner' => 'klient', 'limit' => 7, 'tbd' => false, 'done' => 'Klient zaakceptował filmy' ),
		20 => array( 'name' => 'Dostawa', 'owner' => 'Claude', 'limit' => 2, 'tbd' => true, 'done' => 'Publikacja albo pliki z opisami w folderze klienta' ),
		21 => array( 'name' => 'Wyniki', 'owner' => 'Claude', 'limit' => 7, 'tbd' => false, 'done' => 'Wyniki po 48 godzinach i 7 dniach zapisane' ),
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
