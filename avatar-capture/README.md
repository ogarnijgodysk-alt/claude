# Avatar Capture – AI Models Partners

Wtyczka WordPress do nagrywania ujęć klientów pod avatary AI (HeyGen).

## Stan: v0.6.1

Nowe w 0.6:
- **Zdjęcia klienta**: po formularzu ekran „Add a few photos of yourself" (wiele plików naraz, JPG/PNG/HEIC/WebP,
  oryginały, do 30 zdjęć po 60 MB) → `Client Uploads/<klient>/02_Photos`. Trzy opcje:
  „Upload photos now", „I'll send them later" (klient dostanie SMS-em link do zdjęć), „I don't have good photos –
  create my looks with AI" (stylizacje z AI na podstawie nagrania). Wybór (`photos_now` / `photos_later` / `ai_looks`)
  trafia do `03_Questionnaire/photos-choice *.json` i do webhooka.
  Sam ekran zdjęć: **/record/photos** i **/record/home-services/photos** (tryb testowy: /record-test/photos).
- **Identyfikator klienta w linku**: `/record/?c=K-014&n=Mike%20Reynolds`. `c` wiąże wszystkie wysyłki z jednym
  folderem (skrypt Google zapamiętuje parę identyfikator → folder), `n` wypełnia imię i nadaje nazwę folderu.
  Bez parametrów działa jak dotąd. Linki składa generator w Ustawienia → Avatar Capture.
- **Webhook**: zdarzenia `recording_completed`, `photos_uploaded`, `photos_skipped`, `photos_ai_looks` na adres z ustawień
  (puste pole = nic). Format: `plugin/amp-avatar-capture/WEBHOOK.md`.
- Wymaga skryptu Google w **wersji 4** (`apps-script/Code.gs`). Ze starszym skryptem nagrywanie działa jak w 0.5.2,
  a ekran zdjęć się nie pokazuje.

Wdrożenie 0.6: (1) Apps Script: wkleić nowy `Code.gs`, zapisać, Wdróż → Zarządzaj wdrożeniami → ołówek →
Nowa wersja → Wdróż (adres /exec bez zmian; nowy skrypt działa też ze starą wtyczką). (2) WordPress: wgrać
`dist/amp-avatar-capture-0.6.1.zip` (Wtyczki → Dodaj → Wyślij wtyczkę → Zastąp obecną). (3) Ustawienia →
Avatar Capture: „Sprawdź połączenie" ma pokazać wersję skryptu 4; wkleić adres webhooka, Zapisz, „Wyślij zdarzenie testowe".
(4) Przejść raz /record-test/?c=TEST-1&n=Test%20Client na telefonie.

- Dwie branże, każda z własnym linkiem, pytaniami i formularzem:
  **/record** – agenci nieruchomości, **/record/home-services** – home services (hydraulicy, HVAC, dachy, sprzątanie…).
  Tryb testowy z panelem diagnostyki: **/record-test** i **/record-test/home-services**.
- Home services: 8 własnych pytań (hs1–hs3, hs8–hs12) + 7 wspólnych (q4–q7, q13–q15).
  Nagrania lektora dla hs* – tekst w tools/voice-batch-5.txt (ten sam głos co reszta).
- Klient wpisuje imię i nazwisko → instrukcja → kamera (główny tylny obiektyw, pion).
- Kontrola kadru na żywo (MediaPipe Pose w przeglądarce): zbliżenie od klatki i cała postać,
  ramka na ekranie, podpowiedzi głosem lektora (ElevenLabs), światło, poziom telefonu.
- Gdy kadr jest dobry: „Say Start” → rozpoznawanie hasła (Web Speech API, zapasowo: dowolne krótkie słowo)
  albo przycisk → odliczanie 3-2-1 → nagrywanie.
- Dwa ujęcia: zbliżenie (od klatki) i od pasa w górę.
- Wywiad: 15 pytań dla agentów nieruchomości – zbliżenie 1–7, od pasa 8–15; kolejne pytanie po 3 s ciszy,
  przy krótkiej odpowiedzi (< 12 s) jedno dopytanie „tell me more”; ujęcie kończy się samo po ostatnim pytaniu.
  Mikrofon w nagraniu wyciszany na czas pytania.
- Dane do treści: osobny plik dźwięku + spis odpowiedzi z czasami (answers-*.json) na Dysku;
  na końcu formularz „A few quick details” (można pominąć) → details.txt / details.json.
- Orientacja pion/poziom w ustawieniach (reguły kadru liczone względem wysokości kadru).
- Wyjście z kadru: ostrzeżenie po 1 s, przerwanie i powtórka po 3 s. Koniec: podniesiona ręka po minimum,
  przycisk albo limit czasu.
- Sprawdzenie nagrania (długość, kadr, głos, światło, jakość) → wysyłka na Dysk Google w kawałkach po 8 MB
  z wznawianiem (Google Apps Script) do Client Uploads/<imię>/01_Clone i 03_Questionnaire → drugie ujęcie → koniec.
- Klient nie widzi nazw narzędzi (bez wzmianek o dostawcach).
- Tryb testowy zapisuje na Dysku raport z każdego nagrania.

## Struktura

```
plugin/amp-avatar-capture/        kod wtyczki (to trafia do WordPressa)
  amp-avatar-capture.php          adresy /record i /record-test, konfiguracja
  includes/settings.php           Ustawienia → Avatar Capture (adres skryptu, webhook, generator linków, czasy)
  includes/events.php             powiadomienia: odbiór zdarzenia z aplikacji i wysyłka na webhook
  WEBHOOK.md                      format zdarzeń webhooka
  templates/app.php               ekrany aplikacji
  assets/app.js, app.css          logika i wygląd
  assets/audio/*.mp3              głos lektora (podpowiedzi i pytania)
  assets/keepawake.mp4            zapobiega wygaszaniu ekranu
  apps-script/Code.gs             skrypt Google: odbiór nagrań na Dysk
tools/build.sh                    pakuje wtyczkę do dist/*.zip
tools/voice-batch-*.txt           teksty lektora (dwie sesje nagrań ElevenLabs)
tools/split-voice.sh              dzieli nagranie lektora na pliki
```

## Budowanie

```
tools/build.sh   # -> dist/amp-avatar-capture-<wersja>.zip
```
