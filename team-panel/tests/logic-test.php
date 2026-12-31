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
// Starsze testy liczą na limitach z wersji 0.1–0.3; domyślne z 0.4 sprawdzamy osobno niżej.
$lim = array( 1 => 1, 2 => 1, 3 => 1, 4 => 2, 5 => 7, 6 => 1, 7 => 1, 8 => 1, 9 => 7, 10 => 1, 11 => 1, 12 => 7, 13 => 2, 14 => 7, 15 => 3, 16 => 2, 17 => 2, 18 => 1, 19 => 7, 20 => 2, 21 => 7 );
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


// ---------- 0.2: filmy, miesiące, fazy, rozliczenie tygodniowe, wyniki ----------
eq( amptp_bought( '8' ), 8, 'kupione: liczba' );
eq( amptp_bought( ' 4 filmy' ), 4, 'kupione: liczba z opisem' );
eq( amptp_bought( 'do potwierdzenia' ), null, 'kupione: tekst to brak danych, nie zero' );
eq( amptp_bought( '' ), null, 'kupione: puste to brak danych' );
eq( amptp_int( '3 400' ), 3400, 'liczba ze spacją' );
eq( amptp_int( '' ), null, 'pusta liczba to brak danych' );

$film = function ( $month, $num, $script, $status, $sent = '', $acc = '', $pub = '', $extra = array() ) {
	return array( 'month' => $month, 'num' => $num, 'title' => 'T' . $num, 'script_status' => $script, 'film_status' => $status, 'sent_on' => $sent, 'accepted_on' => $acc, 'published_on' => $pub, 'link' => '', 'extra' => $extra );
};
$fl = amptp_film_flags( $film( '1', '1', 'wysłany', '' ) );
eq( array( $fl['script_ok'], $fl['script_sent'], $fl['sent'] ), array( false, true, false ), 'scenariusz wysłany, niezaakceptowany' );
$fl = amptp_film_flags( $film( '1', '1', '', 'Wysłany do akceptacji', '2031-05-01' ) );
eq( array( $fl['script_ok'], $fl['sent'], $fl['accepted'], $fl['at_client'] ), array( true, true, false, true ), 'film u klienta; scenariusz liczony jako zaakceptowany' );
$fl = amptp_film_flags( $film( '1', '1', '', 'poprawki', '2031-05-01' ) );
eq( $fl['at_client'], false, 'poprawki: nie czeka na klienta' );
$fl = amptp_film_flags( $film( '1', '1', 'zaakceptowany', 'kontrola Marka' ) );
eq( array( $fl['at_marek'], $fl['sent'] ), array( true, false ), 'kontrola Marka' );
$fl = amptp_film_flags( $film( '1', '1', '', 'Opublikowany' ) );
eq( array( $fl['sent'], $fl['accepted'], $fl['published'] ), array( true, true, true ), 'opublikowany ze statusu, bez dat' );
$fl = amptp_film_flags( $film( '1', '1', '', '', '', '2031-05-02' ) );
eq( array( $fl['accepted'], $fl['published'] ), array( true, false ), 'zaakceptowany z daty' );

// Kasia: 8 filmów / mies., zakup 1.03.2031, dziś 20.05.2031.
$kasia = array();
for ( $i = 1; $i <= 8; $i++ ) {
	$kasia[] = $film( '1', (string) $i, 'zaakceptowany', $i <= 6 ? 'opublikowany' : 'zaakceptowany', '2031-03-18', '2031-03-20', $i <= 6 ? '2031-03-' . ( 20 + $i ) : '' );
}
$kasia[] = $film( '2', '1', 'zaakceptowany', 'wysłany', '2031-05-18' );
$kasia[] = $film( '2', '2', 'zaakceptowany', 'w produkcji' );
$kasia[] = $film( '2', '3', 'zaakceptowany', '' );
$ms = amptp_month_stats( $kasia );
eq( $ms['1'], array( 'films' => 8, 'scripts_ok' => 8, 'sent' => 8, 'accepted' => 8, 'published' => 6 ), 'miesiąc 1: liczniki' );
eq( $ms['2'], array( 'films' => 3, 'scripts_ok' => 3, 'sent' => 1, 'accepted' => 0, 'published' => 0 ), 'miesiąc 2: liczniki' );
eq( amptp_month_gaps( $ms['1'], 8 ), array( 'zaakceptowane do publikacji: 2' ), 'miesiąc 1: co zalega' );
eq( amptp_month_gaps( $ms['2'], 8 ), array( 'scenariusze do akceptacji: 5', 'filmy do wysłania: 7', 'czekają na akceptację klienta: 1' ), 'miesiąc 2: co zalega' );
eq( amptp_month_gaps( $ms['2'], null ), array( 'brak liczby kupionych filmów w karcie (Michał)' ), 'brak kupionych: brak danych' );
eq( amptp_month_gaps( array( 'films' => 4, 'scripts_ok' => 4, 'sent' => 4, 'accepted' => 4, 'published' => 4 ), 4 ), array(), 'komplet: nic nie zalega' );

eq( amptp_billing_month( '2031-03-01', '2031-03-01' ), 1, 'miesiąc rozliczeniowy: dzień zakupu' );
eq( amptp_billing_month( '2031-03-01', '2031-03-31' ), 1, 'miesiąc rozliczeniowy: ostatni dzień pierwszego' );
eq( amptp_billing_month( '2031-03-01', '2031-04-01' ), 2, 'miesiąc rozliczeniowy: pierwszy dzień drugiego' );
eq( amptp_billing_month( '2031-03-01', '2031-05-20' ), 3, 'miesiąc rozliczeniowy: trzeci' );
eq( amptp_billing_month( '', '2031-05-20' ), null, 'miesiąc rozliczeniowy: brak daty zakupu' );
eq( amptp_billing_range( '2031-03-01', 3 ), array( '2031-05-01', '2031-05-31' ), 'zakres miesiąca rozliczeniowego' );
eq( amptp_month_state( '1', 3, '2031-05-20' ), 'past', 'miesiąc 1 przy trzecim: zakończony' );
eq( amptp_month_state( '3', 3, '2031-05-20' ), 'current', 'miesiąc 3: trwa' );
eq( amptp_month_state( '2031-06', 3, '2031-05-20' ), 'future', 'miesiąc kalendarzowy w przyszłości' );
eq( amptp_month_state( 'wiosna', 3, '2031-05-20' ), 'unknown', 'miesiąc w nieznanym zapisie' );

eq( amptp_phase( 11, 8, 0, 1 ), array( 1, 'Wdrożenie' ), 'faza 1: etapy 1–16' );
eq( amptp_phase( 17, 8, 6, 3 ), array( 2, 'Pierwsza paczka' ), 'faza 2: opublikowane mniej niż kupione' );
eq( amptp_phase( 21, 8, 8, 2 ), array( 3, 'Obsługa miesięczna' ), 'faza 3: pierwsza paczka dostarczona' );
eq( amptp_phase( 18, null, 3, 1 ), array( 2, 'Pierwsza paczka' ), 'faza bez liczby kupionych: pierwszy miesiąc' );
eq( amptp_phase( 18, null, 3, 4 ), array( 3, 'Obsługa miesięczna' ), 'faza bez liczby kupionych: kolejne miesiące' );

$w = amptp_weekly( '2031-03-01', 8, $kasia, '2031-05-20', $tz );
eq( array( $w['ready'], $w['quota'], $w['required'], $w['published'], $w['arrears'], $w['buffer'], $w['buffer_weeks'] ), array( true, 2, 18, 6, 12, 2, 1.0 ), 'tygodnie: obowiązek 2/tydz., zaległe 12, zapas 1 tydz.' );
eq( $w['cause'], 'na nas: zaakceptowane filmy czekają na publikację', 'przyczyna zaległości: publikacja po naszej stronie' );
eq( count( $w['weeks'] ), 8, 'pokazujemy ostatnie 8 tygodni' );
$last = end( $w['weeks'] );
eq( array( $last['n'], $last['from'], $last['to'], $last['current'] ), array( 12, '2031-05-17', '2031-05-23', true ), 'bieżący tydzień od daty zakupu' );
$wt = amptp_weekly_tasks( array( 'id' => 7, 'name' => 'Kasia Bajkowa' ), $w, '2031-05-20' );
eq( count( $wt ), 1, 'zapas równy tygodniowi: tylko zadanie o zaległych publikacjach' );
eq( array( $wt[0]['who'], $wt[0]['bucket'], amptp_task_due_label( $wt[0] ) ), array( 'Claude', 'late', 'zaległe' ), 'zadanie o zaległych publikacjach' );
ok( false !== strpos( $wt[0]['what'], 'Zaległe publikacje: 12' ), 'treść zadania o zaległych publikacjach' );

// Zosia: 4 / mies., zakup 6.05.2031; 2 opublikowane, 2 czekają u klienta.
$zosia = array(
	$film( '1', '1', 'zaakceptowany', 'opublikowany', '2031-05-09', '2031-05-10', '2031-05-12', array( 'wyswietlenia48h' => '1200', 'wyswietlenia7dni' => '3 400', 'zasieg' => '5000', 'zapytania' => '2' ) ),
	$film( '1', '2', 'zaakceptowany', 'opublikowany', '2031-05-09', '2031-05-10', '2031-05-19' ),
	$film( '1', '3', 'zaakceptowany', 'wysłany', '2031-05-18' ),
	$film( '1', '4', 'zaakceptowany', 'wysłany', '2031-05-18' ),
);
$w = amptp_weekly( '2031-05-06', 4, $zosia, '2031-05-20', $tz );
eq( array( $w['ready'], $w['required'], $w['published'], $w['arrears'], $w['buffer_weeks'], $w['at_client'] ), array( true, 2, 2, 0, 0.0, 2 ), 'Zosia: bez zaległości, zapas 0' );
eq( $w['cause'], 'czeka na klienta: materiały do akceptacji', 'niski zapas: przyczyna po stronie klienta' );
$wt = amptp_weekly_tasks( array( 'id' => 8, 'name' => 'Zosia Legendarna' ), $w, '2031-05-20' );
eq( array( count( $wt ), $wt[0]['who'], $wt[0]['bucket'], $wt[0]['what'] ), array( 1, 'Claude', 'today', 'Przypomnienie klientowi: materiały czekają na akceptację – zapas 0 tyg.' ), 'zapas poniżej tygodnia: przypomnienie klientowi' );

$zosia_m = $zosia;
$zosia_m[2] = $film( '1', '3', 'zaakceptowany', 'kontrola Marka' );
$zosia_m[3] = $film( '1', '4', 'zaakceptowany', 'kontrola Marka' );
$w  = amptp_weekly( '2031-05-06', 4, $zosia_m, '2031-05-20', $tz );
$wt = amptp_weekly_tasks( array( 'id' => 8, 'name' => 'Zosia Legendarna' ), $w, '2031-05-20' );
eq( array( $wt[0]['who'], $w['cause'] ), array( 'Marek', 'czeka na Marka: kontrola filmów' ), 'paczka stoi na kontroli: zadanie dla Marka' );
$w  = amptp_weekly( '2031-05-06', 4, array_slice( $zosia, 0, 2 ), '2031-05-20', $tz );
$wt = amptp_weekly_tasks( array( 'id' => 8, 'name' => 'Zosia Legendarna' ), $w, '2031-05-20' );
eq( $wt[0]['what'], 'Nowa paczka do akceptacji – zapas 0 tyg.', 'nic w drodze: nowa paczka' );

$w = amptp_weekly( '2031-05-06', null, $zosia, '2031-05-20', $tz );
ok( ! $w['ready'] && false !== strpos( $w['why'], 'Brak liczby kupionych' ), 'tygodnie: brak liczby kupionych to brak danych' );
eq( amptp_weekly_tasks( array( 'id' => 8, 'name' => 'x' ), $w, '2031-05-20' ), array(), 'brak danych: żadnych zadań z rozliczenia' );
$w = amptp_weekly( '2031-05-06', 4, array( $film( '1', '1', 'zaakceptowany', 'wysłany', '2031-05-18' ) ), '2031-05-20', $tz );
ok( ! $w['ready'] && false !== strpos( $w['why'], 'nie zaakceptował' ), 'tygodnie: przed pierwszą akceptacją obowiązek nie biegnie' );
$w = amptp_weekly( '', 4, $zosia, '2031-05-20', $tz );
ok( ! $w['ready'] && false !== strpos( $w['why'], 'Brak daty zakupu' ), 'tygodnie: brak daty zakupu' );

$res = amptp_results( $zosia );
eq( array( $res['published'], $res['reach'], $res['views7'], $res['inquiries'], $res['filled'] ), array( 2, 5000, 3400, 2, 1 ), 'wyniki: sumy i liczba filmów z danymi' );
eq( array( $res['films'][0]['views48'], $res['films'][1]['reach'] ), array( 1200, null ), 'wyniki: puste zostaje puste' );
$res = amptp_results( array_slice( $zosia, 2 ) );
eq( array( $res['published'], $res['reach'] ), array( 0, null ), 'wyniki: brak publikacji' );
eq( array( amptp_num( null ), amptp_num( 12345 ) ), array( '–', '12 345' ), 'zapis liczb' );

$svc = amptp_service( array( 'stage_no' => 20, 'purchase' => '2031-03-01', 'bought' => '8' ), $kasia, $lim, $at( '2031-05-20 12:00' ), $tz );
eq( array( $svc['phase_no'], $svc['phase_detail'], $svc['billing_month'], $svc['billing_range'] ), array( 2, 'zaakceptowane 8 z 8, opublikowane 6 z 8', 3, array( '2031-05-01', '2031-05-31' ) ), 'obsługa: faza 2 i miesiąc rozliczeniowy' );
eq( array( $svc['months']['1']['overdue'], $svc['months']['2']['overdue'], $svc['months']['2']['state'] ), array( true, true, 'past' ), 'obsługa: zakończone miesiące z brakami są po terminie' );
$svc = amptp_service( array( 'stage_no' => 3, 'purchase' => '15.05.2031', 'bought' => '4' ), array(), $lim, $at( '2031-05-20 12:00' ), $tz );
$plan = 0;
for ( $i = 1; $i <= 16; $i++ ) {
	$plan += $lim[ $i ];
}
eq( array( $svc['phase_no'], $svc['phase_detail'], $svc['phase_late'] ), array( 1, 'dzień 5 od zakupu, plan ' . $plan . ' dni', false ), 'obsługa: faza 1 liczy dni od zakupu' );
$svc = amptp_service( array( 'stage_no' => 3, 'purchase' => '2031-01-01', 'bought' => '4' ), array(), $lim, $at( '2031-05-20 12:00' ), $tz );
eq( $svc['phase_late'], true, 'obsługa: wdrożenie dłuższe niż plan' );
$svc = amptp_service( array( 'stage_no' => 18, 'purchase' => '2031-04-22', 'bought' => 'do potwierdzenia' ), array(), $lim, $at( '2031-05-20 12:00' ), $tz );
eq( array( $svc['bought'], $svc['bought_raw'], $svc['phase_no'] ), array( null, 'do potwierdzenia', 2 ), 'obsługa: brak liczby kupionych' );


// ---------- 0.3: HeyGen, odbiorcy, ponawianie ----------
ok( amptp_is_heygen_switch( 'Przełącz HeyGen na Konto B dla Jan Testowy' ), 'rozpoznanie zadania HeyGen' );
ok( ! amptp_is_heygen_switch( 'Render w HeyGen' ) && ! amptp_is_heygen_switch( 'Przełącz widok' ), 'inne kroki to nie przełączenie HeyGen' );
$hrow = function ( $id, $name, $acc, $due ) use ( $lim, $tbd, $at, $tz ) {
	return array(
		'id'     => $id,
		'name'   => $name,
		'heygen' => $acc,
		'eval'   => amptp_evaluate( array( 'stage_no' => 17, 'stage_label' => '17', 'stage_since' => '2031-05-19', 'waiting' => 'Marek', 'next_step' => "przełącz HeyGen na $acc dla $name", 'due' => $due ), $lim, $tbd, $at( '2031-05-21 09:00' ), $tz ),
	);
};
$ht = amptp_merge_heygen( amptp_tasks( array( $hrow( 1, 'Jan Testowy', 'Konto B', '' ), $hrow( 2, 'Anna Przykładowa', 'Konto B', '2031-05-20' ), $hrow( 3, 'Ewa Fikcyjna', 'Konto A', '' ) ), $at( '2031-05-21 09:00' ), $tz ) );
eq( count( $ht ), 2, 'HeyGen: zadania połączone po koncie' );
eq( array( $ht[0]['client'], $ht[0]['what'], $ht[0]['bucket'], $ht[0]['late_days'], $ht[0]['who'] ), array( 'Jan Testowy, Anna Przykładowa', '🔁 Przełącz HeyGen na Konto B', 'late', 1, 'Marek' ), 'HeyGen: klienci razem, najpilniejszy termin' );
eq( $ht[1]['client'], 'Ewa Fikcyjna', 'HeyGen: inne konto osobno' );
eq( amptp_recipients( 'new' ), array( 'marek', 'michal' ), 'nowy klient: obaj' );
eq( array( amptp_recipients( 'digest' ), amptp_recipients( 'wait' ), amptp_recipients( 'late' ) ), array( array( 'marek' ), array( 'marek' ), array( 'marek' ) ), 'po zakupie wszystko do Marka' );
eq( array( amptp_may_retry( 0, 0, 1000 ), amptp_may_retry( 1, 1000, 1500 ), amptp_may_retry( 1, 1000, 1600 ), amptp_may_retry( 5, 1000, 99999 ) ), array( true, false, true, false ), 'ponawianie: co 10 minut, najwyżej 5 prób' );


// ---------- 0.4: limity domyślne, kroki, sygnał kolorem, cele, wyniki dzienne ----------
$d4 = amptp_default_limits();
eq( array( $d4[1], $d4[13], $d4[14], $d4[19], $d4[21] ), array( 2, 2, 3, 2, 0 ), 'limity domyślne: 2 dni, akceptacja scenariuszy 3, wyniki bez limitu' );
$none = true;
foreach ( amptp_stages() as $st ) {
	$none = $none && ! $st['tbd'];
}
ok( $none, 'żaden limit nie jest już „do ustalenia”' );
eq( array( amptp_stage_group( 1 ), amptp_stage_group( 8 ), amptp_stage_group( 9 ), amptp_stage_group( 11 ), amptp_stage_group( 12 ), amptp_stage_group( 14 ), amptp_stage_group( 17 ), amptp_stage_group( 19 ), amptp_stage_group( 20 ), amptp_stage_group( 21 ), amptp_stage_group( 0 ) ), array( array( 1, 'Przywitanie' ), array( 2, 'Nagranie i zdjęcia' ), array( 3, 'Zgoda' ), array( 4, 'Wersje klona' ), array( 5, 'Wybór klona' ), array( 6, 'Scenariusze do akceptacji' ), array( 7, 'Produkcja filmów' ), array( 8, 'Akceptacja filmów' ), array( 9, 'Publikacja' ), array( 10, 'Wyniki' ), array( 0, '' ) ), 'dziesięć kroków obejmuje 21 etapów' );
eq( array( amptp_doer_label( 'Claude' ), amptp_doer_label( 'Grok' ), amptp_doer_label( 'Marek' ), amptp_doer_label( 'klient' ), amptp_doer_label( '' ) ), array( 'automat', 'automat', 'Marek', 'klient', 'nieprzypisane' ), 'kto robi krok' );

$ev = function ( $stage, $since, $waiting, $next = '', $due = '' ) use ( $d4, $at, $tz ) {
	return amptp_evaluate( array( 'stage_no' => $stage, 'stage_label' => (string) $stage, 'stage_since' => $since, 'waiting' => $waiting, 'next_step' => $next, 'due' => $due ), $d4, array(), $at( '2031-06-10 12:00' ), $tz );
};
$nom = array( 'status' => '', 'reason' => '', 'since' => '' );
$sg  = amptp_signal( $ev( 13, '2031-06-09', 'Claude' ), $nom, array() );
eq( array( $sg['color'], $sg['source'] ), array( 'orange', 'auto' ), 'sygnał: automat pracuje w limicie – pomarańczowy' );
ok( false !== strpos( $sg['reason'], 'automat' ), 'sygnał pomarańczowy mówi, kto pracuje' );
$sg = amptp_signal( $ev( 14, '2031-06-07', 'klient' ), $nom, array() );
eq( $sg['color'], 'orange', 'sygnał: scenariusze u klienta, dzień 3 z 3 – jeszcze w limicie' );
$sg = amptp_signal( $ev( 14, '2031-06-06', 'klient' ), $nom, array() );
eq( array( $sg['color'], $sg['source'], $sg['since'] ), array( 'red', 'late', '2031-06-10' ), 'sygnał: scenariusze u klienta 4 dni – czerwony od dnia przekroczenia' );
ok( false !== strpos( $sg['reason'], 'trwa 4 dni, limit 3 dni' ), 'sygnał: powód opóźnienia z liczbami' );
$sg = amptp_signal( $ev( 13, '2031-06-07', 'Claude' ), $nom, array() );
eq( $sg['color'], 'red', 'sygnał: etap 13 trwa 3 dni przy limicie 2 – czerwony' );
$sg = amptp_signal( $ev( 11, '2031-06-09', 'Marek', 'Zatwierdź próbki' ), $nom, array( 'who_since' => '2031-06-10' ) );
eq( array( $sg['color'], $sg['source'], $sg['reason'], $sg['since'] ), array( 'red', 'human', 'Czeka na Marka: Zatwierdź próbki', '2031-06-10' ), 'sygnał: czeka na człowieka – czerwony, co i od kiedy' );
$sg = amptp_signal( $ev( 3, '2031-06-10', 'Michał' ), $nom, array() );
eq( array( $sg['color'], $sg['since'] ), array( 'red', '2031-06-10' ), 'sygnał: czeka na Michała, „od” z daty etapu gdy brak innej' );
$sg = amptp_signal( $ev( 13, '2031-06-09', 'Claude' ), array( 'status' => 'red', 'reason' => 'Klient prosi o telefon', 'since' => '2031-06-08' ), array() );
eq( array( $sg['color'], $sg['source'], $sg['reason'], $sg['since'] ), array( 'red', 'api', 'Klient prosi o telefon', '2031-06-08' ), 'sygnał z API: czerwony z powodem i datą' );
$sg = amptp_signal( $ev( 11, '2031-06-09', 'Marek' ), array( 'status' => 'green', 'reason' => 'Załatwione', 'since' => '2031-06-10' ), array() );
eq( $sg['color'], 'green', 'sygnał z API wygrywa z „czeka na człowieka”' );
$sg = amptp_signal( $ev( 13, '2031-06-01', 'Claude' ), array( 'status' => 'green', 'reason' => '', 'since' => '' ), array() );
eq( array( $sg['color'], $sg['source'] ), array( 'red', 'late' ), 'przekroczony limit wygrywa ze statusem z API' );
$sg = amptp_signal( $ev( 21, '2031-05-01', 'Claude' ), $nom, array() );
eq( $sg['color'], 'green', 'sygnał: etap wyników bez zaległości – zielony' );
$sg = amptp_signal( $ev( 21, '2031-05-01', 'Claude' ), $nom, array( 'arrears' => 3, 'arrears_cause' => 'na nas: brak nowej paczki' ) );
eq( array( $sg['color'], $sg['reason'] ), array( 'red', 'Zaległe publikacje: 3 (na nas: brak nowej paczki)' ), 'sygnał: zaległe publikacje – czerwony' );
$sg = amptp_signal( $ev( 13, '2031-06-09', 'Claude', 'Wyślij scenariusze', '2031-06-09' ), $nom, array() );
eq( array( $sg['color'], $sg['reason'], $sg['since'] ), array( 'red', 'Termin minął: Wyślij scenariusze', '2031-06-09' ), 'sygnał: minął wpisany termin' );

eq( array( amptp_number( '12' ), amptp_number( '2,5' ), amptp_number( '1 200' ), amptp_number( 7 ), amptp_number( '' ), amptp_number( 'osiem' ) ), array( 12.0, 2.5, 1200.0, 7.0, null, null ), 'liczby z formularza i API' );
eq( amptp_clean_goal( array( 'name' => '  Filmy   w miesiącu ', 'target' => '8', 'done' => '3', 'due' => '30.06.2031' ), $tz ), array( 'name' => 'Filmy w miesiącu', 'target' => 8.0, 'done' => 3.0, 'due' => '2031-06-30' ), 'cel: czyszczenie pól' );
eq( amptp_clean_goal( array( 'name' => '', 'target' => 8 ), $tz ), null, 'cel bez nazwy odrzucony' );
eq( amptp_clean_goal( array( 'name' => 'X', 'target' => -5, 'done' => 'abc', 'due' => 'kiedyś' ), $tz ), array( 'name' => 'X', 'target' => 0.0, 'done' => 0.0, 'due' => '' ), 'cel: złe wartości nie przechodzą' );
eq( amptp_goal_progress( array( 'target' => 8, 'done' => 3, 'due' => '2031-06-30' ), '2031-06-10' ), array( 'pct' => 37, 'state' => 'open' ), 'postęp celu w toku' );
eq( amptp_goal_progress( array( 'target' => 8, 'done' => 9, 'due' => '2031-06-01' ), '2031-06-10' ), array( 'pct' => 100, 'state' => 'done' ), 'cel wykonany z nadwyżką: 100%' );
eq( amptp_goal_progress( array( 'target' => 8, 'done' => 7, 'due' => '2031-06-09' ), '2031-06-10' ), array( 'pct' => 87, 'state' => 'late' ), 'cel po terminie' );
eq( amptp_goal_progress( array( 'target' => 8, 'done' => 7, 'due' => '2031-06-10' ), '2031-06-10' ), array( 'pct' => 87, 'state' => 'open' ), 'termin dziś to jeszcze nie po terminie' );
eq( amptp_goal_progress( array( 'target' => 0, 'done' => 7, 'due' => '' ), '2031-06-10' ), array( 'pct' => 0, 'state' => 'none' ), 'cel bez wartości docelowej' );

eq( amptp_clean_metric( array( 'day' => '2031-06-09', 'channel' => 'Instagram', 'views' => '1 200', 'likes' => 10, 'posts' => 1 ) ), array( 'day' => '2031-06-09', 'channel' => 'instagram', 'views' => 1200, 'likes' => 10, 'comments' => null, 'shares' => null, 'saves' => null, 'posts' => 1 ), 'wynik dzienny: pola pominięte zostają puste' );
eq( amptp_clean_metric( array( 'day' => '2031-02-30', 'views' => 5 ) ), null, 'wynik dzienny: nieistniejąca data odrzucona' );
eq( amptp_clean_metric( array( 'day' => '9.06.2031', 'views' => 5 ) ), null, 'wynik dzienny: data w złym zapisie odrzucona' );
$cm = amptp_clean_metric( array( 'day' => '2031-06-09', 'views' => -4 ) );
eq( array( $cm['channel'], $cm['views'] ), array( 'wszystkie', 0 ), 'wynik dzienny: brak kanału i liczba ujemna' );
eq( array( amptp_change_pct( 150, 100 ), amptp_change_pct( 50, 100 ), amptp_change_pct( 10, 0 ), amptp_change_pct( 0, 0 ) ), array( 50, -50, null, null ), 'zmiana procentowa; brak poprzedniego okresu to brak danych' );
eq( array( amptp_change_label( 50 ), amptp_change_label( -12 ), amptp_change_label( 0 ), amptp_change_label( null ) ), array( '▲ +50%', '▼ −12%', '= 0%', 'brak danych z poprzedniego okresu' ), 'zapis zmiany' );
$mrows = array();
for ( $i = 0; $i < 60; $i++ ) {
	// Ostatnie 7 dni: 200 wyświetleń dziennie, wcześniej 100.
	$mrows[] = array( 'day' => amptp_add_days( '2031-06-10', -$i ), 'channel' => 'instagram', 'views' => $i < 7 ? 200 : 100, 'likes' => 4, 'comments' => 3, 'shares' => 2, 'saves' => 1, 'posts' => 0 === $i % 7 ? 1 : 0 );
}
$mrows[] = array( 'day' => '2031-06-10', 'channel' => 'tiktok', 'views' => 50, 'likes' => 0, 'comments' => 0, 'shares' => 0, 'saves' => 0, 'posts' => 1 );
$mrows[] = array( 'day' => '2031-06-11', 'channel' => 'tiktok', 'views' => 9999, 'likes' => 0, 'comments' => 0, 'shares' => 0, 'saves' => 0, 'posts' => 0 );
$mrows[] = array( 'day' => '2031-01-01', 'channel' => 'tiktok', 'views' => 9999, 'likes' => 0, 'comments' => 0, 'shares' => 0, 'saves' => 0, 'posts' => 0 );
$ms4 = amptp_metrics_summary( $mrows, '2031-06-10' );
eq( array( $ms4['cur7']['views'], $ms4['prev7']['views'], $ms4['change7']['views'] ), array( 1450, 700, 107 ), 'wyniki: 7 dni wobec poprzednich 7' );
eq( array( $ms4['cur30']['views'], $ms4['prev30']['views'], $ms4['change30']['views'] ), array( 3750, 3000, 25 ), 'wyniki: 30 dni wobec poprzednich 30' );
eq( array( $ms4['cur7']['engagement'], $ms4['cur30']['engagement'], $ms4['cur30']['likes'], $ms4['change30']['engagement'] ), array( 70, 300, 120, 0 ), 'wyniki: zaangażowanie = polubienia + komentarze + udostępnienia + zapisy' );
eq( array( $ms4['cur7']['posts'], $ms4['cur30']['posts'] ), array( 2, 6 ), 'wyniki: publikacje' );
eq( array( count( $ms4['series'] ), $ms4['series']['2031-06-10']['views'], $ms4['series']['2031-05-12']['views'], $ms4['last_day'] ), array( 30, 250, 100, '2031-06-10' ), 'wyniki: seria 30 dni, dni z przyszłości i sprzed okna pominięte' );
eq( array( array_keys( $ms4['channels'] ), $ms4['channels']['tiktok']['views'] ), array( array( 'instagram', 'tiktok' ), 50 ), 'wyniki: sumy po kanałach' );
$ms0 = amptp_metrics_summary( array(), '2031-06-10' );
eq( array( $ms0['has_data'], $ms0['cur7']['views'], $ms0['change7']['views'] ), array( false, 0, null ), 'wyniki: brak danych' );

echo "logika: $pass z " . ( $pass + $fail ) . " asercji\n";
exit( $fail ? 1 : 0 );
