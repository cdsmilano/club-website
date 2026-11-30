#!/usr/bin/env python3
"""Ottimizza i media di un locale: immagini → WebP a più larghezze, video → MP4 720p senza audio + poster.

Uso:  python3 core/tools/build_media.py <cartella originali> <locale>   (dalla radice del repository del marchio)
Le immagini finiscono in public/venues/<locale>/media/ del repository da cui si lancia il comando.
Gli originali NON stanno nel repository: sono i file caricati su WordPress (wp-content/uploads).
"""
import subprocess, sys
from pathlib import Path
from PIL import Image

src = Path(sys.argv[1]); venue = sys.argv[2]
out = Path.cwd() / 'public' / 'venues' / venue / 'media'
if not (Path.cwd() / 'public' / 'venues' / venue).is_dir(): sys.exit(f'lancia il comando dalla radice del repository del marchio: non trovo public/venues/{venue}')
out.mkdir(parents=True, exist_ok=True)

def flat(im, bg=(0, 0, 0)):
    if im.mode in ('RGBA', 'LA', 'P'):
        im = im.convert('RGBA'); base = Image.new('RGBA', im.size, bg + (255,)); base.alpha_composite(im); return base.convert('RGB')
    return im.convert('RGB')

def crop_ratio(im, ratio, focus=(0.5, 0.5)):
    w, h = im.size
    if w / h > ratio:
        nw = int(h * ratio); x = int((w - nw) * focus[0]); return im.crop((x, 0, x + nw, h))
    nh = int(w / ratio); y = int((h - nh) * focus[1]); return im.crop((0, y, w, y + nh))

def webp(name, source, widths, ratio=None, focus=(0.5, 0.5), q=78, dim=0):
    im = flat(Image.open(src / source))
    if ratio: im = crop_ratio(im, ratio, focus)
    if dim: im = Image.blend(im, Image.new('RGB', im.size, (0, 0, 0)), dim)   # scurisce: serve quando sopra c'è un titolo bianco
    for w in widths:
        r = im.resize((w, round(im.size[1] * w / im.size[0])), Image.LANCZOS)
        p = out / f'{name}-{w}.webp'; r.save(p, 'WEBP', quality=q, method=6)
        print(f'{p.name:38} {p.stat().st_size // 1024:5} KB')

def logo(name, source, w=640):
    im = Image.open(src / source).convert('RGBA'); im = im.crop(im.getbbox())
    r = im.resize((w, round(im.size[1] * w / im.size[0])), Image.LANCZOS)
    r.save(out / f'{name}.webp', 'WEBP', quality=90, method=6); r.save(out / f'{name}.png', optimize=True)
    print(f'{name}: {r.size}')

def video(name, source, poster_at):
    mp4 = out / f'{name}.mp4'
    subprocess.run(['ffmpeg', '-v', 'error', '-y', '-i', str(src / source), '-an', '-vf', 'scale=-2:720', '-c:v', 'libx264', '-preset', 'slow',
                    '-crf', '30', '-pix_fmt', 'yuv420p', '-movflags', '+faststart', str(mp4)], check=True)
    jpg = out / f'{name}-poster.jpg'
    subprocess.run(['ffmpeg', '-v', 'error', '-y', '-ss', str(poster_at), '-i', str(src / source), '-frames:v', '1', '-q:v', '2', str(jpg)], check=True)
    im = Image.open(jpg); im.save(out / f'{name}-poster.webp', 'WEBP', quality=72, method=6)
    print(f'{mp4.name:38} {mp4.stat().st_size // 1024:5} KB')
    return jpg

if venue == 'milano':
    # Pineta Milano – originali dal sito WordPress (wp-content/uploads/2024/10)
    logo('logo-gold', 'logo_pineta.png')
    # logo bianco: stessa sagoma del logo oro
    g = Image.open(src / 'logo_pineta.png').convert('RGBA'); g = g.crop(g.getbbox())
    w_ = Image.new('RGBA', g.size, (255, 255, 255, 0)); w_.putalpha(g.getchannel('A'))
    w_ = w_.resize((640, round(g.size[1] * 640 / g.size[0])), Image.LANCZOS)
    w_.save(out / 'logo-white.webp', 'WEBP', quality=90, method=6); w_.save(out / 'logo-white.png', optimize=True)
    # icona quadrata: logo oro su nero
    sq_ = Image.new('RGBA', (512, 512), (0, 0, 0, 255)); lg = g.resize((400, round(g.size[1] * 400 / g.size[0])), Image.LANCZOS)
    sq_.alpha_composite(lg, (56, (512 - lg.size[1]) // 2)); sq_ = sq_.convert('RGB'); sq_.save(out / 'logo-square.png', optimize=True)
    for s_, n in ((32, 'favicon-32.png'), (192, 'icon-192.png'), (180, 'apple-touch-icon.png'), (512, 'icon-512.png')):
        sq_.resize((s_, s_), Image.LANCZOS).save(out / n, optimize=True)
    wide = [768, 1280, 1920]
    webp('hero-club', 'header.png', wide, ratio=16 / 9, focus=(0.5, 0.55), q=70, dim=0.28)     # la pista illuminata
    webp('club-night', 'club.jpg', wide, ratio=16 / 9, focus=(0.5, 0.35), q=64)       # serata con le fontane luminose: solo per i tavoli
    webp('hero-aperitif', 'esterno.jpg', wide, ratio=16 / 9, focus=(0.5, 0.55), q=56)
    webp('corporate', 'ristorante.jpg', wide, ratio=16 / 9, focus=(0.5, 0.6), q=68)
    webp('club-floor', 'header.jpg', wide, ratio=16 / 9, focus=(0.5, 0.6), q=66)
    webp('venue-room', 'ristorante.jpg', [768, 1280], ratio=3 / 2, q=68)
    webp('story-club', 'slider-dx.png', [480, 900], ratio=9 / 16, q=72)
    # immagine per la condivisione sui social (1200×630, JPG)
    og = crop_ratio(flat(Image.open(src / 'esterno.jpg')), 1200 / 630, (0.5, 0.55)).resize((1200, 630), Image.LANCZOS); og.save(out / 'og.jpg', quality=82, optimize=True)
    # flyer con il logo: compare nel riquadro eventi quando non ci sono serate in programma
    tile = Image.open(out / 'pattern-tile.webp').convert('RGB')
    fl = Image.new('RGB', (1080, 1920), (10, 13, 12))
    for x in range(0, 1080, 960):
        for y in range(0, 1920, 960): fl.paste(tile, (x, y))
    fl = Image.blend(fl, Image.new('RGB', fl.size, (10, 13, 12)), 0.62).convert('RGBA')
    lg2 = g.resize((720, round(g.size[1] * 720 / g.size[0])), Image.LANCZOS); fl.alpha_composite(lg2, (180, (1920 - lg2.size[1]) // 2)); fl = fl.convert('RGB')
    for w in (540, 1080):
        fl.resize((w, w * 16 // 9), Image.LANCZOS).save(out / f'flyer-default-{w}.webp', 'WEBP', quality=80, method=6)
    # locandine degli eventi iniziali (venues/milano/seed, vedi seed/events.json)
    ev = out.parent / 'seed'; ev.mkdir(exist_ok=True)
    for name, source in (('san-ambroeus-party-2026-12-06', 'PM-2026-12-06-sunday-sanambroeusparty-verticale.png'), ('xmas-party-2026-12-22', 'PM-2026-12-22-tuesday-xmasparty-verticale-scaled.jpg')):
        im = flat(Image.open(src / source)); im.thumbnail((1080, 1920), Image.LANCZOS); im.save(ev / f'{name}.webp', 'WEBP', quality=80, method=6)
