#!/usr/bin/env python3
"""Operator aimodelspartners.com: wrapper for the Lejek agent API.

Key: the X-Lejek-Token header is added by the environment's network proxy for
aimodelspartners.com. The script never sees the key and never asks for it.

Usage (examples):
  lejek.py site
  lejek.py get pages search=ken
  lejek.py get pages/3373 --out page.json          # page content saved to a file
  lejek.py page-create --title "Title" --file page.html [--slug adres] [--publish] [--noindex] [--theme]
  lejek.py page-update 3373 --file page.html        # takes a backup first
  lejek.py page-update 3373 --publish | --draft | --title "…" | --noindex on|off | --blank on|off
  lejek.py post products title="Website build" price=1500 currency=usd thankyou_page=3410
  lejek.py post products/3409 status=publish
  lejek.py post forms --json form.json
  lejek.py backup page 3373 | backup product 3409 | backup form 3393
  lejek.py shot https://aimodelspartners.com/adres/   # screenshots for phone and desktop
Add --dry-run to post / page-create / page-update to print what would be sent without sending it.
"""
import argparse
import base64
import json
import os
import re
import subprocess
import sys
import tempfile
import time

SITE = "https://aimodelspartners.com"
API = SITE + "/wp-json/lejek/v1/agent/"
BACKUPS = os.path.expanduser("~/aimp-backups")


def call(method, path, body=None, query=None):
    url = API + path.lstrip("/")
    if query:
        url += ("&" if "?" in url else "?") + "&".join(query)
    cmd = ["curl", "-sS", "--max-time", "180", "-X", method, "-w", "\n%{http_code}", url]
    tmp = None
    if body is not None:
        tmp = tempfile.NamedTemporaryFile("w", suffix=".json", delete=False)
        json.dump(body, tmp)
        tmp.close()
        cmd[-1:-1] = ["-H", "Content-Type: application/json", "--data-binary", "@" + tmp.name]
    try:
        out = subprocess.run(cmd, capture_output=True, text=True)
    finally:
        if tmp:
            os.unlink(tmp.name)
    if out.returncode != 0:
        sys.exit("Błąd połączenia: " + out.stderr.strip())
    text, _, code = out.stdout.rpartition("\n")
    try:
        data = json.loads(text)
    except ValueError:
        data = {"raw": text[:2000]}
    if not code.startswith("2"):
        print(json.dumps(data, ensure_ascii=False, indent=1))
        sys.exit("HTTP " + code)
    return data


def show(data):
    if isinstance(data, dict) and isinstance(data.get("content"), str) and len(data["content"]) > 3000:
        data = dict(data)
        data["content"] = "<%d znaków – użyj --out plik.json>" % len(data["content"])
    print(json.dumps(data, ensure_ascii=False, indent=1))


def kv(pairs):
    body = {}
    for p in pairs:
        k, _, v = p.partition("=")
        if v in ("true", "false"):
            v = v == "true"
        body[k] = v
    return body


def to_fragment(html):
    """Full HTML document -> page content: keeps <link rel=stylesheet>, <style> and <script> from <head> plus the <body> content."""
    if not re.search(r"<html[\s>]", html, re.I):
        return html, None
    head = re.search(r"<head[^>]*>(.*?)</head>", html, re.S | re.I)
    body = re.search(r"<body[^>]*>(.*)</body>", html, re.S | re.I)
    title = re.search(r"<title[^>]*>(.*?)</title>", html, re.S | re.I)
    keep = []
    if head:
        h = head.group(1)
        keep += re.findall(r"<link[^>]+rel=[\"']?stylesheet[^>]*>", h, re.I)
        keep += re.findall(r"<style[^>]*>.*?</style>", h, re.S | re.I)
        keep += re.findall(r"<script[^>]*>.*?</script>", h, re.S | re.I)
    inner = body.group(1).strip() if body else html
    return "\n".join(keep + [inner]) + "\n", (title.group(1).strip() if title else None)


def backup(kind, ident):
    os.makedirs(BACKUPS, exist_ok=True)
    if kind == "page":
        data = call("GET", "pages/%s" % ident)
    elif kind == "form":
        data = call("GET", "forms/%s" % ident)
    else:
        data = [p for p in call("GET", "products")["products"] if str(p["id"]) == str(ident)]
        data = data[0] if data else {}
    path = os.path.join(BACKUPS, "%s-%s-%s.json" % (kind, ident, time.strftime("%Y%m%d-%H%M%S")))
    with open(path, "w") as f:
        json.dump(data, f, ensure_ascii=False)
    print("Kopia:", path)
    return path


def onoff(v):
    return None if v is None else v == "on"


def main():
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    sp = ap.add_subparsers(dest="cmd", required=True)
    sp.add_parser("site")
    g = sp.add_parser("get")
    g.add_argument("path")
    g.add_argument("query", nargs="*")
    g.add_argument("--out")
    p = sp.add_parser("post")
    p.add_argument("path")
    p.add_argument("fields", nargs="*")
    p.add_argument("--json", help="treść zapytania z pliku JSON")
    p.add_argument("--dry-run", action="store_true")
    for name in ("page-create", "page-update"):
        c = sp.add_parser(name)
        if name == "page-update":
            c.add_argument("id")
        c.add_argument("--file")
        c.add_argument("--title")
        c.add_argument("--slug")
        c.add_argument("--publish", action="store_true")
        c.add_argument("--draft", action="store_true")
        c.add_argument("--noindex", nargs="?", const="on", choices=["on", "off"])
        c.add_argument("--blank", choices=["on", "off"])
        c.add_argument("--theme", action="store_true", help="z nagłówkiem i stopką motywu (blank off)")
        c.add_argument("--password")
        c.add_argument("--dry-run", action="store_true")
    b = sp.add_parser("backup")
    b.add_argument("kind", choices=["page", "product", "form"])
    b.add_argument("id")
    s = sp.add_parser("shot")
    s.add_argument("url")
    s.add_argument("--dir", default=os.path.join(tempfile.gettempdir(), "aimp-shots"))
    a = ap.parse_args()

    if a.cmd == "site":
        show(call("GET", "site"))
    elif a.cmd == "get":
        data = call("GET", a.path, query=a.query)
        if a.out:
            with open(a.out, "w") as f:
                json.dump(data, f, ensure_ascii=False)
            print("Zapisano:", a.out)
        show(data)
    elif a.cmd == "post":
        body = json.load(open(a.json)) if a.json else {}
        body.update(kv(a.fields))
        if a.dry_run:
            print("POST", a.path, json.dumps(body, ensure_ascii=False)[:3000])
            return
        show(call("POST", a.path, body))
    elif a.cmd in ("page-create", "page-update"):
        body = {}
        title = a.title
        if a.file:
            html, doc_title = to_fragment(open(a.file, encoding="utf-8").read())
            title = title or doc_title
            body["html_base64"] = base64.b64encode(html.encode("utf-8")).decode()
        if title:
            body["title"] = title
        if a.slug:
            body["slug"] = a.slug
        if a.publish:
            body["status"] = "publish"
        if a.draft:
            body["status"] = "draft"
        if a.password is not None:
            body["password"] = a.password
        if onoff(a.noindex) is not None:
            body["noindex"] = onoff(a.noindex)
        if a.theme:
            body["blank"] = False
        elif onoff(a.blank) is not None:
            body["blank"] = onoff(a.blank)
        if a.dry_run:
            preview = dict(body)
            if "html_base64" in preview:
                preview["html_base64"] = "<%d bajtów HTML>" % len(base64.b64decode(preview["html_base64"]))
            print(a.cmd, getattr(a, "id", ""), json.dumps(preview, ensure_ascii=False))
            return
        if a.cmd == "page-create":
            if "title" not in body or "html_base64" not in body:
                sys.exit("Nowa strona potrzebuje --title (albo <title> w pliku) i --file.")
            out = call("POST", "pages", body)
        else:
            backup("page", a.id)
            out = call("POST", "pages/%s" % a.id, body)
        show(out)
        if out.get("status") == "draft":
            print("Podgląd szkicu (zalogowany admin):", SITE + "/?page_id=%s&preview=true" % out["id"])
    elif a.cmd == "backup":
        backup(a.kind, a.id)
    elif a.cmd == "shot":
        js = os.path.join(os.path.dirname(os.path.abspath(__file__)), "shot.js")
        os.makedirs(a.dir, exist_ok=True)
        subprocess.run(["node", js, a.url, a.dir], check=False)


if __name__ == "__main__":
    main()
