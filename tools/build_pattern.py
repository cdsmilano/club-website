# Genera la piastrella senza giunture del fondo Pineta: rametti di pino a tratto sottile (linee chiare su nero).
# Uso: python3 tools/build_pattern.py [seme] [locale]   → salva venues/<locale>/media/pattern-tile.webp (960×960)
# Il sito la ripete come sfondo delle sezioni "pattern", sotto un velo scuro (vedi .pattern in assets/css/site.css).
import math, random, sys
from pathlib import Path
from PIL import Image, ImageDraw

S = 960; SS = 4
seed = int(sys.argv[1]) if len(sys.argv) > 1 else 7
venue = sys.argv[2] if len(sys.argv) > 2 else 'milano'
random.seed(seed)
im = Image.new('L', (S * SS, S * SS), 0); d = ImageDraw.Draw(im)

def bez(p0, p1, p2, t):
    u = 1 - t
    return (u * u * p0[0] + 2 * u * t * p1[0] + t * t * p2[0], u * u * p0[1] + 2 * u * t * p1[1] + t * t * p2[1])

def sprig(cx, cy, ang, L, bend, needle, gap, ox, oy):
    """Un rametto: asse curvo e coppie di aghi inclinati verso la punta, più lunghi al centro."""
    ca, sa = math.cos(ang), math.sin(ang)
    def P(x, y): return ((cx + x * ca - y * sa + ox) * SS, (cy + x * sa + y * ca + oy) * SS)
    p0, p1, p2 = (-L / 2, 0), (0, bend), (L / 2, 0)
    pts = [P(*bez(p0, p1, p2, i / 40)) for i in range(41)]
    d.line(pts, fill=150, width=int(1.5 * SS), joint='curve')
    n = int(L / gap)
    for i in range(n + 1):
        t = 0.04 + 0.94 * i / n
        m = bez(p0, p1, p2, t); a = bez(p0, p1, p2, max(0, t - .02)); b = bez(p0, p1, p2, min(1, t + .02))
        dx, dy = b[0] - a[0], b[1] - a[1]; q = math.hypot(dx, dy) or 1; tx, ty = dx / q, dy / q; nx, ny = -ty, tx
        ln = needle * (0.55 + 0.45 * math.sin(math.pi * min(1, t * 1.15) ** 0.8)) * random.uniform(.9, 1.08)
        for side in (1, -1):
            sp = math.radians(random.uniform(30, 40))
            ex = m[0] + (tx * math.cos(sp) + side * nx * math.sin(sp)) * ln
            ey = m[1] + (ty * math.cos(sp) + side * ny * math.sin(sp)) * ln
            d.line([P(*m), P(ex, ey)], fill=random.randint(105, 135), width=int(1.15 * SS))
    # ciuffo in punta
    tip = bez(p0, p1, p2, 1)
    for k in range(-2, 3):
        sp = math.radians(k * 13)
        d.line([P(*tip), P(tip[0] + math.cos(sp) * needle * .8, tip[1] + math.sin(sp) * needle * .8)], fill=120, width=int(1.15 * SS))

# rametti disposti su una griglia irregolare; ognuno è disegnato anche oltre i bordi, così la piastrella combacia
placed = []
cells = 4; step = S / cells
for gy in range(cells):
    for gx in range(cells):
        for k in range(2):               # due rametti per cella, con direzioni diverse: il fondo risulta pieno e senza righe evidenti
            cx = (gx + .5) * step + random.uniform(-70, 70); cy = (gy + .5) * step + random.uniform(-70, 70)
            ang = random.uniform(0, 2 * math.pi)
            placed.append((cx, cy, ang, random.uniform(220, 330), random.uniform(-48, 48), random.uniform(40, 54), random.uniform(8.5, 10.5)))
for (cx, cy, ang, L, bend, needle, gap) in placed:
    st = random.getstate()
    for ox in (-S, 0, S):
        for oy in (-S, 0, S):
            random.setstate(st)          # stessi aghi in ogni copia
            sprig(cx, cy, ang, L, bend, needle, gap, ox, oy)

tile = im.resize((S, S), Image.LANCZOS)
tile = tile.point(lambda v: int(v * 0.5))   # linee tenui: il motivo deve restare sotto i testi, non disturbarli
out = Path(__file__).resolve().parent.parent / 'public' / 'venues' / venue / 'media'
out.mkdir(parents=True, exist_ok=True)
Image.merge('RGB', (tile, tile, tile)).save(out / 'pattern-tile.webp', 'WEBP', quality=82, method=6)
print('pattern-tile.webp', (out / 'pattern-tile.webp').stat().st_size // 1024, 'KB')
