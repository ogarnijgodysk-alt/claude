"""Operacje na koncie reklamowym: wgrywanie kreacji, tworzenie (zawsze wstrzymanych) obiektów, konwersje lejka."""

from __future__ import annotations

import os
import time
import urllib.error
import urllib.parse
import urllib.request

from .graph import Graph, MetaError, to_minor
from .lejek import STEPS

# Zdarzenie piksela -> typy akcji w Insights (pierwszy znaleziony wygrywa) i custom_event_type.
EVENT_ACTIONS = {
    "Purchase": ["offsite_conversion.fb_pixel_purchase", "purchase", "omni_purchase"],
    "Lead": ["offsite_conversion.fb_pixel_lead", "lead"],
    "CompleteRegistration": ["offsite_conversion.fb_pixel_complete_registration", "complete_registration"],
    "Schedule": ["schedule_website", "schedule_total", "offsite_conversion.fb_pixel_schedule"],
    "SubmitApplication": ["submit_application_website", "submit_application_total"],
    "Contact": ["contact_website", "contact_total"],
    "InitiateCheckout": ["offsite_conversion.fb_pixel_initiate_checkout", "initiate_checkout", "omni_initiated_checkout"],
}
EVENT_TYPE = {
    "Purchase": "PURCHASE",
    "Lead": "LEAD",
    "CompleteRegistration": "COMPLETE_REGISTRATION",
    "Schedule": "SCHEDULE",
    "SubmitApplication": "SUBMIT_APPLICATION",
    "Contact": "CONTACT",
    "InitiateCheckout": "INITIATED_CHECKOUT",
}
# Kategoria konwersji niestandardowej dla kroków lejka. Meta wymaga, żeby reguła na zdarzeniu standardowym
# (np. Purchase) miała jego kategorię (PURCHASE); poniższe są tylko dla zdarzeń niestandardowych.
STEP_EVENT_TYPE = {"start": "OTHER", "qualified": "SUBMIT_APPLICATION", "booking": "SCHEDULE"}
RESUMABLE_FROM = 40 * 1024 * 1024  # większe pliki idą w częściach (zwykła wysyłka zrywa się przy ~100 MB)
STEP_CC_NAME = {
    "start": "Lejek: rozpoczęta ankieta (lejek_start)",
    "qualified": "Lejek: zakwalifikowana ankieta (lejek_qualified)",
    "booking": "Lejek: umówiona rozmowa (lejek_booking)",
}

IMAGE_EXT = {".jpg", ".jpeg", ".png", ".gif", ".bmp", ".webp", ".tif", ".tiff"}
VIDEO_EXT = {".mp4", ".mov", ".avi", ".mkv", ".wmv", ".m4v", ".webm", ".3gp"}


def kind_of(ref):
    ext = os.path.splitext(urllib.parse.urlparse(ref).path if "://" in ref else ref)[1].lower()
    if ext in IMAGE_EXT:
        return "image"
    if ext in VIDEO_EXT:
        return "video"
    return None


def direct_download_url(url):
    """Linki udostępniania z Dysku Google i Dropboxa -> bezpośrednie pobranie pliku."""
    p = urllib.parse.urlparse(url)
    if p.netloc in ("drive.google.com", "docs.google.com"):
        file_id = None
        parts = p.path.split("/")
        if "d" in parts:
            i = parts.index("d")
            if i + 1 < len(parts):
                file_id = parts[i + 1]
        file_id = file_id or urllib.parse.parse_qs(p.query).get("id", [None])[0]
        if file_id:
            return f"https://drive.usercontent.google.com/download?id={file_id}&export=download&confirm=t"
    if p.netloc in ("www.dropbox.com", "dropbox.com"):
        q = urllib.parse.parse_qs(p.query)
        q["dl"] = ["1"]
        return urllib.parse.urlunparse(p._replace(query=urllib.parse.urlencode(q, doseq=True)))
    return url


def fetch_bytes(url, timeout=300):
    url = direct_download_url(url)
    req = urllib.request.Request(url, headers={"User-Agent": "meta-ads-tool/1.0"})
    try:
        with urllib.request.urlopen(req, timeout=timeout) as r:
            return r.read()
    except Exception as e:  # noqa: BLE001 – komunikat dla człowieka
        host = urllib.parse.urlparse(url).netloc
        raise SystemExit(
            f"Nie mogę pobrać {url} ({e}). Jeśli to blokada sieci, host {host} trzeba dodać do dozwolonych "
            "w środowisku – albo wgraj plik do repozytorium/sesji i podaj ścieżkę."
        ) from None


class Account:
    def __init__(self, graph: Graph, cfg, *, sleep=time.sleep):
        self.g = graph
        self.cfg = cfg
        self.act = cfg.ad_account
        self.sleep = sleep
        self._info = None
        self._image_cache = {}
        self._video_cache = {}

    # ---------- informacje ----------

    def info(self):
        if self._info is None:
            self._info = self.g.get(
                self.act,
                {
                    "fields": "id,name,currency,timezone_name,account_status,disable_reason,"
                    "amount_spent,spend_cap,balance"
                },
            )
            self.g.currency = self._info.get("currency")
        return self._info

    @property
    def currency(self):
        return self.info().get("currency")

    def custom_conversions(self):
        return self.g.get_all(
            f"{self.act}/customconversions",
            {"fields": "id,name,rule,custom_event_type,last_fired_time,is_archived,pixel{id}", "limit": 200},
        )

    def funnel_conversions(self):
        """Mapuje kroki lejka na istniejące konwersje niestandardowe (po content_name w regule)."""
        found = {}
        for cc in self.custom_conversions():
            if cc.get("is_archived"):
                continue
            rule = str(cc.get("rule") or "")
            for step in STEPS:
                if f"lejek_{step}" in rule and step not in found:
                    found[step] = cc
        return found

    def create_funnel_conversions(self, event_name="Purchase"):
        """Tworzy brakujące konwersje niestandardowe: Purchase + content_name = lejek_<krok>."""
        self.cfg.require("ad_account", "pixel_id")
        existing = self.funnel_conversions()
        created = {}
        for step in STEPS:
            if step in existing:
                continue
            rule = {"and": [{"event": {"eq": event_name}}, {"content_name": {"i_contains": f"lejek_{step}"}}]}
            res = self.g.post(
                f"{self.act}/customconversions",
                {
                    "name": STEP_CC_NAME[step],
                    "event_source_id": self.cfg.pixel_id,
                    "custom_event_type": EVENT_TYPE.get(event_name) or STEP_EVENT_TYPE[step],
                    "rule": rule,
                },
            )
            created[step] = res.get("id")
        return existing, created

    # ---------- kreacje ----------

    def upload_image(self, ref):
        if ref in self._image_cache:
            return self._image_cache[ref]
        if "://" in ref:
            content = fetch_bytes(ref)
            name = os.path.basename(urllib.parse.urlparse(ref).path) or "obraz.jpg"
            if not kind_of(name):
                name += ".jpg"
        else:
            with open(ref, "rb") as f:
                content = f.read()
            name = os.path.basename(ref)
        res = self.g.post_file(f"{self.act}/adimages", "filename", name, content)
        images = res.get("images") or {}
        if not images:
            raise MetaError(f"Meta nie zwróciła hasha obrazu dla {ref}: {res}")
        img = next(iter(images.values()))
        self._image_cache[ref] = img["hash"]
        return img["hash"]

    def upload_video(self, ref, name=None):
        if ref in self._video_cache:
            return self._video_cache[ref]
        title = name or os.path.basename(urllib.parse.urlparse(ref).path if "://" in ref else ref)
        if "://" in ref:
            # Meta sama pobiera film z adresu – plik nie przechodzi przez to środowisko.
            res = self.g.post(f"{self.act}/advideos", {"file_url": direct_download_url(ref), "name": title})
        elif os.path.getsize(ref) > RESUMABLE_FROM:
            res = {"id": self._upload_video_resumable(ref, title)}
        else:
            with open(ref, "rb") as f:
                res = self.g.post_file(f"{self.act}/advideos", "source", os.path.basename(ref), f.read(), {"name": title})
        vid = res.get("id")
        if not vid:
            raise MetaError(f"Meta nie zwróciła ID filmu dla {ref}: {res}")
        self._video_cache[ref] = vid
        return vid

    def _upload_video_resumable(self, path, title, tries=5):
        """Duże pliki: wysyłka w częściach (upload_phase start → transfer → finish), część ponawiana po zerwaniu."""
        size = os.path.getsize(path)
        start = self.g.post(f"{self.act}/advideos", {"upload_phase": "start", "file_size": size})
        session, vid = start["upload_session_id"], start["video_id"]
        so, eo = int(start["start_offset"]), int(start["end_offset"])
        with open(path, "rb") as f:
            while so < eo:
                f.seek(so)
                chunk = f.read(eo - so)
                for attempt in range(tries):
                    try:
                        r = self.g.post_file(
                            f"{self.act}/advideos", "video_file_chunk", "chunk", chunk,
                            {"upload_phase": "transfer", "upload_session_id": session, "start_offset": so},
                            content_type="application/octet-stream",
                        )
                        break
                    except (urllib.error.URLError, ConnectionError, TimeoutError):
                        if attempt == tries - 1:
                            raise
                        self.sleep(5 * (attempt + 1))
                so, eo = int(r["start_offset"]), int(r["end_offset"])
        self.g.post(f"{self.act}/advideos", {"upload_phase": "finish", "upload_session_id": session, "title": title})
        return vid

    def wait_for_video(self, video_id, timeout=900, every=10):
        """Czeka, aż Meta przetworzy film; zwraca adres miniatury."""
        waited = 0
        while True:
            v = self.g.get(video_id, {"fields": "status,picture"})
            st = (v.get("status") or {}).get("video_status")
            if st == "ready":
                break
            if st == "error":
                raise MetaError(f"Meta nie przetworzyła filmu {video_id}: {v.get('status')}")
            if waited >= timeout:
                raise MetaError(f"Film {video_id} wciąż się przetwarza po {timeout // 60} min – spróbuj później.")
            self.sleep(every)
            waited += every
        thumbs = self.g.get(f"{video_id}/thumbnails").get("data", [])
        preferred = [t for t in thumbs if t.get("is_preferred")] or thumbs
        return (preferred[0].get("uri") if preferred else None) or v.get("picture")

    # ---------- tworzenie (zawsze PAUSED) ----------

    def create_campaign(self, spec):
        params = {
            "name": spec["name"],
            "objective": spec["objective"],
            "status": "PAUSED",
            "special_ad_categories": spec.get("special_ad_categories") or [],
            "buying_type": "AUCTION",
        }
        if spec.get("daily_budget"):
            params["daily_budget"] = to_minor(spec["daily_budget"], self.currency)
            params["bid_strategy"] = spec.get("bid_strategy") or "LOWEST_COST_WITHOUT_CAP"
        else:
            # Od v24 wymagane, gdy budżet jest na poziomie zestawów reklam.
            params["is_adset_budget_sharing_enabled"] = bool(spec.get("budget_sharing", False))
        params.update(spec.get("extra") or {})
        params["status"] = "PAUSED"
        return self.g.post(f"{self.act}/campaigns", params)["id"]

    def create_adset(self, campaign_id, spec):
        params = {
            "name": spec["name"],
            "campaign_id": campaign_id,
            "status": "PAUSED",
            "billing_event": "IMPRESSIONS",
            "optimization_goal": spec["optimization_goal"],
            "targeting": spec["targeting"],
        }
        if spec.get("promoted_object"):
            params["promoted_object"] = spec["promoted_object"]
        if spec.get("daily_budget"):
            params["daily_budget"] = to_minor(spec["daily_budget"], self.currency)
            params["bid_strategy"] = spec.get("bid_strategy") or "LOWEST_COST_WITHOUT_CAP"
        params.update(spec.get("extra") or {})
        params["status"] = "PAUSED"
        return self.g.post(f"{self.act}/adsets", params)["id"]

    def create_creative(self, spec):
        cta = {"type": spec.get("cta") or "LEARN_MORE", "value": {"link": spec["link"]}}
        story = {"page_id": self.cfg.page_id}
        if self.cfg.instagram_user_id:
            story["instagram_user_id"] = self.cfg.instagram_user_id
        if spec.get("video_id"):
            vd = {
                "video_id": spec["video_id"],
                "message": spec.get("primary_text") or "",
                "title": spec.get("headline") or "",
                "call_to_action": cta,
            }
            if spec.get("description"):
                vd["link_description"] = spec["description"]
            if spec.get("thumb_hash"):
                vd["image_hash"] = spec["thumb_hash"]
            elif spec.get("thumb_url"):
                vd["image_url"] = spec["thumb_url"]
            story["video_data"] = vd
        else:
            ld = {
                "image_hash": spec["image_hash"],
                "link": spec["link"],
                "message": spec.get("primary_text") or "",
                "name": spec.get("headline") or "",
                "call_to_action": cta,
            }
            if spec.get("description"):
                ld["description"] = spec["description"]
            story["link_data"] = ld
        params = {"name": spec["name"], "object_story_spec": story}
        if spec.get("url_tags"):
            params["url_tags"] = spec["url_tags"]
        if spec.get("text_options"):
            # „Opcje tekstu” z Menedżera reklam: do 5 wersji tekstu, nagłówka i opisu, Meta dobiera najlepsze.
            feed = {"optimization_type": "DEGREES_OF_FREEDOM"}
            for key, values in spec["text_options"].items():
                feed[key] = [{"text": v} for v in values]
            params["asset_feed_spec"] = feed
        params.update(spec.get("extra") or {})
        return self.g.post(f"{self.act}/adcreatives", params)["id"]

    def replace_creative(self, ad_id, creative_id):
        """Podmienia kreację w istniejącej reklamie (status reklamy się nie zmienia)."""
        return self.g.post(ad_id, {"creative": {"creative_id": creative_id}})

    def create_ad(self, adset_id, name, creative_id):
        return self.g.post(
            f"{self.act}/ads",
            {"name": name, "adset_id": adset_id, "creative": {"creative_id": creative_id}, "status": "PAUSED"},
        )["id"]

    def preview_link(self, ad_id):
        try:
            return self.g.get(ad_id, {"fields": "preview_shareable_link"}).get("preview_shareable_link")
        except MetaError:
            return None
