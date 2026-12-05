#!/usr/bin/env python3
"""Rozpakowuje eksport WordPressa (Narzędzia -> Eksport -> Wszystko, plik XML)
z Publigo na czytelną kopię kursów.

Użycie:
    python3 publigo_kursy.py dane/eksport.xml
    python3 publigo_kursy.py dane/eksport.xml --pobierz-pliki

Tworzy w katalogu wynik/kursy:
    typy.txt          ile wpisów każdego typu jest w eksporcie
    struktura.txt     drzewo kurs -> moduł -> lekcja
    wpisy.csv         wszystkie wpisy (id, typ, rodzic, tytuł, status, adres)
    wideo.csv         adresy wideo znalezione w lekcjach (do zgrania osobno)
    pliki.csv         załączniki z biblioteki mediów
    tresc/            treść każdego wpisu jako HTML
    meta.json         pola dodatkowe wpisów (ustawienia kursów, kolejność itp.)
    pliki/            pobrane załączniki (tylko z --pobierz-pliki)
"""
import argparse
import csv
import json
import re
import sys
import urllib.request
from collections import Counter, defaultdict
from pathlib import Path
from urllib.parse import urlparse
from xml.etree import ElementTree as ET

POMIJANE_TYPY = {"attachment", "nav_menu_item", "revision", "custom_css",
                 "customize_changeset", "oembed_cache", "wp_global_styles",
                 "wp_navigation", "wp_template", "wp_template_part"}
WIDEO = re.compile(
    r"""https?://[^\s"'<>\]]*(?:vimeo\.com|youtube\.com|youtu\.be|"""
    r"""mediadelivery\.net|b-cdn\.net|bunnycdn|wistia|vooplayer|loom\.com)"""
    r"""[^\s"'<>\]]*|https?://[^\s"'<>\]]+\.(?:mp4|m3u8|mov|webm|mp3)""", re.I)
IFRAME = re.compile(r"""<iframe[^>]+src=["']([^"']+)""", re.I)


def nazwa(tag):
    """'{http://.../content/}encoded' -> ('content', 'encoded')"""
    if tag.startswith("{"):
        ns, _, lokalna = tag[1:].partition("}")
        for klucz in ("content", "excerpt", "export", "dc"):
            if f"/{klucz}/" in ns or ns.rstrip("/").endswith(klucz) or "/export/" in ns and klucz == "export":
                return ("wp" if klucz == "export" else klucz), lokalna
        return "inne", lokalna
    return "", tag


def wczytaj(sciezka):
    wpisy = []
    for _, el in ET.iterparse(sciezka, events=("end",)):
        if nazwa(el.tag) != ("", "item"):
            continue
        w = {"meta": {}}
        for d in el:
            ns, n = nazwa(d.tag)
            tekst = d.text or ""
            if (ns, n) == ("", "title"):
                w["tytul"] = tekst.strip()
            elif (ns, n) == ("", "link"):
                w["adres"] = tekst.strip()
            elif (ns, n) == ("content", "encoded"):
                w["tresc"] = tekst
            elif ns == "wp" and n == "postmeta":
                k = v = ""
                for m in d:
                    if nazwa(m.tag)[1] == "meta_key":
                        k = m.text or ""
                    elif nazwa(m.tag)[1] == "meta_value":
                        v = m.text or ""
                if k and not k.startswith("_edit_"):
                    w["meta"][k] = v
            elif ns == "wp" and n in ("post_id", "post_parent", "menu_order"):
                w[n] = int(tekst or 0)
            elif ns == "wp" and n in ("post_type", "status", "post_name",
                                      "attachment_url", "post_date"):
                w[n] = tekst.strip()
        wpisy.append(w)
        el.clear()
    return wpisy


def bezpieczna(nazwa_pliku):
    return re.sub(r"[^\w.-]+", "_", nazwa_pliku).strip("_")[:80] or "bez_nazwy"


def main():
    ap = argparse.ArgumentParser(description=__doc__.split("\n")[0])
    ap.add_argument("xml", type=Path)
    ap.add_argument("--out", type=Path, default=Path("wynik/kursy"))
    ap.add_argument("--pobierz-pliki", action="store_true",
                    help="pobierz załączniki z biblioteki mediów")
    a = ap.parse_args()

    wpisy = wczytaj(a.xml)
    if not wpisy:
        sys.exit("Nie znaleziono żadnych wpisów – czy to plik eksportu WordPressa (WXR)?")
    a.out.mkdir(parents=True, exist_ok=True)
    (a.out / "tresc").mkdir(exist_ok=True)

    typy = Counter(w.get("post_type", "?") for w in wpisy)
    (a.out / "typy.txt").write_text(
        "\n".join(f"{n:6d}  {t}" for t, n in typy.most_common()) + "\n", encoding="utf-8")

    tresci = [w for w in wpisy if w.get("post_type") not in POMIJANE_TYPY]
    zalaczniki = [w for w in wpisy if w.get("post_type") == "attachment"]
    po_id = {w["post_id"]: w for w in tresci if "post_id" in w}
    dzieci = defaultdict(list)
    for w in tresci:
        dzieci[w.get("post_parent", 0) if w.get("post_parent", 0) in po_id else 0].append(w)
    for lista in dzieci.values():
        lista.sort(key=lambda w: (w.get("menu_order", 0), w.get("post_id", 0)))

    with open(a.out / "wpisy.csv", "w", newline="", encoding="utf-8-sig") as f:
        c = csv.writer(f, delimiter=";")
        c.writerow(["id", "typ", "rodzic", "kolejnosc", "status", "tytul", "adres", "data"])
        for w in tresci:
            c.writerow([w.get("post_id"), w.get("post_type"), w.get("post_parent", 0),
                        w.get("menu_order", 0), w.get("status"), w.get("tytul", ""),
                        w.get("adres", ""), w.get("post_date", "")])

    wideo = []
    for w in tresci:
        tresc = w.get("tresc", "")
        zrodla = tresc + "\n" + "\n".join(w["meta"].values())
        for adres in dict.fromkeys(IFRAME.findall(tresc) + WIDEO.findall(zrodla)):
            wideo.append([w.get("post_id"), w.get("post_type"), w.get("tytul", ""), adres])
        if tresc.strip():
            plik = f"{w.get('post_type', 'x')}_{w.get('post_id', 0)}_{bezpieczna(w.get('tytul', ''))}.html"
            (a.out / "tresc" / plik).write_text(
                f"<!-- {w.get('tytul', '')} | {w.get('adres', '')} -->\n{tresc}", encoding="utf-8")
    with open(a.out / "wideo.csv", "w", newline="", encoding="utf-8-sig") as f:
        c = csv.writer(f, delimiter=";")
        c.writerow(["id_wpisu", "typ", "tytul", "adres_wideo"])
        c.writerows(wideo)

    with open(a.out / "pliki.csv", "w", newline="", encoding="utf-8-sig") as f:
        c = csv.writer(f, delimiter=";")
        c.writerow(["id", "przypisany_do", "tytul", "adres"])
        for z in zalaczniki:
            c.writerow([z.get("post_id"), z.get("post_parent", 0), z.get("tytul", ""),
                        z.get("attachment_url", "")])

    (a.out / "meta.json").write_text(json.dumps(
        {str(w.get("post_id")): {"tytul": w.get("tytul", ""), "typ": w.get("post_type"),
                                 "meta": w["meta"]} for w in tresci if w["meta"]},
        ensure_ascii=False, indent=1), encoding="utf-8")

    linie = []

    def drzewo(rodzic, wciecie):
        for w in dzieci.get(rodzic, []):
            linie.append(f"{'    ' * wciecie}- [{w.get('post_type')}] {w.get('tytul', '(bez tytułu)')}"
                         f"  (id {w.get('post_id')}, {w.get('status')})")
            if w.get("post_id"):
                drzewo(w["post_id"], wciecie + 1)
    drzewo(0, 0)
    (a.out / "struktura.txt").write_text("\n".join(linie) + "\n", encoding="utf-8")

    print("Typy wpisów w eksporcie:")
    print((a.out / "typy.txt").read_text(encoding="utf-8"))
    print(f"Wpisy z treścią: {len(tresci)}, adresy wideo: {len(wideo)}, załączniki: {len(zalaczniki)}")

    if a.pobierz_pliki:
        kat = a.out / "pliki"
        kat.mkdir(exist_ok=True)
        bledy = 0
        for i, z in enumerate(zalaczniki, 1):
            adres = z.get("attachment_url", "")
            if not adres.startswith(("http://", "https://")):
                continue
            cel = kat / f"{z.get('post_id', i)}_{bezpieczna(Path(urlparse(adres).path).name)}"
            if cel.exists():
                continue
            try:
                req = urllib.request.Request(adres, headers={"User-Agent": "Mozilla/5.0"})
                with urllib.request.urlopen(req, timeout=120) as r, open(cel, "wb") as f:
                    while blok := r.read(1 << 20):
                        f.write(blok)
                print(f"[{i}/{len(zalaczniki)}] {cel.name}")
            except Exception as e:  # jeden zły plik nie przerywa reszty
                bledy += 1
                cel.unlink(missing_ok=True)
                print(f"[{i}/{len(zalaczniki)}] BŁĄD {adres}: {e}")
        print(f"Pobieranie zakończone, błędów: {bledy}")
    print(f"Gotowe: {a.out}/")


if __name__ == "__main__":
    main()
