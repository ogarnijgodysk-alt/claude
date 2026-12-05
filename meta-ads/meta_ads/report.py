"""Raport: wydatki i wyniki reklam z Meta + ankiety i umówienia z Lejka, z alertami.

Źródło prawdy o ankietach i umówieniach to Lejek (baza wtyczki). Meta liczy zdarzenia piksela:
Lejek wysyła je jako Purchase (albo inne wybrane zdarzenie) z różną wartością dla kroków
start / kwalifikacja / umówienie i z content_name = lejek_<krok>. Prawdziwy zakup ze Stripe to Purchase bez tej etykiety.
Dlatego „zakupy” i ROAS w Menedżerze reklam są zawyżone – raport rozbija je na kroki
(konwersje niestandardowe filtrujące content_name) i to, co zostaje, czyli prawdziwe zakupy.
"""

from __future__ import annotations

from datetime import datetime, timedelta, timezone
from zoneinfo import ZoneInfo

from .graph import MetaError, from_minor
from .lejek import STEP_LABELS, STEPS, LejekError, count_funnel
from .meta import EVENT_ACTIONS

PERIODS = (("today", "Dziś"), ("yesterday", "Wczoraj"), ("last_7d", "7 dni"))
ACCOUNT_STATUS = {
    1: "aktywne",
    2: "WYŁĄCZONE",
    3: "NIEOPŁACONE (zaległa płatność)",
    7: "w trakcie weryfikacji ryzyka",
    8: "oczekuje na rozliczenie",
    9: "w okresie karencji",
    100: "do zamknięcia",
    101: "ZAMKNIĘTE",
}
BAD_STATUSES = {"DISAPPROVED", "WITH_ISSUES", "PENDING_BILLING_INFO"}
LIVE_STATUSES = ["ACTIVE", "PENDING_REVIEW", "DISAPPROVED", "WITH_ISSUES", "IN_PROCESS", "PREAPPROVED",
                 "PENDING_BILLING_INFO", "CAMPAIGN_PAUSED", "ADSET_PAUSED", "PAUSED"]
INSIGHT_FIELDS = (
    "campaign_id,campaign_name,adset_id,adset_name,ad_id,ad_name,spend,impressions,reach,frequency,"
    "inline_link_clicks,inline_link_click_ctr,cpm,actions,action_values"
)


# ---------- pomocnicze ----------

def _num(v):
    try:
        return float(v)
    except (TypeError, ValueError):
        return 0.0


def _action(row, key, types):
    """Pierwszy znaleziony typ akcji z listy (Meta podaje ten sam zakup pod kilkoma nazwami – nie sumujemy)."""
    items = {a.get("action_type"): _num(a.get("value")) for a in row.get(key) or []}
    for t in types:
        if t in items:
            return items[t]
    return 0.0


def windows(now_local):
    midnight = now_local.replace(hour=0, minute=0, second=0, microsecond=0)
    return {
        "today": (midnight, now_local),
        "yesterday": (midnight - timedelta(days=1), midnight),
        "last_7d": (midnight - timedelta(days=7), midnight),
    }


def money(v, cur=""):
    if v is None:
        return "–"
    s = f"{v:,.2f}".replace(",", " ")
    sym = {"USD": "$", "EUR": "€", "GBP": "£"}.get(cur)
    if sym:
        return f"{sym}{s}"
    return f"{s} {cur}".strip()


def ratio(a, b):
    return a / b if b else None


def pct(v):
    return "–" if v is None else f"{v:.2f}%"


def _key(name):
    return (name or "").strip().lower()[:100]


# ---------- zbieranie danych ----------

def collect(account, lejek, cfg, now=None):
    """Pobiera wszystko, czego potrzebuje raport. Zwraca dict (to samo daje `raport --json`)."""
    data = {"warnings": [], "meta_ok": False, "lejek_ok": False}
    now_utc = now or datetime.now(timezone.utc)

    # --- Lejek: wartości zdarzeń + leady (bez danych osobowych) ---
    forms = []
    leads, truncated = [], False
    if lejek:
        try:
            forms = lejek.forms(cfg.lejek_form_ids or None)
            leads, truncated = lejek.leads(8)
            data["calendar"] = lejek.calendar()
            data["lejek_ok"] = True
        except LejekError as e:
            data["warnings"].append(f"Lejek niedostępny: {e}")
    data["forms"] = forms
    data["lejek_truncated"] = truncated

    # --- Meta ---
    tz_name = "America/New_York"
    data["insights"] = {}
    if account and cfg.ad_account:
        try:
            info = account.info()
            tz_name = info.get("timezone_name") or tz_name
            data["account"] = info
            data["funnel_cc"] = {s: {"id": c["id"], "name": c.get("name")} for s, c in account.funnel_conversions().items()}
            for preset, _ in PERIODS:
                data["insights"][preset] = account.g.get_all(
                    f"{cfg.ad_account}/insights",
                    {"level": "ad", "date_preset": preset, "fields": INSIGHT_FIELDS, "limit": 500},
                )
            data["ads"] = account.g.get_all(
                f"{cfg.ad_account}/ads",
                {
                    "fields": "id,name,effective_status,campaign_id,adset_id,issues_info,ad_review_feedback,"
                    "campaign{name,effective_status}",
                    "effective_status": LIVE_STATUSES,
                    "limit": 500,
                },
            )
            if cfg.pixel_id:
                try:
                    data["pixel"] = account.g.get(cfg.pixel_id, {"fields": "name,last_fired_time,is_unavailable"})
                except MetaError as e:
                    data["warnings"].append(f"Nie mogę odczytać piksela {cfg.pixel_id}: {e}")
            data["meta_ok"] = True
        except MetaError as e:
            data["warnings"].append(f"Meta niedostępna: {e}")
    elif not cfg.ad_account:
        data["warnings"].append("Brak META_AD_ACCOUNT_ID – raport bez danych z Meta.")

    data["timezone"] = tz_name
    now_local = now_utc.astimezone(ZoneInfo(tz_name))
    data["generated_local"] = now_local.isoformat(timespec="minutes")
    data["lejek_funnel"] = {}
    titles = {f["title"] for f in forms} if cfg.lejek_form_ids else None
    for preset, (a, b) in windows(now_local).items():
        data["lejek_funnel"][preset] = count_funnel(leads, a.astimezone(timezone.utc), b.astimezone(timezone.utc), titles)
    return data


# ---------- liczenie ----------

def summarize(data, cfg):
    forms = data.get("forms") or []
    form = forms[0] if forms else {"event_name": "Purchase", "values": {s: 0.0 for s in STEPS}, "currency": "USD"}
    event = form["event_name"]
    values = form["values"]
    purchase_types = EVENT_ACTIONS.get(event, EVENT_ACTIONS["Purchase"])
    cc = data.get("funnel_cc") or {}
    cc_types = {s: f"offsite_conversion.custom.{c['id']}" for s, c in cc.items()}

    def metrics(rows):
        m = {"spend": 0.0, "impressions": 0.0, "clicks": 0.0, "lpv": 0.0, "events": 0.0, "events_value": 0.0}
        m.update({f"step_{s}": 0.0 for s in STEPS})
        for r in rows:
            m["spend"] += _num(r.get("spend"))
            m["impressions"] += _num(r.get("impressions"))
            m["clicks"] += _num(r.get("inline_link_clicks"))
            m["lpv"] += _action(r, "actions", ["landing_page_view", "omni_landing_page_view"])
            m["events"] += _action(r, "actions", purchase_types)
            m["events_value"] += _action(r, "action_values", purchase_types)
            for s, t in cc_types.items():
                m[f"step_{s}"] += _action(r, "actions", [t])
        # Częstotliwość ma sens dla pojedynczej reklamy (zasięgów różnych reklam nie da się sumować).
        m["frequency"] = _num(rows[0].get("frequency")) if len(rows) == 1 else None
        m["ctr"] = (100 * m["clicks"] / m["impressions"]) if m["impressions"] else None
        m["cpm"] = (1000 * m["spend"] / m["impressions"]) if m["impressions"] else None
        # Rozbicie Purchase: kroki lejka (konwersje niestandardowe) i reszta = prawdziwe zakupy.
        steps_with_value = [s for s in STEPS if values.get(s, 0) > 0]
        known = all(s in cc_types for s in steps_with_value)
        if event == "Purchase":
            funnel_count = sum(m[f"step_{s}"] for s in steps_with_value)
            funnel_value = sum(m[f"step_{s}"] * values[s] for s in steps_with_value)
            m["real_purchases"] = max(0.0, m["events"] - funnel_count) if known else None
            m["real_revenue"] = max(0.0, m["events_value"] - funnel_value) if known else None
        else:
            m["real_purchases"] = m["real_revenue"] = None
        return m

    out = {"periods": {}, "campaigns": [], "ads": [], "event": event, "values": values, "cc": cc}
    for preset, label in PERIODS:
        rows = data.get("insights", {}).get(preset, [])
        m = metrics(rows)
        lf = data.get("lejek_funnel", {}).get(preset, {})
        m["lejek_total"] = lf.get("total", {})
        m["lejek_meta"] = lf.get("meta", {})
        m["make_failed"] = lf.get("make_failed", 0)
        m["cpl"] = ratio(m["spend"], (m["lejek_meta"] or {}).get("submitted", 0))
        booked = (m["lejek_meta"] or {}).get("booked", 0)
        m["cpb"] = ratio(m["spend"], booked)
        out["periods"][preset] = m

    # Kampanie i reklamy – 7 dni (+ dziś do alertów o braku wyświetleń).
    rows7 = data.get("insights", {}).get("last_7d", [])
    by_camp = {}
    for r in rows7:
        by_camp.setdefault(r.get("campaign_id"), []).append(r)
    lejek7 = (data.get("lejek_funnel", {}).get("last_7d") or {}).get("by_campaign", {})
    matched = set()
    for cid, rows in by_camp.items():
        name = rows[0].get("campaign_name")
        m = metrics(rows)
        lk = lejek7.get(_key(name)) or lejek7.get(_key(cid)) or {}
        if lk:
            matched.add(_key(name) if _key(name) in lejek7 else _key(cid))
        m.update(id=cid, name=name, lejek=lk, cpl=ratio(m["spend"], lk.get("submitted", 0)),
                 cpb=ratio(m["spend"], lk.get("booked", 0)))
        out["campaigns"].append(m)
    out["campaigns"].sort(key=lambda m: -m["spend"])
    out["unmatched_lejek"] = {k: v for k, v in lejek7.items() if k not in matched}

    for r in rows7:
        m = metrics([r])
        m.update(id=r.get("ad_id"), name=r.get("ad_name"), campaign=r.get("campaign_name"))
        out["ads"].append(m)
    today_ids = {r.get("ad_id"): _num(r.get("impressions")) for r in data.get("insights", {}).get("today", [])}
    out["today_impressions"] = today_ids
    return out


def alerts(data, s, cfg):
    red, yellow = [], []
    cur = (data.get("account") or {}).get("currency", "")
    acc = data.get("account") or {}

    for w in data.get("warnings", []):
        yellow.append(w)

    # Konto
    st = acc.get("account_status")
    if st not in (None, 1):
        red.append(f"Konto reklamowe: {ACCOUNT_STATUS.get(st, st)}" + (f" (powód {acc.get('disable_reason')})" if acc.get("disable_reason") else "") + ".")
    cap, spent = _num(acc.get("spend_cap")), _num(acc.get("amount_spent"))
    if cap and spent / cap > 0.9:
        yellow.append(f"Limit wydatków konta prawie wyczerpany: {spent / cap:.0%} – reklamy zaraz staną.")

    # Piksel
    px = data.get("pixel")
    if px:
        last = px.get("last_fired_time")
        if px.get("is_unavailable"):
            red.append("Piksel Meta jest niedostępny.")
        elif last:
            try:
                age = datetime.now(timezone.utc) - datetime.fromisoformat(last.replace("+0000", "+00:00"))
                if age > timedelta(hours=24):
                    red.append(f"Piksel nie wysłał żadnego zdarzenia od {age.days} dni {age.seconds // 3600} h – sprawdź stronę.")
            except ValueError:
                pass

    # Lejek: czy w ogóle wysyła zdarzenia do Meta i czy są konwersje do rozbicia Purchase
    for f in data.get("forms") or []:
        vals = f["values"]
        if not any(v > 0 for v in vals.values()):
            yellow.append(
                f"Ankieta „{f['title']}” ma wartości zdarzeń {f['event_name']} = 0, więc NIE wysyła nic do Meta. "
                "Algorytm nie wie, które reklamy dają ankiety i umówienia. Ustaw wartości w Lejku (start/kwalifikacja/umówienie)."
            )
        else:
            missing = [STEP_LABELS[k] for k, v in vals.items() if v > 0 and k not in (data.get("funnel_cc") or {})]
            if missing and data.get("meta_ok"):
                yellow.append(
                    "Brak konwersji niestandardowych dla: " + ", ".join(missing)
                    + " – „zakupy” w Meta mieszają kroki lejka z prawdziwą sprzedażą. Uruchom `meta-ads konwersje --utworz`."
                )
    seven = s["periods"]["last_7d"]
    if seven.get("make_failed"):
        red.append(f"Zgłoszenia z 7 dni, które nie doszły do Make/CRM: {seven['make_failed']} (status BŁĄD w Lejek → Leady).")
    if data.get("lejek_truncated"):
        yellow.append("Lejek zwrócił limit 200 leadów – liczby z 7 dni mogą być zaniżone.")

    # Reklamy: odrzucone, z problemami
    for ad in data.get("ads") or []:
        st = ad.get("effective_status")
        issues = "; ".join(i.get("error_message") or i.get("error_summary") or "" for i in ad.get("issues_info") or [])
        fb = ad.get("ad_review_feedback") or {}
        reason = "; ".join(f"{k}: {v}" for k, v in (fb.get("global") or {}).items()) if fb else ""
        if st in BAD_STATUSES or issues:
            red.append(f"Reklama „{ad.get('name')}”: {st}" + (f" – {issues or reason}" if (issues or reason) else "") + ".")

    # Wyniki – kampanie (7 dni)
    min_spend = max(20.0, 2 * (cfg.target_cpl or 0))
    for c in s["campaigns"]:
        lk = c.get("lejek") or {}
        if c["spend"] >= min_spend and data.get("lejek_ok") and not lk.get("submitted") and not c.get("step_qualified"):
            red.append(
                f"Kampania „{c['name']}”: {money(c['spend'], cur)} w 7 dni i 0 wysłanych ankiet z tej kampanii "
                "(sprawdź UTM w linku albo stronę docelową)."
            )
        if cfg.target_cpl and c.get("cpl") and c["cpl"] > 1.5 * cfg.target_cpl:
            yellow.append(f"Kampania „{c['name']}”: koszt ankiety {money(c['cpl'], cur)} (cel {money(cfg.target_cpl, cur)}).")
        if cfg.target_cpb and c.get("cpb") and c["cpb"] > 1.5 * cfg.target_cpb:
            yellow.append(f"Kampania „{c['name']}”: koszt umówienia {money(c['cpb'], cur)} (cel {money(cfg.target_cpb, cur)}).")

    # Reklamy (7 dni): CTR, częstotliwość, przepalanie
    acc_cpm = seven.get("cpm")
    active = {a.get("id") for a in data.get("ads") or [] if a.get("effective_status") == "ACTIVE"}
    for a in s["ads"]:
        if a["impressions"] >= 2000 and a["ctr"] is not None and a["ctr"] < 0.7:
            yellow.append(f"Reklama „{a['name']}”: słaby CTR {pct(a['ctr'])} – kreacja/hook do wymiany.")
        if a.get("frequency") and a["frequency"] > 3:
            yellow.append(f"Reklama „{a['name']}”: częstotliwość {a['frequency']:.1f} – odbiorcy widzą ją za często.")
        if acc_cpm and a.get("cpm") and a["impressions"] >= 1000 and a["cpm"] > 1.8 * acc_cpm:
            yellow.append(f"Reklama „{a['name']}”: CPM {money(a['cpm'], cur)} vs średnio {money(acc_cpm, cur)}.")
        steps = sum(a.get(f"step_{x}", 0) for x in STEPS)
        if a["spend"] >= min_spend and a["events"] == 0 and steps == 0 and a["id"] in active:
            yellow.append(f"Reklama „{a['name']}”: {money(a['spend'], cur)} w 7 dni bez żadnego zdarzenia z lejka.")

    # Dziś: aktywne reklamy bez wyświetleń (po 12:00 w strefie konta)
    try:
        hour = datetime.fromisoformat(data.get("generated_local")).hour
    except (TypeError, ValueError):
        hour = 0
    if hour >= 12:
        for ad in data.get("ads") or []:
            if ad.get("effective_status") == "ACTIVE" and not s["today_impressions"].get(ad.get("id")):
                yellow.append(f"Reklama „{ad.get('name')}” jest aktywna, ale dziś nie ma wyświetleń.")

    # Zgodność Lejek vs Meta
    lm = seven.get("lejek_meta") or {}
    if "booking" in (data.get("funnel_cc") or {}) and lm.get("booked", 0) >= 3 and seven.get("step_booking", 0) == 0:
        yellow.append(
            f"Lejek ma {lm['booked']} umówień z reklam w 7 dni, a Meta 0 – piksel nie dostaje zdarzenia umówienia."
        )
    return red, yellow


# ---------- tekst ----------

def render(data, cfg):
    s = summarize(data, cfg)
    red, yellow = alerts(data, s, cfg)
    acc = data.get("account") or {}
    cur = acc.get("currency", "")
    P = s["periods"]
    lines = [f"# Reklamy Meta – raport {data.get('generated_local', '')[:16].replace('T', ' ')} ({data.get('timezone')})"]
    if acc:
        lines.append(f"Konto: {acc.get('name')} · {cur} · {ACCOUNT_STATUS.get(acc.get('account_status'), acc.get('account_status'))}")
    lines.append("")
    lines.append("## W skrócie")
    lines.append("| | " + " | ".join(lbl for _, lbl in PERIODS) + " |")
    lines.append("|---|" + "---:|" * len(PERIODS))

    def row(label, fn):
        lines.append(f"| {label} | " + " | ".join(fn(P[p]) for p, _ in PERIODS) + " |")

    row("Wydatki", lambda m: money(m["spend"], cur))
    row("Kliknięcia w link · CTR", lambda m: f"{int(m['clicks'])} · {pct(m['ctr'])}")
    row("Ankiety wysłane (z reklam / wszystkie)", lambda m: f"{m['lejek_meta'].get('submitted', 0)} / {m['lejek_total'].get('submitted', 0)}")
    row("…zakwalifikowane (z reklam)", lambda m: str(m["lejek_meta"].get("qualified", 0)))
    row("Umówione rozmowy (z reklam / wszystkie)", lambda m: f"{m['lejek_meta'].get('booked', 0)} / {m['lejek_total'].get('booked', 0)}")
    row("Prośby „zadzwońcie” (z reklam)", lambda m: str(m["lejek_meta"].get("asap", 0)))
    row("Koszt wysłanej ankiety", lambda m: money(m["cpl"], cur))
    row("Koszt umówienia", lambda m: money(m["cpb"], cur))
    lines.append("")
    lines.append("„Z reklam” = zgłoszenia z utm_source facebook/instagram (link reklamy z UTM). Liczby ankiet i umówień są z Lejka.")
    lines.append("")

    lines.append("## Alerty")
    if not red and not yellow:
        lines.append("🟢 Bez problemów.")
    lines += [f"🔴 {t}" for t in red] + [f"🟡 {t}" for t in yellow]
    lines.append("")

    if s["campaigns"]:
        lines.append("## Kampanie – 7 dni")
        lines.append("| Kampania | Wydatki | CTR | Ankiety | Umówione | Koszt/ankieta | Koszt/umówienie |")
        lines.append("|---|---:|---:|---:|---:|---:|---:|")
        for c in s["campaigns"]:
            lk = c.get("lejek") or {}
            lines.append(
                f"| {c['name']} | {money(c['spend'], cur)} | {pct(c['ctr'])} | {lk.get('submitted', 0)} | "
                f"{lk.get('booked', 0)} | {money(c['cpl'], cur)} | {money(c['cpb'], cur)} |"
            )
        if s["unmatched_lejek"]:
            extra = ", ".join(f"{k}: {v['submitted']} ankiet/{v['booked']} umówień" for k, v in s["unmatched_lejek"].items())
            lines.append(f"\nZgłoszenia z Facebooka bez pasującej kampanii (utm_campaign): {extra}.")
        lines.append("")

    ads = [a for a in s["ads"] if a["spend"] > 0]
    if ads:
        def score(a):
            return a.get("step_booking", 0) * 10 + a.get("step_qualified", 0) * 3 + a.get("step_start", 0) + a["clicks"] / 100

        lines.append("## Reklamy – 7 dni (najlepsze i najsłabsze)")
        ranked = sorted(ads, key=lambda a: (-score(a) / max(a["spend"], 1)))
        shown = ranked[:3] + [a for a in ranked[-3:] if a not in ranked[:3]]
        has_cc = bool(s["cc"])
        lines.append("| Reklama | Wydatki | CTR | " + ("Start/Kwal./Umów. (Meta)" if has_cc else f"{s['event']} (Meta)") + " |")
        lines.append("|---|---:|---:|---:|")
        for a in shown:
            ev = (f"{int(a.get('step_start', 0))}/{int(a.get('step_qualified', 0))}/{int(a.get('step_booking', 0))}"
                  if has_cc else str(int(a["events"])))
            lines.append(f"| {a['name']} | {money(a['spend'], cur)} | {pct(a['ctr'])} | {ev} |")
        lines.append("")

    if s["event"] == "Purchase" and data.get("meta_ok"):
        m = P["last_7d"]
        fcur = ((data.get("forms") or [{}])[0]).get("currency", cur)
        lines.append("## Zdarzenia Purchase w Meta – 7 dni (to nie jest sama sprzedaż)")
        lines.append(f"Meta: {int(m['events'])} × Purchase, wartość {money(m['events_value'], cur)}.")
        for st in STEPS:
            v = s["values"].get(st, 0)
            if st in s["cc"]:
                lines.append(f"- {STEP_LABELS[st]}: {int(m.get('step_' + st, 0))} × {money(v, fcur)}")
            elif v > 0:
                lines.append(f"- {STEP_LABELS[st]}: (brak konwersji niestandardowej – nie da się wydzielić) × {money(v, fcur)}")
        if m.get("real_purchases") is not None:
            lines.append(f"- prawdziwe zakupy (Stripe): ok. {int(m['real_purchases'])}, przychód ok. {money(m['real_revenue'], cur)}")
        lines.append("ROAS w Menedżerze reklam liczy wszystkie te wartości jako przychód – jest zawyżony.")
        lines.append("")

    cal = data.get("calendar")
    if cal:
        lines.append(
            f"Kalendarz: umówione rozmowy w najbliższych 14 dniach: {cal['booked_next_14d']}, "
            f"wolne terminy: {cal['open_slots']}, prośby o telefon z 3 dni: {cal['asap_3d']}."
        )
    return "\n".join(lines), {"summary": s, "red": red, "yellow": yellow}
