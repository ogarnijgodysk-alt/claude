# Client Portal – AI Models Partners (wersja 0.3.3)

Osobna wtyczka WordPress z trzema stronami dla klienta pod stałym, prywatnym linkiem (bez logowania, po angielsku, pod telefon)
i panelem dla obsługi (po polsku).

- **Your scripts** `/client/<token>/scripts/` (od 0.3.0): scenariusze klienta do przeczytania na telefonie (numer, tytuł, hook,
  treść, status). Przy każdym „Approve" albo „Request changes" z polem „What to change"; po akceptacji „Approved on <data>".
  „Approve all" akceptuje naraz wszystkie czekające, po potwierdzeniu.
- **Your videos** `/client/<token>/videos/`: filmy klienta z odtwarzaczem, „Approve" (= zgoda na publikację, napisane przy przycisku
  i w potwierdzeniu) albo „Request changes" z uwagami, także przypiętymi do momentu filmu. Film pilotażowy ma trzy krótkie pytania
  o treść i styl. Status każdego filmu jest widoczny.
- **Send us your footage** `/client/<token>/footage/`: wiele zdjęć i nagrań naraz, notka tekstowa, głosówka do 3 minut.
  Pliki trafiają do `Client Uploads/<folder klienta>/04_Materials` na Dysku Google, w kawałkach z wznawianiem
  (ten sam mechanizm co Avatar Capture).
- **Portal klienta** w panelu WP: klienci, scenariusze, filmy, akceptacje i uwagi, materiały, kopiowanie linków, ustawienia,
  dziennik zdarzeń.
- **Webhook**: akceptacja filmu, uwagi do filmu, nowe materiały, akceptacja scenariusza, uwagi do scenariusza.
  Format: [WEBHOOK.md](WEBHOOK.md).
- **Wejścia dla automatu** z nagłówkiem `X-AMPCP-Key`, bez klikania w panelu. Opis: [WEBHOOK.md](WEBHOOK.md), rozdziały „Wejście: …".
  - `/wp-json/ampcp/v1/clients` (od 0.3.1): załóż klienta albo zwróć istniejącego po `client_ref`; lista klientów z linkami i licznikami.
  - `/wp-json/ampcp/v1/scripts` (od 0.3.0): wstaw paczkę scenariuszy; statusy i uwagi; od 0.3.2 `DELETE` wycofuje scenariusz.
  - `/wp-json/ampcp/v1/videos` (od 0.3.1): dodaj film z linku YouTube'a; statusy i uwagi.

Zmiany w 0.3.3 (poprawka stron klienta, bez zmian w danych i wejściach dla automatu):
- strona „Your scripts" wołała adres z podwójnym ukośnikiem (`…/ampcp/v1//script-feedback`); teraz wszystkie trzy strony
  składają adres zawsze z jednym ukośnikiem;
- gdy zapis się nie uda (brak sieci, błąd serwera, odpowiedź WordPressa zamiast naszej), strona ponawia próbę raz po 2 sekundach;
  jeśli i ta się nie uda, klient widzi „We couldn't save that. Please try again in a minute.", a przycisk zostaje aktywny.
  Surowe komunikaty serwera (np. „No route was found…") nie są już pokazywane;
- jeśli pierwsza próba doszła, a zginęła tylko odpowiedź, ponowienie nie zapisuje drugiej decyzji: strona odświeża się
  i pokazuje stan z serwera.

Zmiany w 0.3.2: automat może wycofać scenariusz (`DELETE /wp-json/ampcp/v1/scripts`) i wyłączyć albo włączyć klienta
(`"active": false` / `true` w `POST /clients`). Dane, linki i klucz bez zmian.

Zmiany w 0.3.1: wejścia dla automatu `clients` i `videos`, treść uwagi w statusach scenariuszy, klient może nie mieć folderu
na Dysku (wtedy zakładka „Send footage" jest ukryta, a sam link pokazuje uprzejmy komunikat). Dane, linki i klucz bez zmian.

Zmiany w 0.3.0: zakładka „Your scripts", sekcja „Scenariusze" w panelu, wejście REST dla automatu z kluczem, zdarzenia
`script_approved` i `script_feedback`, pole `client.scripts_url` w zdarzeniach. Filmy i materiały działają bez zmian.

Zmiany w 0.2.0: link YouTube'a jako źródło filmu, pole „Format (YouTube)", pola `video.source` i `video.youtube_id` w zdarzeniach.

## Wdrożenie (około 15 minut)

1. WordPress → Wtyczki → Dodaj nową → Wyślij wtyczkę → `dist/amp-client-portal-0.3.3.zip` → Włącz.
   Aktualizacja z wcześniejszej wersji: wgraj nowy zip i potwierdź zastąpienie wtyczki; dane i linki klientów zostają.
2. **Portal klienta → Ustawienia**: kliknij „Kopiuj kod".
3. [script.google.com](https://script.google.com/) na koncie z folderem „Client Uploads" → Nowy projekt → wklej kod w miejsce Code.gs.
   To jest **nowy, osobny skrypt**; skryptu Avatar Capture nie ruszamy.
4. W edytorze wybierz funkcję `setup` → Uruchom → zezwól na uprawnienia.
5. Wdróż → Nowe wdrożenie → Aplikacja internetowa → Wykonaj jako: Ja, Kto ma dostęp: Każdy → skopiuj adres kończący się na `/exec`.
6. Wklej adres w Ustawieniach, zapisz, kliknij „Sprawdź połączenie ze skryptem Google". Ma się pojawić zielony komunikat.
7. Adres webhooka zostaw pusty, dopóki odbiornik w Make nie jest gotowy. Zdarzenia i tak zapisują się w dzienniku.
8. **Portal klienta → Klienci → Dodaj klienta** (testowego, np. siebie): imię, nazwisko, identyfikator z CRM,
   folder dokładnie taki jak na Dysku. Dodaj film (plik MP4 z biblioteki mediów), zaznacz „pilotażowy".
9. Na stronie klienta w panelu, w sekcji „Scenariusze", wklej jeden albo dwa scenariusze testowe (po angielsku).
10. Otwórz linki klienta na telefonie: przeczytaj i zaakceptuj scenariusz, obejrzyj film, wyślij uwagi, wyślij zdjęcie i głosówkę.
    Sprawdź w panelu i na Dysku.

## Scenariusze

**W panelu** (strona klienta → „Scenariusze" → „Dodaj scenariusze"): wklej jeden albo kilka naraz. Kolejne scenariusze oddziela
linia `---`. W każdym pierwsza linia to tytuł (numer na początku, np. `3. Tytuł`, jest opcjonalny; bez niego numery nadają się
same), linia zaczynająca się od `Hook:` to hook (opcjonalna), reszta to treść. „Nazwa paczki" jest tylko dla obsługi i zdarzeń.

```
1. Three mistakes first-time buyers make
Hook: Most first-time buyers lose money before they even see a house.
Mistake one: shopping before you know your budget.
---
2. Why your quote is higher than the neighbor's
Hook: Two roofs, same street, very different price.
Here is what actually drives the cost of a roof.
```

**Automatem**: Ustawienia → „Wejście dla automatu" pokazuje adres i klucz. Ten sam scenariusz (to samo
`external_id`) wysłany drugi raz niczego nie dubluje; wysłany ze zmienioną treścią staje się nową wersją i klient decyduje od nowa.

**Co widzi obsługa**: status każdego scenariusza (czeka na klienta / zaakceptowany / uwagi klienta), historię decyzji z treścią
uwag i datą, oznaczenie akceptacji zrobionych przez „Approve all". „Zmień scenariusz" z zaznaczonym „Nowa wersja" prosi klienta
o decyzję od nowa (domyślnie zaznaczone, gdy klient zgłosił uwagi); bez zaznaczenia to cicha poprawka, np. literówki.

**Zabezpieczenie „Approve all"**: akceptowane są tylko scenariusze, które klient miał na ekranie, w wersji, którą widział.
Scenariusz dodany albo zmieniony po otwarciu strony zostaje jako czekający.

Teksty scenariuszy trafiają do klienta tak, jak je wkleisz: nie wpisuj w nich nazw narzędzi ani notatek wewnętrznych.

## Skąd odtwarzać filmy

Trzy źródła, wybierane przy dodawaniu filmu:

**Link YouTube'a** (od 0.2.0), dla filmów wysyłanych przez Metricoola na kanał jako niepubliczne. Pole „albo link" przyjmuje
`youtube.com/watch?v=…`, `youtu.be/…`, `youtube.com/shorts/…` i `youtube.com/embed/…`; link, z którego nie da się
wyciągnąć identyfikatora filmu (kanał, playlista, ucięty link), jest odrzucany z komunikatem.

- Film musi być **niepubliczny (unlisted) albo publiczny**. Film **prywatny** nie odtworzy się u klienta.
  Na filmie musi też być włączone osadzanie („Zezwalaj na umieszczanie", domyślnie włączone).
- Odtwarzacz: `youtube-nocookie.com`, `playsinline`, `rel=0` (po filmie YouTube pokazuje najwyżej inne filmy z tego samego
  kanału; całkiem wyłączyć się tego nie da).
- Format: link do Shortsa jest pionowy (9:16), pozostałe poziome (16:9). Pionowy film wklejony jako zwykły link ustaw
  w polu „Format (YouTube)" na „Pionowy".
- Uwagi do momentu filmu działają, gdy odtwarzacz podaje stronie bieżący czas; gdy nie podaje, klient widzi podpowiedź,
  żeby wpisał czas ręcznie.
- YouTube dostaje w nagłówku Referer sam adres strony (bez ścieżki z tokenem klienta); bez Referera odtwarzacz zgłasza błąd.

**Plik MP4 w bibliotece mediów WordPressa** (przycisk „Wybierz albo wgraj plik MP4"). Odtwarza go wbudowany
odtwarzacz telefonu, działa przewijanie i uwagi do momentu filmu. Dobre dla filmów, które nie trafiają na YouTube'a.

Link do Dysku Google też jest obsługiwany (ramka podglądu Dysku), ale jest mniej pewny: plik musi mieć dostęp „Każda osoba
mająca link", Dysk potrzebuje czasu na przetworzenie nowego wideo, na iPhone'ach ramka potrafi prosić o logowanie albo się
nie załadować, a uwagi do momentu nie działają. Pod każdym filmem jest link „Open the video in a new tab" jako wyjście awaryjne.

Uwaga: adres pliku w bibliotece mediów jest publiczny dla każdego, kto go zna (jak każdy plik w WordPressie). Nie jest nigdzie
podlinkowany poza stroną klienta, ale nie jest chroniony tokenem.

## Bezpieczeństwo

- Link klienta zawiera losowy token (28 znaków). Strony mają `noindex`, brak cache i `Referrer-Policy: no-referrer`.
  Nieważny link daje stronę 404 bez żadnych danych.
- Każde wywołanie API działa tylko na danych klienta z tokenu: cudzy identyfikator filmu, scenariusza albo paczki zwraca 404.
- Wejście dla automatu wymaga klucza w nagłówku `X-AMPCP-Key` (48 losowych znaków, porównanie odporne na pomiar czasu);
  klucz w adresie nie działa. „Wygeneruj nowy klucz" w Ustawieniach od razu unieważnia stary. Kto ma klucz, może zakładać
  i wyłączać klientów, dodawać im scenariusze i filmy, usuwać scenariusze oraz czytać prywatne linki i statusy, więc klucz trzymamy tylko w automacie.
- Panel: uprawnienie `manage_options` (filtr `ampcp_capability`) i nonce przy każdej zmianie.
- Pliki: tylko zdjęcia, wideo i dźwięk (lista rozszerzeń), limit rozmiaru (domyślnie 2 GB) i 30 plików na paczkę.
  Typ pliku ustala serwer, nie przeglądarka.
- Skrypt Google przyjmuje plik tylko z biletem podpisanym przez wtyczkę (HMAC wspólnym sekretem): bilet określa folder,
  nazwę, typ i rozmiar, więc sam adres skryptu nie pozwala nic wgrać. Wtyczka zapisuje plik dopiero po pokwitowaniu ze skryptu.
- „Wygeneruj nowe linki" unieważnia stare; „Wyłącz klienta" wyłącza linki bez kasowania danych.

## Struktura

```
plugin/amp-client-portal/
  amp-client-portal.php      adresy /client/<token>/…, wyświetlanie stron
  includes/db.php            tabele: klienci, filmy, opinie, scenariusze, paczki materiałów, zdarzenia
  includes/settings.php      ustawienia, dozwolone pliki, bilety wysyłki
  includes/api.php           API stron klienta (token zamiast logowania)
  includes/events.php        webhook: wysyłka, ponawianie, zamykanie przerwanych paczek
  includes/scripts.php       scenariusze: API strony klienta, wejście dla automatu, sekcja w panelu
  includes/automation.php    wejścia dla automatu: klienci i filmy z YouTube'a
  includes/admin.php         panel obsługi
  templates/, assets/        strony klienta i panel (CSS, JS)
  apps-script/Code.gs        skrypt Google: odbiór plików na Dysk
tools/build.sh               lint + paczka dist/*.zip
WEBHOOK.md                   format zdarzeń i wejścia dla automatu
```

## Budowanie

```
tools/build.sh   # -> dist/amp-client-portal-<wersja>.zip
```
