<?php
/**
 * Testy logiki bez WordPressa: php tests/logic-test.php
 * Wszystkie osoby i dane są zmyślone.
 */
require __DIR__ . '/../plugin/amp-team-panel/includes/logic.php';

$pass = 0;
$fail = 0;
function ok( $cond, $name ) {
	global $pass, $fail;
	if ( $cond ) {
		$pass++;
	} else {
		$fail++;
		echo "  NIE PRZESZŁO: $name\n";
	}
}
function eq( $got, $want, $name ) {
	ok( $got === $want, $name . ' (jest: ' . var_export( $got, true ) . ', ma być: ' . var_export( $want, true ) . ')' );
}

$tz  = new DateTimeZone( 'Europe/Warsaw' );
$at  = function ( $s ) use ( $tz ) {
	return ( new DateTime( $s, $tz ) )->getTimestamp();
};
$lim = amptp_default_limits();
$tbd = array( 1, 2, 3, 4, 6, 7, 8, 10, 11, 18, 20 );

// Etapy.
eq( count( amptp_stages() ), 21, '21 etapów' );
eq( amptp_parse_stage( '13. Scenariusze' ), array( 13, 'Scenariusze' ), 'etap z numerem i nazwą' );
eq( amptp_parse_stage( '5' ), array( 5, 'Nagranie i zdjęcia' ), 'sam numer' );
eq( amptp_parse_stage( '16 - film pilotażowy' ), array( 16, 'Film pilotażowy' ), 'numer z myślnikiem' );
eq( amptp_parse_stage( 'Wybór klona' ), array( 12, 'Wybór klona' ), 'sama nazwa' );
eq( amptp_parse_stage( 'akceptacja scenariuszy (uwagi)' ), array( 14, 'Akceptacja scenariuszy' ), 'nazwa z dopiskiem' );
eq( amptp_parse_stage( 'Wstrzymany' ), array( 0, 'Wstrzymany' ), 'nieznany etap' );
eq( amptp_parse_stage( '99. Coś' ), array( 0, '99. Coś' ), 'numer spoza zakresu' );
eq( amptp_parse_stage( '' ), array( 0, '' ), 'pusty etap' );

// Daty.
eq( amptp_parse_date( '2031-03-10', $tz )['ymd'], '2031-03-10', 'data ISO' );
eq( amptp_parse_date( '2031-03-10', $tz )['ts'], $at( '2031-03-10 23:59:59' ), 'sama data mija z końcem dnia' );
eq( amptp_parse_date( '2031-03-10 14:30', $tz )['ts'], $at( '2031-03-10 14:30:00' ), 'data z godziną' );
eq( amptp_parse_date( '10.03.2031', $tz )['ymd'], '2031-03-10', 'data z kropkami' );
eq( amptp_parse_date( '10.03.2031 9:05', $tz )['time'], '09:05', 'data z kropkami i godziną' );
eq( amptp_parse_date( '9/3/2031', $tz )['ymd'], '2031-03-09', 'data z ukośnikami (dzień/miesiąc)' );
eq( amptp_parse_date( 'jutro', $tz ), null, 'tekst zamiast daty' );
eq( amptp_parse_date( '2031-02-30', $tz ), null, 'nieistniejący dzień' );
eq( amptp_parse_date( '', $tz ), null, 'pusta data' );
eq( amptp_days_between( '2031-03-28', '2031-04-02' ), 5, 'dni przez zmianę czasu' );
eq( amptp_today( $at( '2031-03-10 00:30:00' ), $tz ), '2031-03-10', 'dziś w czasie polskim tuż po północy' );

// Na kogo czeka.
eq( amptp_who( 'Claude (klient: odpowiedź na powitanie)' ), 'Claude', 'pierwsza wymieniona osoba' );
eq( amptp_who( 'klient' ), 'klient', 'klient' );
eq( amptp_who( 'na Marka – przełącz konto' ), 'Marek', 'odmiana: Marka' );
eq( amptp_who( 'Michał' ), 'Michał', 'Michał z ł' );
eq( amptp_who( 'Michala' ), 'Michał', 'Michała bez znaków' );
eq( amptp_who( 'Grok, potem Claude' ), 'Grok', 'Grok przed Claude' );
eq( amptp_who( '' ), '', 'puste' );
eq( amptp_who( 'ktoś inny' ), 'inne', 'nieznana osoba' );

// Status względem planu.
$c = array( 'stage_no' => 13, 'stage_since' => '2031-03-10', 'waiting' => 'Claude', 'next_step' => '', 'due' => '' );
$e = amptp_evaluate( $c, $lim, $tbd, $at( '2031-03-10 09:00' ), $tz );
eq( $e['status'], 'ok', 'dzień 0 z 2: w terminie' );
eq( $e['days'], 0, 'dni w etapie' );
eq( $e['due_ymd'], '2031-03-12', 'termin z limitu' );
eq( $e['due_source'], 'limit', 'źródło terminu: limit' );
ok( $e['next_auto'] && false !== strpos( $e['next_step'], 'Scenariusze sprawdzone' ), 'domyślny następny krok z opisu etapu' );
eq( amptp_evaluate( $c, $lim, $tbd, $at( '2031-03-12 09:00' ), $tz )['status'], 'risk', 'ostatni dzień limitu: zagrożone' );
$e = amptp_evaluate( $c, $lim, $tbd, $at( '2031-03-14 09:00' ), $tz );
eq( $e['status'], 'late', 'po limicie: po terminie' );
eq( $e['late_days'], 2, 'liczba dni po terminie' );
eq( $e['limit_tbd'], false, 'etap 13 ma limit z PROCES.md' );
$c2 = array( 'stage_no' => 11, 'stage_since' => '2031-03-10', 'waiting' => '', 'next_step' => 'Zatwierdź próbki', 'due' => '2031-03-10 15:00' );
$e  = amptp_evaluate( $c2, $lim, $tbd, $at( '2031-03-10 14:00' ), $tz );
eq( $e['status'], 'risk', 'termin dziś, jeszcze nie minął' );
eq( $e['who'], 'Marek', 'puste „na kogo czeka” → właściciel etapu' );
eq( $e['limit_tbd'], true, 'etap 11: limit do ustalenia' );
eq( $e['due_source'], 'termin', 'źródło terminu: kolumna' );
eq( amptp_evaluate( $c2, $lim, $tbd, $at( '2031-03-10 15:01' ), $tz )['status'], 'late', 'termin z godziną minął' );
$c3 = array( 'stage_no' => 5, 'stage_since' => '', 'waiting' => 'klient', 'next_step' => '', 'due' => '' );
$e  = amptp_evaluate( $c3, $lim, $tbd, $at( '2031-03-10 09:00' ), $tz );
eq( $e['status'], 'none', 'bez daty etapu: brak terminu' );
eq( $e['days'], null, 'bez daty etapu: brak liczby dni' );
$c4 = array( 'stage_no' => 13, 'stage_since' => '2031-03-10', 'waiting' => 'Claude', 'next_step' => '', 'due' => 'w przyszłym tygodniu' );
$e  = amptp_evaluate( $c4, $lim, $tbd, $at( '2031-03-10 09:00' ), $tz );
ok( $e['due_invalid'] && 'limit' === $e['due_source'], 'nieczytelny termin: zgłoszony, liczy się limit' );
$nolimit      = $lim;
$nolimit[13]  = 0;
eq( amptp_evaluate( $c, $nolimit, $tbd, $at( '2031-03-20 09:00' ), $tz )['status'], 'none', 'limit 0 = bez limitu' );
eq( amptp_evaluate( array( 'stage_no' => 0, 'stage_label' => 'Wstrzymany', 'stage_since' => '2031-03-01' ), $lim, $tbd, $at( '2031-03-20 09:00' ), $tz )['stage_name'], 'Wstrzymany', 'nieznany etap zachowuje nazwę' );

// Zadania.
$now  = $at( '2031-03-14 08:00' );
$rows = array();
$mk   = function ( $id, $name, $c ) use ( $lim, $tbd, $now, $tz ) {
	return array( 'id' => $id, 'name' => $name, 'eval' => amptp_evaluate( $c, $lim, $tbd, $now, $tz ) );
};
$rows[] = $mk( 1, 'Jan Testowy', array( 'stage_no' => 11, 'stage_since' => '2031-03-13', 'waiting' => 'Marek', 'next_step' => 'Zatwierdź próbki', 'due' => '2031-03-14' ) );
$rows[] = $mk( 2, 'Anna Przykładowa', array( 'stage_no' => 13, 'stage_since' => '2031-03-10', 'waiting' => 'Claude', 'next_step' => '', 'due' => '' ) );
$rows[] = $mk( 3, 'Piotr Zmyślony', array( 'stage_no' => 5, 'stage_since' => '2031-03-05', 'waiting' => 'klient', 'next_step' => 'Nagranie od klienta', 'due' => '' ) );
$rows[] = $mk( 4, 'Ewa Fikcyjna', array( 'stage_no' => 9, 'stage_since' => '2031-03-12', 'waiting' => 'klient', 'next_step' => '', 'due' => '' ) );
$rows[] = $mk( 5, 'Olga Wymyślona', array( 'stage_no' => 17, 'stage_since' => '', 'waiting' => 'Claude', 'next_step' => 'Render paczki', 'due' => '' ) );
$rows[] = $mk( 6, 'Adam Nierzeczywisty', array( 'stage_no' => 16, 'stage_since' => '2031-03-14', 'waiting' => 'Claude', 'next_step' => 'Film pilotażowy', 'due' => '' ) );
$rows[] = $mk( 7, 'Iga Udawana', array( 'stage_no' => 18, 'stage_since' => '2031-03-14', 'waiting' => 'Marek', 'next_step' => 'Obejrzyj filmy', 'due' => '2031-03-20 10:00' ) );
$rows[] = $mk( 8, 'Leon Pozorny', array( 'stage_no' => 12, 'stage_since' => '', 'waiting' => 'klient', 'next_step' => '', 'due' => '' ) );
$tasks  = amptp_tasks( $rows, $now, $tz );
$main   = amptp_group_tasks( $tasks, array( 'late', 'today' ) );
eq( array_keys( $main ), array( 'Marek', 'Michał', 'Claude', 'klient' ), 'kolejność grup' );
eq( $main['Marek'][0]['bucket'], 'today', 'zadanie Marka na dziś' );
eq( $main['Claude'][0]['bucket'], 'late', 'zaległe zadanie Claude jako pierwsze' );
eq( $main['Claude'][0]['late_days'], 2, 'zaległe o 2 dni' );
ok( false !== strpos( $main['Claude'][1]['what'], 'Przypomnienie do klienta (2 dni' ), 'przypomnienie po 2 dniach milczenia klienta' );
ok( false !== strpos( $main['Michał'][0]['what'], 'Zadzwoń do klienta (9 dni' ), 'telefon Michała po 7 dniach milczenia' );
eq( $main['Michał'][0]['late_days'], 2, 'telefon Michała zaległy o 2 dni' );
eq( $main['klient'][0]['client'], 'Piotr Zmyślony', 'klient po limicie w grupie „czekamy na klienta”' );
eq( array_map( function ( $t ) { return $t['client']; }, $main['Claude'] ), array( 'Anna Przykładowa', 'Ewa Fikcyjna', 'Adam Nierzeczywisty', 'Olga Wymyślona' ), 'czeka na nas bez wpisanego terminu: do zrobienia dziś' );
eq( amptp_task_due_label( $main['Claude'][2] ), 'najpóźniej 16.03.2031', 'opis: limit etapu jako „najpóźniej”' );
eq( amptp_task_due_label( $main['Claude'][3] ), 'bez terminu', 'opis: brak jakiejkolwiek daty' );
$nodate = amptp_group_tasks( $tasks, array( 'nodate' ) );
eq( $nodate['klient'][0]['client'], 'Leon Pozorny', 'klient bez daty etapu: osobna lista, nie ginie' );
$later = amptp_group_tasks( $tasks, array( 'later' ) );
eq( $later['klient'][0]['client'], 'Ewa Fikcyjna', 'klient w terminie: później' );
eq( $later['Marek'][0]['client'], 'Iga Udawana', 'termin wpisany na przyszłość: później' );

// Wiadomość poranna.
$txt = amptp_digest_text( $tasks, $now, $tz, 'https://example.com/panel' );
ok( 0 === strpos( $txt, '📋 Dziś do zrobienia – 14.03.2031' ), 'nagłówek z datą' );
ok( false !== strpos( $txt, "MAREK\n• Jan Testowy – Zatwierdź próbki [11. Kontrola próbek; dziś]" ), 'pozycja Marka' );
ok( false !== strpos( $txt, '⚠️ Anna Przykładowa' ) && false !== strpos( $txt, 'zaległe 2 dni' ), 'zaległość oznaczona' );
ok( false !== strpos( $txt, 'CZEKAMY NA KLIENTA' ), 'grupa klienta' );
ok( false !== strpos( $txt, 'Bez terminu: 1' ), 'licznik zadań bez terminu' );
ok( false !== strpos( $txt, 'Panel: https://example.com/panel' ), 'link do panelu' );
ok( false !== strpos( amptp_digest_text( array(), $now, $tz ), 'Nic na dziś' ), 'pusta lista' );
$many = array();
for ( $i = 0; $i < 200; $i++ ) {
	$many[] = array( 'client_id' => $i, 'client' => 'Klient Testowy ' . $i, 'who' => 'Marek', 'what' => str_repeat( 'ż', 30 ), 'stage' => '11. Kontrola próbek', 'due_ymd' => '2031-03-14', 'due_time' => '', 'bucket' => 'today', 'late_days' => 0 );
}
$long = amptp_digest_text( $many, $now, $tz );
ok( strlen( $long ) < 4000 && false !== strpos( $long, 'reszta w panelu' ) && mb_check_encoding( $long, 'UTF-8' ), 'długa wiadomość przycięta bez psucia znaków' );

// Tabele z arkusza.
$values = array(
	array( 'Data zakupu', 'Imię', 'Nazwisko', 'Telefon', 'Filmy / mies.', 'Etap', 'Etap od', 'Na kogo czeka', '', 'Następny krok' ),
	array( '2031-03-01', 'Jan', 'Testowy', '+1 (555) 010-0001', '4', '13. Scenariusze', '2031-03-10', 'Claude' ),
	array(),
	array( '', '', '', '' ),
	array( '2031-03-02', 'Anna', 'Przykładowa', '', '', '5', '', 'klient', 'x', 'Czekamy na nagranie' ),
);
$rows = amptp_table_rows( $values );
eq( count( $rows ), 2, 'puste wiersze pominięte' );
eq( $rows[0]['cells']['filmymies'], '4', 'klucz z nagłówka „Filmy / mies.”' );
eq( $rows[0]['cells']['nastepnykrok'], '', 'krótszy wiersz: brakujące komórki puste' );
eq( $rows[1]['row'], 5, 'numer wiersza w arkuszu' );
eq( $rows[1]['cells']['nastepnykrok'], 'Czekamy na nagranie', 'kolumna za pustym nagłówkiem' );
eq( amptp_client_key( $rows[0]['cells'] ), 'tel:5550100001', 'klucz klienta z telefonu' );
eq( amptp_client_key( $rows[1]['cells'] ), 'name:annaprzykladowa', 'klucz klienta z nazwiska, gdy brak telefonu' );
$t = amptp_payload_tables( array( 'valueRanges' => array( array( 'range' => 'Klienci!A1:Z1000', 'values' => $values ), array( 'range' => "'Filmy'!A1:Z1000" ) ) ) );
ok( isset( $t['klienci'] ) && isset( $t['filmy'] ) && array() === $t['filmy'], 'odpowiedź batchGet: obie zakładki, pusta bez „values”' );
$t = amptp_payload_tables( array( 'Klienci' => $values, 'ok' => true ) );
ok( isset( $t['klienci'] ) && ! isset( $t['ok'] ), 'prosta postać ładunku' );
eq( amptp_payload_tables( 'tekst' ), array(), 'ładunek nie-tablica' );
eq( amptp_urls( 'brak brief.md; transkrypcja: https://example.com/a/b?x=1, i https://example.org/c.' ), array( 'https://example.com/a/b?x=1', 'https://example.org/c' ), 'adresy z komórki' );

echo "logika: $pass z " . ( $pass + $fail ) . " asercji\n";
exit( $fail ? 1 : 0 );
