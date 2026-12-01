# Lejek – wtyczka WordPress (wersja 0.2.0)

Zastępuje OptimizePress w tym, czego potrzebujemy: produkty z płatnością Stripe, zamówienia na żywo,
licznik miejsc liczony z prawdziwych zamówień, statystyki lejka, piksel Meta i Microsoft Clarity.

Makieta całości: https://claude.ai/artifact/DRj7mReKv6QaAv3gy4k1WG

## Co jest w tej wersji

- **Produkty** (Lejek → Produkty): cena, waluta, limit sprzedaży na miesiąc, rezerwacje na kolejny miesiąc.
  Produkt i cena zakładają się w Stripe same (osobno w trybie testowym i na żywo).
- **Kasa Stripe**: link `/?lejek_checkout=adres-produktu` otwiera płatność Stripe (karta, Apple Pay, Google Pay,
  Link). Zbieramy telefon klienta, bo do niego dzwonicie. Karta zapisuje się w Stripe pod upsell jednym kliknięciem.
- **Zamówienia na żywo** (Lejek → Zamówienia): lista odświeża się sama, powiadomienie w przeglądarce i e-mail
  o każdym zamówieniu, statusy „do telefonu / po rozmowie / zrealizowane / zwrot”, notatki, eksport CSV.
  Zwroty robi się w panelu Stripe; wtyczka sama oznacza wtedy zamówienie jako zwrot i zwalnia miejsce.

## Klucz Stripe (Restricted key)

Utwórz w Stripe klucz z ograniczonymi uprawnieniami, osobny dla każdej domeny, i ogranicz go do adresu IP
serwera (adres znajdziesz w Stripe → Developers → Logs przy zapytaniu wysłanym przez wtyczkę).

| Uprawnienie | Ustawienie |
|---|---|
| Checkout Sessions | Write |
| Products | Write |
| Prices | Write |
| Balance | Read |
| Payment Intents | Write – dopiero z upsellem |
| Customers | Read – dopiero z upsellem |
| Payment Methods | Read – dopiero z upsellem |

Wszystko inne: None. Zwrotów (Refunds) wtyczka nie potrzebuje.
- **Strona podziękowania**: krótki kod `[lejek_thankyou]`. Pokazuje zamówienie, wysyła zdarzenie Purchase
  do piksela Meta i oznacza zakup w Clarity.
- **Statystyki** (Lejek → Statystyki): przychód, zamówienia, odwiedzający, konwersja, lejek (wejścia → kasa →
  płatność), źródła ruchu z `utm_source`, miejsca w miesiącu.
- **Pusta strona**: pole „Lejek: Pusta strona” przy edycji strony usuwa nagłówek, stopkę i style motywu.
  Do stron sprzedażowych wklejonych jako „Własny HTML”. Obok: „Ukryj przed Google” (noindex) dla stron podglądowych.
- **Połączenie z Claude** (od 0.2.0): Claude z czatu tworzy i zmienia strony, ustawia stronę główną, dodaje produkty
  z cenami i pokazuje statystyki. Opis niżej.
- **Kilka domen, jedno konto Stripe**: każda domena ma swój webhook, a wtyczka ignoruje płatności z innych domen.

## Instalacja

1. Pobierz `lejek-0.2.0.zip`.
2. WordPress → **Wtyczki → Dodaj nową → Wyślij wtyczkę na serwer** → wybierz plik → **Zainstaluj** → **Włącz**.
   Aktualizacja ze starszej wersji: wgraj nowy plik tak samo i kliknij **Zastąp obecną wersją wgraną**.
   Ustawienia, klucze i zamówienia zostają.
3. **Ustawienia → Ogólne → Strefa czasowa**: ustaw *Nowy Jork*. Licznik miejsc liczy miesiące według tej strefy,
   tak jak strona sprzedażowa.

Wymagania: WordPress 6.0+, PHP 7.4+. Wersję sprawdzisz w **Narzędzia → Zdrowie witryny → Informacje**
(sekcje „WordPress” i „Serwer”).

## Stripe – zacznij od trybu testowego

1. Stripe → **Developers → API keys** (przełącznik „Test mode” włączony) → skopiuj *Secret key* `sk_test_…`
   → wklej w **Lejek → Ustawienia → Klucz tajny – test**.
2. Stripe → **Developers → Webhooks → Add endpoint**. Adres skopiuj z Lejek → Ustawienia (sekcja Webhook).
   Zdarzenia: `checkout.session.completed`, `checkout.session.async_payment_succeeded`, `charge.refunded`.
   Skopiuj *Signing secret* `whsec_…` → **Sekret webhooka – test**.
3. **Zapisz ustawienia**, potem **Sprawdź połączenie ze Stripe**. Zobaczysz nazwę konta, kraj i walutę wypłat.
4. Stripe → **Settings → Customer emails** → włącz e-maile o udanych płatnościach (klient dostaje potwierdzenie).

## Produkt „Done For You: AI Creator”

Lejek → Produkty → **Dodaj produkt**:

- tytuł: `Done For You: AI Creator`
- cena: `47.00`, waluta `USD`
- adres w linku: `ai-creator`
- limit sprzedaży na miesiąc: `7`, rezerwacje na następny miesiąc: tak

Opublikuj. Pod spodem pojawi się link do kasy.

## Strona podziękowania

1. **Strony → Dodaj**: tytuł np. `Thank you`, dodaj blok **Krótki kod** z treścią `[lejek_thankyou]`. Opublikuj.
2. **Lejek → Ustawienia → Strona podziękowania**: wybierz tę stronę.
3. Wpisz Wasz numer: `+1 (332) 241-5600`. Klient zobaczy go jako „Save our number”.

Własna treść (opcjonalnie):

```
[lejek_thankyou]
<h2>You're in, {first_name}!</h2>
<p>Order #{order}: {product}, {amount}. Receipt sent to {email}.</p>
<p>We'll call you from {company_phone} to schedule your Model Reveal Call.</p>
[/lejek_thankyou]
```

## Strona sprzedażowa (przeniesienie z OptimizePress)

1. **Strony → Dodaj** → tytuł → blok **Własny HTML** → wklej kod strony od `START` do `END`.
2. Ostatni blok `<script> … </script>` zamień na ten z pliku `przyklady/aivirtualmodelagency-skrypt.html`
   (link do kasy i licznik miejsc biorą się wtedy z wtyczki).
3. W panelu bocznym strony zaznacz **Lejek: Pusta strona**. Opublikuj.
4. **Ustawienia → Czytanie → Strona główna wyświetla: Statyczną stronę** → wybierz tę stronę.

Piksel Meta: jeśli nie masz go w innej wtyczce, wpisz ID w Lejek → Ustawienia i zaznacz „Wstaw kod piksela”.

## Test przed uruchomieniem

Otwórz stronę, kliknij przycisk i zapłać kartą `4242 4242 4242 4242` (dowolna przyszła data, CVC `123`).
Po płatności:

- wracasz na stronę podziękowania z numerem zamówienia,
- przychodzi e-mail o zamówieniu (jeśli nie przychodzi, zainstaluj np. WP Mail SMTP),
- zamówienie jest w Lejek → Zamówienia,
- licznik miejsc na stronie pokazuje o jedno miejsce mniej.

## Uruchomienie na żywo

Klucz `sk_live_…` i osobny webhook w trybie live (te same zdarzenia, sekret do pola „Sekret webhooka – na żywo”),
potem w Ustawieniach przełącz na **Na żywo**.

Przed startem uzupełnij w stopce linki `[LINK-TERMS]`, `[LINK-PRIVACY]`, `[LINK-REFUND]`. Stripe przy weryfikacji
konta sprawdza, czy strona ma regulamin i politykę zwrotów.

## Połączenie z Claude

Claude działa na osobnym kluczu, bez hasła administratora.

1. **Lejek → Ustawienia → Połączenie z Claude → Utwórz klucz dla Claude.** Klucz pokazuje się tylko raz.
2. Claude pokaże w czacie bezpieczny formularz. Wklej klucz tam, nie w wiadomości.
3. W sekcji **Na co pozwalasz** zaznacz, co Claude może robić:

| Uprawnienie | Domyślnie |
|---|---|
| Podgląd: strony, produkty, statystyki | tak |
| Tworzenie i edycja stron (jako szkic) | tak |
| Publikowanie stron i zmiany na opublikowanych stronach | tak |
| Ustawianie strony głównej | tak |
| Produkty i ceny (zakładają się też w Stripe) | tak |
| Zamówienia z danymi klientów (imię, e-mail, telefon) | nie |

Claude nigdy nie może: usuwać stron ani produktów, zmieniać kluczy Stripe i ustawień wtyczki, robić zwrotów,
instalować wtyczek ani zarządzać użytkownikami. Przed każdą zmianą na żywo pyta w czacie.

Bezpieczeństwo:

- W bazie zapisuje się tylko skrót klucza (SHA-256), nie sam klucz.
- Klucz działa wyłącznie w adresach `/lejek/v1/agent/…`. Nie otwiera panelu WordPressa ani reszty jego API.
- Każde użycie trafia do **Dziennika** pod uprawnieniami: kto, kiedy, co zmienił.
- **Odłącz Claude** albo **Utwórz nowy klucz** od razu unieważnia stary klucz.
- Po 20 błędnych próbach z jednego adresu IP wtyczka blokuje go na 15 minut. Limit: 120 zapytań na minutę.
- Klucz traktuj jak hasło: strona z kodem JavaScript działa w przeglądarce każdego, kto ją otworzy,
  także administratora.
- Zmiany treści stron WordPress zapisuje w **Wersjach** strony, więc da się je cofnąć.

Adresy (dla Claude), nagłówek `X-Lejek-Token: lejek_…`:

| Metoda | Adres | Co robi |
|---|---|---|
| GET | `/?rest_route=/lejek/v1/agent/site` | informacje o stronie, strona główna, tryb Stripe, uprawnienia |
| GET / POST | `/?rest_route=/lejek/v1/agent/pages` | lista stron / nowa strona (`title`, `html` albo `html_base64`, `slug`, `status` draft/publish, `password`, `blank`, `noindex`) |
| GET / POST | `/?rest_route=/lejek/v1/agent/pages/{id}` | treść strony / zmiana (te same pola) |
| POST | `/?rest_route=/lejek/v1/agent/front-page` | strona główna (`page_id`, 0 = najnowsze wpisy) |
| GET / POST | `/?rest_route=/lejek/v1/agent/products` | lista / nowy produkt (`title`, `price`, `currency`, `slug`, `limit`, `reservations`, `thankyou_page`, `status`) |
| POST | `/?rest_route=/lejek/v1/agent/products/{id}` | zmiana produktu |
| GET | `/?rest_route=/lejek/v1/agent/stats&days=30` | statystyki |
| GET | `/?rest_route=/lejek/v1/agent/orders` | zamówienia (wymaga zgody „Zamówienia z danymi klientów”) |
| GET | `/?rest_route=/lejek/v1/agent/log` | dziennik |

Nowa strona domyślnie jest szkicem i „pustą stroną”. Nowy produkt domyślnie jest ukryty (`draft`).

## Następne kroki

- upsell jednym kliknięciem (np. wideo od zespołu) po płatności,
- wskaźniki z Microsoft Clarity przez API w Statystykach,
- kreator lejków i strony (lead magnet, order bump, downsell),
- aktualizacje wtyczki prosto z GitHuba.

## Budowanie pliku ZIP

```bash
./build.sh
```

Plik pojawi się w `dist/`.
