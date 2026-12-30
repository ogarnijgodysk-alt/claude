# Client Portal: zdarzenia na webhook i wejście dla automatu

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
    "footage_url": "https://aimodelspartners.com/client/<token>/footage/",
    "scripts_url": "https://aimodelspartners.com/client/<token>/scripts/"
  }
}
```

`client.ref` to „Identyfikator" wpisany w panelu (np. numer z CRM). `videos_url`, `footage_url` i `scripts_url` (od 0.3.0)
to prywatne linki klienta: nie wklejaj ich w miejsca publiczne.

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

## `script_approved` – klient zaakceptował scenariusz

Od 0.3.0. Jedno zdarzenie na scenariusz, także gdy klient kliknął „Approve all" (wtedy `approved_all: true`
i tyle zdarzeń, ile scenariuszy zaakceptował).

```json
{
  "event": "script_approved",
  "script": { "id": 14, "number": 3, "title": "Three mistakes first-time buyers make", "batch": "Month 1", "external_id": "m1-03", "version": 1, "status": "approved" },
  "feedback": {
    "decision": "approved",
    "comment": "",
    "approved_all": false,
    "decided_at": "2026-12-30T12:21:06Z"
  }
}
```

## `script_feedback` – klient napisał, co zmienić w scenariuszu

```json
{
  "event": "script_feedback",
  "script": { "id": 15, "number": 4, "title": "Why your quote is higher than the neighbor's", "batch": "Month 1", "external_id": "m1-04", "version": 1, "status": "changes" },
  "feedback": {
    "decision": "changes",
    "comment": "I never say \"dream home\". Please mention the free estimate at the end.",
    "approved_all": false,
    "decided_at": "2026-12-30T12:20:41Z"
  }
}
```

- Klienta wskazuje wspólne pole `client` (`client.ref` = identyfikator z panelu, `client.id` = numer we wtyczce).
- `script.number` to numer scenariusza widoczny dla klienta („Script 4"). `script.id` jest stały i jednoznaczny w całej wtyczce.
- `script.external_id` i `script.batch` to wartości podane przy dodawaniu (puste teksty, jeśli ich nie było).
- `script.version` rośnie, gdy przyjdzie poprawiona treść albo obsługa cofnie decyzję; klient decyduje wtedy od nowa
  i przyjdzie kolejne zdarzenie dla tego samego `script.id` z wyższą wersją.
- `feedback.comment` to treść pola „What to change" (zwykły tekst, do 4000 znaków, znaczniki HTML usunięte);
  przy akceptacji jest pusty.
- Nazwy tych dwóch zdarzeń mają podkreślnik (`script_approved`), a zdarzeń filmów kropkę (`video.approved`): tak zostały zamówione.

## Wejście: scenariusze (automat → wtyczka)

Od 0.3.0. Automat może wstawić klientowi paczkę scenariuszy bez klikania w panelu.

- Adres: `POST https://aimodelspartners.com/wp-json/ampcp/v1/scripts` (dokładny adres jest w Ustawieniach).
- Nagłówki: `Content-Type: application/json` i `X-AMPCP-Key: <klucz z Ustawień → Wejście dla automatu>`.
  Brak klucza albo zły klucz = `401`. Klucz podany w adresie nie jest przyjmowany.

```json
{
  "client_ref": "CRM-7",
  "batch": "Month 1",
  "scripts": [
    { "external_id": "m1-01", "number": 1, "title": "Three mistakes first-time buyers make", "hook": "Most first-time buyers lose money before they even see a house.", "body": "Mistake one: …\n\nMistake two: …" },
    { "external_id": "m1-02", "number": 2, "title": "What staging really costs", "body": "…" }
  ]
}
```

| Pole | Wymagane | Opis |
|---|---|---|
| `client_ref` albo `client_id` | tak, jedno z nich | `client_ref` = „Identyfikator" klienta z panelu; `client_id` = numer klienta we wtyczce (z adresu strony klienta w panelu). |
| `batch` | nie | Nazwa paczki dla obsługi i zdarzeń, do 100 znaków. Klient jej nie widzi. |
| `scripts` | tak | Od 1 do 50 scenariuszy. |
| `scripts[].title` | tak | Tytuł, do 190 znaków. |
| `scripts[].body` | tak | Treść do czytania, do 20 000 znaków. Podziały linii zostają. |
| `scripts[].hook` | nie | Pierwsze zdanie, do 1000 znaków. |
| `scripts[].number` | nie | Numer widoczny dla klienta. Bez niego: kolejny wolny numer klienta. |
| `scripts[].external_id` | nie, ale zalecane | Stały identyfikator scenariusza po stronie automatu, do 100 znaków. |

Wszystkie teksty są zapisywane jako zwykły tekst (znaczniki HTML są usuwane).

Odpowiedź `200`:

```json
{
  "ok": true,
  "client": { "id": 1, "ref": "CRM-7" },
  "scripts_url": "https://aimodelspartners.com/client/<token>/scripts/",
  "created":   [ { "id": 14, "number": 1, "title": "…", "batch": "Month 1", "external_id": "m1-01", "version": 1, "status": "review", "decided_at": null } ],
  "updated":   [],
  "unchanged": []
}
```

- `scripts_url` to prywatny link klienta do strony „Your scripts", gotowy do wysłania w SMS-ie.
- **Ponowienie jest bezpieczne, jeśli podajesz `external_id`.** Ten sam `external_id` z tą samą treścią trafia do `unchanged`
  i nic się nie zmienia. Ze zmienioną treścią (tytuł, hook albo treść) trafia do `updated`: wersja rośnie o 1, status wraca
  do `review`, a klient decyduje od nowa. Scenariusze bez `external_id` są zawsze dodawane jako nowe.
- Paczka wchodzi cała albo wcale: jeden błędny scenariusz odrzuca całe żądanie i nic nie jest zapisywane.
- Wtyczka nie wysyła klientowi żadnej wiadomości. SMS z linkiem wysyła automat.

Błędy mają postać `{ "ok": false, "code": "…", "message": "…" }` (błąd klucza: standardowa odpowiedź WordPressa z `code: "ampcp_unauthorized"`):

| Kod HTTP | `code` | Kiedy |
|---|---|---|
| 401 | `ampcp_unauthorized` | Brak albo zły `X-AMPCP-Key`. |
| 400 | `no_client` | Nie podano `client_ref` ani `client_id`. |
| 404 | `no_client` | Nie ma takiego klienta. |
| 409 | `ambiguous_client` | Dwóch klientów ma ten sam `client_ref`: użyj `client_id`. |
| 409 | `client_mismatch` | Podano `client_id` i `client_ref`, które wskazują różnych klientów. |
| 400 | `no_scripts` | Brak albo pusta lista `scripts`. |
| 400 | `too_many` | Więcej niż 50 scenariuszy w jednym żądaniu. |
| 400 | `bad_script` | Scenariusz bez tytułu albo treści, albo powtórzony `external_id`; pole `index` wskazuje, który (od 0). |

### Statusy scenariuszy klienta

`GET /wp-json/ampcp/v1/scripts?client_ref=CRM-7` (albo `?client_id=1`) z tym samym nagłówkiem `X-AMPCP-Key` zwraca
`{ "ok": true, "client": {…}, "scripts_url": "…", "scripts": [ { "id", "number", "title", "batch", "external_id", "version", "status", "decided_at" } ] }`.
`status`: `review` (czeka na klienta), `approved`, `changes`. Treści uwag są w zdarzeniach `script_feedback` i w panelu.

## `test`

Przycisk „Wyślij zdarzenie testowe" wysyła `{ "event": "test", "event_id", "sent_at", "site" }` bez pola `client`.
