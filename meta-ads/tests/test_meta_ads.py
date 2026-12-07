"""Testy bez sieci: atrapa Graph API i Lejka. Uruchom: python3 -m unittest discover -s meta-ads/tests"""

import json
import os
import sys
import tempfile
import unittest
import urllib.parse
from datetime import datetime, timezone

sys.path.insert(0, os.path.dirname(os.path.dirname(os.path.abspath(__file__))))

from meta_ads import plan as planmod  # noqa: E402
from meta_ads.config import Config  # noqa: E402
from meta_ads.graph import Graph, GuardError, MetaError, to_minor  # noqa: E402
from meta_ads.lejek import Lejek, count_funnel, strip_pii  # noqa: E402
from meta_ads.meta import Account, direct_download_url  # noqa: E402
from meta_ads.report import alerts, collect, render, summarize  # noqa: E402


class FakeTransport:
    """Zapisuje zapytania i odpowiada według funkcji route(method, path, params)."""

    def __init__(self, route):
        self.route = route
        self.calls = []

    def request(self, method, url, *, data=None, headers=None):
        u = urllib.parse.urlparse(url)
        path = u.path.split("/", 2)[2] if u.path.count("/") >= 2 else u.path
        params = {k: v[0] for k, v in urllib.parse.parse_qs(u.query).items()}
        ctype = (headers or {}).get("Content-Type", "")
        if data and ctype.startswith("application/x-www-form-urlencoded"):
            params.update({k: v[0] for k, v in urllib.parse.parse_qs(data.decode()).items()})
        elif data:
            params["_multipart"] = len(data)
        self.calls.append((method, path, params))
        status, body = self.route(method, path, params)
        return status, json.dumps(body).encode()


def cfg(**kw):
    c = Config(ad_account="act_1", page_id="PAGE", pixel_id="PIX", max_daily_budget=100.0)
    for k, v in kw.items():
        setattr(c, k, v)
    return c


class GuardTests(unittest.TestCase):
    def test_blocks_active_status(self):
        g = Graph(transport=FakeTransport(lambda *a: (200, {"id": "1"})), token="")
        with self.assertRaises(GuardError):
            g.post("123", {"status": "ACTIVE"})
        with self.assertRaises(GuardError):
            g.post("123", {"configured_status": "active"})
        self.assertEqual(g.transport.calls, [])

    def test_budget_limit(self):
        g = Graph(transport=FakeTransport(lambda *a: (200, {"id": "1"})), token="", max_budget=50, currency="USD")
        with self.assertRaises(GuardError):
            g.post("act_1/adsets", {"daily_budget": to_minor(50.01, "USD")})
        g.post("act_1/adsets", {"daily_budget": to_minor(50, "USD"), "status": "PAUSED"})
        g.post("act_1/adsets", {"lifetime_budget": to_minor(50 * 31, "USD")})
        with self.assertRaises(GuardError):
            g.post("act_1/adsets", {"lifetime_budget": to_minor(50 * 31 + 1, "USD")})
        self.assertEqual(len(g.transport.calls), 2)

    def test_error_and_retry(self):
        n = {"i": 0}

        def route(m, p, q):
            n["i"] += 1
            if n["i"] == 1:
                return 400, {"error": {"message": "limit", "code": 17}}
            return 400, {"error": {"message": "Invalid parameter", "code": 100, "error_subcode": 1885183,
                                   "error_user_msg": "Popraw link", "fbtrace_id": "abc"}}

        g = Graph(transport=FakeTransport(route), token="", sleep=lambda s: None)
        with self.assertRaises(MetaError) as cm:
            g.get("act_1")
        self.assertIn("Popraw link", str(cm.exception))
        self.assertEqual(n["i"], 2)

    def test_zero_decimal(self):
        self.assertEqual(to_minor(12.5, "USD"), 1250)
        self.assertEqual(to_minor(1000, "JPY"), 1000)


class PlanTests(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.mkdtemp()
        self.img = os.path.join(self.tmp, "baner.png")
        with open(self.img, "wb") as f:
            f.write(b"\x89PNG fake")

    def plan(self, **over):
        p = {
            "kampania": {"nazwa": "Test", "cel": "SPRZEDAZ"},
            "zestawy": [{
                "nazwa": "US", "budzet_dzienny": 30, "kraje": ["US"],
                "reklamy": [{"nazwa": "R1", "obraz": "baner.png", "tekst_glowny": "Tekst", "naglowek": "Nagłówek",
                             "przycisk": "APPLY_NOW", "link": "https://example.com/?lejek_form=x"}],
            }],
        }
        p.update(over)
        return p

    def test_valid_plan(self):
        norm, warnings = planmod.validate(self.plan(), cfg(), base_dir=self.tmp, max_budget=100)
        a = norm["adsets"][0]
        self.assertEqual(norm["campaign"]["objective"], "OUTCOME_SALES")
        self.assertEqual(a["optimization_goal"], "OFFSITE_CONVERSIONS")
        self.assertEqual(a["promoted_object"], {"pixel_id": "PIX", "custom_event_type": "PURCHASE"})
        self.assertEqual(a["targeting"]["geo_locations"], {"countries": ["US"]})
        self.assertEqual(a["ads"][0]["image"], self.img)
        self.assertIn("utm_campaign={{campaign.name}}", a["ads"][0]["url_tags"])
        self.assertIn("WSTRZYMAN", planmod.describe(norm, "USD"))

    def test_errors(self):
        p = self.plan()
        r = p["zestawy"][0]["reklamy"][0]
        r["link"] = "http://example.com"
        r["film"] = "film.mp4"
        p["zestawy"][0]["budzet_dzienny"] = 500
        with self.assertRaises(planmod.PlanError) as cm:
            planmod.validate(p, cfg(page_id=None), base_dir=self.tmp, max_budget=100)
        msg = str(cm.exception)
        for part in ("https://", "dokładnie jedno", "limit", "META_PAGE_ID"):
            self.assertIn(part, msg)

    def test_funnel_optimization_needs_conversion(self):
        p = self.plan()
        p["zestawy"][0]["optymalizacja"] = "lejek_booking"
        with self.assertRaises(planmod.PlanError):
            planmod.validate(p, cfg(), base_dir=self.tmp)
        norm, _ = planmod.validate(
            p, cfg(), base_dir=self.tmp, funnel_cc={"booking": {"id": "CC9", "custom_event_type": "SCHEDULE"}}
        )
        self.assertEqual(norm["adsets"][0]["promoted_object"]["custom_conversion_id"], "CC9")

    def test_execute_everything_paused(self):
        ids = iter(range(100, 200))

        def route(m, p, q):
            if m == "GET" and p == "act_1":
                return 200, {"id": "act_1", "currency": "USD", "timezone_name": "America/New_York"}
            if p == "act_1/adimages":
                return 200, {"images": {"baner.png": {"hash": "HASH1"}}}
            if m == "POST":
                return 200, {"id": str(next(ids))}
            return 200, {"preview_shareable_link": "https://fb.me/podglad"}

        t = FakeTransport(route)
        c = cfg()
        acc = Account(Graph(transport=t, token="", max_budget=100), c)
        acc.info()
        norm, _ = planmod.validate(self.plan(), c, base_dir=self.tmp)
        res = planmod.execute(norm, acc, log=lambda *a: None)
        self.assertEqual(res["errors"], [])
        posts = [(p, q) for m, p, q in t.calls if m == "POST"]
        self.assertEqual([p for p, _ in posts],
                         ["act_1/campaigns", "act_1/adsets", "act_1/adimages", "act_1/adcreatives", "act_1/ads"])
        for p, q in posts:
            if "status" in q:
                self.assertEqual(q["status"], "PAUSED")
        camp = posts[0][1]
        self.assertEqual(camp["is_adset_budget_sharing_enabled"], "false")
        self.assertEqual(camp["special_ad_categories"], "[]")
        self.assertEqual(posts[1][1]["daily_budget"], "3000")
        creative = posts[3][1]
        story = json.loads(creative["object_story_spec"])
        self.assertEqual(story["page_id"], "PAGE")
        self.assertEqual(story["link_data"]["image_hash"], "HASH1")
        self.assertEqual(story["link_data"]["call_to_action"]["type"], "APPLY_NOW")
        self.assertIn("utm_source=facebook", creative["url_tags"])
        self.assertEqual(res["adsets"][0]["ads"][0]["preview"], "https://fb.me/podglad")

    def test_video_uses_file_url_and_thumbnail(self):
        def route(m, p, q):
            if p == "act_1/advideos":
                return 200, {"id": "VID"}
            if p == "VID":
                return 200, {"status": {"video_status": "ready"}, "picture": "https://p"}
            if p == "VID/thumbnails":
                return 200, {"data": [{"uri": "https://t1"}, {"uri": "https://t2", "is_preferred": True}]}
            return 200, {"id": "X"}

        t = FakeTransport(route)
        acc = Account(Graph(transport=t, token=""), cfg(), sleep=lambda s: None)
        acc._info = {"currency": "USD"}
        vid = acc.upload_video("https://cdn.example.com/film.mp4")
        self.assertEqual(vid, "VID")
        self.assertEqual(t.calls[0][2]["file_url"], "https://cdn.example.com/film.mp4")
        self.assertEqual(acc.wait_for_video(vid), "https://t2")

    def test_existing_library_video_into_existing_adset(self):
        plan = {
            "kampania": {"id": "C1"},
            "zestawy": [{"id": "S1", "reklamy": [{
                "nazwa": "Nowa", "film": "meta:12345", "tekst_glowny": "Hook", "naglowek": "H",
                "przycisk": "APPLY_NOW", "link": "https://example.com/lp/",
                "dodatkowe_kreacji": {"degrees_of_freedom_spec": {"creative_features_spec": {}}},
            }]}],
        }
        bad = {"kampania": {"id": "C1"}, "zestawy": [{"id": "S1", "reklamy": [{
            "nazwa": "Zła", "film": "meta:abc", "tekst_glowny": "x", "link": "https://example.com/"}]}]}
        with self.assertRaises(planmod.PlanError):
            planmod.validate(bad, cfg(), base_dir="/nonexistent")

        def route(m, p, q):
            if p == "12345":
                return 200, {"status": {"video_status": "ready"}}
            if p == "12345/thumbnails":
                return 200, {"data": [{"uri": "https://thumb", "is_preferred": True}]}
            if m == "POST":
                return 200, {"id": "NEW"}
            return 200, {}

        t = FakeTransport(route)
        acc = Account(Graph(transport=t, token=""), cfg(), sleep=lambda s: None)
        norm, _ = planmod.validate(plan, cfg(), base_dir="/nonexistent")
        res = planmod.execute(norm, acc, log=lambda *a: None)
        self.assertEqual(res["errors"], [])
        posts = [(p, q) for m, p, q in t.calls if m == "POST"]
        self.assertEqual([p for p, _ in posts], ["act_1/adcreatives", "act_1/ads"])
        story = json.loads(posts[0][1]["object_story_spec"])
        self.assertEqual(story["video_data"]["video_id"], "12345")
        self.assertEqual(story["video_data"]["call_to_action"]["type"], "APPLY_NOW")
        self.assertIn("degrees_of_freedom_spec", posts[0][1])
        self.assertEqual(posts[1][1]["adset_id"], "S1")
        self.assertEqual(posts[1][1]["status"], "PAUSED")

    def test_text_headline_description_options(self):
        ad = {"nazwa": "Opcje", "film": "meta:12345", "tekst_glowny": "T1", "naglowek": "H1", "opis": "D1",
              "warianty_tekstu": ["T2", "T3"], "warianty_naglowka": ["H2"], "warianty_opisu": ["D2"],
              "przycisk": "APPLY_NOW", "link": "https://example.com/lp/"}
        too_many = dict(ad, warianty_naglowka=["a", "b", "c", "d", "e"])
        with self.assertRaises(planmod.PlanError):
            planmod.validate({"kampania": {"id": "C1"}, "zestawy": [{"id": "S1", "reklamy": [too_many]}]},
                             cfg(), base_dir="/nonexistent")

        def route(m, p, q):
            if p == "12345":
                return 200, {"status": {"video_status": "ready"}}
            if p == "12345/thumbnails":
                return 200, {"data": [{"uri": "https://thumb", "is_preferred": True}]}
            return 200, {"id": "NEW"} if m == "POST" else {}

        t = FakeTransport(route)
        acc = Account(Graph(transport=t, token=""), cfg(), sleep=lambda s: None)
        norm, _ = planmod.validate({"kampania": {"id": "C1"}, "zestawy": [{"id": "S1", "reklamy": [ad]}]},
                                   cfg(), base_dir="/nonexistent")
        planmod.execute(norm, acc, log=lambda *a: None)
        creative = next(q for m, p, q in t.calls if p == "act_1/adcreatives")
        feed = json.loads(creative["asset_feed_spec"])
        self.assertEqual(feed["optimization_type"], "DEGREES_OF_FREEDOM")
        self.assertEqual([b["text"] for b in feed["bodies"]], ["T1", "T2", "T3"])
        self.assertEqual([b["text"] for b in feed["titles"]], ["H1", "H2"])
        self.assertEqual([b["text"] for b in feed["descriptions"]], ["D1", "D2"])

        acc.replace_creative("AD1", "CR2")
        m, p, q = t.calls[-1]
        self.assertEqual((m, p), ("POST", "AD1"))
        self.assertNotIn("status", q)

    def test_large_file_uploads_in_chunks(self):
        import meta_ads.meta as metamod
        path = os.path.join(tempfile.mkdtemp(), "duzy.mp4")
        with open(path, "wb") as f:
            f.write(b"x" * 25)
        offsets = iter([(10, 20), (20, 25), (25, 25)])

        def route(m, p, q):
            if q.get("upload_phase") == "start":
                return 200, {"upload_session_id": "S", "video_id": "V", "start_offset": "0", "end_offset": "10"}
            if m == "POST" and p == "act_1/advideos" and q.get("upload_phase") == "finish":
                return 200, {"success": True}
            if m == "POST" and p == "act_1/advideos":
                a, b = next(offsets)
                return 200, {"start_offset": str(a), "end_offset": str(b)}
            return 200, {}

        t = FakeTransport(route)
        old = metamod.RESUMABLE_FROM
        metamod.RESUMABLE_FROM = 5
        try:
            acc = Account(Graph(transport=t, token=""), cfg(), sleep=lambda s: None)
            self.assertEqual(acc.upload_video(path), "V")
        finally:
            metamod.RESUMABLE_FROM = old
        phases = [q.get("upload_phase") for m, p, q in t.calls if m == "POST"]
        self.assertEqual(phases[0], "start")
        self.assertEqual(phases[-1], "finish")
        self.assertEqual(len(phases), 5)  # start, 3 części, finish

    def test_drive_link(self):
        self.assertEqual(
            direct_download_url("https://drive.google.com/file/d/ABC123/view?usp=sharing"),
            "https://drive.usercontent.google.com/download?id=ABC123&export=download&confirm=t",
        )
        self.assertIn("dl=1", direct_download_url("https://www.dropbox.com/s/x/a.mp4?dl=0"))


class FunnelConversionTests(unittest.TestCase):
    def test_creates_missing_with_content_name_rule(self):
        def route(m, p, q):
            if m == "GET" and p == "act_1/customconversions":
                return 200, {"data": [{"id": "CCS", "name": "x", "rule": '{"content_name":{"i_contains":"lejek_start"}}'}]}
            return 200, {"id": "NEW"}

        t = FakeTransport(route)
        acc = Account(Graph(transport=t, token=""), cfg())
        existing, created = acc.create_funnel_conversions("Purchase")
        self.assertEqual(set(existing), {"start"})
        self.assertEqual(set(created), {"qualified", "booking"})
        posts = [q for m, p, q in t.calls if m == "POST"]
        rule = json.loads(posts[1]["rule"])
        self.assertEqual(rule, {"and": [{"event": {"eq": "Purchase"}}, {"content_name": {"i_contains": "lejek_booking"}}]})
        self.assertEqual(posts[1]["event_source_id"], "PIX")
        self.assertEqual(posts[1]["custom_event_type"], "PURCHASE")
        t.calls.clear()
        acc.create_funnel_conversions("LejekKrok")
        posts = [q for m, p, q in t.calls if m == "POST"]
        self.assertEqual(posts[1]["custom_event_type"], "SCHEDULE")


def lejek_opener(leads, values=None):
    values = values or {"start": 1, "qualified": 20, "booking": 100}

    def opener(route, params):
        if route == "forms":
            return {"forms": [{"id": 7, "status": "publish", "title": "Ankieta", "link": "https://x"}]}
        if route == "forms/7":
            return {"definition": {"events": {"name": "Purchase", "currency": "USD", **values}, "booking": True}}
        if route == "leads":
            return {"leads": [l for l in leads if (l["status"] == "started") == (params.get("status") == "started")]}
        if route == "calendar":
            return {"booked": [{}], "open_slots": 5, "asap_3d": 1, "settings": {"timezone": "America/New_York"}}
        raise AssertionError(route)

    return opener


NOW = datetime(2026, 12, 5, 20, 0, tzinfo=timezone.utc)  # 15:00 w Nowym Jorku


def lead(created, status="complete", source="facebook", campaign="kampania a", **kw):
    d = {"status": status, "created": created, "source": source, "campaign": campaign, "qualified": False,
         "booking": None, "asap": None, "make": "ok", "form": "Ankieta",
         "first_name": "Jan", "email": "jan@example.com", "phone": "+1555"}
    d.update(kw)
    return d


class LejekTests(unittest.TestCase):
    def test_strip_pii(self):
        s = strip_pii(lead("2026-12-05T15:00:00+00:00", booking={"label": "x"}))
        self.assertNotIn("email", s)
        self.assertNotIn("first_name", s)
        self.assertNotIn("phone", s)
        self.assertTrue(s["booking"])

    def test_count_windows(self):
        leads = [
            strip_pii(lead("2026-12-05T15:00:00+00:00", qualified=True, booking={"x": 1})),  # dziś (NY 10:00)
            strip_pii(lead("2026-12-05T03:00:00+00:00")),  # wczoraj w NY (22:00)
            strip_pii(lead("2026-12-05T16:00:00+00:00", source="google", campaign="")),
            strip_pii(lead("2026-12-05T17:00:00+00:00", status="started", make="failed")),
        ]
        a = datetime(2026, 12, 5, 5, 0, tzinfo=timezone.utc)  # północ NY
        f = count_funnel(leads, a, NOW)
        self.assertEqual(f["total"]["started"], 3)
        self.assertEqual(f["total"]["submitted"], 2)
        self.assertEqual(f["meta"]["submitted"], 1)
        self.assertEqual(f["meta"]["booked"], 1)
        self.assertEqual(f["by_campaign"]["kampania a"]["qualified"], 1)
        self.assertEqual(f["make_failed"], 1)


class ReportTests(unittest.TestCase):
    def meta_route(self, ads_status="ACTIVE"):
        insights_row = {
            "campaign_id": "C1", "campaign_name": "Kampania A", "adset_id": "S1", "adset_name": "US",
            "ad_id": "A1", "ad_name": "Wideo 1", "spend": "120.50", "impressions": "10000", "reach": "4000",
            "frequency": "2.5", "inline_link_clicks": "150", "cpm": "12.05",
            "actions": [
                {"action_type": "offsite_conversion.fb_pixel_purchase", "value": "10"},
                {"action_type": "purchase", "value": "10"},
                {"action_type": "offsite_conversion.custom.CC1", "value": "5"},
                {"action_type": "offsite_conversion.custom.CC2", "value": "3"},
                {"action_type": "offsite_conversion.custom.CC3", "value": "1"},
                {"action_type": "landing_page_view", "value": "120"},
            ],
            "action_values": [
                {"action_type": "offsite_conversion.fb_pixel_purchase", "value": "212"},  # 5*1 + 3*20 + 100 + 47
                {"action_type": "purchase", "value": "212"},
            ],
        }

        def route(m, p, q):
            if p == "act_1":
                return 200, {"id": "act_1", "name": "Konto", "currency": "USD", "timezone_name": "America/New_York",
                             "account_status": 1, "amount_spent": "100000", "spend_cap": "0"}
            if p == "act_1/customconversions":
                return 200, {"data": [
                    {"id": "CC1", "name": "s", "rule": '{"content_name":{"i_contains":"lejek_start"}}'},
                    {"id": "CC2", "name": "q", "rule": '{"content_name":{"i_contains":"lejek_qualified"}}'},
                    {"id": "CC3", "name": "b", "rule": '{"content_name":{"i_contains":"lejek_booking"}}'},
                ]}
            if p == "act_1/insights":
                return 200, {"data": [insights_row] if q["date_preset"] == "last_7d" else []}
            if p == "act_1/ads":
                return 200, {"data": [
                    {"id": "A1", "name": "Wideo 1", "effective_status": ads_status},
                    {"id": "A2", "name": "Baner X", "effective_status": "DISAPPROVED",
                     "issues_info": [{"error_message": "Niedozwolona treść"}]},
                ]}
            if p == "PIX":
                return 200, {"name": "Piksel", "last_fired_time": "2026-12-05T19:00:00+0000"}
            raise AssertionError(p)

        return route

    def build(self, leads, values=None):
        c = cfg()
        acc = Account(Graph(transport=FakeTransport(self.meta_route()), token=""), c)
        lj = Lejek("https://x", opener=lejek_opener(leads, values))
        return collect(acc, lj, c, now=NOW), c

    def test_purchase_decomposition(self):
        leads = [lead("2026-12-01T15:00:00+00:00", campaign="kampania a", qualified=True, booking={"x": 1}),
                 lead("2026-12-02T15:00:00+00:00", campaign="kampania a")]
        data, c = self.build(leads)
        s = summarize(data, c)
        m = s["periods"]["last_7d"]
        self.assertEqual(m["events"], 10)  # nie zsumowane podwójnie (purchase + fb_pixel_purchase)
        self.assertEqual(m["step_booking"], 1)
        self.assertEqual(m["real_purchases"], 1)
        self.assertAlmostEqual(m["real_revenue"], 47)
        camp = s["campaigns"][0]
        self.assertEqual(camp["lejek"]["submitted"], 2)
        self.assertEqual(camp["lejek"]["booked"], 1)
        self.assertAlmostEqual(camp["cpb"], 120.5)

    def test_render_and_alerts(self):
        leads = [lead("2026-12-01T15:00:00+00:00", make="failed")]
        data, c = self.build(leads)
        text, extra = render(data, c)
        self.assertIn("Baner X", " ".join(extra["red"]))
        self.assertTrue(any("Make" in r for r in extra["red"]))
        self.assertIn("## W skrócie", text)
        self.assertIn("prawdziwe zakupy", text)
        self.assertNotIn("jan@example.com", text)
        self.assertNotIn("jan@example.com", json.dumps(data, default=str))

    def test_zero_values_warning(self):
        data, c = self.build([], values={"start": 0, "qualified": 0, "booking": 0})
        s = summarize(data, c)
        red, yellow = alerts(data, s, c)
        self.assertTrue(any("NIE wysyła" in y for y in yellow))


if __name__ == "__main__":
    unittest.main()
