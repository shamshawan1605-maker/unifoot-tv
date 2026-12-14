# Visuel des posts Facebook et LinkedIn des articles : même style que les posts Insta d'actu du Studio
# (police Anton, titre blanc centré en bas sur 1 à 3 lignes équilibrées, dégradé noir, logo UNIFOOT TV en haut à droite),
# format vertical 4:5 (1080x1350) comme RMC Sport.
# Usage : python3 scripts/post_visuel.py <photo> "<titre choc>" <sortie.jpg>
import os, sys
from PIL import Image, ImageDraw, ImageFont, ImageFilter

R = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
FONT = os.path.join(R, 'assets/fonts/Anton-Regular.ttf')
LOGO = os.path.join(R, 'tools/promo/assets/LOGO_crop.png')
W, H = 1080, 1350
TAILLE, BAS, LOGO_W, MAXW = 118, 92, 190, 1000


def photo_4x5(src):
    im = Image.open(src).convert('RGB'); w, h = im.size
    if w / h > W / H:
        cw = round(h * W / H); im = im.crop(((w - cw) // 2, 0, (w - cw) // 2 + cw, h))
    else:
        ch = round(w * H / W); im = im.crop((0, (h - ch) // 2, w, (h - ch) // 2 + ch))
    return im.resize((W, H), Image.LANCZOS)


def lignes(d, mots, f):
    """1 à 3 lignes de largeurs proches (même logique que le Studio)."""
    n = len(mots); lw = lambda a, b: d.textlength(' '.join(mots[a:b]), font=f)
    best = None
    for k in range(1, min(3, n) + 1):
        coupes = [[]] if k == 1 else [[i] for i in range(1, n)] if k == 2 else [[i, j] for i in range(1, n - 1) for j in range(i + 1, n)]
        for c in coupes:
            pts = [0, *c, n]; ws = [lw(pts[i], pts[i + 1]) for i in range(k)]
            if max(ws) > MAXW: continue
            score = max(ws) - min(ws) + (400 if ws[-1] < max(ws) * 0.45 else 0)
            if not best or score < best[0]: best = (score, [' '.join(mots[pts[i]:pts[i + 1]]) for i in range(k)])
        if best: break
    if best and len(best[1]) == 1 and n > 2 and lw(0, n) > 760:
        best = min(((abs(lw(0, i) - lw(i, n)), [' '.join(mots[:i]), ' '.join(mots[i:])]) for i in range(1, n)), key=lambda x: x[0])
    return best[1] if best else [' '.join(mots)]


def make(src, titre, out):
    im = photo_4x5(src).convert('RGBA')
    d = ImageDraw.Draw(im)
    taille = TAILLE
    while True:
        f = ImageFont.truetype(FONT, taille)
        ls = lignes(d, titre.upper().split(), f)
        if len(ls) <= 3 or taille <= 80: break
        taille -= 6
    ls = ls[:3]; lh = taille
    titre_haut = H - BAS - len(ls) * lh
    # dégradé noir sous le titre (comme le Studio, réglage 80)
    gs = max(0, titre_haut - 380)
    grad = Image.new('L', (1, H), 0)
    for y in range(gs, H):
        t = (y - gs) / (H - gs)
        a = 0.44 * t / 0.45 if t < 0.45 else 0.44 + (0.88 - 0.44) * (t - 0.45) / 0.55
        grad.putpixel((0, y), int(255 * a))
    noir = Image.new('RGBA', (W, H), (0, 0, 0, 255)); noir.putalpha(grad.resize((W, H)))
    im = Image.alpha_composite(im, noir)
    # titre avec ombre douce
    ombre = Image.new('RGBA', (W, H), (0, 0, 0, 0)); do = ImageDraw.Draw(ombre)
    txt = Image.new('RGBA', (W, H), (0, 0, 0, 0)); dt = ImageDraw.Draw(txt)
    for i, l in enumerate(ls):
        y = titre_haut + (i + 1) * lh - taille * 0.06
        do.text((W / 2, y + 4), l, font=f, fill=(0, 0, 0, 130), anchor='ms')
        dt.text((W / 2, y), l, font=f, fill='white', anchor='ms')
    im = Image.alpha_composite(im, ombre.filter(ImageFilter.GaussianBlur(9)))
    im = Image.alpha_composite(im, txt)
    # logo en haut à droite, avec ombre
    logo = Image.open(LOGO).convert('RGBA')
    logo = logo.resize((LOGO_W, round(logo.height * LOGO_W / logo.width)), Image.LANCZOS)
    sh = Image.new('RGBA', (W, H), (0, 0, 0, 0)); m = logo.split()[3].point(lambda v: int(v * 0.55))
    sh.paste((0, 0, 0, 255), (W - LOGO_W - 56, 74), m)
    im = Image.alpha_composite(im, sh.filter(ImageFilter.GaussianBlur(9)))
    im.alpha_composite(logo, (W - LOGO_W - 56, 74))
    im.convert('RGB').save(out, quality=90)


if __name__ == '__main__':
    make(sys.argv[1], sys.argv[2], sys.argv[3])
