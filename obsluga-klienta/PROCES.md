# Obsługa klienta AI Models Partners: instrukcja procesu

Ten plik jest instrukcją dla Claude i dla ludzi. Każda sesja pracująca nad klientem czyta go na początku.
Pełne uzasadnienie i lista rzeczy do zbudowania: dokument „Automatyzacja obsługi klienta: podsumowanie i lista do zbudowania".

Stan: wersja pilotażowa dla 2–3 klientów. Część kroków jest ręczna i jest tak oznaczona.

## Zasady stałe

1. **Karta klienta jest jedynym źródłem prawdy.** Czego nie ma w karcie, to nie istnieje. W pilotażu kartą jest wiersz w zakładce „Klienci" arkusza „CRM Michała" plus plik `karta.md` w folderze klienta na Dysku.
2. **Jedna sesja na klienta,** z jego nazwiskiem w tytule. Krótkie sesje na zadanie zamiast jednej długiej rozmowy.
3. **Przed każdą akcją sprawdź, czy nie została już wykonana** (render, SMS, publikacja). Każda wykonana akcja dostaje wpis w karcie.
4. **Nic nie stoi po cichu.** Błąd albo brak odpowiedzi tworzy zadanie dla człowieka.
5. **Kanał do klienta:** SMS z drugiego numeru w Quo, podpis „Mark". Bez grup na WhatsAppie, bez maila.
6. **Pierwszy SMS bez linku.** Link dopiero po odpowiedzi klienta. Linki tylko z aimodelspartners.com, bez skracaczy.
7. **SMS-y poza szablonami** (`SMS.md`) idą do akceptacji Marka przed wysłaniem.
8. **Na pytanie klienta, czy rozmawia z człowiekiem czy z AI,** Claude nie zaprzecza, że jest AI. Taka rozmowa trafia do Marka.
9. **Pieniądze, reklamacje i sprawy spoza zakresu** trafiają do Michała albo Marka, Claude ich nie rozstrzyga.
10. **Kredyty HeyGena:** próbki to 1–2 zdania. Pełne filmy dopiero po wyborze klona i głosu. Trzecia runda próbek i każdy ponowny render wymagają zgody Marka.
11. **Nie generujemy** konkretnych nieruchomości, efektów wykonanej pracy ani innych prawdziwych osób. Twarzy dzieci nie używamy nigdy.
12. **Godziny:** do klienta piszemy tylko w jego godzinach dziennych (strefa czasowa z CRM).

13. **Miejsce na klona:** przy zakładaniu karty klienta sprawdź wolne miejsca na klony na podłączonym koncie HeyGen. Gdy jest 0, od razu powiadom Marka (Telegram): „brak miejsca na klona dla <klient>, przełącz konto albo wskaż klona do usunięcia”. Nie czekaj z tym do nagrania. Klona nie usuwaj nigdy bez wskazania przez Marka.

14. **Nie nazywamy narzędzi w wiadomościach do klienta.** Nie piszemy „HeyGen” ani nazw innych narzędzi, z których korzystamy. Piszemy „your confirmation link”, „your clone”, „your videos”. Wyjątek: adres linku ze zgodą zawiera nazwę narzędzia i tego nie zmienimy, dopóki nie ma naszego stałego linku pośredniego; w treści i tak jej nie wymieniamy.

15. **Wysyłka bez nadzoru:** SMS wysyłany bezpośrednio z sesji Claude wymaga kliknięcia zgody w aplikacji i bez niej nie wychodzi (potwierdzone 24.12: dwa zaplanowane SMS-y nie wyszły). Zanim zaplanujesz wysyłkę na czas, gdy nikt nie patrzy, powiedz o tym wprost i umów się, kto kliknie zgodę, albo wyślij przez kolejkę w Make. Nigdy nie obiecuj, że zaplanowany SMS „pójdzie sam”.

16. **Konto HeyGen przełącza człowiek, ręcznie** (decyzja Marka 30.12: bez API HeyGena, bez dodatkowych opłat). Przed każdym renderem i przed linkiem ze zgodą Claude sprawdza, czy podłączone konto to konto z kolumny „Konto HeyGen” w karcie klienta (lista klonów na koncie musi zawierać klona klienta). Gdy nie: zadanie dla Marka „przełącz HeyGen na <konto> dla <klient>”, etap czeka „na Marka”, a prace dla klientów z tego samego konta grupujemy, żeby przełączać jak najrzadziej. Nigdy nie renderujemy na innym koncie „na próbę”. Czekanie na przełączenie niczego nie blokuje: dopóki konto nie jest przełączone, Claude robi wszystko, co się da, dla klientów z aktualnie podłączonego konta, a dla klientów z drugiego konta prace bez HeyGena (brief, scenariusze, SMS-y, materiały do montażu). Po przełączeniu od razu nadrabia kolejkę renderów dla tego konta.

17. **Kto dostaje powiadomienia** (decyzja Marka 30.12): do chwili zakupu wszystko o kliencie idzie do Michała (leady, rozmowy, płatność w toku). Od zakupu wszystko idzie do Marka: zadania, wiadomości od klienta, kontrole, zastoje. Samo powiadomienie „nowy klient kupił” dostają obaj (propozycja Claude, do potwierdzenia). Michał po zakupie dostaje tylko sprawy pieniędzy i reklamacji (zasada 9).

18. **Nie pytamy klientów o liczbę zapytań** (decyzja Marka 30.12). Żadnych wiadomości w rodzaju „ile osób się odezwało po filmach?” ani o słabych wynikach: jeśli nikt nie pisze, sami zwracamy na to uwagę i źle nastawiamy klienta. Do klientów piszemy o tym, co zrobiliśmy i co wyszło dobrze. Zapytania oceniamy z danych (komentarze, kliknięcia, wiadomości, o których klient sam napisze).
19. **SMS z efektami** (decyzja Marka 30.12). Zamiast pytać, wysyłamy klientowi krótką, motywującą wiadomość o wynikach: najwyżej raz na 7 dni i tylko gdy jest konkretny dobry wynik z Metricoola (próg wyświetleń, najlepszy film do tej pory, wzrost tydzień do tygodnia). 2–3 zdania po angielsku, prawdziwe liczby z nazwą filmu i kanału, na końcu co wychodzi dalej. Bez linków, bez nazw narzędzi, bez obietnic. Gdy nie ma się czym pochwalić, nie naciągamy liczb. Projekt przygotowuje nadzorca, zatwierdza Marek.
20. **Rozruch: 4 filmy tygodniowo dla każdego klienta** (decyzja Marka 30.12, do odwołania). Dajemy więcej niż w umowie, żeby rozruszać konta, zadowolić klientów i mieć przykłady. Nadzorca pilnuje, żeby każdy klient miał 4 filmy zaplanowane na najbliższe 7 dni i zapas co najmniej 4 zatwierdzonych scenariuszy.
21. **Scenariusze z wyników.** Nadzorca przygotowuje dla Groka i ChatGPT raport „Wyniki z Metricoola” (lista filmów z liczbami, wzorce konkurencji, tematy już użyte). Modele wyciągają własne wnioski i proponują następne filmy; nadzorca ocenia paczkę (przyjęty / do poprawy / odrzucony) i dopiero przyjęte idą do Marka i klienta.
22. **Zadania dla Groka przez Dysk, nie przez API** (decyzja Marka 30.12). Folder „Grok – zadania” na Dysku: nadzorca zapisuje dokument „ZADANIE – klient – temat – data”, bot Groka sprawdza folder kilka razy dziennie i zapisuje „WYNIK – …” o tej samej nazwie. Nadzorca ocenia wynik, zanim trafi do Marka i klienta. Zasady dla Groka są w dokumencie „INSTRUKCJA – Grok, przeczytaj najpierw” w tym folderze. Automat w Make zostaje jako droga zapasowa.
23. **Kadry klona: ChatGPT robi, Claude sprawdza, Marek akceptuje, dopiero potem kredyty** (decyzje Marka 30.12). Kadry (zdjęcia klienta w nowych miejscach) generuje ChatGPT z zadań w folderze „ChatGPT – kadry” na Dysku, jako edycję zdjęcia wzorcowego: ta sama osoba, ta sama postawa, zmienia się tylko to, o co prosi zadanie. Claude ogląda każdy kadr (twarz, logo co do litery, naturalność) i odrzuca złe. Marek akceptuje kadry. Dopiero zaakceptowane kadry trafiają do HeyGena jako wyglądy klona i dopiero wtedy powstają próbki wideo. Żadnych kredytów HeyGen na kadr, którego Marek nie zaakceptował.
24. **Scenariusze łańcuchem przez Dysk, bez API** (decyzja Marka 30.12). W folderze „Grok – zadania”: ZADANIE (Claude) → WYNIK (Grok: research w sieci, scenariusze, paczka zdjęć z licencjami, lista ujęć do wygenerowania) → KOREKTA (ChatGPT: poprawione scenariusze, pliki „OBRAZ – …”) → FINAL (Grok: sprawdza zmiany ChatGPT i fakty, wersja ostateczna). Claude ocenia dopiero FINAL i pokazuje go Markowi. Przegląd co 2 godziny zgłasza, gdzie łańcuch stoi dłużej niż 6 godzin.
25. **Wyniki z Metricoola dla Groka i ChatGPT** (decyzja Marka 31.12). Nadzorca codziennie tworzy w folderze „Grok – zadania" dokument „WYNIKI – <klient> – Metricool – stan na RRRR-MM-DD" dla każdej marki: obserwujący, opublikowane filmy z liczbami per kanał, co działa, wnioski do scenariuszy, braki danych. Grok czyta go przed pisaniem scenariuszy, ChatGPT przy korekcie.
26. **Każdy scenariusz ma dać widzowi konkretny wniosek i powód do komentarza** (wniosek po filmie o Kubie, 31.12). Scenariusz kończący się na „za wcześnie, by oceniać" wraca do poprawy.
27. **Film dopiero po akceptacji scenariusza przez klienta** (decyzja Marka 31.12). Scenariusze ocenione przez Claude'a trafiają na stronę klienta; klient dostaje wiadomość z linkiem, akceptuje każdy scenariusz albo wpisuje uwagi. Nagranie i montaż ruszają dopiero dla scenariuszy zaakceptowanych na stronie. Zmieniony tekst wcześniej zaakceptowanego scenariusza wymaga ponownej akceptacji.
28. **Powiadomienie na Telegram**, gdy coś czeka na decyzję Marka (jedna krótka wiadomość na przebieg).

## Role

| Kto | Zakres |
|---|---|
| Michał | Sprzedaż, ustalenia z klientem, relacja. Potwierdza pakiet i to, kto publikuje. Dzwoni do klienta, który milczy. |
| Marek | Kontrola jakości: zdjęcia, klon, gotowe filmy. Akceptacja SMS-ów poza szablonami. Decyzje o kredytach i stylu. |
| Claude | Prowadzenie klienta przez etapy, SMS-y, klon i próbki, recenzja scenariuszy, briefy, render, montaż, publikacja, wyniki. |
| Grok | Badanie rynku i trendów, scenariusze, propozycje ujęć, zdjęcia i nagrania ze źródłami. Cel: zasięgi i nowi klienci dla klienta. |

## Etapy

### Trzy fazy (główny status klienta w panelu)

Ustalone z Markiem 30.12. Nad 21 etapami jest prosty podział:

| Faza | Od – do | Co mierzymy |
|---|---|---|
| 1. Wdrożenie | zakup → zaakceptowany pierwszy film (etapy 1–16) | dni od zakupu względem planu |
| 2. Pierwsza paczka | pierwszy film → dostarczone pierwsze 8 filmów (albo tyle, ile klient kupił na pierwszy miesiąc) | X z 8 zaakceptowanych i opublikowanych |
| 3. Obsługa miesięczna | każdy kolejny miesiąc rozliczeniowy, liczony od daty zakupu | kupione w zamówieniu vs scenariusze zaakceptowane vs filmy wysłane, zaakceptowane, opublikowane |

„Kupione” bierzemy z zamówienia (Lejek → karta klienta, kolumna Filmy/mies.), nie z pamięci. Brak tej liczby to brak danych do uzupełnienia przez Michała, nie zero.

### Rozliczenie tygodniowe

Ustalone z Markiem 30.12. Liczbę kupioną na miesiąc dzielimy na cztery tygodnie: to tygodniowy obowiązek publikacji (8 filmów na miesiąc = 2 na tydzień). Rozliczamy się co tydzień, licząc tygodnie od daty zakupu.

- Klient akceptuje filmy paczkami, zwykle po 4, nie pojedynczo. Jedna zaakceptowana paczka to zapas na kolejne tygodnie.
- **Zapas** = filmy zaakceptowane, a jeszcze nieopublikowane, przeliczone na tygodnie. Cel: co najmniej jeden pełny tydzień zapasu u każdego klienta.
- Gdy zapas spada poniżej tygodnia, powstaje zadanie: nowa paczka do akceptacji (albo przypomnienie klientowi, jeśli paczka czeka u niego).
- Tydzień bez wymaganej liczby publikacji to zaległość widoczna w panelu, z przyczyną: czeka na klienta, na nas czy na Marka. Zaległość z winy klienta nie przepada, przechodzi na kolejne tygodnie.

Każdy etap ma: co się dzieje, kto to robi, co kończy etap.

| Nr | Etap | Kto | Koniec etapu |
|---|---|---|---|
| 1 | Zakup | klient | Płatność zaksięgowana |
| 2 | Karta klienta | Claude, potem Michał | Wiersz w „Klienci" wypełniony, Michał potwierdził liczbę filmów i postów, rundy poprawek, kto publikuje |
| 3 | Zapowiedź | Michał | Michał napisał ze swojego numeru, że odezwie się Marek |
| 4 | Powitanie | Claude | SMS 1 wysłany, klient odpisał, SMS 2 z linkiem do nagrania wysłany |
| 5 | Nagranie i zdjęcia | klient | Nagranie i zdjęcia w folderze klienta |
| 6 | Brief klienta | Claude | `brief.md` w folderze: kwestionariusz, pełny zapis nagrania, dane formalne, ustalenia Michała, linki do materiałów |
| 7 | Wybór zdjęć | Marek | Wskazane zdjęcia do klona |
| 8 | Klon i głos | Claude | Klon i głos utworzone, zapisane konto HeyGen w karcie |
| 9 | Zgoda | klient | Klient kliknął link ze zgodą |
| 10 | Próbki | Claude | Kilka wersji, każda 1–2 zdania, różne zdania, nazwisko lub nazwa firmy w co najmniej jednej |
| 11 | Kontrola próbek | Marek | Próbki zatwierdzone do wysyłki |
| 12 | Wybór klona | klient | Wybrany obraz i głos. Gdy głos nie pasuje: link „Nagraj lepszy głos", nowe próbki głosu |
| 13 | Scenariusze | Grok, potem Claude | Scenariusze sprawdzone: źródła, zgodność z briefem, wymogi branży, wymowa, uzasadnienie zasięgowe |
| 14 | Akceptacja scenariuszy | klient | Zaakceptowane albo uwagi naniesione |
| 15 | Konta do publikacji | klient | Tylko przy publikacji przez nas: konta podpięte w Metricoolu (link ważny 3 dni) |
| 16 | Film pilotażowy | Claude | Jeden film, klient ocenił treść i styl, uwagi zapisane jako ustawienia klienta |
| 17 | Paczka filmów | Claude | Reszta pierwszej paczki w ustalonym stylu |
| 18 | Kontrola filmów | Marek | Filmy zatwierdzone |
| 19 | Akceptacja filmów | klient | Akceptacja jest zgodą na publikację |
| 20 | Dostawa | Claude | Publikacja przez Metricool albo pliki z opisami w folderze klienta |
| 21 | Wyniki | Claude | Wyniki po 48 godzinach i 7 dniach zapisane i przekazane Grokowi |

Od drugiego miesiąca: etapy 13–14 i 17–21, bez pilota. Posty i karuzele ruszają po etapie 16.

## Czasy docelowe

- Pierwsze wersje klona (etap 12: SMS z linkiem do wyboru) klient dostaje między 24. a 48. godziną od chwili, gdy nagranie jest w jego folderze. Nie wcześniej niż po 24 godzinach, nawet gdy próbki są gotowe szybciej: wtedy czekają i SMS wychodzi o wyznaczonej porze, w godzinach dziennych klienta.
- 48 godzin obowiązuje, gdy klient zrobi swoje zgodnie z wytycznymi (poprawne nagranie, zdjęcia, zgoda). Czas, w którym czekamy na klienta, liczymy osobno.
- Pozostałe czasy etapów ustalamy po pierwszym kliencie pilotażu.

### Tempo: nie za szybko (ustalone z Markiem 29.12)

Klient ma widzieć staranną pracę, nie automat. Pracę wykonujemy od razu, ale wysyłkę wstrzymujemy.

- **Każdy efekt pracy** (wersje klona, scenariusze, pierwszy film, kolejne filmy) wychodzi nie wcześniej niż 24 godziny po zdarzeniu, które go uruchomiło: zakupie, nagraniu, akceptacji klona, akceptacji scenariuszy, akceptacji poprzedniego filmu.
- **Scenariusze** nie wcześniej niż 24 godziny po zakupie, także u klienta, który ma już gotowego klona.
- **Pierwszy film** nie wcześniej niż 24 godziny po akceptacji klona i scenariuszy.
- **Najwyżej jedna wysyłka efektów pracy na dobę.** Jedna wysyłka może zawierać kilka filmów naraz (paczkę); nie wysyłamy natomiast kilku osobnych wysyłek w odstępie godziny czy dwóch.
- **Paczka kolejnych filmów** (zwykle 3, przy pakiecie 4 filmów): wychodzi jedną wysyłką około 48 godzin po akceptacji pierwszego filmu, nie wcześniej. Klient akceptuje każdy film z paczki osobno na swojej stronie.
- **Wyjątki, które idą od razu:** powitanie, potwierdzenia („got it, thank you”), odpowiedzi na pytania, link ze zgodą o umówionej porze, przypomnienia.
- Gotowy materiał czeka w kolejce wysyłek z wyznaczoną porą, w godzinach dziennych klienta. Górna granica zostaje: 48 godzin, gdy klient zrobił swoje.
- **Poprawki po uwagach klienta:** poprawiona wersja wychodzi następnego dnia po uwagach, w godzinach dziennych klienta. Nie tego samego dnia, nawet gdy jest gotowa wcześniej.

## Zdjęcia: trzy drogi

Na ekranie zdjęć po nagraniu klient wybiera jedną z trzech opcji, zapisaną w karcie:

1. Wgrywa zdjęcia teraz.
2. Wyśle później: dostaje SMS z linkiem tylko do zdjęć (szablon 6) i przypomnienie. Zegar 24–48 godzin rusza, gdy są i nagranie, i zdjęcia.
3. Nie ma dobrych zdjęć i zgadza się na ujęcia z AI: wygląd przygotowujemy na podstawie nagrania. Zegar rusza od nagrania. Marek zatwierdza wygenerowane ujęcia tak samo jak zdjęcia.

## Dodatkowe ujęcia (u każdego klienta)

Niezależnie od drogi ze zdjęciami, w etapie 8 generujemy w HeyGenie dodatkowe ujęcia klienta (inne kadry, stroje, tła), żeby klon miał kilka wyglądów: część w pełni realistycznych, część podrasowanych. Marek zatwierdza je przed próbkami. Czas i kredyty na to mieszczą się w oknie 24–48 godzin i są liczone w karcie klienta.

## Zgoda na klona: umawiamy moment

Link ze zgodą HeyGena jest ważny krótko, więc nie wysyłamy go w ciemno.

1. Gdy klon jest gotowy do zgody, SMS 7a pyta klienta, kiedy ma 2 minuty: teraz (odpisuje READY) albo o podanej godzinie.
2. Na umówioną godzinę (w strefie klienta) ustawiamy zaplanowane uruchomienie. Link generujemy dopiero wtedy i od razu wysyłamy SMS-em 7.
3. Po kilku minutach sprawdzamy, czy zgoda przeszła. Jeśli nie, SMS 7b: odpisz READY, wyślemy nowy link. Starego linku nie wysyłamy ponownie.
4. Bez odpowiedzi na 7a: przypomnienie po kilku godzinach, potem zadanie dla Michała.
5. Godzina umówiona z klientem i czas kliknięcia trafiają do karty. Czekanie na zgodę liczymy jako czas klienta.

Docelowo: stały link na naszej stronie, który tworzy świeży link HeyGena w chwili kliknięcia, wtedy umawianie nie jest potrzebne.

## Ścieżka zapasowa: awatar ze zdjęcia (propozycja Marka 30.12, do zatwierdzenia szczegółów)

Dla klientów, którzy utknęli na nagraniu albo na potwierdzeniu klona. Zamiast realistycznego klona z nagrania robimy
prostszego, mniej realistycznego awatara z jednego zdjęcia klienta. Cel: klient dostaje pierwszy film w obiecanym
czasie, a wdrożenie nie stoi tygodniami.

**Kiedy proponujemy** (pierwszy spełniony warunek):
- 5 dni od prośby o nagranie i brak nagrania mimo dwóch przypomnień;
- 2 nieudane próby potwierdzenia klona (link wygasł, klient nie dał rady przejść kroku);
- klient sam mówi, że nie chce albo nie może się nagrać.

**Czego potrzebujemy od klienta:**
- jednego dobrego zdjęcia wysłanego przez niego samego (zasady jak w „Zdjęcia: trzy drogi”);
- pisemnej zgody w SMS-ie na użycie zdjęcia do awatara w jego filmach. Bez tej wiadomości nie zaczynamy.
  Zdjęć z internetu ani z jego profili nie bierzemy sami;
- głosu: krótka wiadomość głosowa od klienta (30–60 s) albo, gdy jej nie przyśle, neutralny głos z biblioteki,
  który klient wybiera z dwóch próbek. Głosu z nagrań rozmów telefonicznych nie klonujemy.

**Jak to idzie:** propozycja SMS-em (szablon do napisania) → zdjęcie i zgoda → 2 wersje awatara i 2 próbki głosu →
klient wybiera tak jak przy klonie (etapy 9–12) → dalej zwykły proces od scenariuszy.

**Zasady:**
- klientowi mówimy wprost, że to wersja prostsza od pełnego klona i że w każdej chwili może dosłać nagranie,
  a wtedy przechodzimy na pełnego klona bez dopłaty;
- w karcie klienta kolumna „Uwagi”: „Typ: awatar ze zdjęcia” i data; panel pokazuje to przy kliencie;
- decyzję o przejściu na tę ścieżkę podejmuje Marek (zadanie na Telegram: „<klient> utknął na <etap> od <n> dni,
  zaproponować awatar ze zdjęcia?”); Claude sam jej nie proponuje klientowi;
- kredyty: próbki 1–2 zdania, jak przy klonie.

**Do sprawdzenia przed pierwszym użyciem:** jakość awatara ze zdjęcia na koncie, na którym jest klient (ruch, usta,
gesty) i czy nadaje się do ujęć innych niż popiersie; porównanie na jednym kliencie testowym.

## Od scenariuszy do publikacji: kolejność i punkty kontrolne

Automat w Make dla wymiany Grok–ChatGPT i dla b-roll: `SCENARIUSZE-MAKE.md`. Instrukcja dla modeli: `SCENARIUSZE-INSTRUKCJA.md`.

Ustalone z Markiem 28.12. Uzupełnia etapy 13–21.

1. **Scenariusze** idą do klienta po akceptacji klona. Klient akceptuje albo daje uwagi; uwagi nanosimy i wysyłamy ponownie.
2. **Pierwszy film** robimy sam, zanim powstanie reszta. Klient ocenia cięcia, przejścia i styl. Jego uwagi zapisujemy jako ustawienia klienta i stosujemy do wszystkich kolejnych filmów.
3. **Kolejne filmy** powstają dopiero po akceptacji pierwszego i idą do klienta do akceptacji.
4. **Publikacja:** zaakceptowane filmy planujemy w Metricoolu. Liczbę filmów bierzemy z karty klienta (wpisuje Michał); nie planujemy więcej, niż jest w karcie.
5. **Kontrola po 2 opublikowanych filmach:** szybki rzut oka na wyniki. Jeśli są w normie, lecimy dalej bez zmian. Jeśli wyraźnie poniżej normy, wstrzymujemy planowanie kolejnych i zgłaszamy Markowi z propozycją zmiany.
6. **Wnioski po 4 opublikowanych filmach:** co zadziałało, co poprawić pod zasięg i skuteczność. Wnioski trafiają do Groka (tematy, haczyki) i do ustawień klienta (styl). Jeśli wszystko jest w porządku, zapisujemy to i nic nie zmieniamy.

„Norma” nie ma jeszcze liczby. W pilotażu ocenia ją Marek; po pierwszych klientach ustalimy próg z danych.

**Scenariusze: kto je pisze.** Grok robi research i pierwszą wersję, ChatGPT recenzuje, Grok poprawia (dwie rundy), Claude sprawdza zgodność z briefem, źródła, wymogi branży i wymowę. Docelowo wymianę prowadzi scenariusz w Make przez API obu modeli, uruchamiany zmianą etapu w karcie; stała instrukcja dla modeli leży w repozytorium. Do czasu zbudowania: po staremu, ręcznie.

**Materiały dodatkowe (b-roll): dopiero po akceptacji scenariuszy.** Grok nie szuka materiałów do scenariuszy, których klient jeszcze nie zaakceptował. Po akceptacji dla każdego scenariusza wyszukuje ujęcia i zdjęcia, a pliki trafiają do folderu klienta `06_Production/<nr scenariusza>/broll/` razem z listą: co to jest, skąd pochodzi, do której sceny. Bierzemy tylko materiały, do których mamy prawo (stock z licencją, materiały klienta, własne generacje); przy każdym pliku zapisujemy źródło. Ujęcia z wizerunkiem klienta powstają na koncie HeyGen z jego klonem.

**Uwagi klienta: dwie drogi, jedno miejsce.** Klient może dać uwagi do filmu na stronie „Your videos” (akceptacja, prośba o zmiany, uwagi do momentu) albo zwykłym SMS-em. Obie drogi trafiają do karty klienta jako jedna lista uwag do danego filmu. Uwagę z SMS-a przypisujemy do filmu, który klient ostatnio dostał; gdy nie wiadomo, którego filmu dotyczy, dopytujemy jednym SMS-em. Akceptacja SMS-em („looks great, approved”) liczy się tak samo jak kliknięcie na stronie i zapisujemy jej treść w karcie. Po naniesieniu poprawek klient dostaje SMS z linkiem do nowej wersji.

**Jak klient ogląda filmy do akceptacji:** film z folderu klienta na Dysku wysyłamy przez Metricool na kanał YouTube marki „AI MODELS PARTNERS” jako niepubliczny (unlisted), link trafia na stronę klienta „Your videos”, a klient dostaje SMS z linkiem do tej strony. Nie wysyłamy gołego linku do YouTube'a, bo akceptacja i uwagi mają wracać przez stronę. Do czasu wdrożenia obsługi YouTube'a na stronie: plik MP4 w WordPressie.

**Posty karuzelowe:** osobna ścieżka, do zaprojektowania po pilotażu. Nie wchodzą w ten przebieg.

## Wiadomości o wynikach („jest się czym pochwalić”)

Do klienta wysyłamy wiadomość o wynikach tylko wtedy, gdy jest dobry powód, nie według kalendarza.

- Kiedy: film wyraźnie przebił dotychczasową średnią klienta, padł rekord wyświetleń lub zasięgu, przyszło zapytanie od klienta końcowego, miesiąc zamknął się wzrostem.
- Skąd dane: Metricool (klienci z podpiętymi kontami). U pozostałych tylko to, co klient sam zgłosi.
- Treść: jedna konkretna liczba, który film, jedno zdanie „co z tego wynika”. Bez zaokrąglania w górę i bez liczb, których nie mamy w danych.
- Częstotliwość: najwyżej jedna taka wiadomość na tydzień na klienta.
- Słabych wyników nie wysyłamy jako „pochwały”; trafiają do Marka i Groka jako sygnał do zmiany tematów.
- Kanał: pole „Kanał” w karcie klienta (SMS domyślnie; WhatsApp lub Telegram, jeśli klient go używa i się zgodził). Kolejka wysyłek ma pole kanału, więc szablon jest jeden, a zmienia się tylko droga.

## Przypomnienia

- Brak reakcji klienta: przypomnienie po 2 i po 5 dniach.
- Po 7 dniach: zadanie dla Michała „zadzwoń do klienta".
- Link Metricool: przypomnienie po 2 dniach, nowy link po wygaśnięciu, po drugim wygasłym zadanie dla Michała.
- STOP od klienta: nie piszemy więcej z tego numeru, powiadomienie dla Marka i Michała.

## Folder klienta na Dysku

`Client Uploads/<Imię Nazwisko>/`

- `01_Clone` nagranie
- `02_Photos` zdjęcia klienta
- `03_Questionnaire` odpowiedzi
- `04_Materials` materiały z życia i z pracy
- `05_Scripts` scenariusze i recenzje
- `06_Production` briefy i pliki montażowe
- `07_Final` gotowe filmy i posty z opisami
- `karta.md`, `brief.md`

## Co w pilotażu jest ręczne

- Popchnięcie Groka (Marek, jedno zdanie z linkiem do briefu).
- Przełączenie konta HeyGen na to, na którym jest klon klienta (Marek).
- Założenie marki w Metricoolu (Marek lub Michał).
- Strona wyboru klona i strony akceptacji, dopóki nie ma stałych linków: strona klienta robiona tak jak dotychczas, scenariusze w dokumencie do akceptacji, filmy w folderze na Dysku.

## Co mierzymy u każdego klienta pilotażu

- Daty rozpoczęcia i zakończenia każdego etapu.
- Minuty pracy człowieka i kto ją wykonał.
- Zużycie Claude (z sesji klienta) i kredyty HeyGena, z podziałem na etapy.
- Miejsca, w których klient się zgubił albo dopytywał.
- Błędy i to, czy zostały zgłoszone, czy wyszły przypadkiem.

## Do sprawdzenia przed pierwszym klientem

- Drugi numer w Quo kupiony i objęty rejestracją do wysyłki w USA.
- Konto HeyGen z kredytami podłączone do Claude.
- Zakładka „Klienci" w arkuszu „CRM Michała".
- Rzeczywista ważność linku ze zgodą HeyGena.
