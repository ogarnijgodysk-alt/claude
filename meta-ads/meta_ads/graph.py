"""Klient Meta Graph API (Marketing API) na samej bibliotece standardowej.

Token: w środowisku Claude wstrzykuje go proxy (sekret sieciowy dla graph.facebook.com),
więc kod go nie widzi. Lokalnie można ustawić META_ACCESS_TOKEN.

Bezpieczeństwo (wymaganie: reklamy uruchamia człowiek w Menedżerze reklam):
- żadne zapytanie nie może ustawić statusu ACTIVE,
- nie ma metody DELETE,
- budżet dzienny / całkowity powyżej limitu jest odrzucany przed wysłaniem.
"""

from __future__ import annotations

import json
import mimetypes
import os
import time
import urllib.error
import urllib.parse
import urllib.request
import uuid

DEFAULT_VERSION = "v26.0"
GRAPH_HOST = "https://graph.facebook.com"

# Waluty bez części ułamkowej: Meta podaje budżety w ich jednostkach, a nie w setnych.
ZERO_DECIMAL = {
    "JPY", "KRW", "CLP", "COP", "CRC", "HUF", "ISK", "IDR", "PYG", "TWD", "VND",
}

STATUS_FIELDS = ("status", "configured_status")
BUDGET_FIELDS = ("daily_budget", "lifetime_budget")
RETRY_CODES = {1, 2, 4, 17, 32, 341, 613, 80000, 80003, 80004, 80014}


class MetaError(Exception):
    """Błąd zwrócony przez Meta, z czytelnym opisem."""

    def __init__(self, message, *, code=None, subcode=None, user_title=None, user_msg=None, trace=None, status=None):
        super().__init__(message)
        self.code = code
        self.subcode = subcode
        self.user_title = user_title
        self.user_msg = user_msg
        self.trace = trace
        self.status = status

    def __str__(self):
        parts = [f"Meta: {self.args[0]}"]
        if self.user_title or self.user_msg:
            parts.append(f"({' – '.join(p for p in (self.user_title, self.user_msg) if p)})")
        if self.code is not None:
            parts.append(f"[kod {self.code}{'/' + str(self.subcode) if self.subcode else ''}]")
        if self.trace:
            parts.append(f"fbtrace_id={self.trace}")
        return " ".join(parts)


class GuardError(Exception):
    """Zapytanie zablokowane przez zabezpieczenia narzędzia (nie dotarło do Meta)."""


def to_minor(amount, currency):
    """Kwota w walucie konta -> jednostki, w których Meta przyjmuje budżet (np. centy)."""
    if amount is None:
        return None
    if (currency or "").upper() in ZERO_DECIMAL:
        return int(round(float(amount)))
    return int(round(float(amount) * 100))


def from_minor(value, currency):
    if value in (None, ""):
        return None
    value = float(value)
    if (currency or "").upper() in ZERO_DECIMAL:
        return value
    return value / 100.0


def _encode_value(v):
    if isinstance(v, (dict, list, tuple)):
        return json.dumps(v, ensure_ascii=False, separators=(",", ":"))
    if isinstance(v, bool):
        return "true" if v else "false"
    return str(v)


class Transport:
    """Wysyła zapytania HTTP. W testach podmieniany na atrapę."""

    def __init__(self, timeout=120):
        self.timeout = timeout

    def request(self, method, url, *, data=None, headers=None):
        req = urllib.request.Request(url, data=data, method=method, headers=headers or {})
        try:
            with urllib.request.urlopen(req, timeout=self.timeout) as resp:
                return resp.status, resp.read()
        except urllib.error.HTTPError as e:  # Meta zwraca błędy jako JSON z kodem 4xx/5xx
            return e.code, e.read()


class Graph:
    def __init__(self, *, version=None, token=None, transport=None, max_budget=None, currency=None, sleep=time.sleep):
        self.version = version or os.environ.get("META_API_VERSION") or DEFAULT_VERSION
        self.token = token if token is not None else os.environ.get("META_ACCESS_TOKEN")
        self.transport = transport or Transport()
        self.max_budget = max_budget  # w walucie konta, np. 200.0
        self.currency = currency
        self.sleep = sleep

    # ---------- zabezpieczenia ----------

    def guard(self, params):
        for f in STATUS_FIELDS:
            v = params.get(f)
            if v is not None and str(v).upper() == "ACTIVE":
                raise GuardError(
                    "Zablokowane: to narzędzie nigdy nie włącza reklam (status ACTIVE). "
                    "Uruchom je ręcznie w Menedżerze reklam."
                )
        if self.max_budget is not None:
            # Budżet całkowity (lifetime) może być najwyżej 31 × limit dzienny.
            limits = {"daily_budget": self.max_budget, "lifetime_budget": self.max_budget * 31}
            for f in BUDGET_FIELDS:
                v = params.get(f)
                if v is not None and int(v) > to_minor(limits[f], self.currency):
                    raise GuardError(
                        f"Zablokowane: {f}={from_minor(v, self.currency):.2f} {self.currency or ''} przekracza "
                        f"limit {limits[f]:.2f} (zmienna META_MAX_DAILY_BUDGET). Zmień limit świadomie, jeśli to celowe."
                    )

    # ---------- HTTP ----------

    def _url(self, path, params=None):
        if path.startswith("https://"):
            url = path
        else:
            url = f"{GRAPH_HOST}/{self.version}/{path.lstrip('/')}"
        if params:
            sep = "&" if "?" in url else "?"
            url += sep + urllib.parse.urlencode({k: _encode_value(v) for k, v in params.items() if v is not None})
        return url

    def _headers(self, extra=None):
        h = {"Accept": "application/json", "User-Agent": "meta-ads-tool/1.0"}
        if self.token:
            h["Authorization"] = f"Bearer {self.token}"
        if extra:
            h.update(extra)
        return h

    def _call(self, method, url, data=None, headers=None, retries=3):
        attempt = 0
        while True:
            status, body = self.transport.request(method, url, data=data, headers=self._headers(headers))
            try:
                payload = json.loads(body.decode("utf-8")) if body else {}
            except (ValueError, UnicodeDecodeError):
                payload = {"_raw": body[:500].decode("utf-8", "replace") if body else ""}
            err = payload.get("error") if isinstance(payload, dict) else None
            if status < 400 and not err:
                return payload
            err = err or {}
            code = err.get("code")
            transient = err.get("is_transient") or code in RETRY_CODES or status >= 500
            if transient and attempt < retries:
                attempt += 1
                self.sleep(min(60, 5 * 2 ** (attempt - 1)))
                continue
            message = err.get("message") or payload.get("_raw") or f"HTTP {status}"
            if status in (401, 403) and not err:
                message = (
                    f"HTTP {status} – brak dostępu. Sprawdź, czy token Meta jest zapisany jako sekret sieciowy "
                    "dla graph.facebook.com i czy host jest dozwolony w środowisku."
                )
            raise MetaError(
                message,
                code=code,
                subcode=err.get("error_subcode"),
                user_title=err.get("error_user_title"),
                user_msg=err.get("error_user_msg"),
                trace=err.get("fbtrace_id"),
                status=status,
            )

    def get(self, path, params=None):
        return self._call("GET", self._url(path, params))

    def get_all(self, path, params=None, limit=5000):
        """GET z przechodzeniem po stronach (paging.next)."""
        out = []
        page = self.get(path, params)
        while True:
            out.extend(page.get("data", []))
            nxt = (page.get("paging") or {}).get("next")
            if not nxt or len(out) >= limit:
                return out
            page = self._call("GET", nxt)

    def post(self, path, params=None):
        params = {k: v for k, v in (params or {}).items() if v is not None}
        self.guard(params)
        data = urllib.parse.urlencode({k: _encode_value(v) for k, v in params.items()}).encode()
        return self._call(
            "POST", self._url(path), data=data, headers={"Content-Type": "application/x-www-form-urlencoded"}
        )

    def post_file(self, path, field, filename, content, params=None, content_type=None):
        """POST multipart/form-data (wgrywanie obrazu lub filmu z pliku)."""
        params = {k: v for k, v in (params or {}).items() if v is not None}
        self.guard(params)
        boundary = "----metaads" + uuid.uuid4().hex
        ctype = content_type or mimetypes.guess_type(filename)[0] or "application/octet-stream"
        chunks = []
        for k, v in params.items():
            chunks.append(
                f'--{boundary}\r\nContent-Disposition: form-data; name="{k}"\r\n\r\n{_encode_value(v)}\r\n'.encode()
            )
        chunks.append(
            f'--{boundary}\r\nContent-Disposition: form-data; name="{field}"; filename="{os.path.basename(filename)}"\r\n'
            f"Content-Type: {ctype}\r\n\r\n".encode()
        )
        chunks.append(content)
        chunks.append(f"\r\n--{boundary}--\r\n".encode())
        return self._call(
            "POST",
            self._url(path),
            data=b"".join(chunks),
            headers={"Content-Type": f"multipart/form-data; boundary={boundary}"},
        )
