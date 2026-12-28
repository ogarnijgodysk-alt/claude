"""Swap the drawn butterfly for the painted-wings artwork: cut the cream
ground away, split it into two halves that beat, and keep the glint."""
import re, sys, io, base64, pathlib
import numpy as np
from PIL import Image, ImageFilter
art, page = sys.argv[1], sys.argv[2]
im = Image.open(art).convert("RGB").resize((900, 1200), Image.LANCZOS)
a = np.asarray(im).astype(float)
bg = np.asarray(im.filter(ImageFilter.GaussianBlur(90))).astype(float)
edge = np.median(np.concatenate([a[:40].reshape(-1, 3), a[-40:].reshape(-1, 3)]), axis=0)
dist = np.abs(a - edge).max(axis=2)
key = np.clip((dist - 10) / 46, 0, 1)
yy, xx = np.mgrid[0:1200, 0:900]
r = np.sqrt(((xx - 450) / 470) ** 2 + ((yy - 560) / 640) ** 2)
fade = np.clip((1 - r) / .22, 0, 1)
alpha = np.clip(.2 + key * 1.0, 0, 1) * fade
alpha = np.asarray(Image.fromarray((alpha * 255).astype("uint8")).filter(ImageFilter.GaussianBlur(1.2)))
out = Image.fromarray(np.dstack([a.astype("uint8"), alpha]), "RGBA")
buf = io.BytesIO(); out.save(buf, "WEBP", quality=82, method=6)
pathlib.Path("assets/painted-wings.webp").write_bytes(buf.getvalue())
uri = "data:image/webp;base64," + base64.b64encode(buf.getvalue()).decode()
print("art", len(buf.getvalue()) // 1024, "KB")

def svg(k):
    return f'''<svg class="pw" viewBox="0 0 900 1200" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink">
    <defs>
      <image id="pwArt{k}" href="{uri}" width="900" height="1200"/>
      <linearGradient id="pwLg{k}" gradientUnits="userSpaceOnUse" x1="372" x2="442"><stop offset="0" stop-color="#fff"/><stop offset="1" stop-color="#000"/></linearGradient>
      <linearGradient id="pwRg{k}" gradientUnits="userSpaceOnUse" x1="458" x2="528"><stop offset="0" stop-color="#000"/><stop offset="1" stop-color="#fff"/></linearGradient>
      <linearGradient id="pwBg{k}" gradientUnits="userSpaceOnUse" x1="372" x2="528"><stop offset="0" stop-color="#000"/><stop offset=".449" stop-color="#fff"/><stop offset=".551" stop-color="#fff"/><stop offset="1" stop-color="#000"/></linearGradient>
      <mask id="pwL{k}" maskUnits="userSpaceOnUse" x="-200" y="-200" width="1300" height="1600"><rect x="-200" y="-200" width="1300" height="1600" fill="url(#pwLg{k})"/></mask>
      <mask id="pwR{k}" maskUnits="userSpaceOnUse" x="-200" y="-200" width="1300" height="1600"><rect x="-200" y="-200" width="1300" height="1600" fill="url(#pwRg{k})"/></mask>
      <mask id="pwB{k}" maskUnits="userSpaceOnUse" x="0" y="0" width="900" height="1200"><rect width="900" height="1200" fill="url(#pwBg{k})"/></mask>
      <mask id="pwM{k}"><use href="#pwArt{k}"/></mask>
      <linearGradient id="pwG{k}"><stop offset="0" stop-color="#FFF6D8" stop-opacity="0"/><stop offset=".5" stop-color="#FFF6D8" stop-opacity=".9"/><stop offset="1" stop-color="#FFF6D8" stop-opacity="0"/></linearGradient>
    </defs>
    <g class="pw-l"><g mask="url(#pwL{k})"><use href="#pwArt{k}"/></g></g>
    <g class="pw-r"><g mask="url(#pwR{k})"><use href="#pwArt{k}"/></g></g>
    <g class="pw-b" mask="url(#pwB{k})"><use href="#pwArt{k}"/></g>
    <g mask="url(#pwM{k})"><rect class="mo-glint" x="-520" y="-40" width="300" height="1300" fill="url(#pwG{k})" transform="skewX(-18)"/></g>
  </svg>'''
CSS = '''
/* painted wings artwork in place of the drawn butterfly */
.wings svg.pw{width:min(600px,58vw);right:3%;top:1.5%;transform-origin:50% 62%;filter:saturate(1.12)}
.wings.left svg.pw{left:-5%;right:auto;top:auto;bottom:-3%;width:min(470px,56vw)}
.mo-on .wings svg.pw{animation:pwFloat 9s ease-in-out infinite}
@keyframes pwFloat{0%,100%{rotate:-.8deg;scale:1}50%{rotate:.8deg;scale:1.012}}
.pw-l,.pw-r{transform-box:view-box;transform-origin:450px 700px}
.mo-on .wings .pw-l,.mo-on .wings .pw-r,.mo-on .wings .pw-b{opacity:0}
.mo-on .wings.revealed .pw-b{animation:pwBody 1.8s ease .5s forwards}
@keyframes pwBody{to{opacity:1}}
.mo-on .wings.revealed .pw-l{animation:pwIn 2.4s cubic-bezier(.16,1,.3,1) .2s forwards,pwFlapL 4.4s cubic-bezier(.45,0,.3,1) 2.6s infinite}
.mo-on .wings.revealed .pw-r{animation:pwIn 2.4s cubic-bezier(.16,1,.3,1) .2s forwards,pwFlapR 4.4s cubic-bezier(.45,0,.3,1) 2.6s infinite}
@keyframes pwIn{from{opacity:0;scale:.5 .82}to{opacity:1;scale:1 1}}
@keyframes pwFlapL{0%,100%{scale:1 1;rotate:0deg}38%{scale:.9 1.015;rotate:4.5deg}62%{scale:.92 1.01;rotate:3.6deg}}
@keyframes pwFlapR{0%,100%{scale:1 1;rotate:0deg}38%{scale:.9 1.015;rotate:-4.5deg}62%{scale:.92 1.01;rotate:-3.6deg}}
@media (max-width:760px){.wings svg.pw{width:104vw;right:-18%}.wings{opacity:.38}}
@media (prefers-reduced-motion:reduce){.wings .pw-l,.wings .pw-r,.wings .pw-b{opacity:1!important;animation:none!important}}
'''
s = pathlib.Path(page).read_text(encoding="utf-8")
k = [0]
def sw(m):
    k[0] += 1
    return m.group(1) + svg(k[0])
s, n = re.subn(r'(<div class="wings[^"]*" aria-hidden="true">\s*)<svg viewBox="0 0 900 640".*?</svg>', sw, s, flags=re.S)
assert n == 2, n
i = s.rindex("</style>", 0, s.index("</head>"))
s = s[:i] + CSS + s[i:]
pathlib.Path(page).write_text(s, encoding="utf-8"); print("swapped", n, round(len(s) / 1e6, 2), "MB")
