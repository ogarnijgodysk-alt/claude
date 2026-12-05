#!/usr/bin/env python3
"""Łączy eksport kursantów i eksport zamówień z Publigo po adresie e-mail.

Użycie:
    python3 publigo_kursanci.py --kursanci dane/kursanci.csv --zamowienia dane/zamowienia.csv

Można podać tylko jeden z plików. Kodowanie, separator i kolumny są
wykrywane automatycznie; gdy wykrycie zawiedzie, wskaż kolumny ręcznie:
    --kol-email "E-mail" --kol-produkt "Produkty" --kol-kwota "Kwota"

Tworzy w katalogu wynik/kursanci:
    kursanci_podsumowanie.csv   jeden wiersz na osobę: dane, produkty, liczba zamówień, suma
    dostepy.csv                 jeden wiersz na parę osoba + produkt (wygodne do importu)
    raport.txt                  liczby i rozbieżności między plikami
"""
import argparse
import csv
import re
import sys
from collections import Counter, defaultdict
from pathlib import Path


def wczytaj(sciezka):
    surowe = Path(sciezka).read_bytes()
    for kod in ("utf-8-sig", "cp1250", "iso-8859-2"):
        try:
            tekst = surowe.decode(kod)
            break
        except UnicodeDecodeError:
            continue
    else:
        sys.exit(f"Nie umiem odczytać kodowania pliku {sciezka}")
    pierwsza = tekst.split("\n", 1)[0]
    sep = max(";,\t|", key=pierwsza.count)
    wiersze = list(csv.DictReader(tekst.splitlines(), delimiter=sep))
    if not wiersze:
        sys.exit(f"Plik {sciezka} jest pusty")
    kolumny = [k for k in wiersze[0].keys() if k]
    print(f"{sciezka}: {len(wiersze)} wierszy, kolumny: {', '.join(kolumny)}")
    return wiersze, kolumny


def znajdz(kolumny, wzorce, wymuszona=None, wymagana=False, opis=""):
    if wymuszona:
        if wymuszona not in kolumny:
            sys.exit(f"Brak kolumny '{wymuszona}'. Dostępne: {', '.join(kolumny)}")
        return wymuszona
    for wz in wzorce:
        for k in kolumny:
            if re.search(wz, k, re.I):
                return k
    if wymagana:
        sys.exit(f"Nie znalazłem kolumny: {opis}. Dostępne: {', '.join(kolumny)}")
    return None


def kwota(tekst):
    t = re.sub(r"[^\d,.-]", "", tekst or "")
    if "," in t and "." in t:  # 1.234,56 albo 1,234.56
        t = t.replace(".", "").replace(",", ".") if t.rfind(",") > t.rfind(".") else t.replace(",", "")
    else:
        t = t.replace(",", ".")
    try:
        return float(t)
    except ValueError:
        return 0.0


def email(w, kol):
    return (w.get(kol) or "").strip().lower()


def main():
    ap = argparse.ArgumentParser(description=__doc__.split("\n")[0])
    ap.add_argument("--kursanci")
    ap.add_argument("--zamowienia")
    ap.add_argument("--out", type=Path, default=Path("wynik/kursanci"))
    ap.add_argument("--kol-email")
    ap.add_argument("--kol-produkt")
    ap.add_argument("--kol-kwota")
    ap.add_argument("--kol-status")
    ap.add_argument("--tylko-oplacone", action="store_true",
                    help="licz tylko zamówienia o statusie opłaconym/zakończonym")
    a = ap.parse_args()
    if not (a.kursanci or a.zamowienia):
        ap.error("podaj --kursanci i/lub --zamowienia")
    a.out.mkdir(parents=True, exist_ok=True)

    WZ_EMAIL = [r"e-?mail"]
    WZ_PRODUKT = [r"produkt", r"product", r"kurs", r"course", r"download", r"pozycj", r"nazwa"]
    osoby, kol_osob = {}, []
    produkty = defaultdict(list)       # email -> [produkt, ...]
    zam = defaultdict(list)            # email -> [wiersz zamówienia]
    raport = []

    if a.kursanci:
        wiersze, kol_osob = wczytaj(a.kursanci)
        ke = znajdz(kol_osob, WZ_EMAIL, a.kol_email, True, "adres e-mail kursanta")
        kp = znajdz(kol_osob, WZ_PRODUKT[:4], None)
        bez = 0
        for w in wiersze:
            e = email(w, ke)
            if "@" not in e:
                bez += 1
                continue
            osoby.setdefault(e, w)
            if kp and w.get(kp):
                produkty[e] += [p.strip() for p in re.split(r"[|,;\n]+", w[kp]) if p.strip()]
        raport += [f"Kursanci: {len(wiersze)} wierszy, {len(osoby)} unikalnych adresów, "
                   f"{bez} bez poprawnego e-maila, {len(wiersze) - bez - len(osoby)} duplikatów"]

    suma = Counter()
    kk = ks = None
    if a.zamowienia:
        wiersze, kol_zam = wczytaj(a.zamowienia)
        ke = znajdz(kol_zam, WZ_EMAIL, a.kol_email, True, "adres e-mail w zamówieniach")
        kp = znajdz(kol_zam, WZ_PRODUKT, a.kol_produkt)
        kk = znajdz(kol_zam, [r"kwota", r"suma", r"warto", r"total", r"amount", r"cena", r"price"], a.kol_kwota)
        ks = znajdz(kol_zam, [r"status", r"stan"], a.kol_status)
        raport.append(f"Zamówienia: kolumna produktu = {kp}, kwoty = {kk}, statusu = {ks}")
        if ks:
            raport.append("Statusy: " + ", ".join(f"{s or '(pusty)'}: {n}" for s, n in
                                                Counter((w.get(ks) or "").strip() for w in wiersze).most_common()))
        pominiete = 0
        for w in wiersze:
            e = email(w, ke)
            if "@" not in e:
                continue
            if a.tylko_oplacone and ks and not re.search(
                    r"complete|publish|paid|zako|op[łl]ac|zrealiz", w.get(ks) or "", re.I):
                pominiete += 1
                continue
            zam[e].append(w)
            if kk:
                suma[e] += kwota(w.get(kk))
            if kp and w.get(kp):
                produkty[e] += [p.strip() for p in re.split(r"[|\n]+", w[kp]) if p.strip()]
        raport.append(f"Zamówienia: {len(wiersze)} wierszy, {len(zam)} kupujących"
                      + (f", pominięto nieopłaconych: {pominiete}" if a.tylko_oplacone else ""))

    wszyscy = sorted(set(osoby) | set(zam))
    with open(a.out / "kursanci_podsumowanie.csv", "w", newline="", encoding="utf-8-sig") as f:
        c = csv.writer(f, delimiter=";")
        c.writerow(["email"] + kol_osob + ["produkty", "liczba_zamowien", "suma_zamowien", "jest_na_liscie_kursantow"])
        for e in wszyscy:
            o = osoby.get(e, {})
            c.writerow([e] + [o.get(k, "") for k in kol_osob]
                       + [" | ".join(dict.fromkeys(produkty[e])), len(zam[e]),
                          f"{suma[e]:.2f}" if kk else "", "tak" if e in osoby else "nie"])
    with open(a.out / "dostepy.csv", "w", newline="", encoding="utf-8-sig") as f:
        c = csv.writer(f, delimiter=";")
        c.writerow(["email", "produkt"])
        for e in wszyscy:
            for p in dict.fromkeys(produkty[e]):
                c.writerow([e, p])

    if a.kursanci and a.zamowienia:
        tylko_k = [e for e in osoby if e not in zam]
        tylko_z = [e for e in zam if e not in osoby]
        raport += [f"Kursanci bez żadnego zamówienia (np. dodani ręcznie): {len(tylko_k)}",
                   f"Kupujący, których nie ma na liście kursantów: {len(tylko_z)}"]
        raport += ["", "Kupujący spoza listy kursantów:"] + tylko_z[:500]
    ile = Counter(p for e in wszyscy for p in dict.fromkeys(produkty[e]))
    raport += ["", "Osób na produkt:"] + [f"{n:6d}  {p}" for p, n in ile.most_common()]
    (a.out / "raport.txt").write_text("\n".join(raport) + "\n", encoding="utf-8")
    print("\n" + "\n".join(raport[:12]))
    print(f"\nGotowe: {a.out}/")


if __name__ == "__main__":
    main()
