# Lejek – wtyczka WordPress (wersja 0.6.4)

Zastępuje OptimizePress i Fillout w tym, czego potrzebujemy: produkty z płatnością Stripe, ankiety z zapisem leadów
i wysyłką do Make, kalendarz rozmów, zamówienia na żywo, licznik miejsc liczony z prawdziwych zamówień, statystyki lejka,
piksel Meta i Microsoft Clarity.

Makieta całości: https://claude.ai/artifact/DRj7mReKv6QaAv3gy4k1WG

## Co jest w tej wersji

- **Ankiety** (od 0.4.0, Lejek → Ankiety): jak Fillout – ekran startowy i jedno pytanie na ekran (wybór, tekst,
  e-mail, telefon). Ankieta ma własny adres `/?lejek_form=adres-ankiety` albo krótki kod `[lejek_form id="adres"]`.
  Odpowiedzi zapisują się w trakcie (widać, na którym pytaniu ludzie rezygnują), boty są odsiewane.
  Ankiety tworzy i zmienia Claude z czatu. Opis niżej.
- **Wysyłka leadów do Make** (od 0.4.0): zgłoszenie idzie w tym samym formacie co z Fillout (te same numery pytań),
  więc obecne scenariusze działają bez przerabiania. Nieudane wysyłki wtyczka ponawia (po 2, 10 i 30 minutach).
- **Kalendarz rozmów** (od 0.4.0, Lejek → Kalendarz): wybór godziny na stronie podziękowania, limit osób na godzinę,
  przycisk „Call me as soon as possible”, e-mail z potwierdzeniem i plikiem do kalendarza, prywatny link dla osoby,
  która dzwoni (blokowanie godzin bez logowania). Opis niżej.
- **Kalendarz Michała, bot Telegram i Zoom** (od 0.5.0): tydzień ze wszystkimi spotkaniami pod tajnym linkiem
  (bez logowania), dodawanie, przekładanie i odwoływanie spotkań – też z Telegrama wiadomością („przełóż Jan czw 10 ET”).
  Gdy brak miejsca, Lejek proponuje najbliższe wolne godziny. Do każdego spotkania link Zoom tylko dla Michała. Opis niżej.
- **Leady** (od 0.4.0, Lejek → Leady): wszystkie zgłoszenia z odpowiedziami, terminem rozmowy i stanem wysyłki do Make,
  eksport CSV.

- **Produkty** (Lejek → Produkty): cena, waluta, limit sprzedaży na miesiąc, rezerwacje na kolejny miesiąc.
  Produkt i cena zakładają się w Stripe same (osobno w trybie testowym i na żywo).
- **Subskrypcje** (od 0.3.0): płatność co tydzień / miesiąc / rok, opcjonalna opłata startowa i opóźniony start
  płatności cyklicznej (np. po 30 dniach). Odnowienia, nieudane płatności i rezygnacje widać w Zamówieniach,
  a w Statystykach aktywne subskrypcje i przychód miesięczny (MRR). Opis niżej.
- **Link jednorazowy** (od 0.3.0): indywidualna oferta dla jednego klienta – link z losową końcówką działa
  tylko do pierwszej opłaconej płatności.
- **Kasa Stripe**: link `/?lejek_checkout=adres-produktu` otwiera płatność Stripe (karta, Apple Pay, Google Pay,
  Link). Zbieramy telefon klienta, bo do niego dzwonicie. Karta zapisuje się w Stripe pod upsell jednym kliknięciem.
- **Zamówienia na żywo** (Lejek → Zamówienia): lista odświeża się sama, powiadomienie w przeglądarce i e-mail
  o każdym zamówieniu, statusy „do telefonu / po rozmowie / zrealizowane / zwrot”, notatki, eksport CSV.
  Zwroty robi się w panelu Stripe; wtyczka sama oznacza wtedy zamówienie jako zwrot i zwalnia miejsce.

## Klucz Stripe (Restricted key)

Utwórz w Stripe klucz z ograniczonymi uprawnieniami, osobny dla każdej domeny, i ogranicz go do adresu IP
serwera (instrukcja w sekcji „Bezpieczeństwo”).

| Uprawnienie | Ustawienie |
|---|---|
| Checkout Sessions | Write |
| Products | Write |
| Prices | Write |
| Balance | Read |
| Payment Intents | Write – z upsellem albo do opisu płatności abonamentu (od 0.6.2) |
| Invoices | Read – do opisu płatności abonamentu (od 0.6.2, opcjonalnie) |
| Customers | Read – dopiero z upsellem |
| Payment Methods | Read – dopiero z upsellem |

Wszystko inne: None. Zwrotów (Refunds) wtyczka nie potrzebuje. Subskrypcje działają na tych samych
uprawnieniach – odnowienia i rezygnacje przychodzą przez webhook.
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

1. Pobierz `lejek-0.3.0.zip`.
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
   Zdarzenia: `checkout.session.completed`, `checkout.session.async_payment_succeeded`, `charge.refunded`,
   `invoice.paid`, `invoice.payment_failed`, `customer.subscription.updated`, `customer.subscription.deleted`
   (cztery ostatnie są dla subskrypcji – przy aktualizacji z 0.2 dodaj je w istniejącym webhooku).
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

## Subskrypcje

Lejek → Produkty → produkt → **Rodzaj płatności: Subskrypcja**:

- **Pobieraj co** – np. 1 mies., 3 mies., 1 rok (Stripe pozwala maks. na 3 lata).
- **Opłata startowa** – pobierana od razu przy zakupie, np. budowa strony. Puste = bez opłaty.
- **Pierwsza płatność cykliczna po … dniach** – np. 30: dziś tylko opłata startowa, abonament od 31. dnia.
  0 = abonament pobierany od razu.

Ważne:

- Zmiana ceny dotyczy tylko nowych subskrybentów. Obecni płacą dalej po starej cenie.
- Anulujesz subskrypcję w panelu Stripe (przycisk „Otwórz subskrypcję w Stripe” w zamówieniu).
  Zwrot nie anuluje subskrypcji – wtyczka o tym przypomina w notatce.
- **Portal klienta**: Stripe → Settings → Billing → Customer portal → włącz *Login link* i wklej go
  w Lejek → Ustawienia. Klient sam zrezygnuje albo zmieni kartę; link pokazujemy na stronie podziękowania.
  W USA (np. Kalifornia) prawo wymaga łatwej rezygnacji online i jasnych warunków odnowienia przed zakupem –
  kasa Stripe pokazuje warunki, a portal daje rezygnację.
- Stripe → Settings → Billing: włącz e-maile o nieudanych płatnościach i automatyczne ponawianie.
- Stripe pobiera za subskrypcje dodatkową prowizję (Stripe Billing) – sprawdź aktualną stawkę w cenniku Stripe.
- Przed startem zrób testową subskrypcję kartą `4242 4242 4242 4242` – szczególnie wariant
  „opłata startowa + start po X dniach”.

## Opis płatności w Stripe (od 0.6.2)

Każda płatność z kasy Lejka ma w Stripe (Płatności → kolumna „Description”) nazwę produktu, np.
„AI Marketing Growth – Starter – Royce Howard”. Przy produktach dla jednego klienta od razu widać, czyj link
został otwarty i opłacony (albo czyja płatność się nie udała). Nazwa trafia też do metadanych (`lejek_name`).

- **Płatność jednorazowa**: opis ustawia sama kasa, bez dodatkowych uprawnień klucza.
- **Abonament**: kasa Stripe nie pozwala ustawić opisu płatności faktury, więc wtyczka dopisuje go po zdarzeniu
  `invoice.paid` albo `invoice.payment_failed` (także przy odnowieniach). Potrzebne uprawnienia klucza: Payment Intents
  Write i Invoices Read. Bez nich abonament działa normalnie, tylko wiersz płatności zostaje bez opisu
  (opis ma wtedy sama subskrypcja).

## Link jednorazowy (oferta dla jednego klienta)

Przy produkcie zaznacz **Link jednorazowy** i zostaw puste „Adres w linku” – wtyczka doda losową końcówkę
(np. `/?lejek_checkout=ken-website-build-7f3k2a`). Link działa do pierwszej opłaconej płatności, potem klient
zobaczy „This payment link has already been used”. Taki produkt nie liczy się do „Miejsc w miesiącu”.

## Ankiety (od 0.4.0)

Najprościej: napisz do Claude, jaką ankietę chcesz. Claude tworzy ją jako szkic i podaje link do podglądu,
publikuje po Twoim OK. W panelu: **Lejek → Ankiety** (podgląd pytań, wyniki z 30 dni, definicja w JSON dla zaawansowanych).

- **Adres ankiety**: `https://twoja-domena/?lejek_form=adres-ankiety` – sama ankieta, bez nagłówka i stopki motywu.
  Ten adres wstawiasz w przyciski na stronie sprzedażowej zamiast linku do Fillout.
- **Szkic** widzi tylko zalogowany administrator; zgłoszenia ze szkicu zapisują się, ale nie idą do Make
  i nie wysyłają zdarzeń do piksela Meta.
- **Zdarzenia piksela Meta** (ustawiane w ankiecie, np. Purchase w USD): przy rozpoczęciu ankiety, po wysłaniu
  ankiety przez każdego (`complete`, od 0.4.7), po wysłaniu z kwalifikującą odpowiedzią (np. budżet od $500) i po umówieniu rozmowy lub prośbie o telefon. Każde zdarzenie
  leci raz na osobę. Uwaga: Meta pokazuje te kwoty jako przychód, więc ROAS w reklamach jest zawyżony.
  Piksel musi być na stronie (Lejek → Ustawienia → ID piksela i „Wstaw kod piksela”).
- **Clarity** nie nagrywa wpisywanych danych (imię, e-mail, telefon są maskowane).
- **Ochrona przed botami**: ukryte pole-pułapka, minimalny czas wypełniania, limity prób z jednego adresu IP.
  Boty widać w Lejek → Leady → Boty; nie idą do Make.

### Bez piksela Meta dla wybranych odpowiedzi (od 0.6.3)

Zdarzenia z `events` (np. Purchase za wysłanie i umówienie) uczą reklamy, kogo szukać. Żeby nie uczyły się szukać osób
bez budżetu albo spoza branży, w `events.block` podaj odpowiedzi, przy których wtyczka **nie wysyła** zdarzeń do Meta:

```json
"events": { "name": "Purchase", "complete": 200, "booking": 400,
  "block": [ { "question": "6vuMtdXVQpUS9tqe8goN3a", "options": ["Nothing right now - I'd need to save up first"] } ] }
```

Taki lead normalnie trafia do Make, CRM i kalendarza, a w Clarity widać jego kroki; tylko piksel Meta milczy
(wysłanie i umówienie rozmowy). Reguły są sprawdzane przy zapisie (pytanie musi być pytaniem wyboru, odpowiedzi muszą
w nim istnieć). Panel ankiety pokazuje je pod „Zdarzenia piksela”.

### Prośby o telefon: wynik rozmowy (od 0.6.7)

W kalendarzu Michała każda prośba „Call me as soon as possible” ma na pasku ✓, a w karcie sekcję „Po telefonie – co dalej?”:

- **🟢 Follow-up na…** – data, godzina, strefa; zielone spotkanie, prośba znika z listy.
- **💰 Kupił** – `outcome = won`, prośba znika z listy (z potwierdzeniem).
- **📵 Nie odebrał** – licznik `call_tries` i czas `call_tried_at`; osoba zostaje na liście z dopiskiem „nie odebrał ×N”, także po 7 dniach, dopóki ostatnia próba jest z ostatnich 7 dni.
- **🗑 Usuń z listy** – np. już umówiony inaczej albo niezainteresowany (bez oceny wyniku).
- „📅 Umów rozmowę” działa jak dotąd.

Nowe kolumny leada (baza w wersji 9): `outcome`, `call_tries`, `call_tried_at`. API dla Claude pokazuje `asap_done`, `outcome`, `call_tries`; w szczegółach leada w WordPressie jest „Wynik”.

### Telegram: kopie do automatu ofert (od 0.6.6)

Ten sam bot obsługuje dwie rzeczy w jednym czacie: kalendarz (Lejek) i oferty (osobny scenariusz Make).

- Webhook `/wp-json/lejek/v1/telegram` po sprawdzeniu sekretu Telegrama bierze surowe body (`$request->get_body()`) i dla aktualizacji z polem `message` z czatów z listy „kopie do Make” wysyła je **bez zmian** na webhook Make ze stałej `Lejek_Telegram::FWD_URL` (`wp_remote_post`, `blocking => false`, `timeout => 2`). Domyślnie lista to czat Michała `5272116036`; czat Marka dopisuje się w Lejek → Kalendarz → Bot Telegram.
- Kopia idzie raz na `update_id` (Telegram czasem ponawia). Przyciski (`callback_query`) nie są kopiowane. Błąd wysyłki nie zmienia działania Lejka.
- Adres kopii musi być `https://hook.<region>.make.com/…`, inny jest ignorowany.
- Wiadomości o ofertach Lejek ignoruje (nie odpisuje „nie rozumiem”): odpowiedź (reply) na PDF lub brief oferty, `/oferta`, `/oferty`, `/zasady`, `/usun` (też bez ukośnika), „zrób ofertę…”, „nagranie gotowe”, „nie sprzedałem/am”, „sprzedane”. Dlatego `oferta` nie jest już skrótem follow-upu, a `usuń` skrótem odwołania (zostają `followup` i `odwołaj`).
- Czat z listy kopii, który nie ma dostępu do kalendarza, dostaje tylko kopię do Make – kalendarz mu nie odpisuje.
- Lejek nie zapisuje treści odebranych wiadomości (w dzienniku są tylko wykonane akcje).

### Okno rezerwacji w dniach roboczych (od 0.6.10)

W ustawieniach kalendarza (Lejek → Kalendarz → Godziny) pole „najdalej N dni roboczych do przodu” (domyślnie 2). Liczone są tylko zaznaczone dni pracy: przy pon–pt i 2 dniach klient w czwartek widzi czwartek, piątek i poniedziałek, a w piątek, sobotę i niedzielę – poniedziałek i wtorek. Wyprzedzenie („najwcześniej za … godz.”) działa jak dotąd. 0 = stare okno w godzinach.

### Czy klient otworzył link do płatności (od 0.6.9)

Każda osoba dostaje własny produkt i stronę z ofertą, więc wtyczka pokazuje dla każdego linku osobno:

- **👀 otwarcia** strony z ofertą (strona z linkiem `?lejek_checkout=<produkt>` albo `[lejek_buy_url product="…"]`, albo o tym samym adresie co produkt) – z przeglądarki, bez zalogowanych redaktorów, jedno na osobę na 30 minut,
- **💳 rozpoczęte płatności** – kliknięcia przycisku kasy (otwarcie strony płatności Stripe),
- **✅ zakupy**.

Widać to w kolumnie listy produktów i w API (`GET products` → `funnel`: views, visitors, first_view, last_view, checkout_starts, first_checkout, last_checkout, purchases, last_purchase; czasy w UTC). Liczy z zapisanych już wcześniej zdarzeń, więc działa też dla starszych linków.

### Rozgałęzienie ankiety i ścieżki (od 0.6.8)

Jedna ankieta może mieć różne pytania dla różnych osób, bez wydłużania jej:

- `show_if` przy pytaniu: `{"question": "<id wcześniejszego pytania wyboru>", "options": ["…"]}`. Pytanie widać tylko przy tych odpowiedziach. Ukryte pytania nie są wymagane, a ich odpowiedzi serwer odrzuca. Numeracja i pasek postępu liczą tylko widoczne pytania. Pytania z danymi kontaktowymi (`field`) nie mogą być warunkowe.
- `label_if` przy pytaniu: `{"question": "…", "options": ["…"], "label": "…"}`. Inna treść tego samego pytania przy wybranej odpowiedzi (np. „more jobs” zamiast „more listings”).
- `routes` w ankiecie: `[{"question": "…", "options": ["…"], "form": <numer innej ankiety>}]`. Lead z taką odpowiedzią idzie ścieżką ankiety docelowej: dostaje jej tag, trafia na jej webhooki Make (zgłoszenie, termin, brak terminu) w formacie jej pytań (dane kontaktowe dopasowane po polu) i na jej stronę z kalendarzem. Statystyki zostają przy ankiecie, w której klient odpowiadał. W zgłoszeniu do Make pola `lejek.form_id` i `lejek.path_form` mówią, skąd lead przyszedł i którą ścieżką poszedł.

Przykład: w ankiecie dla agentów odpowiedź „Home service business owner” pokazuje pytania o branżę i wartość zlecenia zamiast pytań o źródło leadów i filmy, a lead trafia do zakładki „Home Services” w CRM z tagiem 🏠.

### Tag leada (od 0.6.5)

Pole `"tag"` w definicji ankiety (np. `"tag": "home-services"`) oznacza każdego leada z tej ankiety. Tag:

- jest w kolumnie `tag` tabeli leadów (baza w wersji 8);
- trafia do Make w `lejek.tag` (obok `formId`, np. `lejek-home-services-application`);
- pokazuje się Michałowi: na Telegramie („🏠 Home services”), w kalendarzu (🏠 przed nazwiskiem i w karcie spotkania) i w szczegółach leada w panelu.

Leady od Klary: `POST /inbound/klara` przyjmuje opcjonalne pole `tag` (scenariusz Klary dla home services wysyła `home-services`).

### Gdzie trafiają leady (Make)

W ankiecie (sekcja „Gdzie trafiają leady”) wpisujesz adresy webhooków Make – osobno „po wysłaniu ankiety”
i „po umówieniu spotkania”. Dozwolone są tylko adresy `https://hook.…make.com/…`. Każda zmiana wysyła e-mail
na adres z Ustawień. Claude może ustawić te adresy sam, jeśli włączysz mu zgodę „Gdzie trafiają leady”.

Zgłoszenie ma format Fillout: `formId`, `formName`, `submission.questions[]` (`id`, `name`, `type`, `value`),
`submission.urlParameters` (utm), `submission.scheduling` (termin rozmowy). Dodatkowo pole `lejek`: `event`
(`submit` / `booking` / `asap` / `nobooking`), `lead_id`, `qualified`, `first_name`, `last_name`, `email`, `phone` (format +1…),
`booking` (`start_utc`, `label_et`, `label_pl`), `asap`, `source`, `campaign`, `lead_url`.
Nagłówek `X-Lejek-Signature: sha256=…` to podpis HMAC treści (sekret widać w ankiecie w panelu).

## Kalendarz rozmów (od 0.4.0)

**Lejek → Kalendarz**: strefa czasowa (domyślnie America/New_York), dni, godzina pierwszej i ostatniej rozmowy,
co ile minut, długość, ile osób na jedną godzinę, najwcześniej za ile godzin i najdalej ile godzin do przodu,
przycisk „Call me as soon as possible”, e-mail z powiadomieniami.

- Strona podziękowania: krótki kod `[lejek_booking]`. W ankiecie ustaw `booking: true` i `thankyou_page` (numer strony) –
  po wysłaniu ankiety klient trafia na tę stronę i wybiera godzinę. Bez `thankyou_page` kalendarz pokazuje się
  od razu w ankiecie.
- Elementy strony z klasą `lejek-hide-when-booked` (np. nagłówek „wybierz termin”) chowają się, gdy klient wybierze godzinę.
- Przeglądarka klienta pamięta jego zgłoszenie przez 14 dni (od 0.4.4): gdy wróci na stronę z kalendarzem, widzi potwierdzenie z datą, a karta przeglądarki ma tytuł „You’re booked!”. Na innym urządzeniu wraca z linku w mailu z potwierdzeniem.
- Gdy klient 30 minut po ankiecie nie wybierze terminu ani nie poprosi o telefon, na adresy „po umówieniu spotkania” idzie zdarzenie `nobooking` (od 0.4.7) – np. przypomnienie na Telegram dla osoby, która dzwoni. Zaplanowane zadania WordPress uruchamia przy ruchu na stronie, więc przy bardzo małym ruchu może przyjść trochę później.
- Elementy z klasą `lejek-show-when-booked` (np. film) pokazują się dopiero po wyborze terminu albo „Call me ASAP” (od 0.4.5).
- Ktoś, kto wejdzie na tę stronę bez ankiety (sam link), nie widzi „wybierz termin”, tylko przycisk „Start your application”. Wtyczka sama znajduje stronę z ankietą, która prowadzi na tę stronę. Inny adres: `[lejek_booking apply="/adres-ankiety/"]`.
- Klient widzi godziny w swojej strefie czasowej. Po rezerwacji dostaje e-mail z potwierdzeniem i plikiem do kalendarza,
  a osoba dzwoniąca e-mail z odpowiedziami z ankiety.
- **Link dla osoby, która dzwoni** (Lejek → Kalendarz → Utwórz link): umówione rozmowy, prośby o telefon,
  blokowanie godzin i całych dni, dodawanie zajętego czasu, odwoływanie rozmów. Bez logowania do WordPressa –
  traktuj link jak hasło; „Utwórz nowy link” unieważnia stary.

## Kalendarz Michała, bot Telegram i Zoom (od 0.5.0)

**Kalendarz w przeglądarce** (od 0.6.0) – stały adres **`/kalendarzmichal/`** z logowaniem hasłem. Hasło ustawia
właściciel w Lejek → Kalendarz → „Kalendarz Michała” (zapisany jest tylko hash). Logowanie pamięta urządzenie 60 dni;
„Wyloguj wszystkie urządzenia” i zmiana hasła kończą wszystkie sesje. 10 błędnych haseł na godzinę z jednego adresu
blokuje logowanie na godzinę. Stary tajny link (`?lejek_team=…`) dalej działa – loguje i przenosi na nowy adres.

Wygląd jak Kalendarz Google:

- **Tydzień** i **Dzień** z siatką godzin: spotkania jako kolorowe bloki (niebieskie – z ankiety, fioletowe – dodane
  przez Michała), zachodzące spotkania obok siebie, czerwona linia „teraz”, białe godziny pracy, szary zablokowany czas;
  kliknięcie w puste miejsce otwiera „Nowe spotkanie” z tą godziną,
- **Lista** (jak „Harmonogram”) – domyślnie na telefonie; okienka na telefonie wysuwają się od dołu,
- z boku: „+ Utwórz”, mały kalendarz miesiąca (kropki w dniach ze spotkaniami), **Nadchodzące**, prośby o telefon,
  „Zablokuj czas”, „Kalendarz w telefonie”,
- karta spotkania: „Dołącz do Zoom”, telefon, e-mail, notatka, odpowiedzi z ankiety, „Przełóż”, „Odwołaj”,
- strefa widoku (ET, PL, CT, MT, PT, UK) zapamiętana w przeglądarce; każda godzina z przeliczeniem na drugą strefę,
- **Nowe spotkanie**: imię, telefon, e-mail, notatka, data, godzina i strefa – Lejek przelicza na czas kalendarza,
- **Przełóż / odwołaj** przy każdym spotkaniu,
- gdy termin jest zajęty (limit osób na godzinę z ustawień kalendarza albo zablokowany czas) – komunikat i przyciski
  z najbliższymi wolnymi godzinami (najpierw ten sam dzień) oraz „Zapisz mimo to”,
- blokowanie czasu (od–do albo cały dzień, w wybranej strefie),
- **kalendarz w telefonie**: adres subskrypcji ICS (iPhone / Google Calendar) ze wszystkimi spotkaniami i linkami Zoom
  (adres zmienia się po zmianie hasła).

Ustawienia kalendarza, bota i dostępu Lejek czyta prosto z bazy (od 0.6.0), z pominięciem pamięci podręcznej obiektów
(Redis): wcześniej zmiana z panelu bywała widoczna na stronie dopiero po kilku minutach.

Spotkanie dodane przez Michała zajmuje miejsce tak samo jak rezerwacja klienta – także gdy zaczyna się o innej porze
(np. 15:30 zajmuje miejsce o 15:00 i o 16:00). **Klient nie dostaje SMS-a ani e-maila, gdy Michał sam umawia,
przekłada albo odwołuje** – Michał pisze do niego sam.

**Bot Telegram** (Lejek → Kalendarz → Bot Telegram): wklej klucz bota z BotFather (/mybots → API Token) albo całe pole `tg_url` ze scenariusza Make (od 0.5.1 Lejek sam wytnie klucz) i kliknij
„Zapisz i podłącz bota”. Michał pisze do bota „/start”, a przy jego czacie klikasz „Dodaj”. Bot słucha tylko dodanych
czatów; obcy dostaje tylko numer swojego czatu. Polecenia:

| Wiadomość | Co robi |
|---|---|
| `dziś`, `jutro`, `tydzień` | spotkania (z przyciskami 🔁 Przełóż / ❌ Odwołaj) i wolne godziny |
| `wolne jutro` | wolne godziny dnia |
| `nowe Jan Kowalski +13055550100 jutro 15:00 PL, notatka` | nowe spotkanie (potwierdzenie przyciskiem) |
| `umów Clodia jutro 10am ET` | termin dla klienta z ankiety, który nie wybrał godziny |
| `przełóż Jan czw 10:00 ET` | zmiana terminu |
| `odwołaj Jan` | odwołanie (z potwierdzeniem) |
| `zablokuj jutro 14-16 PL dentysta`, `zablokuj sob`, `odblokuj` | zajęty czas |
| `zoom Jan` | link Zoom |
| `link` | link do kalendarza w przeglądarce |

Godzina może być w dowolnej strefie z dopiskiem: `15:00 PL`, `9am ET`, `10 rano czasu polskiego`, `14:00 CT`, `11 PT`.
Bez strefy bot pyta przyciskami. Daty: `dziś`, `jutro`, `pojutrze`, dni tygodnia (`czw`, `w piątek`), `9.12`,
`9 grudnia`, `dec 9`. Gdy termin jest zajęty – bot pokazuje przyciski z wolnymi godzinami i „Zapisz mimo to”.

Gdy klient wybierze albo zmieni godzinę na stronie, Michał dostaje na Telegram wiadomość z odpowiedziami z ankiety,
linkiem Zoom i przyciskami (po wysłaniu odpowiedzi do klienta, więc klient nie czeka).

**Zoom** – przez scenariusz Make „Lejek – Zoom dla Michała” z połączeniem Zoom właściciela (płatny plan). Lejek wysyła
do scenariusza `create` / `update` / `delete` z kluczem współdzielonym, scenariusz odpowiada numerem spotkania i linkiem.
Przełożenie przesuwa to samo spotkanie Zoom (link się nie zmienia), odwołanie je usuwa. Link widzi tylko Michał
(Telegram, kalendarz, ICS) – nie trafia do klienta ani do Make z danymi leada. Nieudane utworzenie Lejek ponawia
po 3, 10 i 30 minutach, potem pisze do Michała na Telegram. Adres i klucz ustawia Claude (`POST agent/team`).

**Leady od Klary (Tavus)** (od 0.6.1): scenariusz Make Klary wysyła dane na `POST /wp-json/lejek/v1/inbound/klara`
(nagłówek `X-Lejek-Key` – klucz ustawia Claude w `agent/team` jako `inbound_key`). Lejek odczytuje termin z tekstu
(„Sunday at 10am Eastern”, „tomorrow 3 PM EST”, „Dec 10th at 2pm Pacific”, „10 o'clock in the morning”, osobne pole
`timezone`) i wpisuje spotkanie do kalendarza Michała **na dokładnie tę godzinę** (także w dzień wolny i ponad limit
miejsc), z linkiem Zoom i wiadomością „🤖 KLARA umówiła rozmowę” na Telegram. Kolor w kalendarzu: zielony.
Bez rozpoznanej godziny osoba trafia do kalendarza bez terminu, a Michał dostaje „termin do ustalenia” z przyciskiem
„Umów”. Te same dane wysłane drugi raz nie tworzą dubla; nowy termin od tej samej osoby przekłada spotkanie.

**Zmiany w kalendarzu do Make** (opcjonalnie, `hooks` w `agent/team`): zdarzenia `meeting` (nowe spotkanie Michała),
`reschedule` i `cancel` w tym samym formacie co z ankiety (`lejek.manual`, `lejek.note`) – np. do aktualizacji CRM.
Do klienta nic z tego nie wychodzi.

### Poprawka 0.6.1: wysłana ankieta nie cofa się do „niedokończonej”

Gdy zapis kroku z przeglądarki dotarł do serwera już po wysłaniu ankiety, cofał zgłoszenie do „niedokończonych” –
strona z kalendarzem nie rozpoznawała wtedy klienta, a przypomnienie „brak terminu” nie szło. Od 0.6.1 zapis kroku
nie zmienia wysłanej ankiety, a po aktualizacji takie zgłoszenia same wracają do „wysłanych”.

### Follow-up, dopinanie i prośby o telefon (od 0.6.4)

**Kolory w kalendarzu Michała:** z ankiety – niebieski, dodane przez Michała – fioletowy, od Klary – pomarańczowy,
**follow-up po ofercie – zielony**, **prośba o telefon („Call me as soon as possible”) – czerwony**, zajęty czas – szary.

- **Prośby o telefon** są w kalendarzu na czerwono w chwili kliknięcia (siatka i lista) oraz w pasku „📞 Zadzwoń” na
  górze – także na telefonie. Karta: przycisk „Zadzwoń”, odpowiedzi z ankiety, „📅 Umów rozmowę”, „🟢 Umów follow-up”,
  „✅ Załatwione” (znika z listy). Pokazujemy prośby z ostatnich 7 dni bez późniejszego terminu.
- **Follow-up po ofercie:** w karcie spotkania „🟢 Umów follow-up” (nowy termin tej samej osoby, zielony) albo
  „🟢 Przeszedł do dopinania (termin później)”. Osoby w dopinaniu bez terminu są w pasku „🟢 Do dopięcia”.
  Nowe spotkanie („+ Utwórz”) ma pole „Rodzaj: Rozmowa / Follow-up po ofercie”.
- **Bot Telegram:** po każdym spotkaniu z kalendarza (5 min po końcu, sprawdzane co 10 min) pyta „Jak poszło, co dalej?”
  z przyciskami „🟢 Umów follow-up”, „🟢 Dopinanie – termin później”, „✖️ Nic nie zmieniaj” (pomija wpisy bez telefonu
  i e-maila, np. „Trening”). Polecenia: `followup Toni wt 10:00 ET`, `dopinanie Toni`, `dopinanie` (lista).
  Odpowiedź „jutro 15:00 PL” po „Przełóż/Umów follow-up” jest traktowana jako termin.
- **Rozmowy z Quo:** `POST /wp-json/lejek/v1/inbound/call` (nagłówek X-Lejek-Key = `inbound_key`), body
  `{"phone": "+1…", "duration": 300}`. Dla znanego leada i rozmowy od 90 s Michał dostaje to samo pytanie
  („Po rozmowie telefonicznej (5 min) z …”); bez powtórek w ciągu 2 godzin. Podłączenie: webhook Quo „call completed”
  → scenariusz Make → ten adres.
- Baza: wersja 7 (kolumny `kind`, `asap_done_at`, `fu_asked_at` w tabeli leadów).

## Przekierowania (od 0.4.6)

**Lejek → Przekierowania**: stary adres → nowa strona na tej samej domenie, np. stara strona lejka OptimizePress
`/ai/ai-clone-agent/application/` → `/ai-clone-agent-application/`.

- Działa zanim WordPress i inne wtyczki wybiorą stronę, więc obsługuje też adresy lejków OptimizePress.
- Parametry z reklam (UTM, fbclid) przechodzą na nowy adres.
- Przekierowanie jest tymczasowe (302): po usunięciu przeglądarki od razu wracają do starego adresu.
- Nie da się przekierować strony głównej ani adresów panelu WordPressa, a cel musi być w tej samej domenie
  (żadnych przekierowań na obce strony). Pętle i łańcuchy przekierowań są odrzucane.
- Po zapisie wtyczka czyści pamięć podręczną stron.

## Bezpieczeństwo

1. **Logowanie dwuetapowe do WordPressa** – najważniejsze. Wtyczka *Two Factor* (Wtyczki → Dodaj nową →
   „Two Factor”), potem Użytkownicy → Profil: *Authenticator App (TOTP)* + *Backup Verification Codes*.
   Sprawdź logowanie w oknie prywatnym, zanim się wylogujesz. Każde konto administratora, każda domena.
2. **Logowanie dwuetapowe do Stripe.**
3. **Klucz Stripe ograniczony do IP serwera**:
   1. Lejek → Ustawienia → **Sprawdź połączenie ze Stripe**.
   2. Stripe → Developers → Logs → najnowsze zapytanie (`/v1/account` albo `/v1/balance`) → adres IP.
      Nie bierz IP z panelu domeny ani z `ping` (za Cloudflare to adres Cloudflare). Adres z dwukropkami
      (IPv6) też wpisz.
   3. Stripe → Developers → API keys → przy kluczu `rk_live_…` **⋯** → ograniczenie IP → wpisz adres → zapisz.
   4. Jeszcze raz **Sprawdź połączenie ze Stripe**.

   Gdy hosting zmieni IP, kasa przestanie działać. Wtedy wtyczka pokaże czerwony komunikat w panelu
   i wyśle **jeden e-mail** (najwyżej co 6 godzin) „Kasa Stripe może nie działać”. Komunikat znika sam,
   gdy Stripe znów przyjmuje zapytania.
4. **Klucze w wp-config.php** (opcjonalnie) – wtedy nie ma ich w bazie danych. Dopisz nad linijką
   `/* That's all, stop editing! */`:

   ```php
   define( 'LEJEK_LIVE_SECRET_KEY', 'rk_live_…' );
   define( 'LEJEK_LIVE_WEBHOOK_SECRET', 'whsec_…' );
   // test: LEJEK_TEST_SECRET_KEY, LEJEK_TEST_WEBHOOK_SECRET
   ```

   Pola w Ustawieniach staną się nieaktywne z opisem „ustawiony w wp-config.php”.

Co robi sama wtyczka:

- klucze w bazie są szyfrowane (AES-256 + HMAC); bez rozszerzenia OpenSSL wtyczka odmawia ich zapisania;
- webhook przyjmuje tylko zdarzenia z poprawnym podpisem Stripe, a sekret musi pasować do trybu zdarzenia
  (sekret testowy nie przyjmie płatności „na żywo”);
- kasę da się otworzyć najwyżej 20 razy na godzinę z jednego adresu (boty testujące karty); błędy przy
  wpisywaniu karty klient poprawia na stronie Stripe bez limitu;
- strona podziękowania odpytuje Stripe najwyżej 30 razy na godzinę z jednego adresu, nie trafia do pamięci
  podręcznej ani do Google, numer sesji znika z paska adresu, a Clarity nie nagrywa imienia i e-maila klienta;
- adres klienta do limitów: nagłówkowi Cloudflare ufamy tylko, gdy zapytanie przyszło z adresów Cloudflare
  (nie da się go podrobić, żeby ominąć limity);
- wejścia na strony: najwyżej 120 na godzinę z jednego adresu i 300 na minutę z całego internetu; dane
  starsze niż 400 dni usuwają się same;
- zdarzenia Stripe, które przyjdą w złej kolejności, nie przywrócą zakończonej subskrypcji; zwroty i zamówienia
  zmienia tylko zdarzenie z tego samego trybu (test / na żywo);
- zmiany ustawień i kluczy trafiają do Dziennika zmian (bez wartości kluczy).

### Wtyczki cache (od 0.4.2)

W3 Total Cache z włączonym „Database Cache” nie odświeża wyników zapytań po dodaniu nowego wiersza i przez kilka minut
podaje stare dane (np. brak świeżo zapisanego zamówienia lub leada). Lejek omija ten cache we wszystkich swoich zapytaniach
(kasa, strona podziękowania, ankiety, kalendarz, panel osoby dzwoniącej, połączenie z Claude) i czyści go po swoich zapisach.
Po zmianie ankiety czyści też cache stron. Zalecenie: w W3 Total Cache wyłącz „Database Cache” – przy cache'u obiektów
w Redisie nic nie daje, a psuje świeżość danych także w innych wtyczkach.

- Od 0.4.5 po wgraniu nowej wersji wtyczki pamięć podręczna stron czyści się sama raz, żeby strony nie ładowały starych skryptów.

### Zapis ustawień w bazie (od 0.4.1)

Na niektórych serwerach (zwykle po przeniesieniu strony) licznik tabeli `wp_postmeta` jest przestawiony i baza po cichu
odrzuca część zapisów ustawień stron, produktów i ankiet. Lejek sprawdza każdy swój zapis w bazie i w razie potrzeby
ponawia go, a w panelu pokazuje ostrzeżenie z przyciskiem **Napraw licznik** (nie zmienia żadnych danych).

### Ankiety i kalendarz – zabezpieczenia (od 0.4.0)

- Limity prób liczone na adres klienta (start ankiety 30/h, wysłanie 15/h, rezerwacja 20/h). Nie ma wspólnego licznika
  dla całej strony, więc ktoś zasypujący ankietę zapytaniami nie zablokuje jej prawdziwym klientom.
- Zgłoszenia od botów (ukryte pole, zbyt szybkie wypełnienie) nie idą do Make, nie wysyłają e-maili i nie zajmują
  miejsc w kalendarzu.
- Limit osób na godzinę pilnuje baza (unikalne miejsce na godzinę) – nawet jednoczesne kliknięcia go nie przekroczą.
- Przeglądarka nie dostaje adresów webhooków, reguł kwalifikacji ani pełnego numeru telefonu klienta.
- Eksport CSV jest odporny na formuły w Excelu/Arkuszach (także w nagłówkach z treścią pytań).
- Panel osoby dzwoniącej: tajny link (160 bitów), limit błędnych prób, bez ramek i nagłówka Referer, niewidoczny dla Google.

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
| Ankiety: tworzenie i zmiany (nowe jako szkic) | tak |
| Zamówienia i leady z danymi klientów (imię, e-mail, telefon) | nie |
| Skrypty i style w stronach (JavaScript, `<style>`, czcionki) | nie |
| Gdzie trafiają leady: adresy webhooków Make (każda zmiana wysyła e-mail) | nie |

**Skrypty i style** są potrzebne do stron z własnym kodem (strona sprzedażowa, podgląd dla klienta).
Włączaj je tylko na czas wgrywania takiej strony. Skrypt na stronie działa też w przeglądarce administratora,
który ją otworzy zalogowany, więc ktoś z wykradzionym kluczem i tą zgodą mógłby przez nią przejąć panel.
Bez tej zgody Claude wgra tylko zwykły HTML (próba wgrania skryptu kończy się odmową, nie cichym obcięciem).

Claude nigdy nie może: usuwać stron ani produktów, zmieniać kluczy Stripe i ustawień wtyczki, robić zwrotów,
instalować wtyczek ani zarządzać użytkownikami. Przed każdą zmianą na żywo pyta w czacie.

Bezpieczeństwo:

- W bazie zapisuje się tylko skrót klucza (SHA-256), nie sam klucz.
- Klucz działa wyłącznie w adresach `/lejek/v1/agent/…`. Nie otwiera panelu WordPressa ani reszty jego API.
- Każde użycie trafia do **Dziennika** pod uprawnieniami: kto, kiedy, co zmienił.
- **Odłącz Claude** albo **Utwórz nowy klucz** od razu unieważnia stary klucz.
- Po 20 błędnych próbach z jednego adresu IP wtyczka blokuje go na 15 minut. Limit: 120 zapytań na minutę.
- Klucz wygasa sam (domyślnie po 90 dniach; do wyboru 30 / 90 / 180 dni, rok albo nigdy).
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
| GET / POST | `/?rest_route=/lejek/v1/agent/products` | lista / nowy produkt (`title`, `price`, `currency`, `slug`, `limit`, `reservations`, `thankyou_page`, `status`, `type` one_time/subscription, `interval` week/month/year, `interval_count`, `setup_fee`, `trial_days`, `single_use`) |
| POST | `/?rest_route=/lejek/v1/agent/products/{id}` | zmiana produktu |
| GET | `/?rest_route=/lejek/v1/agent/stats&days=30` | statystyki |
| GET | `/?rest_route=/lejek/v1/agent/orders` | zamówienia (wymaga zgody „Zamówienia z danymi klientów”) |
| GET | `/?rest_route=/lejek/v1/agent/log` | dziennik |
| GET / POST | `/?rest_route=/lejek/v1/agent/forms` | lista ankiet z wynikami / nowa ankieta (`title`, `slug`, `status`, `definition`) |
| GET / POST | `/?rest_route=/lejek/v1/agent/forms/{id}` | ankieta z definicją / zmiana (te same pola; zmiana opublikowanej wymaga zgody na publikowanie) |
| POST | `/?rest_route=/lejek/v1/agent/forms/{id}/hooks` | adresy Make: `submit`, `booking` (wymaga zgody „Gdzie trafiają leady”) |
| GET | `/?rest_route=/lejek/v1/agent/leads&days=30` | leady z odpowiedziami (wymaga zgody „Zamówienia i leady”) |
| GET | `/?rest_route=/lejek/v1/agent/calendar` | ustawienia kalendarza i najbliższe rozmowy |
| GET / POST | `/?rest_route=/lejek/v1/agent/team` | stan Zoom, bota Telegram i linku Michała / zapis `zoom_hook` + `zoom_key` (scenariusz Make) i `hooks` (zmiany w kalendarzu); zapis wymaga zgody na webhooki, każda zmiana wysyła e-mail |
| POST | `/?rest_route=/lejek/v1/agent/team/zoom-test` | spotkanie testowe w Zoom na jutro, od razu usuwane – sprawdzenie połączenia |
| GET / POST | `/?rest_route=/lejek/v1/agent/redirects` | lista przekierowań / dodanie (`from`, `to`) albo usunięcie (`from`, `remove: true`); zapis wymaga zgody na publikowanie |

Definicja ankiety (`definition`): `cover` (`title`, `subtitle`, `button`), `questions[]` (`id`, `type`
choice/text/email/phone/textarea, `label`, `caption`, `placeholder`, `required`, `options` dla choice,
`field` first_name/last_name/email/phone), `submit_label`, `consent`, `ending` (`title`, `subtitle`),
`qualify` (`question`, `options`), `events` (`name`, `currency`, `start`, `complete`, `qualified`, `booking`),
`booking`, `thankyou_page`, `accent` (#rrggbb).

Nowa strona domyślnie jest szkicem i „pustą stroną”. Nowy produkt domyślnie jest ukryty (`draft`).

## Następne kroki

- upsell jednym kliknięciem (np. wideo od zespołu) po płatności – wymaga uprawnień Payment Intents (Write),
  Customers (Read), Payment Methods (Read),
- wskaźniki z Microsoft Clarity przez API w Statystykach,
- kreator lejków i strony (lead magnet, order bump, downsell), testy A/B,
- newsletter, przypomnienia o rozmowach e-mailem i SMS-em (Quo), poranny plan dnia na Telegram,
- aktualizacje wtyczki prosto z GitHuba.

## Budowanie pliku ZIP

```bash
./build.sh
```

Plik pojawi się w `dist/`.
