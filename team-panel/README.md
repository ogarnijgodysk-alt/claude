# AMP Team Panel

Wtyczka WordPress: wewnętrzny panel obsługi klientów AI Models Partners. Po zalogowaniu kontem WordPress
pokazuje każdego klienta osobno: etap (jeden z 21 z `obsluga-klienta/PROCES.md`), od kiedy, na kogo czeka,
czy mieści się w planie, następny krok i termin. Zrobiony pod telefon.

Źródłem prawdy jest arkusz Google „CRM Michała” (zakładki „Klienci” i „Filmy”). Automaty i Claude piszą do arkusza,
Make co godzinę wysyła jego stan do wtyczki, panel tylko pokazuje. W panelu niczego się nie edytuje.

Paczka do wgrania: `dist/amp-team-panel-0.1.0.zip`. Zrzuty ekranu (dane zmyślone): `docs/`.

## Co jest w wersji 0.1

- **Dziś** – zadania na dziś i zaległe, pogrupowane po osobie (Marek, Michał, Claude, Grok, „czekamy na klienta”).
- **Klienci** – lista: etap, od kiedy, dni w etapie i limit, na kogo czeka, status (w terminie / zagrożone / po terminie), następny krok, termin.
- **Karta klienta** – oś 21 etapów z datami wejścia, historia zmian etapu, linki (folder, brief, strona klienta), filmy, wszystkie dane z wiersza.
- **Ustawienia** – sekret dla Make, limity dni na etap, identyfikator rozmowy Telegrama, dostęp dla kont bez roli administratora.
- Synchronizacja z arkusza i kolejka wiadomości na Telegram (poranne „Dziś do zrobienia” i powiadomienia).

W 0.2: obsługa miesięczna (pakiet a scenariusze i filmy w miesiącu) i wyniki (publikacje, zasięgi, zapytania).

## Instalacja w 5 krokach

1. WordPress → Wtyczki → Dodaj nową → Wyślij wtyczkę → `amp-team-panel-0.1.0.zip` → Włącz.
2. W menu pojawia się **Team Panel**. Wejdź w zakładkę **Ustawienia** i skopiuj **Sekret**.
3. W Make otwórz scenariusz „Team Panel – synchronizacja…” (id 9507343), kliknij ostatni moduł („Wyślij do Team Panelu”),
   w nagłówku `X-AMPTP-Secret` zamień `WKLEJ_SEKRET_Z_USTAWIEN_WTYCZKI` na skopiowany sekret, zapisz.
   To samo w pierwszym module scenariusza „Team Panel – Telegram dla Marka…” (id 9507430).
4. W scenariuszu synchronizacji kliknij **Run once**. W panelu u góry powinno się pojawić „Dane z arkusza: … (klienci: 1, filmy: 0)”.
   Jeśli tak, włącz ten scenariusz (przełącznik ON).
5. Telegram (dopiero gdy jest rozmowa Marka, patrz niżej): wpisz identyfikator rozmowy w Ustawieniach wtyczki i włącz scenariusz „Team Panel – Telegram dla Marka…”.

Dostęp dla Michała: załóż mu konto WordPress (rola np. Subskrybent), potem w Ustawieniach panelu zaznacz go w sekcji „Dostęp”.
Wtyczka używa własnego uprawnienia `amptp_view`; administratorzy mają je zawsze. Ustawienia widzi tylko administrator.

## Arkusz „CRM Michała”

### Zakładka „Klienci”

Kolumny A–S zostały bez zmian. Na końcu doszły trzy (30.12):

| Kolumna | Nagłówek | Co wpisać |
|---|---|---|
| T | Następny krok | Jedno zdanie: co ma się teraz wydarzyć. Puste = panel pokaże „Doprowadzić do: <koniec etapu z PROCES.md>”. |
| U | Termin | Termin następnego kroku: `2026-12-31` albo `2026-12-31 15:00` (czas polski; działa też `31.12.2026`). Puste = termin z limitu dni etapu. |
| V | Strona klienta | Link do strony klienta („Your videos”). |

Panel czyta kolumny **po nagłówkach, nie po literach**, więc nagłówków nie zmieniamy. Z istniejących kolumn używa:

- **Etap** – `13. Scenariusze`, sam numer `13` albo sama nazwa. Inny tekst (np. „Wstrzymany”) panel pokaże jako etap spoza listy.
- **Etap od** – data wejścia w etap. Od niej liczą się dni w etapie.
- **Na kogo czeka** – liczy się pierwsza wymieniona osoba: `klient`, `Claude`, `Marek`, `Michał`, `Grok`. Reszta tekstu to opis. Puste = właściciel etapu z PROCES.md.
- **Imię, Nazwisko, Telefon** – telefon jest kluczem klienta (historia etapów trzyma się numeru telefonu).
- **Folder klienta, Brief** – panel wyciąga z nich linki.

### Zakładka „Filmy” (nowa)

Jeden wiersz na film.

| Kolumna | Nagłówek | Co wpisać |
|---|---|---|
| A | Klient | „Imię Nazwisko” dokładnie jak w „Klienci” (albo numer telefonu klienta). |
| B | Miesiąc | Miesiąc obsługi: `2027-01`. |
| C | Nr | Numer filmu w miesiącu: 1, 2, 3… |
| D | Tytuł | Roboczy tytuł. |
| E | Status scenariusza | `w pracy`, `wysłany`, `poprawki`, `zaakceptowany`. |
| F | Status filmu | `w kolejce`, `w produkcji`, `kontrola Marka`, `wysłany`, `poprawki`, `zaakceptowany`, `opublikowany`. |
| G | Wysłany | Data wysłania filmu do klienta. |
| H | Zaakceptowany | Data akceptacji przez klienta. |
| I | Opublikowany | Data publikacji. |
| J | Link | Link do filmu. |
| K | Uwagi | Dowolnie. |
| L–O | Wyświetlenia 48h, Wyświetlenia 7 dni, Zasięg, Zapytania | Pod widok „Wyniki” w 0.2; na razie puste albo ręcznie. |

## Jak panel liczy status i zadania

- **Dni w etapie** = dni kalendarzowe od „Etap od” do dziś (czas polski).
- **Po terminie**: minął „Termin” albo dni w etapie przekroczyły limit. **Zagrożone**: termin jest dziś albo to ostatni dzień limitu. Inaczej **w terminie**. Bez dat i limitu: „brak terminu”.
- **Limity dni na etap** ustawia się w Ustawieniach. Domyślne z PROCES.md: etapy klienta 5, 9, 12, 14, 19 – 7 dni (po 7 dniach milczenia dzwoni Michał); 13, 16, 17 – 2 dni (górna granica 48 h z „Tempa”); 15 – 3 dni (ważność linku Metricool); 21 – 7 dni (wyniki po 7 dniach). Etapy 1–4, 6–8, 10, 11, 18, 20 nie mają czasu w PROCES.md: wpisane 1–2 dni z dopiskiem **„do ustalenia”**, który znika po zaznaczeniu „ustalone”.
- **Dziś do zrobienia**: sprawa czekająca na kogoś z nas bez wpisanego terminu jest na dziś (limit etapu pokazuje „najpóźniej”); sprawa z terminem w przyszłości i sprawy czekające na klienta są pod „Później”. Gdy klient milczy 2 i 5 dni, Claude dostaje „Przypomnienie do klienta”; od 7 dni Michał dostaje „Zadzwoń do klienta”.
- **Historia etapów**: wtyczka zapisuje wejście w etap, gdy przy synchronizacji widzi inny etap niż poprzednio. Data to „Etap od”, jeśli zmieniono ją razem z etapem, inaczej dzień synchronizacji. Etapy sprzed instalacji panelu nie mają dat.
- Klient usunięty z arkusza znika z list; historia zostaje.

## Scenariusze Make (zespół 2175967, eu1)

Wszystkie trzy są utworzone i **wyłączone**. Sekretu wtyczki nie ma w repozytorium; wkleja się go w Make (krok 3).

| Scenariusz | Id | Co robi |
|---|---|---|
| Team Panel – synchronizacja arkusza „Klienci” + „Filmy” → panel (co godzinę) | 9507343 | 1) Google Sheets „Make an API Call”: `values:batchGet` dla `Klienci!A1:AZ1000` i `Filmy!A1:AZ3000` (połączenie 11895745). 2) Zamiana na JSON. 3) `POST https://aimodelspartners.com/wp-json/amptp/v1/sync` z nagłówkiem `X-AMPTP-Secret`. Na żądanie: „Run once” w Make albo `scenario_run` z sesji Claude. |
| Team Panel – Telegram dla Marka: „Dziś do zrobienia” + powiadomienia (co 15 min) | 9507430 | 1) `GET …/amptp/v1/outbox` z sekretem. 2) Iterator po `messages`. 3) Telegram `sendMessage` na `chat_id` z wiadomości. Filtr: jest chat ID i nie jest to rozmowa Michała (5272116036). |
| Team Panel – Telegram: sprawdzenie chat ID Marka (ręcznie, nic nie wysyła) | 9507394 | Jeden moduł: Telegram `getChat` dla wpisanego ID. Odpowiedź z imieniem = bot zna tę rozmowę. |

Treść i moment wiadomości ustala wtyczka, Make tylko je przenosi:

- **Poranne „Dziś do zrobienia”**: pierwsze zapytanie po godzinie z Ustawień (domyślnie 7:00 czasu polskiego), raz dziennie. Po osobie: klient, co, etap, termin; zaległe z ⚠️.
- **Od razu**: „Na kogo czeka” zmieniło się na Marka (wykrywane przy synchronizacji, czyli do godziny po zmianie w arkuszu) oraz minął termin z godziną. Terminy bez godziny i limity etapów mijają o północy, więc trafiają do porannego zestawienia.
- **Cisza** od 22:00 do porannego zestawienia: wiadomości czekają do rana.
- Każda wiadomość wychodzi raz. Wtyczka oznacza ją jako wysłaną w chwili wydania do Make; gdyby Telegram wtedy nie odpowiedział, wiadomość przepada (stan i tak jest w panelu).

### Telegram: rozmowa Marka

Bot: **@aimp_leads_bot** (ten sam co w scenariuszu 9474530). Identyfikator rozmowy ustawia się w jednym miejscu:
Team Panel → Ustawienia → „Identyfikator rozmowy Marka”. Dopóki pole jest puste, wtyczka nie przygotowuje żadnej wiadomości.

1. Marek otwiera w Telegramie @aimp_leads_bot i naciska **Start** (bez tego bot nie może do niego pisać).
2. Marek pisze cokolwiek do **@userinfobot**; w odpowiedzi dostaje swoje „Id” (liczba). W rozmowie prywatnej to jest identyfikator rozmowy.
3. Sprawdzenie (opcjonalne): w scenariuszu 9507394 wpisać tę liczbę w `chat_id` i uruchomić moduł; odpowiedź z imieniem Marka potwierdza, że bot go zna.
4. Wpisać liczbę w Ustawieniach wtyczki, włączyć scenariusz 9507430.

Nie da się odczytać identyfikatora przez `getUpdates`: bot ma ustawiony webhook na stronę (`/wp-json/lejek/v1/telegram`), a jego zdjęcie zepsułoby istniejące działanie.

## Adresy wtyczki

Wszystkie wymagają nagłówka `X-AMPTP-Secret`.

| Adres | Co robi |
|---|---|
| `POST /wp-json/amptp/v1/sync` | Przyjmuje odpowiedź `values:batchGet` (albo `{"klienci": [[…]], "filmy": [[…]]}`; pierwszy wiersz to nagłówki). Bez zakładki „Klienci” albo bez kolumny „Etap” odrzuca (422) i nic nie zmienia. Brak zakładki „Filmy” w ładunku zostawia filmy bez zmian. |
| `GET /wp-json/amptp/v1/outbox` | Wydaje czekające wiadomości: `{"messages": [{"chat_id", "text", "kind"}]}`. |
| `GET /wp-json/amptp/v1/ping` | Sprawdzenie sekretu: wersja, czas ostatniej synchronizacji. |

## Budowanie i testy

```
tools/build.sh            # składnia PHP, testy logiki, zip w dist/
php tests/logic-test.php  # 80 asercji
node tests/e2e.js         # 90 asercji, opis w tests/README.md
```

Nie sprawdzone: działanie na serwerze aimodelspartners.com i pełny przebieg Make → wtyczka → Telegram (wymaga instalacji i sekretu).
