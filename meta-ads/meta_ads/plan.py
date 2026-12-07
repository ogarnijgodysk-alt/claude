"""Plan reklam w JSON -> kampania, zestawy reklam i reklamy (wszystko wstrzymane).

Przykład: meta-ads/przyklady/plan.json. Najpierw zawsze test (`plan PLIK`), dopiero potem `--wykonaj`.
"""

from __future__ import annotations

import json
import os
import urllib.parse

from .meta import STEP_EVENT_TYPE, kind_of

OBJECTIVES = {
    "SPRZEDAZ": "OUTCOME_SALES",
    "LEADY": "OUTCOME_LEADS",
    "RUCH": "OUTCOME_TRAFFIC",
    "ZASIEG": "OUTCOME_AWARENESS",
    "AKTYWNOSC": "OUTCOME_ENGAGEMENT",
}
CTA = {
    "LEARN_MORE", "APPLY_NOW", "SIGN_UP", "BOOK_NOW", "BOOK_TRAVEL", "CONTACT_US", "GET_QUOTE", "SHOP_NOW",
    "SUBSCRIBE", "DOWNLOAD", "GET_OFFER", "ORDER_NOW", "REQUEST_TIME", "SEE_MORE", "WATCH_MORE", "MESSAGE_PAGE",
    "SCHEDULE", "INQUIRE_NOW", "BUY_NOW", "GET_STARTED",
}
OPTIMIZATION = {
    "PURCHASE": ("OFFSITE_CONVERSIONS", "PURCHASE"),
    "WARTOSC": ("VALUE", "PURCHASE"),
    "LINK_CLICKS": ("LINK_CLICKS", None),
    "LANDING_PAGE_VIEWS": ("LANDING_PAGE_VIEWS", None),
}
GENDERS = {"wszyscy": None, "kobiety": [2], "mezczyzni": [1], "mężczyźni": [1]}


class PlanError(Exception):
    pass


def load(path):
    with open(path, encoding="utf-8") as f:
        try:
            return json.load(f)
        except json.JSONDecodeError as e:
            raise PlanError(f"Plik {path} nie jest poprawnym JSON-em: {e}") from None


def _resolve(ref, base_dir):
    if not ref or "://" in ref or os.path.isabs(ref) or ref.startswith("meta:"):
        return ref
    return os.path.normpath(os.path.join(base_dir, ref))


def build_targeting(z):
    if z.get("targetowanie"):
        return z["targetowanie"]
    t = {"geo_locations": {"countries": z.get("kraje") or ["US"]}}
    t["age_min"] = int(z.get("wiek_od", 18))
    t["age_max"] = int(z.get("wiek_do", 65))
    g = GENDERS.get(str(z.get("plec", "wszyscy")).lower())
    if g:
        t["genders"] = g
    t["targeting_automation"] = {"advantage_audience": 1 if z.get("advantage_plus", True) else 0}
    return t


def validate(plan, cfg, *, base_dir=".", funnel_cc=None, max_budget=None, currency=""):
    """Sprawdza plan bez łączenia z Meta. Zwraca (normalizowany plan, ostrzeżenia). Błędy -> PlanError."""
    errors, warnings = [], []
    funnel_cc = funnel_cc or {}
    k = plan.get("kampania") or {}
    camp = {"id": k.get("id")}
    if not camp["id"]:
        if not k.get("nazwa"):
            errors.append("kampania.nazwa: brak nazwy kampanii (albo podaj kampania.id istniejącej).")
        cel = str(k.get("cel", "SPRZEDAZ")).upper()
        objective = OBJECTIVES.get(cel, cel)
        if not objective.startswith("OUTCOME_"):
            errors.append(f"kampania.cel: nieznany cel {cel!r} (dozwolone: {', '.join(OBJECTIVES)}).")
        camp.update(
            name=k.get("nazwa"),
            objective=objective,
            daily_budget=k.get("budzet_dzienny"),
            special_ad_categories=k.get("kategorie_specjalne") or [],
            extra=k.get("dodatkowe") or {},
        )
    cbo = bool(k.get("budzet_dzienny"))
    budgets = [("kampania", k.get("budzet_dzienny"))]

    adsets = []
    zestawy = plan.get("zestawy") or []
    if not zestawy:
        errors.append("zestawy: plan nie ma żadnego zestawu reklam.")
    for i, z in enumerate(zestawy):
        where = f"zestawy[{i}] ({z.get('nazwa') or z.get('id') or '?'})"
        a = {"id": z.get("id"), "ads": []}
        if not a["id"]:
            if not z.get("nazwa"):
                errors.append(f"{where}: brak nazwy zestawu.")
            if not cbo and not z.get("budzet_dzienny"):
                errors.append(f"{where}: brak budzet_dzienny (kampania nie ma budżetu kampanii).")
            budgets.append((where, z.get("budzet_dzienny")))
            if z.get("advantage_plus", True) and not z.get("targetowanie") and (
                int(z.get("wiek_od", 18)) > 25 or int(z.get("wiek_do", 65)) < 65
            ):
                warnings.append(
                    f"{where}: przy Advantage+ odbiorcach Meta traktuje wiek jako podpowiedź "
                    "(min. wiek twardo najwyżej 25, maks. 65). Jeśli wiek ma być sztywny, ustaw advantage_plus: false."
                )
            opt = str(z.get("optymalizacja", "PURCHASE"))
            promoted = None
            if opt.upper() in OPTIMIZATION:
                goal, ev = OPTIMIZATION[opt.upper()]
                if ev:
                    if not cfg.pixel_id:
                        errors.append(f"{where}: optymalizacja {opt} wymaga META_PIXEL_ID.")
                    promoted = {"pixel_id": cfg.pixel_id, "custom_event_type": ev}
            elif opt.lower().startswith("lejek_"):
                step = opt.lower()[len("lejek_"):]
                cc = funnel_cc.get(step)
                goal = "OFFSITE_CONVERSIONS"
                if not cc:
                    errors.append(
                        f"{where}: brak konwersji niestandardowej dla {opt} – najpierw `meta-ads konwersje --utworz`."
                    )
                else:
                    promoted = {
                        "pixel_id": cfg.pixel_id,
                        "custom_conversion_id": cc["id"],
                        "custom_event_type": cc.get("custom_event_type") or STEP_EVENT_TYPE.get(step, "OTHER"),
                    }
            else:
                errors.append(f"{where}: nieznana optymalizacja {opt!r} (PURCHASE, WARTOSC, lejek_booking, ...).")
                goal = None
            a.update(
                name=z.get("nazwa"),
                daily_budget=None if cbo else z.get("budzet_dzienny"),
                optimization_goal=goal,
                promoted_object=promoted,
                targeting=build_targeting(z),
                extra=z.get("dodatkowe") or {},
            )
        for j, r in enumerate(z.get("reklamy") or []):
            w = f"{where} › reklamy[{j}] ({r.get('nazwa') or '?'})"
            ad = {"name": r.get("nazwa")}
            if not ad["name"]:
                errors.append(f"{w}: brak nazwy reklamy.")
            obraz, film = _resolve(r.get("obraz"), base_dir), _resolve(r.get("film"), base_dir)
            if bool(obraz) == bool(film):
                errors.append(f"{w}: podaj dokładnie jedno: obraz albo film.")
            for ref, kind in ((obraz, "image"), (film, "video")):
                if not ref:
                    continue
                if ref.startswith("meta:"):
                    if kind != "video" or not ref[5:].isdigit():
                        errors.append(f"{w}: {ref} – „meta:<ID>” działa tylko dla filmu z biblioteki Meta (ID z cyfr).")
                    continue
                if "://" not in ref and not os.path.exists(ref):
                    errors.append(f"{w}: nie ma pliku {ref}.")
                elif kind_of(ref) not in (kind, None):
                    warnings.append(f"{w}: {ref} nie wygląda na {'obraz' if kind == 'image' else 'film'}.")
            link = r.get("link") or ""
            if not link.startswith("https://"):
                errors.append(f"{w}: link musi zaczynać się od https:// (jest {link!r}).")
            cta = str(r.get("przycisk", "LEARN_MORE")).upper()
            if cta not in CTA:
                warnings.append(f"{w}: przycisk {cta} – nietypowy, Meta może go odrzucić.")
            text = r.get("tekst_glowny") or ""
            if not text:
                errors.append(f"{w}: brak tekst_glowny.")
            elif len(text) > 2000:
                errors.append(f"{w}: tekst_glowny ma {len(text)} znaków (maks. ok. 2000).")
            elif len(text) > 300:
                warnings.append(f"{w}: tekst_glowny ma {len(text)} znaków – na telefonie widać ok. 125 przed „Więcej”.")
            if len(r.get("naglowek") or "") > 40:
                warnings.append(f"{w}: nagłówek ma {len(r['naglowek'])} znaków – zalecane do 40.")
            options = {}
            for key, field, main in (
                ("bodies", "warianty_tekstu", text),
                ("titles", "warianty_naglowka", r.get("naglowek")),
                ("descriptions", "warianty_opisu", r.get("opis")),
            ):
                more = [v for v in (r.get(field) or []) if v and v != main]
                if not more:
                    continue
                every = ([main] if main else []) + more
                if len(every) > 5:
                    errors.append(f"{w}: {field} – razem z główną wersją maks. 5 (jest {len(every)}).")
                options[key] = every
            q = urllib.parse.urlparse(link).query
            if "utm_" in q:
                warnings.append(f"{w}: link ma już utm_ – narzędzie i tak doda swoje UTM (url_tags).")
            ad.update(
                image=obraz,
                video=film,
                thumb=_resolve(r.get("miniatura"), base_dir),
                primary_text=text,
                headline=r.get("naglowek"),
                description=r.get("opis"),
                cta=cta,
                link=link,
                url_tags=r.get("utm") or cfg.utm_tags,
                extra=r.get("dodatkowe_kreacji") or {},
                text_options=options,
            )
            a["ads"].append(ad)
        if not a["ads"]:
            warnings.append(f"{where}: zestaw bez reklam.")
        adsets.append(a)

    if max_budget is not None:
        for where, b in budgets:
            if b and float(b) > max_budget:
                errors.append(
                    f"{where}: budżet {b} {currency} > limit {max_budget} (META_MAX_DAILY_BUDGET). "
                    "Zmniejsz albo świadomie podnieś limit."
                )
    if not cfg.page_id:
        errors.append("Brak META_PAGE_ID – reklama musi mieć stronę na Facebooku.")
    if errors:
        raise PlanError("Plan ma błędy:\n- " + "\n- ".join(errors))
    return {"campaign": camp, "adsets": adsets}, warnings


def describe(norm, currency=""):
    c = norm["campaign"]
    lines = []
    if c.get("id"):
        lines.append(f"Kampania: istniejąca {c['id']}")
    else:
        b = f", budżet kampanii {c['daily_budget']} {currency}/dzień" if c.get("daily_budget") else ""
        lines.append(f"Kampania (WSTRZYMANA): {c['name']} – cel {c['objective']}{b}")
    for a in norm["adsets"]:
        if a.get("id"):
            lines.append(f"  Zestaw: istniejący {a['id']}")
        else:
            b = f", {a['daily_budget']} {currency}/dzień" if a.get("daily_budget") else ""
            t = a["targeting"]
            geo = ",".join((t.get("geo_locations") or {}).get("countries", []) or ["(własne)"])
            lines.append(
                f"  Zestaw (WSTRZYMANY): {a['name']} – {a['optimization_goal']}{b}, "
                f"{geo}, wiek {t.get('age_min', '?')}–{t.get('age_max', '?')}"
            )
        for ad in a["ads"]:
            media = f"film {ad['video']}" if ad.get("video") else f"obraz {ad['image']}"
            lines.append(f"    Reklama (WSTRZYMANA): {ad['name']} – {media} → {ad['link']} [{ad['cta']}]")
    return "\n".join(lines)


def execute(norm, account, log=print):
    """Tworzy obiekty po kolei. Wszystko powstaje jako PAUSED. Zwraca listę utworzonych ID."""
    result = {"campaign_id": None, "adsets": [], "errors": []}
    c = norm["campaign"]
    if c.get("id"):
        result["campaign_id"] = c["id"]
    else:
        result["campaign_id"] = account.create_campaign(c)
        log(f"✓ kampania {c['name']} → {result['campaign_id']} (wstrzymana)")
    for a in norm["adsets"]:
        if a.get("id"):
            adset_id = a["id"]
        else:
            adset_id = account.create_adset(result["campaign_id"], a)
            log(f"✓ zestaw {a['name']} → {adset_id} (wstrzymany)")
        entry = {"adset_id": adset_id, "name": a.get("name"), "ads": []}
        result["adsets"].append(entry)
        for ad in a["ads"]:
            try:
                spec = dict(ad)
                if (ad.get("video") or "").startswith("meta:"):
                    spec["video_id"] = ad["video"][5:]
                    log(f"  = film z biblioteki Meta {spec['video_id']}")
                if ad.get("video"):
                    if not spec.get("video_id"):
                        spec["video_id"] = account.upload_video(ad["video"], ad["name"])
                        log(f"  ↑ film {ad['video']} → {spec['video_id']}, czekam na przetworzenie…")
                    if ad.get("thumb"):
                        spec["thumb_hash"] = account.upload_image(ad["thumb"])
                    else:
                        spec["thumb_url"] = account.wait_for_video(spec["video_id"])
                else:
                    spec["image_hash"] = account.upload_image(ad["image"])
                    log(f"  ↑ obraz {ad['image']} → {spec['image_hash']}")
                spec["name"] = f"{ad['name']} – kreacja"
                creative_id = account.create_creative(spec)
                ad_id = account.create_ad(adset_id, ad["name"], creative_id)
                preview = account.preview_link(ad_id)
                entry["ads"].append({"ad_id": ad_id, "creative_id": creative_id, "name": ad["name"], "preview": preview})
                log(f"✓ reklama {ad['name']} → {ad_id} (wstrzymana){' podgląd: ' + preview if preview else ''}")
            except Exception as e:  # noqa: BLE001 – jedna zła reklama nie przerywa reszty
                result["errors"].append(f"{ad['name']}: {e}")
                log(f"✗ reklama {ad['name']}: {e}")
    return result
