# Testy Team Panelu

Wszystkie dane w testach są zmyślone. Testy nie dotykają żywej strony, arkusza ani Telegrama.

| Plik | Co sprawdza |
|---|---|
| `logic-test.php` | Logika bez WordPressa: etapy, daty, „na kogo czeka”, status względem planu, zadania, treść wiadomości, czytanie tabel z arkusza. |
| `e2e.js` | Prawdziwy WordPress postawiony lokalnie na SQLite, przeglądarka w widoku iPhone'a 13 (Playwright): synchronizacja i jej walidacja, sekret, historia etapów, widoki „Dziś”, „Klienci”, karta klienta, ustawienia, uprawnienia, kolejka wiadomości na Telegram z ustawianym zegarem. |
| `router.php`, `install.php`, `mu-plugin-test-hooks.php` | Lokalny WordPress: serwer, instalacja, ustawianie zegara i czyszczenie danych (tylko w testach, nie wchodzi do zipa). |

## Uruchomienie

```
php tests/logic-test.php
```

Testy przeglądarkowe: katalog roboczy `$S/wp` zawiera `site` (WordPress + wtyczka SQLite Database Integration,
jej `db.copy` skopiowany jako `wp-content/db.php`, ta wtyczka podlinkowana do `wp-content/plugins/amp-team-panel`,
`mu-plugin-test-hooks.php` w `wp-content/mu-plugins`) i `router.php`.

```
php tests/install.php $S/wp/site                       # raz: instalacja, aktywacja, konto „michal” bez uprawnień
(cd $S/wp && php -S localhost:8089 -t site router.php) &
node tests/e2e.js                                      # SHOTS=<katalog> zapisuje zrzuty ekranu
```

Test sam czyści dane wtyczki na początku. Ostatni pełny przebieg (0.4.0): logika 186 z 186, e2e 219 z 219 asercji
(WordPress 6.5, PHP 8.3, SQLite).

## Czego te testy nie sprawdzają

- Działania na serwerze aimodelspartners.com (MySQL, inne wtyczki, wersja PHP, pamięć podręczna, zapora).
- Prawdziwego przebiegu scenariuszy Make od arkusza do wtyczki i wysyłki przez Telegram.
