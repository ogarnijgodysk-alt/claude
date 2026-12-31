import json, re, subprocess, sys
from PIL import Image, ImageOps, ImageDraw, ImageFont, ImageFilter

D = '/tmp/claude-0/s/348987234332/scratchpad/dor/'
cfg = json.load(open(sys.argv[1]))
SRC, OUT = cfg['src'], cfg['out']
W, H, FPS = 1080, 1920, 30
ACC = (0x67, 0xC8, 0xD1)
DARK = (24, 32, 44)
FB = '/usr/share/fonts/opentype/inter/Inter-Bold.otf'
FS = '/usr/share/fonts/opentype/inter/Inter-SemiBold.otf'
dur = cfg['speech_end']
END = cfg.get('end_card', 2.5)
total = dur + END
zoomD = cfg.get('dorota_crop', [180, 410, 720, 1280])  # x,y,w,h in avatar frame -> full
splitD = cfg.get('dorota_split', [180, 520, 720, 640])  # x,y,w,h -> 1080x960

def load(name, tw, th, extra=1.12):
    im = ImageOps.exif_transpose(Image.open(D + 'broll/' + name)).convert('RGB')
    if name in cfg.get('precrop', {}):
        a, b, c, d = cfg['precrop'][name]
        w, h = im.size
        im = im.crop((int(a * w), int(b * h), int(c * w), int(d * h)))
    s = max(tw / im.width, th / im.height) * extra
    return im.resize((int(im.width * s) + 1, int(im.height * s) + 1), Image.LANCZOS)

cache = {}
def broll(name, tw, th, p, mode):
    key = (name, tw, th)
    if key not in cache:
        cache[key] = load(name, tw, th)
    im = cache[key]
    z = 1.0 + 0.06 * p if mode != 'out' else 1.06 - 0.06 * p
    cw, ch = tw * 1.0 / z * 1.0, th * 1.0 / z
    # crop window size in source px (source is 1.12x cover)
    cw, ch = tw / z, th / z
    mx, my = im.width - cw, im.height - ch
    if mode == 'pan':
        x = mx * (0.15 + 0.7 * p); y = my * 0.5
    elif mode == 'panr':
        x = mx * (0.85 - 0.7 * p); y = my * 0.5
    elif mode == 'tilt':
        x = mx * 0.5; y = my * (0.2 + 0.6 * p)
    else:
        x = mx * 0.5; y = my * 0.5
    return im.resize((tw, th), Image.BILINEAR, box=(x, y, x + cw, y + ch))

def shadow_text(dr, xy, text, font, fill, anchor='mm'):
    x, y = xy
    for dx, dy in ((0, 4), (2, 2), (-2, 2), (0, -1)):
        dr.text((x + dx, y + dy), text, font=font, fill=(0, 0, 0, 170), anchor=anchor)
    dr.text((x, y), text, font=font, fill=fill, anchor=anchor)

def card_img(text):
    f = ImageFont.truetype(FB, 54)
    words = text.split()
    lines, cur = [], ''
    tmp = ImageDraw.Draw(Image.new('RGB', (10, 10)))
    for w in words:
        t = (cur + ' ' + w).strip()
        if tmp.textlength(t, font=f) > 860 and cur:
            lines.append(cur); cur = w
        else:
            cur = t
    lines.append(cur)
    lh = 70
    bw = int(max(tmp.textlength(l, font=f) for l in lines)) + 90
    bh = lh * len(lines) + 56
    im = Image.new('RGBA', (bw, bh), (0, 0, 0, 0))
    d = ImageDraw.Draw(im)
    d.rounded_rectangle((0, 0, bw - 1, bh - 1), 26, fill=DARK + (235,))
    d.rectangle((0, 22, 10, bh - 22), fill=ACC + (255,))
    y = 28 + lh // 2
    for l in lines:
        x = bw / 2 - tmp.textlength(l, font=f) / 2
        for w in l.split():
            col = ACC if re.search(r'\d', w) else (255, 255, 255)
            d.text((x, y), w, font=f, fill=col + (255,), anchor='lm')
            x += tmp.textlength(w + ' ', font=f)
        y += lh
    return im

cards = {s['card']: card_img(s['card']) for s in cfg['scenes'] if s.get('card')}

def parse_srt(p):
    cues = []
    for blk in re.split(r'\n\s*\n', open(p, encoding='utf-8').read().strip()):
        ls = blk.strip().split('\n')
        if len(ls) < 3: continue
        m = re.findall(r'(\d+):(\d+):(\d+),(\d+)', ls[1])
        t = [int(a) * 3600 + int(b) * 60 + int(c) + int(d) / 1000 for a, b, c, d in m]
        cues.append((t[0], t[1], ' '.join(ls[2:]).strip()))
    return cues
cues = parse_srt(cfg['srt'])
capfont = ImageFont.truetype(FB, 62)

def caption(fr, t, split):
    for a, b, txt in cues:
        if a <= t < b + 0.04:
            break
    else:
        return
    txt = re.sub(r'\[[a-z]+\]\s*', '', txt)
    for k, v in cfg.get('caption_fix', {}).items():
        txt = txt.replace(k, v)
    d = ImageDraw.Draw(fr, 'RGBA')
    words = txt.split()
    wl = [d.textlength(w + ' ', font=capfont) for w in words]
    tw = sum(wl) - d.textlength(' ', font=capfont)
    cy = 960 if split else 1400
    d.rounded_rectangle((W / 2 - tw / 2 - 34, cy - 52, W / 2 + tw / 2 + 34, cy + 52), 22, fill=(16, 22, 32, 165 if not split else 225))
    x = W / 2 - tw / 2
    for w, l in zip(words, wl):
        col = ACC if re.search(r'\d', w) else (255, 255, 255)
        d.text((x, cy), w, font=capfont, fill=col + (255,), anchor='lm')
        x += l

def ease(v):
    v = max(0.0, min(1.0, v)); return v * v * (3 - 2 * v)

def mapframe(p, sc):
    lang = sc['lang']
    if ('map', lang) not in cache:
        cache[('map', lang)] = (Image.open(D + f'map_{lang}.png').convert('RGB'), json.load(open(D + f'map_{lang}.json')))
    base, pts = cache[('map', lang)]
    im = base.copy(); d = ImageDraw.Draw(im, 'RGBA')
    (ax, ay), (bx, by) = pts['a'], pts['b']
    g = ease((p - 0.12) / 0.38)
    if g > 0:
        ex, ey = ax + (bx - ax) * g, ay + (by - ay) * g
        d.line((ax, ay, ex, ey), fill=(255, 196, 64, 255), width=9)
        d.ellipse((ex - 11, ey - 11, ex + 11, ey + 11), fill=(255, 196, 64, 255))
    a2 = ease((p - 0.45) / 0.15)
    if a2 > 0:
        f = ImageFont.truetype(FB, 46)
        txt = sc['dist']
        tw = d.textlength(txt, font=f)
        cx, cy = (ax + bx) / 2 - 40 - tw - 44, (ay + by) / 2 + 6
        d.rounded_rectangle((cx, cy - 38, cx + tw + 44, cy + 38), 16, fill=(255, 196, 64, int(255 * a2)))
        d.text((cx + 22, cy), txt, font=f, fill=(24, 32, 44, int(255 * a2)), anchor='lm')
    z = 1.0 + 0.45 * ease(p / 0.9)
    fx, fy = (ax + bx) / 2, (ay + by) / 2 - 40
    cw, ch = W / z, H / z
    x = min(max(fx - cw / 2, 0), W - cw); y = min(max(fy - ch * 0.52, 0), H - ch)
    return im.resize((W, H), Image.BILINEAR, box=(x, y, x + cw, y + ch))

def endcard(p):
    key = 'end'
    if key not in cache:
        im = load(cfg['end_bg'], W, H, 1.0).crop((0, 0, W, H)) if False else None
        im = load(cfg['end_bg'], W, H, 1.0)
        im = im.crop(((im.width - W) // 2, (im.height - H) // 2, (im.width - W) // 2 + W, (im.height - H) // 2 + H))
        im = im.filter(ImageFilter.GaussianBlur(16))
        im = Image.blend(im, Image.new('RGB', (W, H), DARK), 0.62)
        d = ImageDraw.Draw(im)
        y = 800
        for txt, fnt, col in cfg['end_lines']:
            f = ImageFont.truetype(FB if fnt[0] == 'b' else FS, int(fnt[1:]))
            d.text((W / 2, y), txt, font=f, fill=ACC if col == 'acc' else (255, 255, 255), anchor='mm')
            y += int(fnt[1:]) + 42
        d.rectangle((W / 2 - 60, 730, W / 2 + 60, 736), fill=ACC)
        cache[key] = im
    return cache[key]

dec = subprocess.Popen(['ffmpeg', '-loglevel', 'error', '-i', SRC, '-vf', f'fps={FPS},scale={W}:{H}', '-f', 'rawvideo', '-pix_fmt', 'rgb24', '-'], stdout=subprocess.PIPE)
enc = subprocess.Popen(['ffmpeg', '-loglevel', 'error', '-y', '-f', 'rawvideo', '-pix_fmt', 'rgb24', '-s', f'{W}x{H}', '-r', str(FPS), '-i', '-',
                        '-i', SRC, '-filter_complex', f'[1:a]apad=pad_dur={END},loudnorm=I=-14:TP=-1.5:LRA=11[a]', '-map', '0:v', '-map', '[a]',
                        '-c:v', 'libx264', '-preset', 'medium', '-b:v', '12M', '-maxrate', '15M', '-bufsize', '24M', '-pix_fmt', 'yuv420p',
                        '-c:a', 'aac', '-b:a', '192k', '-t', f'{total:.3f}', '-movflags', '+faststart', OUT], stdin=subprocess.PIPE)
n = int(total * FPS)
last = None
stills = cfg.get('stills', [])
for i in range(n):
    t = i / FPS
    raw = dec.stdout.read(W * H * 3)
    if len(raw) == W * H * 3:
        last = Image.frombytes('RGB', (W, H), raw)
    av = last
    if t >= dur:
        fr = endcard((t - dur) / END).copy()
        a = min(1.0, (t - dur) / 0.35)
        if a < 1 and prev is not None:
            fr = Image.blend(prev, fr, a)
    else:
        sc = [s for s in cfg['scenes'] if s['t0'] <= t < s['t1']][0]
        p = (t - sc['t0']) / (sc['t1'] - sc['t0'])
        lay = sc['layout']
        img = sc.get('img')
        if lay == 'mix':  # dorota first d_sec then broll
            lay = 'dorota' if t - sc['t0'] < sc.get('d_sec', 2.0) else 'full'
        if lay == 'cut2' :
            img = sc['img'] if p < 0.5 else sc['img2']
            lay = 'full'
        x, y, w, h = zoomD
        if lay == 'dorota':
            fr = av.resize((W, H), Image.BILINEAR, box=(x, y, x + w, y + h))
        elif lay == 'split':
            fr = Image.new('RGB', (W, H))
            fr.paste(broll(img, W, 960, p, sc.get('move', 'zoom')), (0, 0))
            x, y, w, h = splitD
            fr.paste(av.resize((W, 960), Image.BILINEAR, box=(x, y, x + w, y + h)), (0, 960))
        elif lay == 'map':
            fr = mapframe(p, sc)
        elif lay == 'clip':
            if ('clip', sc['clip']) not in cache:
                raw = subprocess.run(['ffmpeg', '-loglevel', 'error', '-i', sc['clip'], '-vf', f'fps={FPS},scale={W}:{H}', '-f', 'rawvideo', '-pix_fmt', 'rgb24', '-'], stdout=subprocess.PIPE).stdout
                cache[('clip', sc['clip'])] = [Image.frombytes('RGB', (W, H), raw[k:k + W * H * 3]) for k in range(0, len(raw), W * H * 3)]
            fl = cache[('clip', sc['clip'])]
            fr = fl[min(len(fl) - 1, int((t - sc['t0']) * FPS))].copy()
        else:
            fr = broll(img, W, H, p, sc.get('move', 'zoom'))
        if sc.get('card') and lay != 'dorota':
            c = cards[sc['card']]
            tc = sc['t0'] + (sc.get('d_sec', 2.0) if sc['layout'] == 'mix' else 0)
            a = min(1.0, (t - tc) / 0.25)
            cc = c.copy(); cc.putalpha(cc.getchannel('A').point(lambda v: int(v * a)))
            fr.paste(cc, ((W - c.width) // 2, 250 - int(20 * (1 - a))), cc)
        caption(fr, t, lay == 'split')
        prev = fr
    if stills and abs(t - stills[0]) < 0.5 / FPS:
        fr.resize((360, 640)).save(D + f'still_{stills.pop(0):05.1f}.jpg')
    enc.stdin.write(fr.tobytes())
enc.stdin.close(); enc.wait(); dec.kill()
print('done', OUT, total)
