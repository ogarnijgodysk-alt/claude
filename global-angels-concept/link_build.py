"""Build the shareable review copy of the Painted Wings concept:
permanent concept labels, draft markers, and embedded placeholder photos
(a hosted page cannot load pictures from another site)."""
import re, sys, io, base64, subprocess, pathlib
from PIL import Image
src, out = sys.argv[1], sys.argv[2]
s = pathlib.Path(src).read_text(encoding="utf-8")
def rep(a, b, n=1):
    global s
    assert s.count(a) == n, (a[:60], s.count(a)); s = s.replace(a, b)
def photo(pid, w, h):
    raw = subprocess.run(["curl", "-sL", "-m", "40", "https://images.unsplash.com/photo-%s?w=%d&h=%d&fit=crop&q=72&auto=format" % (pid, w, h)], capture_output=True, check=True).stdout
    im = Image.open(io.BytesIO(raw)).convert("RGB"); buf = io.BytesIO(); im.save(buf, "JPEG", quality=70, optimize=True, progressive=True)
    return "data:image/jpeg;base64," + base64.b64encode(buf.getvalue()).decode()

s = re.sub(r"<title>.*?</title>", '<title>Global Angels Painted Wings concept</title>\n<meta name="claude:search" content="A design concept for a charity giving website, prepared by a web studio for review. You can add gifts to a basket, switch currency, see Gift Aid worked out per gift, explore an interactive ecosystem diagram and a 3D hillside model, and view a sample donor dashboard. Light editorial style with painted gold and rose wings, serif headlines and scroll animations. A website mockup or prototype, not a live site.">', s, count=1)
rep("<body>", '<body>\n<div class="concept" style="position:relative;z-index:30"><b>Design concept</b> by SoftAIConnect, prepared for The Global Angels Foundation to review. Not the live site. Placeholder photos, draft copy, sample figures. No payment is taken.</div>')
rep('''
  <button type="button" aria-label="Dismiss concept note" onclick="document.getElementById('conceptPill').remove()">&times;</button>''', "")
rep("An editorial letter · That Perfect Dress to Tsavo", "Draft copy for Molly's approval · An editorial letter")
rep('<strong id="rcptModalTitle">Official Donation Receipt</strong>', '<strong id="rcptModalTitle">Sample Donation Receipt (concept, not a real receipt)</strong>')
rep('''    </div>
  </div>
</section>

<section class="eco-sec''', '''    </div>
    <p class="sample" style="color:#7A7266">Quotes, dates and figures in this section are draft content, to be confirmed by Global Angels before use.</p>
  </div>
</section>

<section class="eco-sec''')
s, n = re.subn(r",img:'https://globalangels\.org/[^']*'", "", s); assert n == 7
rep(""" style="background:url('https://globalangels.org/wp-content/uploads/2024/07/Molly.png') center top/cover"><figcaption>Molly Bedingfield""", "><figcaption>Photo slot · Molly Bedingfield")
rep("<figcaption>Super Adobe Eco-Dome<small>", "<figcaption>Placeholder photo · Super Adobe Eco-Dome<small>")
rep("<figcaption>Itinyi Valley at Sunset<small>", "<figcaption>Placeholder photo · Itinyi Valley at Sunset<small>")
rep("Before · Arid runoff", "Before · Arid runoff (placeholder photo)")
rep("After · Shade houses &amp; swales", "After · Shade houses &amp; swales (placeholder photo)")
B = "https://globalangels.org/wp-content/uploads/"
for path, pid, w, h in [
    ("2024/07/First-Dome-Global-Angels-Farm.jpeg", "1516026672322-bc52d61a55d5", 700, 900),
    ("2024/07/Dome-1-GA-2024-1024x768.jpeg", "1547471080-7cc2caa01a7e", 900, 600),
    ("2024/07/Arial-view-of-the-Super-Dome-1024x823.png", "1489392191049-fc10c97e64b6", 900, 600),
    ("2024/07/Marungu-Hills-Itinyi-Valley-1024x771.png", "1509316785289-025f5b846b35", 1000, 640),
    ("2017/12/make-shade-house-1-1-1024x683.jpg", "1605000797499-95a51c5269ae", 1000, 640),
    ("2013/12/IMG_9301-1024x743.jpeg", "1509099836639-18ba1795216d", 900, 600),
    ("2024/07/Sunset-overlooking-Itinyi-Valley-1024x806.png", "1516026672322-bc52d61a55d5", 700, 800)]:
    assert B + path in s, path
    s = s.replace(B + path, photo(pid, w, h))
print("remote left:", sorted(set(re.findall(r"https://globalangels\.org/[^'\"\s)]+", s))))
pathlib.Path(out).parent.mkdir(parents=True, exist_ok=True)
pathlib.Path(out).write_text(s, encoding="utf-8"); print("written", out, round(len(s) / 1e6, 2), "MB")
