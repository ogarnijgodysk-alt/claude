# Avatar Capture: zdarzenia webhooka (v0.6.1)

Adres ustawia się w WordPressie: **Ustawienia → Avatar Capture → Powiadomienia (webhook)**.
Puste pole = wtyczka nic nie wysyła. Przycisk „Wyślij zdarzenie testowe" wysyła pełny przykład
(`event: "test"`), na którym Make może nauczyć się struktury danych.

## Jak to idzie

Przeglądarka klienta zgłasza zdarzenie WordPressowi (`admin-ajax.php?action=ampac_event`),
a WordPress wysyła je metodą `POST` z `Content-Type: application/json` na adres webhooka.
Adres webhooka nie jest widoczny dla klienta. Odbiornik ma odpowiedzieć kodem 2xx
(Make odpowiada `200 Accepted`); przy innym kodzie aplikacja ponawia do 3 razy.

## Kiedy

| `event` | Kiedy |
|---|---|
| `recording_completed` | Drugie nagranie jest na Dysku (zanim klient wypełni formularz i doda zdjęcia). |
| `photos_uploaded` | Klient wysłał zdjęcia: po nagraniu albo z linku „same zdjęcia". |
| `photos_skipped` | Klient kliknął „I'll send them later" i nie wysłał żadnego zdjęcia. Trzeba mu wysłać SMS-em link do zdjęć (ekran mu to zapowiada). |
| `photos_ai_looks` | Klient kliknął „I don't have good photos – create my looks with AI": zgadza się na ujęcia i stylizacje z AI na podstawie nagrania. Zdjęć nie będzie. |
| `test` | Przycisk w ustawieniach (tylko administrator). |

## Treść

```json
{
  "event": "photos_uploaded",
  "event_id": "3c82c0cf-9f8d-494e-8ed6-3bc5b853b49f",
  "sent_at": "2026-12-23T22:40:57+00:00",
  "test": false,
  "source": "amp-avatar-capture",
  "version": "0.6.0",
  "site": "https://aimodelspartners.com/",
  "client": {
    "id": "K-014",
    "name": "Mike Reynolds",
    "folder_name": "Mike Reynolds"
  },
  "path": "real-estate",
  "path_label": "Real estate",
  "photos_choice": "photos_now",
  "uploaded": {
    "videos": [
      { "shot": "Close-up", "file": "1-close-up 2026-12-23 14-05.mp4", "duration_sec": 312,
        "link": "https://drive.google.com/file/d/…/view", "check": "ok" },
      { "shot": "Waist up", "file": "2-waist-up 2026-12-23 14-05.mp4", "duration_sec": 298,
        "link": "https://drive.google.com/file/d/…/view", "check": "ok z uwagami" }
    ],
    "videos_count": 2,
    "photos_count": 6,
    "photos": ["IMG_2041.HEIC", "IMG_2042.jpg"],
    "details_form": "saved"
  },
  "links": {
    "client_folder": "https://drive.google.com/drive/folders/…",
    "clone_folder": "https://drive.google.com/drive/folders/…",
    "photos_folder": "https://drive.google.com/drive/folders/…",
    "questionnaire_folder": "https://drive.google.com/drive/folders/…"
  }
}
```

## Pola

- `event_id`: losowy identyfikator jednego wysłania. Do odsiewania powtórek po stronie odbiornika.
- `sent_at`: czas serwera WordPressa, UTC.
- `test`: `true` dla trybu testowego (`/record-test…`) i dla przycisku w ustawieniach. Scenariusz produkcyjny powinien takie zdarzenia pomijać.
- `client.id`: identyfikator z linku (`?c=`). Pusty tekst, gdy link nie miał identyfikatora.
- `client.name`: imię i nazwisko z linku (`&n=`) albo wpisane przez klienta.
- `client.folder_name`: nazwa folderu klienta w `Client Uploads`.
- `path`: `real-estate` albo `home-services`; `path_label`: to samo dla człowieka.
- `photos_choice`: którą drogą idzie klient: `photos_now` (wgrał zdjęcia), `photos_later` (przyśle później), `ai_looks` (stylizacje z AI na podstawie nagrania), `unknown` (w `recording_completed`, bo wybór jest po nagraniu). Ten sam wybór jest zapisany w `03_Questionnaire/photos-choice <data>.json` razem z tekstem opcji, którą klient widział.
- `uploaded.videos`: nagrania wysłane w tej wizycie. W linku „same zdjęcia" lista jest pusta. `check`: wynik automatycznej kontroli nagrania: `ok`, `ok z uwagami`, `do powtórki`.
- `uploaded.photos`: nazwy plików wysłanych w tej wizycie (najwyżej 30).
- `uploaded.details_form`: `saved`, `skipped` albo `unknown` (w `recording_completed` zawsze `unknown`, bo formularz jest po nagraniu; w linku „same zdjęcia" też `unknown`).
- `links.*`: foldery na Dysku. Pusty tekst, gdy w tej wizycie nic do danego folderu nie trafiło (np. `photos_folder` w `recording_completed`).

## Na co uważać

- Zdarzenie pochodzi z przeglądarki klienta, więc traktuj je jako sygnał „sprawdź folder", a nie dowód. Wtyczka przepuszcza tylko znane pola, przycina teksty i zostawia wyłącznie linki do `drive.google.com`.
- Powtórki są możliwe (ponowienie po błędzie sieci, klient wysyłający zdjęcia dwa razy). Przed akcją sprawdź, czy nie była już wykonana.
- Kolejność nie jest gwarantowana, gdy pierwsze wysłanie trzeba było ponowić.
- Gdy klient zamknie stronę przed końcem wysyłki, zdarzenia nie będzie. Mail „New recording" / „New photos" ze skryptu Google działa niezależnie.
- Bezpiecznik: najwyżej 30 zdarzeń na 10 minut z jednego adresu IP.
