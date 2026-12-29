# Transkrypcja nagrań klienta w Make

Scenariusz **„Obsługa – Transkrypcja nagrań klienta"** (id 9495521, zespół 2175967) zamienia nagrane odpowiedzi klienta na tekst i składa dokument „Transkrypcja – pytania i odpowiedzi" w folderze `03_Questionnaire` klienta. Stan na 2026-12-29: włączony, uruchamia go tylko webhook.

## Po co

Aplikacja nagrywania zapisuje w `01_Clone` małe pliki audio (`1-close-up-audio <data>.m4a`, `2-waist-up-audio <data>.m4a`), a w `03_Questionnaire` pliki `answers-…json` z pytaniami i czasami odpowiedzi (`answer_from`, `answer_to` w sekundach). Tekstu odpowiedzi tam nie ma. Bez tego kroku brief dla scenariuszy opiera się tylko na formularzu.

## Zlecenie (webhook)

Adres webhooka (id 4380044) jest w Make przy module 1; działa jak hasło, nie wklejać go publicznie.

```json
{
  "client_id": "K-014",
  "client_name": "Imię Nazwisko",
  "client_folder_id": "<id folderu klienta na Dysku>",
  "nagrania": [
    { "audio_id": "<id pliku 1-close-up-audio…m4a>", "answers_id": "<id pliku answers-1-close-up…json>" },
    { "audio_id": "<id pliku 2-waist-up-audio…m4a>", "answers_id": "<id pliku answers-2-waist-up…json>" }
  ]
}
```

- `client_folder_id`: scenariusz szuka w nim folderu `03_Questionnaire`. Zamiast tego można podać `questionnaire_folder_id` (wtedy dokument trafia dokładnie tam; tak robi się testy).
- `nagrania`: pary plik audio + plik answers. Kolejność w dokumencie taka jak w zleceniu.
- `"test": true`: powiadomienie idzie na adres testowy zamiast na Telegram.

## Co robi

1. Ustawienia (moduł 2): model transkrypcji `whisper-1`, model dopasowania `gpt-6.2-sol`, Telegram, polecenie dla modelu.
2. Szuka `03_Questionnaire` w folderze klienta (Dysk, połączenie 14421045).
3. Dla każdej pary: pobiera audio z Dysku, robi transkrypcję przez OpenAI (połączenie 14420792, angielski, z czasami segmentów), pobiera plik answers, a potem model układa tekst pod pytaniami.
4. Zapisuje jeden Dokument Google: dla każdego nagrania pytania z odpowiedziami, a pod nimi pełny surowy zapis tego nagrania.
5. Wysyła powiadomienie na Telegram z linkiem.

Pliki audio i answers są tylko czytane. Scenariusz niczego nie zmienia ani nie usuwa.

## Dlaczego dopasowanie robi model, a nie same znaczniki czasu

Pierwsza wersja przypisywała tekst do pytań wyłącznie po czasie i wynik był zły: czasy segmentów z transkrypcji rozjeżdżają się o kilka sekund względem okien z aplikacji, a jeden segment potrafi zawierać dwie odpowiedzi. Na nagraniach Danny'ego odpowiedzi 11–13 zlały się w jedną. Teraz model dostaje okna czasowe, segmenty z czasami i treść pytań, i ma kopiować słowa bez zmian. Tańszy model (`gpt-5.4-mini`) nadal mylił granice; `gpt-6.2-sol` ułożył 15 odpowiedzi poprawnie.

Skutek: podział na pytania jest oceną modelu. Dlatego pod każdym nagraniem zostaje surowy zapis, a nagłówek dokumentu mówi, że tekstu nie sprawdzał człowiek.

## Co sprawdzone (2026-12-29)

- Trzy przebiegi próbne do folderu testowego i jeden właściwy dla Danny'ego Phuong Trana: dokument powstał w jego `03_Questionnaire` (folder znaleziony po `client_folder_id`).
- Czas jednego przebiegu: 30–40 s dla dwóch nagrań po około 4 minuty.
- Powiadomienie sprawdzone tylko na adresie testowym.

Słabości wyniku, które widać u Danny'ego:

- transkrypcja myli nazwy własne: „Berkeley & Company" zamiast Beverly & Company, „Danny Phong Tran";
- drugie nagranie (plan do pasa) jest wyraźnie gorzej rozpoznane niż pierwsze, zdania są poszarpane;
- liczby („2003", „1989", „23 years", „3.5%", „700,000") trzeba porównać z nagraniem przed użyciem.

Niesprawdzone: nagrania dłuższe niż kilka minut (limit pliku w transkrypcji OpenAI to 25 MB), zachowanie przy braku jednego z plików, prawdziwa wysyłka na Telegram z tego scenariusza. Koszt nie był mierzony; API transkrypcji nie zwraca kwoty.

## Jak spiąć z aplikacją nagrywania

Docelowo scenariusz ma ruszać sam po zdarzeniu `recording_completed` z wtyczki Avatar Capture (format: `avatar-capture/plugin/amp-avatar-capture/WEBHOOK.md` na gałęzi `claude/avatar-capture-v0.6`). To nie jest jeszcze zrobione. Zdarzenie podaje linki do folderów (`links.clone_folder`, `links.questionnaire_folder`), a nie id plików, więc potrzebny jest krok pośredni:

1. Scenariusz, który odbiera zdarzenia z wtyczki, przy `event = recording_completed` i `test = false` wyciąga id folderów z linków.
2. Szuka na Dysku w `01_Clone` plików, których nazwa zawiera `-audio` i kończy się na `.m4a`, a w `03_Questionnaire` plików `answers-*.json` z tej samej wizyty (ta sama data w nazwie).
3. Paruje je po początku nazwy (`1-close-up`, `2-waist-up`) i wysyła zlecenie w formacie z tego dokumentu na webhook transkrypcji.

Uwagi z dokumentu wtyczki, które tu obowiązują: zdarzenie może przyjść dwa razy, więc przed zleceniem trzeba sprawdzić, czy w `03_Questionnaire` nie ma już dokumentu „Transkrypcja – pytania i odpowiedzi"; pliki audio mogą pojawić się na Dysku chwilę po zdarzeniu, więc przyda się kilkuminutowe opóźnienie. Wtyczki nie trzeba zmieniać.

Po transkrypcji tekst odpowiedzi powinien trafiać do briefu klienta (`brief.md` albo pole `brief_text` w zleceniu scenariuszy, patrz `SCENARIUSZE-MAKE.md`). Dziś robi się to ręcznie.
