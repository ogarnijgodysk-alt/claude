# Testy Client Portal

Testy przeglądarkowe (Playwright, widok iPhone'a 13) na prawdziwym WordPressie postawionym lokalnie na SQLite.
Nie dotykają żywej strony, prawdziwego Dysku ani YouTube'a: usługi Google i odbiornik webhooka są atrapami.

| Plik | Co sprawdza |
|---|---|
| `e2e1.js` | Panel obsługi: ustawienia, sprawdzenie skryptu, klienci, dodawanie filmów, walidacje. Przygotowuje dane dla pozostałych. |
| `e2e2.js` | Strony klienta: „Your videos" (MP4, Dysk), „Send us your footage", webhooki, izolacja klientów, bezpieczeństwo wysyłki. |
| `e2e3.js` | Nowa wersja filmu, cofnięcie decyzji, ponawianie wysyłki i webhooka, przerwane paczki, nonce i uprawnienia, wymiana linków. |
| `e2e4.js` | YouTube jako źródło filmu (od 0.2.0): formy linków, odrzucanie złych, odtwarzacz 16:9 i 9:16, uwagi do momentu, webhook. |
| `e2e5.js` | Scenariusze (od 0.3.0): wklejanie paczki w panelu, wejście dla automatu z kluczem, strona „Your scripts", „Approve all", webhooki, izolacja klientów, nonce. |
| `e2e6.js` | Wejścia dla automatu (od 0.3.1): zakładanie i aktualizacja klienta po `client_ref`, lista klientów z licznikami, filmy z linku YouTube'a, klient bez folderu. |
| `e2e7.js` | Wycofywanie przez automat (od 0.3.2): `DELETE /scripts`, `"active": false` w `POST /clients`. Uruchamiać po `e2e6`, z tym samym kluczem. |
| `e2e8.js` | Odporność stron klienta (od 0.3.3): jeden ukośnik w adresie API, automatyczne ponowienie po 2 s, zrozumiały komunikat zamiast odpowiedzi serwera, aktywny przycisk. Uruchamiać po `e2e7`, z tym samym kluczem. |
| `upgrade-check.php` | Aktualizacja wtyczki na istniejących danych: klucz, sekrety, linki klientów i liczba wierszy bez zmian. |
| `mock-google-and-webhook.js` | Uruchamia prawdziwy `Code.gs` na podstawionych usługach Google i odbiera webhooki (port 8099). |
| `router.php`, `mu-plugin-test-hooks.php`, `install.php`, `reset.php`, `addmedia.php` | Lokalny WordPress: serwer, przekierowanie wyjść HTTP do atrap, instalacja, czyszczenie danych, pliki testowe. |

## Uruchomienie

Katalog roboczy `$S` zawiera: `wp/site` (WordPress + wtyczka SQLite Database Integration jako `wp-content/db.php`,
ta wtyczka podlinkowana do `wp-content/plugins/amp-client-portal`, `mu-plugin-test-hooks.php` w `wp-content/mu-plugins`),
`wp/router.php`, `media/` (pilot.mp4, second.mp4, big-clip.mp4, photo1.jpg, „kitchen after.jpg", notes.txt) i te skrypty.

```
php install.php $S/wp/site                      # raz: instalacja i aktywacja wtyczki
php addmedia.php $S/wp/site media/pilot.mp4 media/second.mp4
node mock-google-and-webhook.js <ścieżka do Code.gs> <opcja ampcp_secret> $S/drive &
(cd $S/wp && php -S localhost:8088 -t site router.php) &
php reset.php $S/wp/site                        # przed każdym pełnym przebiegiem
S=$S node e2e1.js && S=$S WH=<opcja ampcp_webhook_secret> node e2e2.js && S=$S node e2e3.js && S=$S node e2e4.js \
  && S=$S WH=<opcja ampcp_webhook_secret> KEY=<opcja ampcp_api_key> node e2e5.js
```

Kolejność ma znaczenie: `e2e1` tworzy klientów i filmy, `e2e3` zakłada stan po `e2e2`.
`e2e5` działa na stanie po `e2e4` (atrapę webhooka uruchom na świeżo przed przebiegiem). `e2e6` uruchom po `e2e5`
z aktualnym kluczem (`e2e5` na końcu generuje nowy): `S=$S KEY=<opcja ampcp_api_key> node e2e6.js`.
Ostatni pełny przebieg (0.3.3): 315 z 315 asercji.
