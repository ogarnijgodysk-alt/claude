"""Make the concept pages self-contained: embed photos and fonts as data URIs."""
import re, sys, base64, subprocess, io, pathlib
from PIL import Image
UA = "Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120 Safari/537.36"
cache = {}
def get(url):
    if url not in cache:
        cache[url] = subprocess.run(["curl", "-sL", "-m", "40", "-A", UA, url], capture_output=True, check=True).stdout
    return cache[url]
def img_uri(url):
    im = Image.open(io.BytesIO(get(url))).convert("RGB")
    buf = io.BytesIO(); im.save(buf, "JPEG", quality=72, optimize=True, progressive=True)
    return "data:image/jpeg;base64," + base64.b64encode(buf.getvalue()).decode()
def fonts_css(href):
    css = get(href.replace("&amp;", "&")).decode()
    out = []
    for m in re.finditer(r"/\* ([a-z-]+) \*/\s*(@font-face\s*{[^}]+})", css):
        if m.group(1) != "latin": continue
        block = m.group(2)
        u = re.search(r"url\((https://[^)]+)\)", block).group(1)
        block = block.replace(u, "data:font/woff2;base64," + base64.b64encode(get(u)).decode())
        out.append(block)
    return "<style>" + "\n".join(out) + "</style>"
for f in sys.argv[1:]:
    p = pathlib.Path(f); s = p.read_text(encoding="utf-8")
    s = re.sub(r'<link rel="preconnect"[^>]*>\n?', "", s)
    s = re.sub(r'<link href="(https://fonts\.googleapis\.com/[^"]+)" rel="stylesheet">', lambda m: fonts_css(m.group(1)), s)
    # gift photos built in JS: IMG(g.img,w,h)
    m = re.search(r"IMG\(g\.img,(\d+),(\d+)\)", s)
    if m:
        w, h = m.group(1), m.group(2)
        ids = re.findall(r"img:'([0-9a-f-]+)'", s)
        data = ",".join("'%s':'%s'" % (i, img_uri("https://images.unsplash.com/photo-%s?w=%s&h=%s&fit=crop&q=75&auto=format" % (i, w, h))) for i in ids)
        s = re.sub(r"const IMG=.*?;\n", lambda _: "const PHOTO={%s};\nconst IMG=id=>PHOTO[id];\n" % data, s, count=1)
    s = re.sub(r"https://images\.unsplash\.com/photo-[^'\")\s]+", lambda m: img_uri(m.group(0).replace("&amp;", "&")), s)
    assert "unsplash.com" not in s and "googleapis" not in s, f
    p.write_text(s, encoding="utf-8"); print(f, round(len(s) / 1e6, 2), "MB")
