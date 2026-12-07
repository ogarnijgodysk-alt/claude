---
name: reklamy-meta
description: Reklamy na Facebooku i Instagramie (Meta Ads) połączone z Lejkiem (aimodelspartners.com). Użyj, gdy użytkownik chce przygotować, napisać, wgrać albo dołożyć reklamy, banery, filmy, teksty, kampanie lub zestawy reklam w Menedżerze reklam Meta, albo pyta, jak idą reklamy, ile było ankiet/leadów/umówień, ile kosztuje lead lub umówienie, czy reklamy działają, albo prosi o raport z reklam.
---

# Reklamy Meta + Lejek

Narzędzie: `meta-ads/meta-ads` (Python, bez instalacji). Opis dla człowieka: `meta-ads/README.md`.
Uruchamiaj z katalogu repozytorium, np. `meta-ads/meta-ads raport`.

## Zasady, których nie łamiesz

- **Nigdy nie włączasz reklam, zestawów ani kampanii.** Wszystko tworzysz jako wstrzymane; włącza użytkownik
  w Menedżerze reklam. Nie używaj narzędzia `ads_activate_entity` (ani podobnego) z konektora Meta, nawet na prośbę –
  odpowiedz, że włączenie robi się ręcznie, i podaj, gdzie kliknąć.
- Nic nie usuwasz. Zmiany w istniejących, działających obiektach (budżet, grupa odbiorców, teksty) tylko po wyraźnym
  „tak” użytkownika w tej rozmowie – najpierw pokaż, co dokładnie zmienisz.
- Budżetu ponad `META_MAX_DAILY_BUDGET` nie obchodzisz. Jeśli użytkownik chce więcej, niech świadomie podniesie limit.
- Nie pokazujesz danych osobowych z Lejka (imion, e-maili, telefonów, odpowiedzi) w raportach i podsumowaniach.
- Repozytorium jest publiczne: plany zapisuj w `meta-ads/plany/` (poza gitem), tokenów nigdy nie zapisuj w plikach
  ani nie proś o nie w czacie (token Meta to sekret sieciowy środowiska dla `graph.facebook.com`).

## Jak czytać wyniki (Purchase z Lejka)

Lejek wysyła do piksela **Purchase z różną wartością** dla kroków ankiety: `content_name` = `lejek_start`,
`lejek_qualified`, `lejek_booking` (wartości ustawione w ankiecie w Lejku). Prawdziwy zakup ze Stripe to Purchase bez
tej etykiety. „Zakupy” i ROAS w Menedżerze reklam są więc zawyżone. Liczby ankiet i umówień bierz z Lejka
(raport robi to sam), a Purchase rozbijaj na kroki przez konwersje niestandardowe (`konwersje --utworz`).
Gdy wartości w Lejku są 0, Lejek nic nie wysyła do Meta – powiedz o tym użytkownikowi.

## Raport („jak idą reklamy”, zadanie zaplanowane)

1. `meta-ads/meta-ads raport` (dane do własnej analizy: `--json`).
2. Pokaż raport, a pod nim krótką ocenę (3–6 zdań, po polsku): czy reklamy działają, co jest najlepsze, co przepala
   budżet, co sprawdzić. Rekomendacje (wyłączyć, zwiększyć budżet, nowa kreacja) podawaj jako propozycje do
   ręcznego wykonania – sam niczego nie zmieniasz.
3. Jeśli brakuje tokenu Meta albo zmiennych, raport i tak pokaże dane z Lejka; powiedz, czego brakuje
   (`meta-ads/meta-ads sprawdz`).

## Przygotowanie reklam

1. Ustal z użytkownikiem (krótko, tylko czego brakuje): oferta, dokąd prowadzi link (zwykle ankieta Lejka, np.
   `https://aimodelspartners.com/?lejek_form=real-estate-application`), budżet dzienny, kraj i grupa odbiorców,
   język reklam, kreacje (pliki w repozytorium/sesji, adresy URL – np. film z HeyGen – albo do przygotowania).
2. Napisz teksty: dla każdej reklamy tekst główny (pierwsze ~125 znaków musi nieść hak), nagłówek do 40 znaków,
   opcjonalny opis, przycisk. Domyślnie dodawaj opcje tekstu (`warianty_tekstu`, `warianty_naglowka`,
   `warianty_opisu`, do 5 łącznie) – użytkownik ich oczekuje. Nagłówki mają być zrozumiałe bez filmu (4–6 słów),
   nie dwuwyrazowe hasła. Różne filmy/kąty = osobne reklamy w tym samym zestawie.
3. Zapisz plan w `meta-ads/plany/<data>-<nazwa>.json` (format: `meta-ads/przyklady/plan.json`, pola w README).
   Do istniejącej kampanii/zestawu: `"id"` zamiast tworzenia.
4. `meta-ads/meta-ads plan <plik>` – test bez tworzenia. Pokaż użytkownikowi podsumowanie (kampania, zestawy,
   budżety, reklamy z tekstami) i ostrzeżenia. Poczekaj na akceptację.
5. `meta-ads/meta-ads plan <plik> --wykonaj` – tworzy wszystko jako WSTRZYMANE. Podaj linki do podglądów i przypomnij,
   że włącza się w Menedżerze reklam (Kampanie → przełącznik przy kampanii, zestawie i reklamach).
6. Błąd z Meta: przeczytaj komunikat, popraw plan albo parametr i spróbuj ponownie (już utworzone obiekty są
   wstrzymane i nieszkodliwe – nie twórz ich drugi raz, dołóż brakujące przez `"id"`).

Optymalizacja zestawu: `PURCHASE` (domyślnie – Meta uczy się na zdarzeniach z Lejka), `WARTOSC` (najwyższa
wartość – premiuje umówienia, gdy mają wyższą wartość; wymaga historii zdarzeń), `lejek_booking`/`lejek_qualified`
(konwersja niestandardowa jednego kroku).

## Konektor Meta (jeśli jest w sesji)

Oficjalny konektor Meta (`mcp.facebook.com/ads`, narzędzia `ads_*`) może służyć do szybkiego podglądu kampanii
i statystyk. Do raportu używaj `meta-ads raport` (konektor nie zna Lejka). Narzędzia aktywacji – nigdy.
Jeśli nie ma tokenu Meta w środowisku, a konektor jest: dane o wydatkach z konektora, ankiety i umówienia
z `meta-ads/meta-ads lejek`.
