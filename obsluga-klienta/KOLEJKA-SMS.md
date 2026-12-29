# Kolejka SMS-ów przychodzących na numer Marka

Każdy SMS/MMS, który przyjdzie na drugi numer w Quo (skrzynka „Mark", `PNNaZxlIny`, +13322918628), trafia do kolejki w Make i jako powiadomienie na Telegram. Sesja Claude prowadząca klienta czyta kolejkę, obsługuje wiadomość i oznacza ją jako obsłużoną.

Ten plik opisuje tylko odbiór. Wysyłka SMS-ów nie jest tu zbudowana.

## Identyfikatory

| Co | Wartość |
|---|---|
| Scenariusz Make | „Obsługa klienta – Quo: SMS przychodzące na numer Marka → kolejka + Telegram", id `9474530`, https://eu1.make.com/2175967/scenarios/9474530 |
| Magazyn danych (kolejka) | „Obsługa klienta – kolejka SMS (Marek)", id `308956` |
| Struktura danych magazynu | id `780274` |
| Webhook Quo w Make | id `4379767` (zdarzenie `message.received`). Quo wysyła na niego wiadomości z obu numerów, odsiewa je filtr w scenariuszu |
| Make | strefa eu1, organizacja `8414882`, zespół `2175967` |
| Połączenie Quo w Make | `13912656` („Quo – rozmowy Michała", wspólne dla całego obszaru roboczego Quo) |
| Telegram | ten sam bot i czat co w scenariuszach „Lejek – …" (bot `aimp_leads_bot`, czat `5272116036`, konto `m1ch4_l`) |

## Co robi scenariusz

1. Wyzwalacz Quo „Watch New Messages" (natychmiastowy).
2. Filtr: tylko `direction = incoming` i tylko skrzynka `PNNaZxlIny` (albo adresat +13322918628). Wiadomości z numeru Michała (+13322415600) i wiadomości wychodzące są odrzucane.
3. Szuka nadawcy w zakładce „Klienci" arkusza „CRM Michała": ostatnie 10 cyfr numeru nadawcy musi się zawierać w kolumnie D (Telefon). Bierze pierwszy pasujący wiersz.
4. Zapisuje rekord w magazynie. Kluczem rekordu jest id wiadomości z Quo, więc ta sama wiadomość nie zapisze się dwa razy.
5. Wysyła powiadomienie na Telegram. Trzy wyraźnie różne nagłówki:
   - `📩 SMS do Marka`: znany klient, zwykła wiadomość,
   - `🛑🛑 STOP / REZYGNACJA – numer Marka`: wiadomość zawiera „stop" albo „unsubscribe", albo jest dokładnie słowem `cancel`, `end` lub `quit`,
   - `❓ SMS do Marka od NIEZNANEGO numeru`: numeru nie ma w „Klienci".

Błędy nie giną po cichu: gdy arkusz nie odpowiada, idzie ostrzeżenie na Telegram, a wiadomość i tak trafia do kolejki jako „nieznany". Gdy zapis do magazynu się nie uda, na Telegram idzie pełna treść wiadomości z dopiskiem, że nie ma jej w kolejce.

Wykrywanie STOP jest celowo szerokie (szuka ciągu „stop" w dowolnym miejscu, np. także w „nonstop"). Fałszywy alarm kosztuje jedno spojrzenie Marka, przeoczony STOP kosztuje dużo więcej.

## Pola rekordu

| Pole | Znaczenie |
|---|---|
| `key` | id wiadomości w Quo |
| `czas` | czas odebrania (ISO, UTC) |
| `numer` | numer nadawcy (E.164) |
| `tresc` | treść |
| `zalaczniki` | linki do załączników MMS, oddzielone spacją; puste, gdy brak |
| `klient` | „Imię Nazwisko" z zakładki „Klienci" albo `nieznany` |
| `wiersz_klienci` | numer wiersza klienta w zakładce „Klienci" |
| `etap` | etap klienta (kolumna N) w chwili odebrania |
| `typ` | `zwykla`, `STOP` albo `nieznany` |
| `status` | `nowa` albo `obsłużona` |
| `link_rozmowy` | link do rozmowy w Quo (pole `deepLink` z Quo) |
| `id_rozmowy` | zwykle puste: Quo nie podaje id rozmowy osobno, jest ono w linku |
| `obsluzona_kiedy` | kiedy oznaczono jako obsłużoną (ISO, UTC) |
| `notatka` | co zrobiono z wiadomością |

## Jak sesja Claude czyta nowe wiadomości

Narzędzia łącznika Make (MCP, nazwy `mcp__Make__…`):

1. `data_store_record_list` z `dataStoreId: 308956`. Zwraca po 50 rekordów, od najstarszego, bez filtrowania. Pierwsze wywołanie podaje `total`; gdy jest ich więcej niż 50, kolejne strony przez `offset`.
2. Z wyniku wybierz rekordy ze `status = "nowa"`. Sesja klienta bierze tylko te, w których `numer` albo `klient` należy do jej klienta.
3. Rekordy `typ = "STOP"`: nie piszemy więcej na ten numer, wpis w karcie klienta, powiadomienie dla Marka i Michała (zasada z `PROCES.md`).
4. Rekordy `typ = "nieznany"`: nie odpisujemy. Decyzja należy do Marka.

## Jak oznaczyć wiadomość jako obsłużoną

`data_store_record_update` z `dataStoreId: 308956`, `key` rekordu i **pełnym** rekordem w `data`. Pola pominięte w `data` są kasowane, więc przepisz wszystkie pola z odczytu i zmień tylko:

- `status`: `obsłużona`
- `obsluzona_kiedy`: bieżący czas, ISO, UTC
- `notatka`: jedno zdanie, co zrobiono (np. „SMS 2 z linkiem do nagrania wysłany, wpis w karcie")

Oznaczaj dopiero po wykonaniu akcji i po wpisie w karcie klienta. Rekordów nie usuwamy, zostają jako historia. Magazyn ma 1 MB, co wystarcza na kilka tysięcy SMS-ów; przy zapełnieniu scenariusz wyśle alarm na Telegram.

## Budzenie sesji Claude przy nowej wiadomości

Sprawdzone 28.12.2026. Nie da się tego dziś zrobić pewnie:

- Sesja ma narzędzie `watch_url`, ale ten webhook przyjmuje tylko zgłoszenia podpisane przez usługę artefaktów Claude. Sekret podpisu jest zaszyfrowany i Make nie może nim podpisać żądania.
- Zadania zaplanowane sesji (`create_trigger`, `send_later`) uruchamiają się według zegara. Ręczne odpalenie (`fire_trigger`) jest narzędziem dostępnym z wnętrza sesji Claude, a nie adresem, pod który Make mógłby wysłać żądanie.
- Subskrypcje zdarzeń sesji obejmują tylko GitHub (aktywność na pull requeście).

Wariant, który zostaje: **Claude sprawdza kolejkę co godzinę.** Sesja klienta (albo jedna wspólna sesja dyżurna) ma zadanie zaplanowane co godzinę w godzinach dziennych klientów: „Odczytaj magazyn 308956, obsłuż rekordy ze statusem nowa według `obsluga-klienta/PROCES.md` i `KOLEJKA-SMS.md`". Zadanie nie jest jeszcze założone, bo nie ma klientów w pilotażu i szablony SMS-ów czekają na akceptację.

Do tego czasu Marek dostaje każdą wiadomość od razu na Telegram i może sam napisać w sesji klienta „sprawdź kolejkę".

## Ograniczenia i rzeczy niesprawdzone

- Dopasowanie klienta działa po ostatnich 10 cyfrach numeru. Numery spoza USA/Kanady o innej długości też się dopasują, o ile w kolumnie D jest ten sam ciąg cyfr bez spacji i myślników. Numer wpisany w „Klienci" ze spacjami lub nawiasami się nie dopasuje i wiadomość przyjdzie jako „nieznany".
- Powiadomienia idą na czat Telegrama konta `m1ch4_l` (ten z lejka). Jeśli Marek ma je dostawać u siebie, trzeba podać id jego czatu z botem `aimp_leads_bot` i zmienić zmienną `tg_chat` w module 2.
- Harmonogram scenariusza musi być „natychmiast" (`immediately`). Przy ustawieniu „co 15 minut" wiadomości stoją w kolejce webhooka i schodzą po jednej.
- Quo podaje treść w polu `text`, a nie `body`, jak opisuje to moduł w Make. Scenariusz czyta oba.
- Token bota Telegrama jest wpisany w scenariuszu tak samo jak w scenariuszach „Lejek – …".
- Wyrażenia regularne w formułach Make nie działają przy zapisie przez łącznik (scenariusz nie startuje albo wzorzec jest ignorowany). Formuły w tym scenariuszu ich nie używają i tak ma zostać.

## Test z 29.12.2026

Marek wysłał SMS „Test odp" z +13322415600 na +13322918628. Wiadomość przeszła cały scenariusz: rekord w magazynie (typ `nieznany`, status `nowa`, poprawny link do rozmowy) i powiadomienie na Telegram (odpowiedź 200). Cztery wiadomości przychodzące w tym czasie na numer Michała zostały odrzucone przez filtr. Rekord testowy usunięto z magazynu. Po teście wymieniono webhook na `4379767` i ustawiono harmonogram „natychmiast"; natychmiastowe uruchomienie na nowym webhooku wymaga jeszcze jednego SMS-a kontrolnego.
