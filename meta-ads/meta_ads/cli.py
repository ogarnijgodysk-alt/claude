"""Wiersz poleceń: meta-ads/meta-ads <polecenie>. Opis poleceń: meta-ads/meta-ads --help."""

from __future__ import annotations

import argparse
import json
import os
import sys
from datetime import datetime

from . import plan as planmod
from .config import Config
from .graph import Graph, GuardError, MetaError, from_minor
from .lejek import STEP_LABELS, Lejek, LejekError
from .meta import STEP_CC_NAME, Account, kind_of
from .report import collect, render

HERE = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
RESULTS_DIR = os.path.join(HERE, "wyniki")


def _ctx(cfg, need_account=True):
    graph = Graph(max_budget=cfg.max_daily_budget)
    if need_account:
        cfg.require("ad_account")
    account = Account(graph, cfg) if cfg.ad_account else None
    if account:
        account.info()  # ustawia walutę dla limitu budżetu
    return graph, account


def _print_json(obj):
    print(json.dumps(obj, ensure_ascii=False, indent=2, default=str))


# ---------- polecenia ----------

def cmd_sprawdz(cfg, args):
    ok = True
    print("== Lejek ==")
    try:
        lj = Lejek(cfg.lejek_url)
        site = lj.get("site")
        print(f"✓ {site.get('name')} – Lejek {site.get('lejek')}, Stripe {site.get('stripe', {}).get('mode')}")
        for f in lj.forms(cfg.lejek_form_ids or None):
            vals = ", ".join(f"{STEP_LABELS[k]} {v:g}" for k, v in f["values"].items())
            print(f"  ankieta #{f['id']} „{f['title']}”: zdarzenie {f['event_name']} ({f['currency']}): {vals}")
    except LejekError as e:
        ok = False
        print(f"✗ {e}")

    print("\n== Meta ==")
    g = Graph()
    try:
        me = g.get("me", {"fields": "id,name"})
        print(f"✓ token działa: {me.get('name')} ({me.get('id')})")
    except MetaError as e:
        print(f"✗ {e}")
        print("  Token Meta zapisuje się jako sekret sieciowy środowiska dla graph.facebook.com (opis w README).")
        return 1
    try:
        accounts = g.get_all("me/adaccounts", {"fields": "id,name,currency,timezone_name,account_status", "limit": 100})
        print("Konta reklamowe:")
        for a in accounts:
            mark = "  ← ustawione" if a["id"] == cfg.ad_account else ""
            print(f"  {a['id']}  {a.get('name')}  {a.get('currency')}  {a.get('timezone_name')}{mark}")
        pages = g.get_all("me/accounts", {"fields": "id,name,instagram_business_account{id,username}", "limit": 100})
        print("Strony na Facebooku:")
        for p in pages:
            ig = p.get("instagram_business_account") or {}
            mark = "  ← ustawiona" if p["id"] == cfg.page_id else ""
            igs = f"  (Instagram @{ig.get('username')} id {ig.get('id')})" if ig else ""
            print(f"  {p['id']}  {p.get('name')}{igs}{mark}")
        for act in [cfg.ad_account] if cfg.ad_account else [a["id"] for a in accounts[:5]]:
            pixels = g.get_all(f"{act}/adspixels", {"fields": "id,name,last_fired_time", "limit": 50})
            print(f"Piksele konta {act}:")
            for p in pixels:
                mark = "  ← ustawiony" if p["id"] == cfg.pixel_id else ""
                print(f"  {p['id']}  {p.get('name')}  ostatnie zdarzenie: {p.get('last_fired_time') or 'nigdy'}{mark}")
    except MetaError as e:
        ok = False
        print(f"✗ {e}")

    print("\n== Ustawienia ==")
    for var, val in (
        ("META_AD_ACCOUNT_ID", cfg.ad_account),
        ("META_PAGE_ID", cfg.page_id),
        ("META_PIXEL_ID", cfg.pixel_id),
        ("META_INSTAGRAM_USER_ID", cfg.instagram_user_id),
        ("META_MAX_DAILY_BUDGET", cfg.max_daily_budget),
        ("REPORT_TARGET_CPL", cfg.target_cpl),
        ("REPORT_TARGET_CPB", cfg.target_cpb),
    ):
        print(f"  {var} = {val if val not in (None, '') else '(brak)'}")
    if not (cfg.ad_account and cfg.page_id and cfg.pixel_id):
        ok = False
        print("  Ustaw brakujące zmienne w środowisku (Ustawienia środowiska → Zmienne) albo poproś Claude.")
    return 0 if ok else 1


def cmd_konto(cfg, args):
    _, account = _ctx(cfg)
    i = account.info()
    cur = i.get("currency")
    print(f"{i.get('name')} ({i.get('id')}) – {cur}, strefa {i.get('timezone_name')}, status {i.get('account_status')}")
    print(f"Wydane łącznie: {from_minor(i.get('amount_spent'), cur)} {cur}; limit konta: "
          f"{from_minor(i.get('spend_cap'), cur) or 'brak'}; saldo: {from_minor(i.get('balance'), cur)}")
    return 0


def cmd_lista(cfg, args):
    graph, account = _ctx(cfg)
    statuses = None if args.wszystkie else ["ACTIVE", "PAUSED", "PENDING_REVIEW", "DISAPPROVED", "WITH_ISSUES",
                                             "IN_PROCESS", "PREAPPROVED", "CAMPAIGN_PAUSED", "ADSET_PAUSED"]
    p = {"fields": "id,name,effective_status,daily_budget,lifetime_budget,objective", "limit": 200}
    if statuses:
        p["effective_status"] = [s for s in statuses if s not in ("CAMPAIGN_PAUSED", "ADSET_PAUSED")]
    cur = account.currency
    camps = graph.get_all(f"{cfg.ad_account}/campaigns", p)
    for c in camps:
        b = from_minor(c.get("daily_budget"), cur)
        print(f"■ {c['name']}  [{c['effective_status']}]  {c.get('objective')}  id {c['id']}" + (f"  {b} {cur}/dzień" if b else ""))
        sp = {"fields": "id,name,effective_status,daily_budget", "limit": 200}
        for s in graph.get_all(f"{c['id']}/adsets", sp):
            b = from_minor(s.get("daily_budget"), cur)
            print(f"   ▸ {s['name']}  [{s['effective_status']}]  id {s['id']}" + (f"  {b} {cur}/dzień" if b else ""))
            for a in graph.get_all(f"{s['id']}/ads", {"fields": "id,name,effective_status", "limit": 200}):
                print(f"      • {a['name']}  [{a['effective_status']}]  id {a['id']}")
    if not camps:
        print("Brak kampanii.")
    return 0


def cmd_wgraj(cfg, args):
    _, account = _ctx(cfg)
    for ref in args.pliki:
        kind = kind_of(ref)
        if kind == "video":
            vid = account.upload_video(ref)
            print(f"film {ref} → video_id {vid}")
            if args.czekaj:
                print(f"  miniatura: {account.wait_for_video(vid)}")
        else:
            print(f"obraz {ref} → image_hash {account.upload_image(ref)}")
    return 0


def cmd_biblioteka(cfg, args):
    _, account = _ctx(cfg)
    vids = account.g.get_all(
        f"{account.act}/advideos", {"fields": "id,title,length,created_time,status", "limit": 100}
    )
    q = (args.szukaj or "").lower()
    shown = 0
    for v in vids:
        title = v.get("title") or ""
        if q and q not in title.lower():
            continue
        st = (v.get("status") or {}).get("video_status", "?")
        length = f"{float(v.get('length') or 0):.0f} s"
        print(f"{v['id']}  {(v.get('created_time') or '')[:16]}  {length:>6}  {st:<10} {title}")
        shown += 1
        if shown >= args.ile:
            break
    if not shown:
        print("Brak filmów" + (f" z „{args.szukaj}” w nazwie." if q else "."))
    return 0


def cmd_plan(cfg, args):
    data = planmod.load(args.plik)
    account = None
    funnel_cc = {}
    currency = ""
    if cfg.ad_account:
        try:
            _, account = _ctx(cfg)
            currency = account.currency
            funnel_cc = account.funnel_conversions()
        except MetaError as e:
            if args.wykonaj:
                raise
            print(f"(Meta niedostępna – sprawdzam plan bez konta: {e})")
    norm, warnings = planmod.validate(
        data, cfg, base_dir=os.path.dirname(os.path.abspath(args.plik)), funnel_cc=funnel_cc,
        max_budget=cfg.max_daily_budget, currency=currency,
    )
    print(planmod.describe(norm, currency))
    for w in warnings:
        print(f"⚠ {w}")
    if not args.wykonaj:
        print("\nTo był test – nic nie utworzono. Utworzenie: dodaj --wykonaj (wszystko powstanie jako WSTRZYMANE).")
        return 0
    cfg.require("ad_account", "page_id")
    result = planmod.execute(norm, account)
    os.makedirs(RESULTS_DIR, exist_ok=True)
    out = os.path.join(RESULTS_DIR, datetime.now().strftime("%Y%m%d-%H%M%S") + ".json")
    with open(out, "w", encoding="utf-8") as f:
        json.dump(result, f, ensure_ascii=False, indent=2)
    print(f"\nZapisano wynik: {out}")
    print("Wszystko jest WSTRZYMANE. Sprawdź podglądy i włącz ręcznie w Menedżerze reklam.")
    return 1 if result["errors"] else 0


def cmd_podglad(cfg, args):
    _, account = _ctx(cfg)
    for ad_id in args.ad_id:
        print(f"{ad_id}: {account.preview_link(ad_id) or '(brak linku – sprawdź w Menedżerze reklam)'}")
    return 0


def cmd_konwersje(cfg, args):
    _, account = _ctx(cfg)
    event = "Purchase"
    try:
        forms = Lejek(cfg.lejek_url).forms(cfg.lejek_form_ids or None)
        if forms:
            event = forms[0]["event_name"]
    except LejekError:
        pass
    if args.utworz:
        existing, created = account.create_funnel_conversions(event)
        for step, cid in created.items():
            print(f"✓ utworzono „{STEP_CC_NAME[step]}” → {cid}")
        for step, cc in existing.items():
            print(f"= już jest „{cc.get('name')}” → {cc['id']}")
    else:
        found = account.funnel_conversions()
        for step in STEP_LABELS:
            cc = found.get(step)
            print(f"{STEP_LABELS[step]}: " + (f"{cc.get('name')} ({cc['id']}), ostatnio {cc.get('last_fired_time') or 'nigdy'}" if cc else "BRAK"))
        if len(found) < 3:
            print("Utworzenie brakujących: meta-ads/meta-ads konwersje --utworz")
    return 0


def cmd_raport(cfg, args):
    account = None
    if cfg.ad_account:
        try:
            _, account = _ctx(cfg)
        except MetaError as e:
            print(f"(Meta niedostępna: {e})", file=sys.stderr)
    data = collect(account, Lejek(cfg.lejek_url), cfg)
    if not account and cfg.ad_account:
        data["warnings"].insert(0, "Meta niedostępna – raport tylko z Lejka.")
    text, extra = render(data, cfg)
    if args.json:
        data.pop("insights", None) if not args.surowe else None
        _print_json({"data": data, **extra})
    else:
        print(text)
    return 2 if extra["red"] else 0


def cmd_lejek(cfg, args):
    from .report import windows
    from zoneinfo import ZoneInfo
    from datetime import timezone
    from .lejek import count_funnel

    lj = Lejek(cfg.lejek_url)
    leads, truncated = lj.leads(max(1, args.dni) + 1)
    now = datetime.now(ZoneInfo(args.strefa))
    for preset, (a, b) in windows(now).items():
        f = count_funnel(leads, a.astimezone(timezone.utc), b.astimezone(timezone.utc))
        print(f"{preset}: wszystkie {f['total']}, z Facebooka {f['meta']}, kampanie {f['by_campaign']}, błędy Make {f['make_failed']}")
    if truncated:
        print("Uwaga: osiągnięty limit 200 leadów.")
    return 0


def cmd_api(cfg, args):
    g = Graph(max_budget=cfg.max_daily_budget)
    if cfg.ad_account:
        try:
            Account(g, cfg).info()
        except MetaError:
            pass
    params = {}
    for kv in args.parametry:
        k, _, v = kv.partition("=")
        try:
            params[k] = json.loads(v) if v[:1] in "[{" else v
        except json.JSONDecodeError:
            params[k] = v
    method = args.metoda.upper()
    if method == "GET":
        _print_json(g.get(args.sciezka, params))
    elif method == "POST":
        _print_json(g.post(args.sciezka, params))
    else:
        print("Dozwolone tylko GET i POST (usuwanie i włączanie reklam robisz ręcznie w Menedżerze reklam).")
        return 1
    return 0


def main(argv=None):
    p = argparse.ArgumentParser(prog="meta-ads", description="Reklamy Meta + Lejek: tworzenie (zawsze wstrzymane) i raporty.")
    sub = p.add_subparsers(dest="cmd", required=True)
    sub.add_parser("sprawdz", help="sprawdza połączenia z Lejkiem i Meta, pokazuje konta, strony i piksele")
    sub.add_parser("konto", help="stan konta reklamowego")
    s = sub.add_parser("lista", help="kampanie, zestawy i reklamy ze statusami")
    s.add_argument("--wszystkie", action="store_true", help="także zarchiwizowane i usunięte")
    s = sub.add_parser("wgraj", help="wgrywa obrazy/filmy (plik albo URL) do biblioteki konta")
    s.add_argument("pliki", nargs="+")
    s.add_argument("--czekaj", action="store_true", help="czekaj na przetworzenie filmu")
    s = sub.add_parser("biblioteka", help="filmy w bibliotece konta (najnowsze pierwsze); w planie użyjesz ich jako meta:<ID>")
    s.add_argument("szukaj", nargs="?", help="fragment nazwy")
    s.add_argument("--ile", type=int, default=30)
    s = sub.add_parser("plan", help="sprawdza plan reklam (JSON); z --wykonaj tworzy wszystko jako WSTRZYMANE")
    s.add_argument("plik")
    s.add_argument("--wykonaj", action="store_true")
    s = sub.add_parser("podglad", help="link do podglądu reklamy")
    s.add_argument("ad_id", nargs="+")
    s = sub.add_parser("konwersje", help="konwersje niestandardowe dla kroków Lejka (rozbicie Purchase)")
    s.add_argument("--utworz", action="store_true")
    s = sub.add_parser("raport", help="raport: Meta + Lejek + alerty")
    s.add_argument("--json", action="store_true")
    s.add_argument("--surowe", action="store_true", help="z --json: dołącz surowe dane Insights")
    s = sub.add_parser("lejek", help="same liczby z Lejka (bez Meta)")
    s.add_argument("--dni", type=int, default=7)
    s.add_argument("--strefa", default="America/New_York")
    s = sub.add_parser("api", help="dowolne zapytanie GET/POST do Graph API (z blokadą włączania i limitem budżetu)")
    s.add_argument("metoda")
    s.add_argument("sciezka")
    s.add_argument("parametry", nargs="*", help="klucz=wartość (JSON dla obiektów)")
    args = p.parse_args(argv)
    cfg = Config.from_env()
    handlers = {
        "sprawdz": cmd_sprawdz, "konto": cmd_konto, "lista": cmd_lista, "wgraj": cmd_wgraj, "biblioteka": cmd_biblioteka, "plan": cmd_plan,
        "podglad": cmd_podglad, "konwersje": cmd_konwersje, "raport": cmd_raport, "lejek": cmd_lejek, "api": cmd_api,
    }
    try:
        return handlers[args.cmd](cfg, args)
    except (MetaError, LejekError, GuardError, planmod.PlanError) as e:
        print(str(e), file=sys.stderr)
        return 1
