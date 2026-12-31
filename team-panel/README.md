# AMP Team Panel

Wtyczka WordPress: wewnętrzny panel obsługi klientów AI Models Partners. Po zalogowaniu kontem WordPress
pokazuje każdego klienta osobno: etap (jeden z 21 z `obsluga-klienta/PROCES.md`), od kiedy, na kogo czeka,
czy mieści się w planie, następny krok i termin. Zrobiony pod telefon.

Źródłem prawdy jest arkusz Google „CRM Michała” (zakładki „Klienci” i „Filmy”). Automaty i Claude piszą do arkusza,
Make co godzinę wysyła jego stan do wtyczki, panel tylko pokazuje. W panelu niczego się nie edytuje.

Paczka do wgrania: `dist/amp-team-panel-0.4.0.zip`. Zrzuty ekranu (dane zmyślone): `docs/`.

## Co jest w wersji 0.4

- **Dziś** – zadania na dziś i zaległe, pogrupowane po osobie (Marek, Michał, Claude, Grok, „czekamy na klienta”).
- **Klienci** – lista: etap, od kiedy, dni w etapie i limit, na kogo czeka, status (w terminie / zagrożone / po terminie), następny krok, termin.
- **Karta klienta** – oś 21 etapów z datami wejścia, historia zmian etapu, linki (folder, brief, strona klienta), filmy, wszystkie dane z wiersza.
- **Ustawienia** – sekret dla Make, limity dni na etap, identyfikator rozmowy Telegrama, dostęp dla kont bez roli administratora.
- Synchronizacja z arkusza i kolejka wiadomości na Telegram (poranne „Dziś do zrobienia” i powiadomienia).

- **Miesiąc** (od 0.2) – obsługa miesięczna na klienta: faza, kupione filmy, miesiąc od zakupu, zapas w tygodniach, zaległe publikacje z przyczyną, pasek ostatnich 8 tygodni, a dla każdego miesiąca scenariusze zaakceptowane / filmy wysłane / zaakceptowane / opublikowane wobec kupionych i co zalega.
- **Wyniki** (od 0.2) – publikacje, zasięg, wyświetlenia po 7 dniach, zapytania: razem i na klienta. Liczby wpisuje się ręcznie w zakładce „Filmy”; automatycznego pobierania jeszcze nie ma.
- Faza klienta (Wdrożenie / Pierwsza paczka / Obsługa miesięczna) jest też na liście klientów i na karcie.

- Od 0.3: przycisk **„Odśwież teraz”** (gdy w Ustawieniach jest adres webhooka Make), **ponawianie wysyłki** na Telegram, **dwie rozmowy** (Marek i Michał) z regułą wyboru odbiorcy, zadanie **„Przełącz HeyGen”** łączone po koncie, numer **paczki** przy filmie.

- Od 0.4: **nowa lista klientów** (branża, krok realizacji 1–10, dni w etapie, następny krok i kto go robi), **sygnał kolorem** z filtrem „Wymaga mojej uwagi” i licznikami, **cele minimalne z umowy** i **zasięgi** na karcie klienta, **API dla automatów**. Opis niżej, w sekcji „Wersja 0.4”.

Aktualizacja z 0.1, 0.2 lub 0.3: wgrać nowy zip przez „Dodaj nową → Wyślij wtyczkę” i potwierdzić zastąpienie. Ustawienia, sekret i historia zostają.

## Instalacja w 5 krokach

1. WordPress → Wtyczki → Dodaj nową → Wyślij wtyczkę → `amp-team-panel-0.4.0.zip` → Włącz.
2. W menu pojawia się **Team Panel**. Wejdź w zakładkę **Ustawienia** i skopiuj **Sekret**.
3. W Make otwórz scenariusz „Team Panel – synchronizacja…” (id 9507343), kliknij ostatni moduł („Wyślij do Team Panelu”),
   w nagłówku `X-AMPTP-Secret` zamień `WKLEJ_SEKRET_Z_USTAWIEN_WTYCZKI` na skopiowany sekret, zapisz.
   To samo w scenariuszu „Team Panel – Telegram dla Marka…” (id 9507430): w pierwszym i w ostatnim module (potwierdzenie wysyłki),
   oraz w ostatnim module scenariusza „Odśwież teraz” (id 9507744). Sekret jest więc w czterech miejscach.
4. W scenariuszu synchronizacji kliknij **Run once**. W panelu u góry powinno się pojawić „Dane z arkusza: … (klienci: 1, filmy: 0)”.
   Jeśli tak, włącz ten scenariusz (przełącznik ON).
5. Telegram (dopiero gdy jest rozmowa Marka, patrz niżej): wpisz identyfikator rozmowy w Ustawieniach wtyczki i włącz scenariusz „Team Panel – Telegram dla Marka…”.

Przycisk „Odśwież teraz” (opcjonalnie): w scenariuszu 9507744 kliknij pierwszy moduł, skopiuj adres webhooka, wklej go w Ustawieniach wtyczki („Adres webhooka Make…”) i włącz ten scenariusz. Wtyczka nie trzyma żadnego tokenu Make; woła tylko ten adres.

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
| B | Miesiąc | Numer miesiąca rozliczeniowego liczonego od daty zakupu: `1`, `2`, `3`… (panel przyjmie też `2027-01`, wtedy porównuje z miesiącem kalendarzowym). |
| C | Nr | Numer filmu w miesiącu: 1, 2, 3… |
| D | Tytuł | Roboczy tytuł. |
| E | Status scenariusza | `w pracy`, `wysłany`, `poprawki`, `zaakceptowany`. |
| F | Status filmu | `w kolejce`, `w produkcji`, `kontrola Marka`, `wysłany`, `poprawki`, `zaakceptowany`, `opublikowany`. |
| G | Wysłany | Data wysłania filmu do klienta. |
| H | Zaakceptowany | Data akceptacji przez klienta. |
| I | Opublikowany | Data publikacji. |
| J | Link | Link do filmu. |
| K | Uwagi | Dowolnie. |
| P | Paczka | Numer paczki, w której film poszedł do akceptacji (klient akceptuje paczkami, zwykle po 4). Pokazywany przy filmie na karcie klienta. |
| L–O | Wyświetlenia 48h, Wyświetlenia 7 dni, Zasięg, Zapytania | Widok „Wyniki”. Wpisywane ręcznie; puste pole to brak danych, nie zero. |

## Jak panel liczy status i zadania

- **Dni w etapie** = dni kalendarzowe od „Etap od” do dziś (czas polski).
- **Po terminie**: minął „Termin” albo dni w etapie przekroczyły limit. **Zagrożone**: termin jest dziś albo to ostatni dzień limitu. Inaczej **w terminie**. Bez dat i limitu: „brak terminu”.
- **Limity dni na etap** ustawia się w Ustawieniach. Domyślne z PROCES.md: etapy klienta 5, 9, 12, 14, 19 – 7 dni (po 7 dniach milczenia dzwoni Michał); 13, 16, 17 – 2 dni (górna granica 48 h z „Tempa”); 15 – 3 dni (ważność linku Metricool); 21 – 7 dni (wyniki po 7 dniach). Etapy 1–4, 6–8, 10, 11, 18, 20 nie mają czasu w PROCES.md: wpisane 1–2 dni z dopiskiem **„do ustalenia”**, który znika po zaznaczeniu „ustalone”.
- **Dziś do zrobienia**: sprawa czekająca na kogoś z nas bez wpisanego terminu jest na dziś (limit etapu pokazuje „najpóźniej”); sprawa z terminem w przyszłości i sprawy czekające na klienta są pod „Później”. Gdy klient milczy 2 i 5 dni, Claude dostaje „Przypomnienie do klienta”; od 7 dni Michał dostaje „Zadzwoń do klienta”.
- **Historia etapów**: wtyczka zapisuje wejście w etap, gdy przy synchronizacji widzi inny etap niż poprzednio. Data to „Etap od”, jeśli zmieniono ją razem z etapem, inaczej dzień synchronizacji. Etapy sprzed instalacji panelu nie mają dat.
- Klient usunięty z arkusza znika z list; historia zostaje.

### Fazy, miesiące i rozliczenie tygodniowe (0.2, według PROCES.md)

- **Kupione** = liczba z kolumny „Filmy / mies.”. Tekst bez liczby albo puste pole to **brak danych do uzupełnienia przez Michała**, nie zero; panel nie liczy wtedy zaległości ani zadań z rozliczenia.
- **Faza 1 Wdrożenie**: etapy 1–16; panel pokazuje dzień od zakupu i plan (suma limitów etapów 1–16 z Ustawień). **Faza 2 Pierwsza paczka**: od etapu 17, dopóki opublikowanych filmów jest mniej niż kupionych na miesiąc. **Faza 3 Obsługa miesięczna**: potem.
- **Stan filmu** panel bierze z dat (Wysłany, Zaakceptowany, Opublikowany), a gdy ich nie ma, ze statusu. Film wysłany liczy się jako scenariusz zaakceptowany.
- **Miesiąc**: zakończony miesiąc z brakami wobec kupionych jest „po terminie”; w trwającym braki są „do zrobienia”.
- **Tygodnie** liczone od daty zakupu, obowiązek tygodniowy = kupione ÷ 4. Obowiązek zaczyna biec w tygodniu pierwszej akceptacji filmu przez klienta (założenie panelu, **do potwierdzenia przez Marka**). Zaległość = wymagane do końca zeszłego tygodnia minus opublikowane; niedobór przechodzi na kolejne tygodnie.
- **Zapas** = filmy zaakceptowane i nieopublikowane ÷ obowiązek tygodniowy. Poniżej 1 tygodnia powstaje zadanie na dziś: przypomnienie klientowi (gdy materiały czekają u niego), kontrola filmów dla Marka (gdy paczka stoi na kontroli) albo nowa paczka do akceptacji.
- **Przyczyna zaległości**: „na nas” (zaakceptowane filmy czekają na publikację albo brak nowej paczki), „czeka na klienta”, „czeka na Marka”. Panel wnioskuje ją ze statusów filmów.
- Zadania z rozliczenia trafiają do widoku „Dziś” i do porannej wiadomości na Telegram.

## Wersja 0.4: sygnał kolorem, cele, zasięgi, API

### Lista klientów

Każdy klient to karta: imię i nazwisko, branża, sygnał, krok realizacji (pasek 10 kroków), etap szczegółowy, dni w etapie i limit, następny krok, kto go robi (automat / Marek / Michał / klient), termin, faza. Na górze filtr **„Wymaga mojej uwagi”** (tylko czerwone), „Wszyscy”, „W toku”, „Na bieżąco” i licznik czerwonych / pomarańczowych / zielonych. Czerwone są zawsze na początku listy.

Dziesięć kroków obejmuje 21 etapów z PROCES.md: Przywitanie (1–4), Nagranie i zdjęcia (5–8), Zgoda (9), Wersje klona (10–11), Wybór klona (12), Scenariusze do akceptacji (13–14), Produkcja filmów (15–18), Akceptacja filmów (19), Publikacja (20), Wyniki (21).

### Sygnał kolorem

| Kolor | Kiedy | Co widać |
|---|---|---|
| Czerwony „Wymaga uwagi” | Przekroczony limit dni etapu albo wpisany termin; zaległe publikacje; etap czeka na Marka lub Michała; status czerwony ustawiony przez API. | Powód i „od kiedy”. |
| Pomarańczowy „W toku” | Pracuje automat albo czekamy na klienta, w limicie. | Etap i kto pracuje. |
| Zielony „Na bieżąco” | Etapy 20–21 bez zaległości albo status zielony z API. | – |

Kolejność: opóźnienie i zaległe publikacje wygrywają ze wszystkim (także ze statusem z API); potem status z API; potem „czeka na człowieka”; reszta wyliczana. Status z API znika przy zmianie etapu. Kolor ma zawsze ikonę i słowo.

**Limity dni** (Ustawienia): domyślnie 2 dni na etap, akceptacja scenariuszy u klienta (etap 14) 3 dni, etap 21 „Wyniki” bez limitu, bo trwa przez całą obsługę – tam pilnują zaległe publikacje. Jeśli limity były już zapisane w Ustawieniach w starszej wersji, zostają takie, jak zapisano.

### Karta klienta

- **Cele minimalne z umowy**: pozycje „cel, wartość docelowa, wykonano, termin” z paskiem postępu. Edycja w panelu („Edytuj cele”) i przez API. Panel nie ma żadnych liczb wpisanych z góry; klient bez celów ma pustą listę.
- **Zasięgi**: wyświetlenia, zaangażowanie (polubienia + komentarze + udostępnienia + zapisy), liczba publikacji – suma z ostatnich 7 i 30 dni, zmiana wobec poprzednich 7 i 30 dni, wykres wyświetleń dzień po dniu, tabela kanałów i dni. Dane przysyła zewnętrzny automat przez API; **panel sam nie łączy się z Metricoolem**. Okno liczone do dnia dzisiejszego włącznie (czas polski).

### API dla automatów

Każde wywołanie ma nagłówek `X-AMPTP-Secret` (ten sam sekret co synchronizacja). `{klient}` w adresie to numer klienta z panelu (pole `id`), telefon, e-mail albo „Imię Nazwisko” zakodowane jak w adresie URL. W przykładach `$S` to sekret, `$U` to `https://aimodelspartners.com/wp-json/amptp/v1`. Dane w przykładach są zmyślone.

```
# Odczyt: wszyscy klienci (liczniki kolorów, etap, sygnał, cele). ?status=red – tylko czerwone, ?all=1 – także nieaktywni.
curl -H "X-AMPTP-Secret: $S" "$U/clients"

# Odczyt: wszystko o jednym kliencie (karta, historia etapów, cele, wyniki dzienne z 60 dni i podsumowanie).
curl -H "X-AMPTP-Secret: $S" "$U/clients/12"
curl -H "X-AMPTP-Secret: $S" "$U/clients/%2B15550100031"

# Utworzenie albo aktualizacja klienta (szuka po client/id, telefonie, e-mailu, imieniu i nazwisku).
curl -X POST -H "X-AMPTP-Secret: $S" -H "Content-Type: application/json" "$U/clients" -d '{
  "name": "Nora Zapi", "phone": "+15550100031", "email": "nora@example.com", "industry": "Landscaping",
  "purchase_date": "2031-06-09", "films_per_month": 4,
  "stage": 4, "stage_since": "2031-06-09", "waiting": "Claude", "next_step": "SMS powitalny", "due": "2031-06-10"
}'

# Etap (numer 1–21 albo „13. Scenariusze”); „since” domyślnie dziś.
curl -X POST -H "X-AMPTP-Secret: $S" -H "Content-Type: application/json" "$U/clients/12/stage" -d '{"stage": 13, "since": "2031-06-10"}'

# Status: red / orange / green (albo czerwony / pomarańczowy / zielony) + powód + od kiedy. "auto" kasuje status ręczny.
curl -X POST -H "X-AMPTP-Secret: $S" -H "Content-Type: application/json" "$U/clients/12/status" -d '{"status": "red", "reason": "Klient prosi o telefon", "since": "2031-06-08"}'
curl -X POST -H "X-AMPTP-Secret: $S" -H "Content-Type: application/json" "$U/clients/12/status" -d '{"status": "auto"}'

# Cele: cel o tej samej nazwie jest aktualizowany (pominięte pola zostają), nowy dopisywany. "replace": true zastępuje całą listę.
curl -X POST -H "X-AMPTP-Secret: $S" -H "Content-Type: application/json" "$U/clients/12/goals" -d '{"goals": [
  {"name": "Filmy w miesiącu", "target": 8, "done": 3, "due": "2031-06-30"},
  {"name": "Publikacje tygodniowo", "target": 2, "done": 2, "due": "2031-06-14"}]}'
curl -X POST -H "X-AMPTP-Secret: $S" -H "Content-Type: application/json" "$U/clients/12/goals" -d '{"name": "Filmy w miesiącu", "done": 5}'
curl -H "X-AMPTP-Secret: $S" "$U/clients/12/goals"

# Wyniki dzienne na kanał: jeden wiersz na (dzień, kanał). Ponowne wysłanie nadpisuje podane pola, pominięte zostają.
curl -X POST -H "X-AMPTP-Secret: $S" -H "Content-Type: application/json" "$U/clients/12/metrics" -d '{"days": [
  {"day": "2031-06-09", "channel": "instagram", "views": 1200, "likes": 40, "comments": 6, "shares": 3, "saves": 9, "posts": 1},
  {"day": "2031-06-09", "channel": "tiktok", "views": 800, "likes": 25, "comments": 2, "shares": 1, "saves": 0, "posts": 1}]}'
curl -H "X-AMPTP-Secret: $S" "$U/clients/12/metrics?from=2031-05-01"
```

Odpowiedzi: `200` z `"ok": true`; `401` zły sekret; `404` nie ma klienta; `422` brak albo zła wartość pola (komunikat po polsku w `message`). Zapis wyników zwraca `saved` i `skipped` (wiersze ze złą datą są pomijane); najwyżej 2000 wierszy w żądaniu.

**Arkusz a API.** Dla klientów z arkusza źródłem prawdy zostaje arkusz: etap, „na kogo czeka”, następny krok, termin i dane karty ustawione przez API nadpisze najbliższa synchronizacja (odpowiedź zawiera wtedy pole `note`). Status, cele i wyniki dzienne żyją tylko w panelu i synchronizacja ich nie rusza. Klient utworzony przez API (`source: "api"`) nie znika przy synchronizacji; gdy pojawi się w arkuszu z tym samym telefonem lub e-mailem, przechodzi pod arkusz.

## Scenariusze Make (zespół 2175967, eu1)

Wszystkie cztery są utworzone i **wyłączone**. Sekretu wtyczki nie ma w repozytorium; wkleja się go w Make (krok 3).

| Scenariusz | Id | Co robi |
|---|---|---|
| Team Panel – synchronizacja arkusza „Klienci” + „Filmy” → panel (co godzinę) | 9507343 | 1) Google Sheets „Make an API Call”: `values:batchGet` dla `Klienci!A1:AZ1000` i `Filmy!A1:AZ3000` (połączenie 11895745). 2) Zamiana na JSON. 3) `POST https://aimodelspartners.com/wp-json/amptp/v1/sync` z nagłówkiem `X-AMPTP-Secret`. Na żądanie: „Run once” w Make albo `scenario_run` z sesji Claude. |
| Team Panel – Telegram dla Marka: „Dziś do zrobienia” + powiadomienia (co 15 min) | 9507430 | 1) `GET …/amptp/v1/outbox` z sekretem. 2) Iterator po `messages`. 3) Telegram `sendMessage` na `chat_id` z wiadomości; błąd Telegrama jest pomijany, żeby pozostałe wiadomości poszły. 4) `POST …/amptp/v1/outbox/ack` z `id` – potwierdzenie po udanej wysyłce (sekret wkleja się też tutaj). Filtr przed 3: jest chat ID i nie jest to rozmowa Michała (5272116036); filtr trzeba zdjąć, jeśli „nowy klient” ma iść z panelu także do Michała. |
| Team Panel – „Odśwież teraz”: synchronizacja arkusza na żądanie (webhook z panelu) | 9507744 | 1) Webhook (adres widać w pierwszym module; wkleja się go w Ustawieniach wtyczki, nie jest zapisany w repozytorium). 2–4) To samo co synchronizacja godzinna. Sekret wtyczki wkleja się w module 4. |
| Team Panel – Telegram: sprawdzenie chat ID Marka (ręcznie, nic nie wysyła) | 9507394 | Jeden moduł: Telegram `getChat` dla wpisanego ID. Odpowiedź z imieniem = bot zna tę rozmowę. |

Treść i moment wiadomości ustala wtyczka, Make tylko je przenosi:

- **Poranne „Dziś do zrobienia”**: pierwsze zapytanie po godzinie z Ustawień (domyślnie 7:00 czasu polskiego), raz dziennie. Po osobie: klient, co, etap, termin; zaległe z ⚠️.
- **Od razu**: „Na kogo czeka” zmieniło się na Marka (wykrywane przy synchronizacji, czyli do godziny po zmianie w arkuszu) oraz minął termin z godziną. Terminy bez godziny i limity etapów mijają o północy, więc trafiają do porannego zestawienia.
- **Cisza** od 22:00 do porannego zestawienia: wiadomości czekają do rana.
- **Ponawianie**: wiadomość zostaje w kolejce, dopóki Make nie potwierdzi wysyłki (`/outbox/ack`). Bez potwierdzenia wtyczka wydaje ją ponownie po 10 minutach, najwyżej 5 razy; potem pokazuje ją w Ustawieniach jako niedostarczoną. Skutek uboczny: gdy Telegram przyjmie wiadomość, a potwierdzenie nie dojdzie, wiadomość przyjdzie drugi raz.
- **Kto dostaje** (zasada 17 z PROCES.md): w panelu są tylko klienci po zakupie, więc zadania, terminy i zestawienia idą do Marka. „Nowy klient w panelu” idzie do Marka i – jeśli w Ustawieniach jest rozmowa Michała – także do Michała. Scenariusz 9386100 już zawiadamia Michała o zakupie, więc pole Michała można zostawić puste. Pierwsza synchronizacja nie zgłasza „nowych”.
- **HeyGen** (zasada 16): gdy „Następny krok” zawiera „przełącz HeyGen…”, panel łączy takie zadania po koncie z kolumny „Konto HeyGen” w jedno: „🔁 Przełącz HeyGen na <konto>” z listą klientów.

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
| `GET /wp-json/amptp/v1/outbox` | Wydaje czekające wiadomości: `{"messages": [{"id", "chat_id", "text", "kind", "try"}]}`. |
| `POST /wp-json/amptp/v1/outbox/ack` | `{"id": 12}` – wiadomość wysłana, nie wydawaj jej więcej. |
| `GET /wp-json/amptp/v1/ping` | Sprawdzenie sekretu: wersja, czas ostatniej synchronizacji. |

## Budowanie i testy

```
tools/build.sh            # składnia PHP, testy logiki, zip w dist/
php tests/logic-test.php  # 186 asercji
node tests/e2e.js         # 219 asercji, opis w tests/README.md
```

Nie sprawdzone: działanie na serwerze aimodelspartners.com i pełny przebieg Make → wtyczka → Telegram (wymaga instalacji i sekretu).
