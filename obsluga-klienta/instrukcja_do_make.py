#!/usr/bin/env python3
"""Wycina pola instrukcji z SCENARIUSZE-INSTRUKCJA.md i wypisuje JSON
gotowy do zapisania w magazynie danych Make (rekord `instrukcja`).

Użycie: python3 obsluga-klienta/instrukcja_do_make.py
"""
import json
import pathlib
import re
import sys

POLA = ["wspolna", "grok_1", "chatgpt", "grok_2", "chatgpt_2", "broll"]

plik = pathlib.Path(__file__).with_name("SCENARIUSZE-INSTRUKCJA.md")
tekst = plik.read_text(encoding="utf-8")
znalezione = {
    nazwa: tresc.strip()
    for nazwa, tresc in re.findall(
        r"<!-- pole: (\w+) -->\n(.*?)\n<!-- koniec -->", tekst, flags=re.S
    )
}
brak = [p for p in POLA if not znalezione.get(p)]
if brak or set(znalezione) - set(POLA):
    sys.exit(f"Błąd: brak pól {brak}, nieznane pola {sorted(set(znalezione) - set(POLA))}")
json.dump({p: znalezione[p] for p in POLA}, sys.stdout, ensure_ascii=False, indent=1)
print()
