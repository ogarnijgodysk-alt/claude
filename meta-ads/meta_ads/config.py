"""Ustawienia z zmiennych środowiskowych (bez sekretów – token Meta i klucz Lejka wstrzykuje proxy)."""

from __future__ import annotations

import os
from dataclasses import dataclass, field

DEFAULT_UTM = (
    "utm_source=facebook&utm_medium=paid"
    "&utm_campaign={{campaign.name}}&utm_term={{adset.name}}&utm_content={{ad.name}}"
)


def _float(name, default=None):
    v = os.environ.get(name)
    if v in (None, ""):
        return default
    try:
        return float(v.replace(",", "."))
    except ValueError:
        raise SystemExit(f"Zmienna {name}={v!r} nie jest liczbą.")


def normalize_account(v):
    if not v:
        return None
    v = v.strip()
    return v if v.startswith("act_") else f"act_{v}"


@dataclass
class Config:
    ad_account: str | None = None
    page_id: str | None = None
    pixel_id: str | None = None
    instagram_user_id: str | None = None
    max_daily_budget: float | None = 100.0
    lejek_url: str = "https://aimodelspartners.com"
    lejek_form_ids: list = field(default_factory=list)
    target_cpl: float | None = None  # docelowy koszt wysłanej ankiety
    target_cpb: float | None = None  # docelowy koszt umówionej rozmowy
    utm_tags: str = DEFAULT_UTM

    @classmethod
    def from_env(cls):
        forms = [f.strip() for f in os.environ.get("LEJEK_FORM_IDS", "").split(",") if f.strip()]
        return cls(
            ad_account=normalize_account(os.environ.get("META_AD_ACCOUNT_ID")),
            page_id=os.environ.get("META_PAGE_ID") or None,
            pixel_id=os.environ.get("META_PIXEL_ID") or None,
            instagram_user_id=os.environ.get("META_INSTAGRAM_USER_ID") or None,
            max_daily_budget=_float("META_MAX_DAILY_BUDGET", 100.0),
            lejek_url=(os.environ.get("LEJEK_URL") or "https://aimodelspartners.com").rstrip("/"),
            lejek_form_ids=forms,
            target_cpl=_float("REPORT_TARGET_CPL"),
            target_cpb=_float("REPORT_TARGET_CPB"),
            utm_tags=os.environ.get("META_UTM_TAGS") or DEFAULT_UTM,
        )

    def require(self, *names):
        labels = {
            "ad_account": "META_AD_ACCOUNT_ID (ID konta reklamowego)",
            "page_id": "META_PAGE_ID (ID strony na Facebooku)",
            "pixel_id": "META_PIXEL_ID (ID piksela)",
        }
        missing = [labels.get(n, n) for n in names if not getattr(self, n)]
        if missing:
            raise SystemExit(
                "Brakuje ustawień: " + ", ".join(missing) + ". Uruchom `meta-ads/meta-ads sprawdz`, "
                "żeby zobaczyć dostępne konta, strony i piksele, i ustaw zmienne (opis w meta-ads/README.md)."
            )
