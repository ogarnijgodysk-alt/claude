"""Dane z wtyczki Lejek (WordPress): ankiety, umówienia, wartości zdarzeń piksela.

Klucz `X-Lejek-Token` wstrzykuje proxy środowiska (sekret sieciowy dla domeny strony).
Lokalnie można ustawić LEJEK_TOKEN.

Dane osobowe (imię, e-mail, telefon, odpowiedzi) są odrzucane od razu po pobraniu –
raport liczy tylko sztuki według źródła i kampanii (utm).
"""

from __future__ import annotations

import json
import os
import urllib.error
import urllib.parse
import urllib.request
from datetime import datetime, timezone

STEPS = ("start", "qualified", "booking")
STEP_LABELS = {
    "start": "rozpoczęta ankieta",
    "qualified": "zakwalifikowana ankieta",
    "booking": "umówiona rozmowa / prośba o telefon",
}
META_SOURCES = {"facebook", "fb", "instagram", "ig", "meta", "messenger", "an", "audience_network"}
PII_SAFE_FIELDS = ("status", "created", "submitted", "qualified", "booking", "asap", "source", "campaign", "make", "form")


class LejekError(Exception):
    pass


def parse_ts(v):
    if not v:
        return None
    try:
        return datetime.fromisoformat(str(v).replace("Z", "+00:00")).astimezone(timezone.utc)
    except ValueError:
        return None


def strip_pii(lead):
    """Zostawia tylko pola potrzebne do liczenia (bez imion, e-maili, telefonów i odpowiedzi)."""
    out = {k: lead.get(k) for k in PII_SAFE_FIELDS}
    out["booking"] = bool(lead.get("booking"))
    out["asap"] = bool(lead.get("asap"))
    out["qualified"] = bool(lead.get("qualified"))
    return out


class Lejek:
    def __init__(self, base_url, *, opener=None, token=None, timeout=60):
        self.base = base_url.rstrip("/")
        self.token = token if token is not None else os.environ.get("LEJEK_TOKEN")
        self.timeout = timeout
        self.opener = opener  # w testach: funkcja (route, params) -> dict

    def get(self, route, params=None):
        if self.opener:
            return self.opener(route, params or {})
        q = {"rest_route": "/lejek/v1/agent/" + route.lstrip("/")}
        q.update(params or {})
        url = f"{self.base}/?{urllib.parse.urlencode(q)}"
        headers = {"Accept": "application/json", "User-Agent": "meta-ads-tool/1.0"}
        if self.token:
            headers["X-Lejek-Token"] = self.token
        req = urllib.request.Request(url, headers=headers)
        try:
            with urllib.request.urlopen(req, timeout=self.timeout) as r:
                return json.loads(r.read().decode("utf-8"))
        except urllib.error.HTTPError as e:
            try:
                body = json.loads(e.read().decode("utf-8"))
                msg = body.get("message") or body
            except ValueError:
                msg = f"HTTP {e.code}"
            raise LejekError(f"Lejek ({route}): {msg}") from None
        except urllib.error.URLError as e:
            raise LejekError(f"Lejek ({route}): brak połączenia – {e.reason}") from None

    # ---------- ankiety i wartości zdarzeń ----------

    def forms(self, form_ids=None):
        """Opublikowane ankiety z definicją zdarzeń piksela (nazwa, waluta, wartości kroków)."""
        out = []
        for f in self.get("forms").get("forms", []):
            if form_ids and str(f["id"]) not in {str(i) for i in form_ids} and f.get("slug") not in form_ids:
                continue
            if f.get("status") != "publish" and not form_ids:
                continue
            full = self.get(f"forms/{f['id']}")
            ev = (full.get("definition") or {}).get("events") or {}
            out.append(
                {
                    "id": f["id"],
                    "title": f.get("title"),
                    "link": f.get("link"),
                    "event_name": ev.get("name") or "Purchase",
                    "currency": ev.get("currency") or "USD",
                    "values": {s: float(ev.get(s) or 0) for s in STEPS},
                    "booking_enabled": bool((full.get("definition") or {}).get("booking")),
                }
            )
        return out

    # ---------- leady (tylko liczby) ----------

    def leads(self, days):
        """Leady z ostatnich `days` dni (także same rozpoczęcia), bez danych osobowych."""
        days = max(1, min(365, int(days)))
        rows = []
        truncated = False
        for status in (None, "started"):
            params = {"days": days}
            if status:
                params["status"] = status
            data = self.get("leads", params).get("leads", [])
            if len(data) >= 200:
                truncated = True
            rows.extend(strip_pii(r) for r in data)
        return rows, truncated

    def calendar(self):
        c = self.get("calendar")
        return {
            "booked_next_14d": len(c.get("booked", [])),
            "open_slots": c.get("open_slots"),
            "asap_3d": c.get("asap_3d"),
            "timezone": (c.get("settings") or {}).get("timezone"),
        }


def is_meta_source(source):
    return (source or "").strip().lower() in META_SOURCES


def count_funnel(leads, since, until, form_titles=None):
    """Liczy kroki lejka dla leadów rozpoczętych w [since, until).

    Zwraca dict: total (wszystko), meta (źródło z Facebooka/Instagrama), by_campaign (utm_campaign -> liczby),
    make_failed (zgłoszenia, które nie doszły do Make/CRM).
    """

    def empty():
        return {"started": 0, "submitted": 0, "qualified": 0, "booked": 0, "asap": 0}

    total, meta, other = empty(), empty(), empty()
    by_campaign = {}
    make_failed = 0
    for l in leads:
        if form_titles and l.get("form") not in form_titles:
            continue
        ts = parse_ts(l.get("created"))
        if ts is None or not (since <= ts < until):
            continue
        buckets = [total]
        if is_meta_source(l.get("source")):
            buckets.append(meta)
            key = (l.get("campaign") or "").strip().lower() or "(bez utm_campaign)"
            buckets.append(by_campaign.setdefault(key, empty()))
        else:
            buckets.append(other)
        complete = l.get("status") == "complete"
        for b in buckets:
            b["started"] += 1
            if complete:
                b["submitted"] += 1
                if l.get("qualified"):
                    b["qualified"] += 1
            if l.get("booking"):
                b["booked"] += 1
            if l.get("asap"):
                b["asap"] += 1
        if l.get("make") == "failed":
            make_failed += 1
    return {"total": total, "meta": meta, "other": other, "by_campaign": by_campaign, "make_failed": make_failed}
