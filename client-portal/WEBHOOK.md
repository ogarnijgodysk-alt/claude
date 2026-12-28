# Client Portal: zdarzenia na webhook

Wtyczka wysyła zdarzenia metodą `POST` na adres z **Portal klienta → Ustawienia → Adres webhooka**.
Pusty adres = nic nie wysyła (zdarzenia i tak zapisują się w dzienniku w Ustawieniach).

## Zasady

- Treść: JSON, `Content-Type: application/json; charset=utf-8`.
- Nagłówki: `X-AMPCP-Event` (nazwa zdarzenia) i `X-AMPCP-Signature: sha256=<hex>`,
  czyli HMAC SHA-256 surowej treści żądania sekretem z Ustawień („Sekret podpisu"). Sprawdzanie podpisu jest opcjonalne.
- Odbiornik odpowiada kodem 2xx w ciągu 10 sekund. Inna odpowiedź = ponowienie po 2, 10 i 30 minutach,
  potem zdarzenie czeka w dzienniku na ręczne „Wyślij ponownie".
- To samo zdarzenie może przyjść więcej niż raz (ponowienie). Pole `event_id` jest stałe dla zdarzenia: po nim usuwaj duplikaty.
- Czasy w UTC, format ISO 8601.

## Pola wspólne

```json
{
  "event": "video.approved",
  "event_id": "evt_Xk2…",
  "sent_at": "2026-12-23T22:50:53Z",
  "site": "https://aimodelspartners.com/",
  "client": {
    "id": 1,
    "ref": "CRM-7",
    "first_name": "Jane",
    "last_name": "Doe",
    "folder": "Jane Doe",
    "videos_url": "https://aimodelspartners.com/client/<token>/videos/",
    "footage_url": "https://aimodelspartners.com/client/<token>/footage/"
  }
}
```

`client.ref` to „Identyfikator" wpisany w panelu (np. numer z CRM). `videos_url` i `footage_url` to prywatne linki klienta:
nie wklejaj ich w miejsca publiczne.

## `video.approved` – klient zaakceptował film (zgoda na publikację)

```json
{
  "event": "video.approved",
  "video": { "id": 2, "title": "3 mistakes first-time buyers make", "is_pilot": false, "version": 1, "status": "approved", "source": "youtube", "youtube_id": "dQw4w9WgXcQ", "url": "https://www.youtube.com/watch?v=dQw4w9WgXcQ" },
  "feedback": {
    "decision": "approved",
    "consent_to_publish": true,
    "comment": "",
    "timed_notes": [],
    "pilot_answers": null,
    "decided_at": "2026-12-23T22:50:55Z"
  }
}
```

## `video.changes_requested` – klient prosi o zmiany

```json
{
  "event": "video.changes_requested",
  "video": { "id": 1, "title": "Why I became a realtor", "is_pilot": true, "version": 1, "status": "changes", "source": "file", "youtube_id": null, "url": "https://…/pilot.mp4" },
  "feedback": {
    "decision": "changes",
    "consent_to_publish": false,
    "comment": "Please slow down the intro.",
    "timed_notes": [
      { "seconds": 7, "time": "0:07", "text": "Caption has a typo" }
    ],
    "pilot_answers": { "sounds": "mostly", "content": "yes", "style": "change", "always_never": "Always mention Austin." },
    "decided_at": "2026-12-23T22:50:53Z"
  }
}
```

- `video.source` (od 0.2.0): `youtube`, `file` (plik MP4 z biblioteki mediów albo bezpośredni adres) albo `drive` (Dysk Google).
  `video.youtube_id` to identyfikator filmu na YouTubie albo `null`. `video.url` to adres do otwarcia filmu:
  dla YouTube'a `https://www.youtube.com/watch?v=<id>` albo `https://www.youtube.com/shorts/<id>`.
  Wersja 0.1.0 nie wysyłała pól `source` i `youtube_id`; reszta formatu jest bez zmian.
- `video.version` rośnie, gdy obsługa wgra poprawioną wersję albo cofnie decyzję; klient decyduje wtedy od nowa.
- `timed_notes`: uwagi przypięte do momentu filmu (pliki MP4 i YouTube, nie Dysk). Lista może być pusta.
- `pilot_answers` jest wypełnione tylko dla filmu pilotażowego, także przy akceptacji:
  `sounds` i `content`: `yes` / `mostly` / `no`; `style`: `love` / `ok` / `change`; `always_never`: tekst (może być pusty).

## `materials.uploaded` – klient przysłał materiały

Jedno zdarzenie na paczkę (jedno kliknięcie „Send"), po zakończeniu wysyłki.

```json
{
  "event": "materials.uploaded",
  "upload": {
    "batch_id": "b_fALYmoebN05VNbc3t2Itrz4C",
    "complete": true,
    "note": "New listing at 12 Oak St.",
    "has_voice_note": true,
    "file_count": 4,
    "total_bytes": 7140363,
    "folder_path": "Client Uploads/Jane Doe/04_Materials",
    "folder_url": "https://drive.google.com/drive/folders/…",
    "files": [
      { "name": "2026-12-23 2250 photo1.jpg", "mime": "image/jpeg", "size": 56792, "kind": "photo", "drive_file_id": "1AbC…", "drive_url": "https://drive.google.com/file/d/1AbC…/view" }
    ],
    "started_at": "2026-12-23T22:50:58Z"
  }
}
```

- `kind`: `photo`, `video`, `audio` albo `voice` (głosówka nagrana na stronie).
- `note` to notka tekstowa klienta; jej kopia leży też na Dysku jako `… note.txt`. Paczka może zawierać samą notkę (`file_count: 0`).
- `complete: false`: klient zamknął stronę przed końcem; po 30 minutach bez nowych plików wtyczka zgłasza to, co doszło.
  Jeśli klient potem dokończy tę samą paczkę, przyjdzie drugie zdarzenie z tym samym `batch_id`, `complete: true`
  i pełną listą plików (inne `event_id`). Odbiornik powinien wtedy zastąpić poprzedni stan paczki, a nie dopisywać.
- Zamykanie przerwanych paczek korzysta z WP-Cron, więc może się opóźnić do najbliższej wizyty na stronie.

## `test`

Przycisk „Wyślij zdarzenie testowe" wysyła `{ "event": "test", "event_id", "sent_at", "site" }` bez pola `client`.
