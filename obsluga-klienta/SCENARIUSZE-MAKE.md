# Scenariusze i b-roll w Make: Grok + ChatGPT

Dwa scenariusze Make (eu1, zespół 2175967), które realizują krok „Od scenariuszy do publikacji" z `PROCES.md`. Stan na 2026-12-29: zbudowane, sprawdzone na zaślepkach, **wyłączone**, bo w Make nie ma jeszcze połączeń xAI, OpenAI i Google Drive (patrz „Co musi zrobić Marek").

| Co | Id | Webhook |
|---|---|---|
| A: „Obsługa – Scenariusze: Grok + ChatGPT → 05_Scripts" | scenariusz 9493682, webhook 4379608 | `https://hook.eu1.make.com/p1vp5e4y3dbn82nyiz68yjaeovjukson` |
| B: „Obsługa – Materiały (b-roll): Grok → 06_Production" | scenariusz 9493727, webhook 4379622 | `https://hook.eu1.make.com/zdchl1syyem1c24ilyp92u3q9d3y5gxw` |
| Magazyn danych „Obsługa – instrukcje dla modeli" | 314665, rekord o kluczu `instrukcja` | – |
| Struktury danych | 789049 (pola instrukcji), 789050 (zapytanie do modelu) | – |

Adres webhooka działa jak hasło: kto go zna, może uruchomić scenariusz i wydać pieniądze na API. Nie wklejać poza repozytorium.

## Instrukcja dla modeli

Oba scenariusze czytają instrukcję z magazynu 314665 (moduł „Instrukcja dla modeli"). Wzorzec i sposób aktualizacji: `SCENARIUSZE-INSTRUKCJA.md`, sekcja „Jak zaktualizować instrukcję". Zmiana instrukcji nie wymaga ruszania modułów.

## Ścieżka A: scenariusze

### Zlecenie (POST, JSON)

```json
{
  "client_id": "RE-0012",
  "client_name": "Jan Kowalski",
  "branza": "Real Estate",
  "liczba_scenariuszy": 8,
  "brief_file_id": "<id pliku brief.md na Dysku>",
  "client_folder_id": "<id folderu klienta na Dysku>"
}
```

Pola zamienne i dodatkowe:

- `brief_text`: treść briefu wprost. Gdy jest, plik z Dysku nie jest potrzebny.
- `profile_text`: treść profilu klienta wprost. Gdy jest, plik `profil.md` z Dysku nie jest czytany.
- `scripts_folder_id`: id folderu `05_Scripts`. Gdy jest, scenariusz nie szuka go w folderze klienta.
- `branza`: „Real Estate" albo „Home Services". `liczba_scenariuszy` domyślnie 8.
- `test: true`: powiadomienia nie idą na Telegram, tylko na adres testowy (postman-echo). Reszta działa normalnie.

Z `brief_text` i `scripts_folder_id` ścieżka A działa bez połączenia Google Drive.

### Przebieg

1. Ustawienia (moduł 2): modele `grok-4.3` i `gpt-6.2-sol`, limity odpowiedzi 12 000 i 8 000 tokenów, limit 4 500 słów w poleceniu, Telegram. Zmiana modelu albo limitu to jedno pole w tym module.
2. Instrukcja z magazynu danych.
3. Brief i folder: ze zlecenia albo z Dysku (szuka `05_Scripts` w folderze klienta, pobiera `brief.md`). Gdy brak briefu albo folderu: powiadomienie i koniec, żaden model nie jest wywoływany.
4. Profil klienta: pole `profile_text` ze zlecenia, a gdy go nie ma, plik `profil.md` z folderu klienta (obok `brief.md`). Profil jest dołączany do briefu w każdym z trzech wywołań jako sekcja „PROFIL KLIENTA". Gdy nie ma ani pola, ani pliku, modele dostają „(brak profilu)" i pracują na samym briefie; to nie jest błąd.
5. Grok, runda 1: research z wyszukiwaniem na żywo (narzędzia `web_search` i `x_search`) i pierwsza wersja.
6. ChatGPT: recenzja i własne warianty, w tym sprawdzenie, czy każdy fakt ma źródło.
7. Grok, runda 2: wersja poprawiona z odpowiedzią na każdą uwagę (tylko `web_search`, do potwierdzania faktów).
8. Zapis dwóch Dokumentów Google w `05_Scripts`: „Scenariusze – klient – data" i „Wymiana Grok–ChatGPT – klient – data" (trzy wypowiedzi, modele, koszt Groka podany przez API, tokeny ChatGPT).
9. Telegram do Marka z linkami do obu plików.

Dwie rundy, trzy wywołania, bez pętli: trzeciej rundy poprawek scenariusz nie potrafi uruchomić.

### Profil klienta (`profil.md`)

Stały plik tekstowy w folderze klienta, obok `brief.md`. Nazwa dokładnie `profil.md`. Co w nim trzymać: ton i sposób mówienia, tematy, które klient lubi, czego klient nie chce (tematy, sformułowania), tematy już nagrane, uwagi klienta do poprzednich filmów. Uzupełnia się go po każdej serii. Instrukcja dla modeli mówi, że profil jest wiążący na równi z briefem, a przy różnicy wygrywa profil.

Odczyt pliku z Dysku wymaga połączenia Google Drive; do czasu jego założenia działa tylko pole `profile_text`.

### Błędy

- Grok nie odpowiedział w rundzie 1: powiadomienie, koniec (nie ma czego zapisać).
- ChatGPT nie odpowiedział: zapis „PRZERWANE – Wymiana…" z wersją 1, powiadomienie z linkiem, koniec.
- Grok nie odpowiedział w rundzie 2: zapis „PRZERWANE – Wymiana…" z wersją 1 i recenzją, powiadomienie, koniec.
- Model odpowiedział, ale bez tekstu (np. ucięty limitem): w pliku jest wpis „(BRAK TEKSTU W ODPOWIEDZI … – status: …)". Scenariusz idzie dalej, człowiek widzi to w pliku wymiany.

## Ścieżka B: materiały po akceptacji

### Zlecenie (POST, JSON)

```json
{
  "client_id": "RE-0012",
  "client_name": "Jan Kowalski",
  "branza": "Real Estate",
  "client_folder_id": "<id folderu klienta na Dysku>",
  "scenariusze": [
    {"nr": "1", "tytul": "Roboczy tytuł", "tekst": "pełny zaakceptowany tekst"},
    {"nr": "4", "tytul": "…", "tekst": "…"}
  ]
}
```

Pola dodatkowe: `production_folder_id` (id `06_Production`, wtedy nie szuka), `test: true` (jak w A), `lista_folder_id` (folder zapasowy na listę, gdy nie uda się ustalić folderu `broll`; używany w testach), `stub_grok` (gotowa odpowiedź zamiast Groka, tylko do testów).

### Przebieg (dla każdego scenariusza z listy)

1. Folder `06_Production/<nr>/broll/`: szuka, a gdy nie ma, zakłada. Istniejącego nie dubluje.
2. Grok z `web_search` dostaje tekst scenariusza i pole `broll` instrukcji. Zwraca JSON: scena, opis, typ, źródło, autor, licencja, adres strony, adres pliku. Dozwolone źródła są w instrukcji (Pexels, Pixabay, Unsplash, Mixkit, Coverr), do 15 pozycji.
3. Dla każdej pozycji Make próbuje pobrać plik z `plik_url`. Zapisuje do `broll` tylko wtedy, gdy serwer zwrócił wideo albo zdjęcie (nie stronę HTML).
4. W `broll` powstaje Dokument Google „Lista b-roll – scenariusz <nr> – klient – data": tabela z kolumnami scena, co, źródło i autor, licencja, strona, status. Status to „pobrane: nazwa pliku" albo „do pobrania ręcznie".
5. Na końcu jedno powiadomienie na Telegram z linkami do list.

Gdy Grok nie odpowie albo odda coś, co nie jest JSON-em, lista powstaje pusta z wyraźnym dopiskiem i scenariusz idzie do następnej pozycji.

Licencję każdego materiału i tak sprawdza człowiek na stronie źródła: model może pomylić licencję albo podać adres, który nie istnieje.

## Wyszukiwanie na żywo w API Groka

Jest. Dawny parametr `search_parameters` (Live Search) został wycofany. Teraz włącza się je jako narzędzia po stronie serwera w zapytaniu `POST /v1/responses`: `"tools": [{"type": "web_search"}, {"type": "x_search"}]`. Tak są ustawione moduły „Zapytanie: Grok…". Źródło: oficjalne repozytorium SDK i specyfikacja OpenAPI xAI oraz opis modułu xAI w Make, który wymienia te same typy narzędzi; dokumentacja: `https://docs.x.ai/developers/tools/overview`. Strony docs.x.ai nie dało się otworzyć z tej sesji (blokada sieci), więc szczegóły są z SDK, nie z samej strony. Prawdziwe wywołanie nie było wykonane, bo nie ma połączenia.

## Co sprawdzone, a co nie

Sprawdzone 2026-12-29 (kopia A z zaślepkami zamiast modeli oraz prawdziwe A i B w trybie `test`, zapis do folderu testowego na Dysku):

- webhooki A i B przyjmują zlecenie i uruchamiają scenariusz;
- odczyt instrukcji z magazynu danych;
- budowa zapytań do modeli: poprawny JSON przy cudzysłowach, nowych liniach i polskich znakach, limit tokenów jako liczba, narzędzia wyszukiwania na miejscu;
- wyciąganie tekstu i kosztu z odpowiedzi w formacie Responses API (także gdy przed tekstem są wpisy wyszukiwania);
- A, pełny przebieg: dwa Dokumenty Google w folderze, powiadomienie z linkami;
- A, model nie odpowiedział: plik „PRZERWANE…", powiadomienie, zatrzymanie;
- A, pusta odpowiedź modelu: wpis „BRAK TEKSTU…";
- A, profil klienta (sam moduł, na podstawionych danych): pole `profile_text`, plik znaleziony na Dysku, brak profilu. Pełnego przebiegu z profilem nie puszczałem;
- A w prawdziwym scenariuszu bez połączenia xAI: kończy się powiadomieniem „Grok nie odpowiedział", bez błędu scenariusza;
- B, pełny przebieg z gotową odpowiedzią: odpowiedź w znacznikach ```json jest czyszczona, tabela i lista powstają, pozycje bez pliku mają „do pobrania ręcznie";
- B, pobranie pliku z adresu (moduł pobierania) i rozpoznanie typu pliku;
- B, wybór „istniejący folder albo nowy" (poprawna metoda i adres zapytania).

Niesprawdzone, bo brak połączeń:

- prawdziwe wywołania Groka i ChatGPT (nazwy modeli, format odpowiedzi na żywo, wyszukiwanie);
- czas odpowiedzi: research z wyszukiwaniem może trwać kilka minut, a moduły wywołań API w Make mają limit czasu. Jeśli runda 1 będzie się urywać, pierwszym krokiem jest mniejsza liczba scenariuszy w zleceniu albo tańszy, szybszy model w module 2;
- wszystko, co idzie przez aplikację Google Drive: szukanie `05_Scripts` i `06_Production`, pobranie `brief.md` i `profil.md`, zakładanie folderów, zapis plików b-roll;
- limit wielkości pliku w Make przy dużych wideo (za duży plik trafi na listę jako „do pobrania ręcznie");
- prawdziwa wysyłka na Telegram z tych scenariuszy (adres i czat są te same co w działających scenariuszach AIMP).

Nazwy modeli są wybrane z list zwróconych przez oba konta (`/v1/models`) 2026-12-29. Zmienia się je w module 2.

Po testach: dokumenty testowe i folder testowy usunięte, scenariusz testowy usunięty. Żaden istniejący scenariusz Make nie był zmieniany.

## Test z prawdziwymi modelami (2026-12-29)

Połączenia podpięte: xAI 14421019 (A: moduły 11 i 17, B: moduł 16), OpenAI 14420792 (A: moduł 14). Google Drive nadal brak.

**A: przeszedł w całości.** Zmyślony klient, brief i profil w zleceniu, 2 scenariusze, tryb `test`. Czas 89 s (Grok runda 1: 30 s, ChatGPT: 31 s, Grok runda 2: 19 s). Koszt Groka wg API: 0,039 + 0,011 = 0,050 USD (`grok-4.3`). ChatGPT (`gpt-6.2-sol`): 3402 tokeny wejścia, 2623 wyjścia; API OpenAI nie podaje kwoty. Powstały dwa Dokumenty Google w folderze testowym, powiadomienie poszło na adres testowy. Profil zadziałał: haczyki są pytaniami, tematy nagrane nie wróciły. Recenzja wskazała dwa punkty researchu bez źródła i trzy zdania scenariuszy bez pokrycia; Grok je usunął. Adresów źródeł podanych przez Groka nikt nie otwierał.

**B: nie przeszedł, i był drogi.** Jeden scenariusz, model `grok-4.7`. Wywołanie trwało 294 s i kosztowało 1,73 USD, a lista wyszła pusta. Dwie przyczyny:

- `grok-4.7` domyślnie rozumuje na poziomie „high" i wykonał wiele wyszukiwań; stąd czas i koszt. Model w B zmieniony na `grok-4.3` (w A ten model z wyszukiwaniem kosztował 0,04 USD za rundę). Skutek dla B niesprawdzony;
- Grok przed wyszukiwaniem wysłał krótką wiadomość wstępną, a scenariusz brał pierwszą wiadomość z odpowiedzi zamiast ostatniej. Poprawione w A (moduły 12, 15, 18) i B (moduł 17), sprawdzone na podstawionej odpowiedzi z dwiema wiadomościami.

Po poprawkach B nie był puszczany ponownie (decyzja o kolejnym płatnym przebiegu należy do Marka). Bez połączenia Google Drive B i tak nie zapisze plików, tylko listę z adnotacją „do pobrania ręcznie".

Stan: A włączony (uruchamia go tylko webhook), B wyłączony. Dokumenty testowe zostały w folderze „TEST – Obsługa scenariusze Make (do wglądu Marka)" na Dysku.

## Co musi zrobić Marek

1. **xAI.** Klucz: `https://console.x.ai` → API Keys → Create (konto wymaga doładowania). W Make: Connections → Add → „xAI" → wkleić w pole „API Key".
2. **OpenAI.** Klucz: `https://platform.openai.com/settings/organization/api-keys` → Create new secret key (konto wymaga doładowania, minimum 5 USD). W Make: Connections → Add → „OpenAI (ChatGPT, Sora, DALL-E, Whisper)" → pole „API Key" (pole „Organization ID" może zostać puste).
3. **Google Drive.** W Make: Connections → Add → „Google Drive" → logowanie kontem, na którym jest „Client Uploads". Dla kont @gmail.com Make może zażądać własnego klienta OAuth z Google Cloud (pola Client ID i Client Secret); wtedy trzeba przejść instrukcję Make „Connect Google services using a custom OAuth client". Niepotwierdzone, okaże się przy zakładaniu.
4. Podpiąć połączenia w modułach (albo poprosić o to sesję Claude, która zrobi to jednym poleceniem po id połączeń):
   - A: Dysk w modułach 6, 7, 51 i 53, xAI w 11 i 17, OpenAI w 14;
   - B: Dysk w 4, 7, 9, 11, 13, 21, xAI w 16.
5. Włączyć oba scenariusze i puścić jedno zlecenie z `"test": true` i folderem testowym.

Kluczy nie wklejać do rozmowy ani do repozytorium, tylko w okno połączenia w Make.

## Koszt

Zmierzone w teście: 2 scenariusze w ścieżce A to 0,05 USD po stronie Groka (`grok-4.3`) plus około 3,4 tys. tokenów wejścia i 2,6 tys. wyjścia w ChatGPT. Jedno wywołanie B na `grok-4.7` kosztowało 1,73 USD, dlatego droższych modeli Groka nie należy ustawiać bez próby na jednym scenariuszu. Poniższy szacunek sprzed testu zostaje dla porządku. Rzetelnej kwoty ze źródłem nie ma: cenników nie dało się otworzyć z tej sesji, a ceny z wyników wyszukiwania są sprzeczne. Rząd wielkości dla zestawu 8 scenariuszy to mniej więcej 0,5–2 USD (trzy wywołania plus wyszukiwanie), bez gwarancji. Prawdziwy koszt Groka API podaje w każdej odpowiedzi i scenariusz zapisuje go w pliku wymiany oraz w powiadomieniu; po pierwszym zleceniu będzie znany dokładnie. Zużycie ChatGPT jest zapisywane w tokenach.

## Możliwe ulepszenie b-roll

Pewniejsze od linków podawanych przez model jest wyszukiwanie przez API Pexels (darmowy klucz, licencja Pexels pozwala na użycie komercyjne): Grok podaje tylko hasła do wyszukania, a Make pobiera plik wprost z odpowiedzi API. Do zrobienia, gdy obecna wersja okaże się za mało skuteczna.

## Przebieg dla Danny'ego Phuong Trana (2026-12-29, wieczór)

Na wyraźną prośbę Marka test poszedł na prawdziwym kliencie, wyłącznie przez `brief_text` (formularz + przepisane odpowiedzi z nagrania, patrz `TRANSKRYPCJA-MAKE.md`), z `test: true` i zapisem do folderu testowego. Nic nie trafiło do jego `05_Scripts` ani do niego.

Zmiany przed przebiegiem:

- Dysk Google podpięty w A i B (połączenie 14421045). W tym przebiegu moduły Dysku wykonały się bez błędu; odczyt `brief.md` i `profil.md` z prawdziwego folderu klienta nadal nie był sprawdzany.
- Instrukcja (pola `grok_1`, `grok_2`): Grok ma najpierw sprawdzić, co o kliencie wiadomo publicznie, oddzielić fakty ze źródłem od deklaracji klienta, nie zgadywać miast ani dzielnic, a w części C podać osobno pytania do klienta i fakty bez potwierdzenia.
- Model w B zmieniony na `grok-4.3`. B nie był uruchamiany ponownie.

Wynik: przebieg zakończony w 99 s (Grok 25 s, ChatGPT 45 s, Grok 20 s). Koszt Groka wg API: 0,0547 + 0,0160 USD. ChatGPT: 4932 tokeny wejścia, 3686 wyjścia (kwoty API nie podaje). Powstały dwa dokumenty w folderze testowym.

Ocena treści:

- Recenzja ChatGPT była rzeczowa: wyłapała dane rynkowe bez konkretnego źródła, za krótkie teksty i liczby podane jako fakt.
- Grok w wersji poprawionej napisał, że przyjął wszystkie uwagi, ale części nie wykonał. W scenariuszach 2 i 4 zostało „over two hundred transactions" jako fakt, w 1 „more than two decades" i „million-dollar-plus", w 3 „programs from three point five percent". To łamie regułę o deklaracjach klienta.
- Źródła z researchu to nazwy domen bez pełnych adresów; nikt ich nie otwierał.

Wniosek: dwie rundy nie gwarantują, że Grok wykona recenzję. Wynik wymaga sprawdzenia z briefem przed wysyłką do klienta (to i tak jest następny krok w procesie). Do rozważenia: twardsze polecenie w `grok_2` albo oddanie ostatniego słowa ChatGPT; każda taka zmiana to kolejny płatny przebieg testowy.

## Czwarty krok: ChatGPT z ostatnim słowem (2026-12-29, późny wieczór)

Decyzja Marka po przebiegu dla Danny'ego: ostatnie słowo ma ChatGPT. W scenariuszu A po poprawce Groka doszły moduły 55–58:

- 55: zapytanie (brief, profil, recenzja ChatGPT, wersja poprawiona Groka) z polem instrukcji `chatgpt_2`;
- 56: wywołanie OpenAI (połączenie 14420792, ten sam model co recenzja); przy błędzie scenariusz idzie dalej;
- 58: tekst wersji końcowej. Gdy ChatGPT nic nie odda, do dokumentu trafia wersja Groka z wyraźnym ostrzeżeniem w nagłówku.

Dokument „Scenariusze" zawiera teraz wersję końcową ChatGPT, a „Wymiana" wszystkie cztery kroki. Magazyn danych ma nowe pole `chatgpt_2` (redaktor sam nanosi niewykonane poprawki, usuwa z tekstu mówionego fakty bez źródła i deklaracje klienta, liczy słowa, wypisuje listę zmian i pytania do klienta).

Stan: zbudowane, **nieprzetestowane**. Przebieg sprawdzający na briefie Danny'ego nie został uruchomiony. Koszt jednego zlecenia wzrośnie o jedno wywołanie OpenAI, a czas o około 45 s (szacunek z czasu recenzji).
