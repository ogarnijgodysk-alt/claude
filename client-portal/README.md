# Client Portal – AI Models Partners (wersja 0.2.0)

Osobna wtyczka WordPress z dwiema stronami dla klienta pod stałym, prywatnym linkiem (bez logowania, po angielsku, pod telefon)
i panelem dla obsługi (po polsku).

- **Your videos** `/client/<token>/videos/`: filmy klienta z odtwarzaczem, „Approve" (= zgoda na publikację, napisane przy przycisku
  i w potwierdzeniu) albo „Request changes" z uwagami, także przypiętymi do momentu filmu. Film pilotażowy ma trzy krótkie pytania
  o treść i styl. Status każdego filmu jest widoczny.
- **Send us your footage** `/client/<token>/footage/`: wiele zdjęć i nagrań naraz, notka tekstowa, głosówka do 3 minut.
  Pliki trafiają do `Client Uploads/<folder klienta>/04_Materials` na Dysku Google, w kawałkach z wznawianiem
  (ten sam mechanizm co Avatar Capture).
- **Portal klienta** w panelu WP: klienci, filmy, akceptacje i uwagi, materiały, kopiowanie linków, ustawienia, dziennik zdarzeń.
- **Webhook**: akceptacja filmu, uwagi do filmu, nowe materiały. Format: [WEBHOOK.md](WEBHOOK.md).

Zmiany w 0.2.0: link YouTube'a jako źródło filmu, pole „Format (YouTube)", pola `video.source` i `video.youtube_id` w zdarzeniach.

## Wdrożenie (około 15 minut)

1. WordPress → Wtyczki → Dodaj nową → Wyślij wtyczkę → `dist/amp-client-portal-0.2.0.zip` → Włącz.
   Aktualizacja z 0.1.0: wgraj nowy zip i potwierdź zastąpienie wtyczki; dane i linki klientów zostają.
2. **Portal klienta → Ustawienia**: kliknij „Kopiuj kod".
3. [script.google.com](https://script.google.com/) na koncie z folderem „Client Uploads" → Nowy projekt → wklej kod w miejsce Code.gs.
   To jest **nowy, osobny skrypt**; skryptu Avatar Capture nie ruszamy.
4. W edytorze wybierz funkcję `setup` → Uruchom → zezwól na uprawnienia.
5. Wdróż → Nowe wdrożenie → Aplikacja internetowa → Wykonaj jako: Ja, Kto ma dostęp: Każdy → skopiuj adres kończący się na `/exec`.
6. Wklej adres w Ustawieniach, zapisz, kliknij „Sprawdź połączenie ze skryptem Google". Ma się pojawić zielony komunikat.
7. Adres webhooka zostaw pusty, dopóki odbiornik w Make nie jest gotowy. Zdarzenia i tak zapisują się w dzienniku.
8. **Portal klienta → Klienci → Dodaj klienta** (testowego, np. siebie): imię, nazwisko, identyfikator z CRM,
   folder dokładnie taki jak na Dysku. Dodaj film (plik MP4 z biblioteki mediów), zaznacz „pilotażowy".
9. Otwórz oba linki klienta na telefonie: obejrzyj film, wyślij uwagi, wyślij zdjęcie i głosówkę. Sprawdź w panelu i na Dysku.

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
- Każde wywołanie API działa tylko na danych klienta z tokenu: cudzy identyfikator filmu albo paczki zwraca 404.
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
  includes/db.php            tabele: klienci, filmy, opinie, paczki materiałów, zdarzenia
  includes/settings.php      ustawienia, dozwolone pliki, bilety wysyłki
  includes/api.php           API stron klienta (token zamiast logowania)
  includes/events.php        webhook: wysyłka, ponawianie, zamykanie przerwanych paczek
  includes/admin.php         panel obsługi
  templates/, assets/        strony klienta i panel (CSS, JS)
  apps-script/Code.gs        skrypt Google: odbiór plików na Dysk
tools/build.sh               lint + paczka dist/*.zip
WEBHOOK.md                   format zdarzeń
```

## Budowanie

```
tools/build.sh   # -> dist/amp-client-portal-<wersja>.zip
```
