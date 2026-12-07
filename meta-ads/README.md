# Reklamy Meta + Lejek

Narzędzie, przez które Claude:

1. **przygotowuje reklamy** na Facebooka i Instagrama: pisze teksty, wgrywa banery i filmy, zakłada kampanię,
   zestawy reklam i reklamy. **Wszystko powstaje jako WSTRZYMANE.** Włączasz ręcznie w Menedżerze reklam.
2. **na Twoje polecenie robi raport** („jak idą reklamy?”, „raport”): ile poszło pieniędzy, ile osób wypełniło ankietę w Lejku, ile się umówiło,
   ile to kosztuje i czy coś nie działa (odrzucone reklamy, piksel, Make, słaby CTR, przepalanie budżetu).

Działa w Twoich sesjach Claude (przeglądarka, telefon, komputer), bo wszystkie korzystają z tego samego
środowiska w chmurze, w którym są zapisane klucze do Lejka i Meta.

## Zabezpieczenia

- Narzędzie **nie umie włączyć reklamy**: każde zapytanie ze statusem `ACTIVE` jest blokowane, zanim dotrze do Meta.
- Nie ma usuwania. Usuwasz i włączasz tylko Ty, w Menedżerze reklam.
- Budżet dzienny powyżej limitu (`META_MAX_DAILY_BUDGET`, domyślnie 100 w walucie konta) jest blokowany.
- Klucze nie leżą w repozytorium ani w czacie: proxy środowiska dokleja je do zapytań.
- Raport nie pokazuje danych osobowych z Lejka (imion, e-maili, telefonów). Liczy tylko sztuki.
- Repozytorium jest publiczne, dlatego plany reklam (`plany/`) i wyniki (`wyniki/`) nie trafiają do gita.

## Purchase z Lejka – ważne przy czytaniu wyników

Lejek wysyła do piksela zdarzenie **Purchase z różną wartością** dla kroków ankiety
(rozpoczęcie, kwalifikacja, umówienie rozmowy), z `content_name` = `lejek_start` / `lejek_qualified` / `lejek_booking`.
Prawdziwy zakup ze Stripe to Purchase bez tej etykiety. Dlatego w Menedżerze reklam „zakupy” i ROAS są zawyżone.

Raport to rozdziela:
- liczby ankiet i umówień bierze **z Lejka** (to jest prawda),
- w Meta rozbija Purchase na kroki dzięki trzem konwersjom niestandardowym
  (`meta-ads konwersje --utworz` zakłada je raz) i pokazuje, ile zostaje prawdziwych zakupów.

Wartości kroków ustawiasz w Lejku (ankieta → zdarzenia piksela). **Gdy są 0, Lejek nic nie wysyła do Meta**
i raport o tym ostrzega.

Reklamy z tego narzędzia mają w linku UTM (`utm_source=facebook&utm_campaign={{campaign.name}}…`),
więc Lejek wie, z której kampanii przyszła ankieta. Starsze reklamy bez UTM liczą się jako „bez źródła”.

## Jednorazowa konfiguracja (ok. 15 minut)

### 1. Token Meta (klucz dostępu do konta reklamowego)

1. [business.facebook.com/settings](https://business.facebook.com/settings) → **Użytkownicy → Użytkownicy systemowi → Dodaj**.
   Nazwa np. `Claude`, rola **Pracownik** (*Employee*).
2. Przy tym użytkowniku: **Przypisz zasoby** – wszędzie tylko dostęp częściowy (*Partial access*), bez pełnej kontroli:
   - konto reklamowe – **Manage campaigns (ads)** i **View performance**,
   - strona na Facebooku – **Ads** i **Insights**,
   - aplikacja (krok 3) – **Develop app**.
   Piksela nie trzeba przypisywać: narzędzie widzi go przez konto reklamowe.
3. Jeśli nie masz aplikacji: [developers.facebook.com/apps](https://developers.facebook.com/apps) → **Utwórz aplikację**
   → przypadek użycia **Create & manage ads with Marketing API** → przypisz do swojego portfela firmowego.
   W panelu aplikacji: *Customize use case* → **Add** przy `pages_manage_ads` (reszta jest domyślnie).
   Aplikacji nie publikujesz. Rejestracja dewelopera wymaga potwierdzenia numeru telefonu albo karty (Meta Pay).
4. Wróć do użytkownika systemowego → **Wygeneruj token** → wybierz aplikację → ważność **Nigdy**
   → uprawnienia tylko: `ads_management`, `ads_read`, `pages_show_list`, `pages_read_engagement`,
   `pages_manage_ads` → **Wygeneruj** → skopiuj. Token działa wyłącznie na zasobach przypisanych
   w kroku 2 (nie na Twoim prywatnym profilu). Odbierasz go jednym kliknięciem: Użytkownicy systemowi →
   Claude → **Unieważnij tokeny** (albo usuń użytkownika).
5. **Nie wklejaj tokenu do czatu.** Claude pokaże bezpieczny formularz (sekret sieciowy środowiska dla
   `graph.facebook.com`) – wklej go tam.

### 2. Ustawienia konta (nie są tajne)

Po zapisaniu tokenu Claude uruchamia `meta-ads/meta-ads sprawdz`, pokazuje Twoje konta, strony i piksele
i zapisuje w środowisku zmienne:

| Zmienna | Co to |
|---|---|
| `META_AD_ACCOUNT_ID` | konto reklamowe, np. `act_123…` |
| `META_PAGE_ID` | strona na Facebooku, z której lecą reklamy |
| `META_PIXEL_ID` | piksel na aimodelspartners.com |
| `META_INSTAGRAM_USER_ID` | (opcjonalnie) konto Instagram |
| `META_MAX_DAILY_BUDGET` | limit budżetu dziennego, domyślnie 100 |
| `REPORT_TARGET_CPL` / `REPORT_TARGET_CPB` | (opcjonalnie) docelowy koszt ankiety / umówienia – raport ostrzega przy przekroczeniu o 50% |
| `LEJEK_FORM_IDS` | (opcjonalnie) które ankiety liczyć, np. `3393`; domyślnie wszystkie opublikowane |

### 3. Konwersje lejka w Meta

`meta-ads/meta-ads konwersje --utworz` – trzy konwersje niestandardowe (start, kwalifikacja, umówienie).

### 4. Raport

Na polecenie w rozmowie z Claude („raport”, „jak idą reklamy?”). Automatyczny raport (zadanie zaplanowane
„Raport reklam Meta”, 7:43 i 18:43 czasu polskiego) jest przygotowany, ale wyłączony – można go włączyć
w zadaniach zaplanowanych albo prosząc Claude.

## Oficjalny konektor Meta (opcjonalnie, do pracy w czacie)

Meta ma własny konektor MCP (beta): `https://mcp.facebook.com/ads`.
claude.ai → **Ustawienia → Konektory → Dodaj własny konektor** → wklej adres → zaloguj się Facebookiem.
Przydaje się do szybkich pytań o kampanie w zwykłym czacie. Dwie uwagi:
nie zna Lejka (ankiet i umówień) i ma narzędzie do **włączania** reklam. Claude ma zakaz z niego korzystać
(instrukcja w `.claude/skills/reklamy-meta`).

## Polecenia

```bash
meta-ads/meta-ads sprawdz                 # połączenia, konta, strony, piksele, ustawienia
meta-ads/meta-ads raport                  # raport (Meta + Lejek + alerty); --json dla danych
meta-ads/meta-ads lejek                   # same liczby z Lejka
meta-ads/meta-ads lista                   # kampanie → zestawy → reklamy ze statusami
meta-ads/meta-ads wgraj baner.png film.mp4 https://…/film.mp4
meta-ads/meta-ads plan meta-ads/plany/moj-plan.json            # test planu – nic nie tworzy
meta-ads/meta-ads plan meta-ads/plany/moj-plan.json --wykonaj  # tworzy wszystko jako WSTRZYMANE
meta-ads/meta-ads podglad <ID_reklamy>    # link do podglądu
meta-ads/meta-ads konwersje [--utworz]
meta-ads/meta-ads api GET act_123/campaigns fields=name,status   # dowolne zapytanie (bez włączania)
```

Przykład planu: [`przyklady/plan.json`](przyklady/plan.json). Pola reklamy: `nazwa`, `obraz` albo `film`
(plik albo adres URL; film z adresu Meta pobiera sama, np. link z HeyGen), opcjonalnie `miniatura`,
`tekst_glowny`, `naglowek`, `opis`, `przycisk` (`APPLY_NOW`, `LEARN_MORE`, `BOOK_NOW`, …), `link`.
Opcje tekstu jak w Menedżerze reklam („Add text/headline option”): `warianty_tekstu`, `warianty_naglowka`,
`warianty_opisu` – listy dodatkowych wersji (razem z główną maks. 5 każdego rodzaju); Meta sama dobiera najlepsze.
Film już wgrany do biblioteki Meta: `"film": "meta:<ID filmu>"` (lista: `meta-ads biblioteka`).
Zestaw: `budzet_dzienny`, `kraje`, `wiek_od`, `wiek_do`, `plec`, `advantage_plus`,
`optymalizacja` (`PURCHASE`, `WARTOSC` – najwyższa wartość, `lejek_booking`, `lejek_qualified`),
albo `id` istniejącego zestawu, żeby tylko dołożyć do niego reklamy. Kampania: `nazwa`, `cel`,
opcjonalnie `budzet_dzienny` (budżet kampanii) albo `id` istniejącej kampanii.

## Testy

```bash
python3 -m unittest discover -s meta-ads/tests
```

Bez sieci – atrapy Meta i Lejka.
