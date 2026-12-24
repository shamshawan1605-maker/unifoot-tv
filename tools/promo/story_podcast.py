"""Story « AUSSI EN PODCAST !! » (18h10, à chaque épisode de Kick in the Foot).

Usage : python3 story_podcast.py config.json dossier_de_sortie
Sort deux images 1080x1920 :
  story_podcast.jpg       avec le bouton dessiné « ÉCOUTER L'ÉPISODE » (Facebook, Instagram : sticker lien posé pile dessus)
  story_podcast_snap.jpg  sans bouton (Snapchat : c'est le sticker de Snapchat qui fait le bouton, texte en minuscules)

config.json (exemple : assets/story_podcast_bruno_v1.json)
  photo   image de l'invité AU MICRO, tirée d'un rush caméra de CET épisode (il sourit ou parle, micro bien visible)
  masque  détourage en niveaux de gris de la même taille (modèle isnet-general-use, ex. pip install rembg)
  micro   facultatif : contour de la bonnette du micro (liste de points), pour qu'elle reste bien éclairée
  cadre   [x0, y0, largeur] du recadrage dans la photo ; hauteur calculée (980 x 505)
  voisin  facultatif : true pour assombrir le bord droit quand on voit la personne d'à côté
  ombre   facultatif : contour de la personne d'à côté (liste de points), fondue dans le noir ; plus précis que voisin
  audio   facultatif : fichier son + "debut" et "fin" en secondes pour dessiner la vraie onde ; sinon "onde" (liste)
  nom, titre, sous, duree  textes ; titre = le titre court déjà utilisé sur la story de 13h
"""
import json, os, subprocess, sys
import numpy as np, cv2
from PIL import Image, ImageDraw, ImageFont, ImageFilter

ICI = os.path.dirname(os.path.abspath(__file__))
POCHETTE = os.path.join(ICI, '..', '..', 'public', 'brand', 'pochette-kick-in-the-foot.jpg')
TEAL = (34, 195, 211)
W, H = 1080, 1920
FN = lambda graisse, n: ImageFont.truetype(os.path.join(ICI, 'fnt', 'Inter-%s.ttf' % graisse), n)


def ss(t):
    t = np.clip(t, 0, 1)
    return t * t * (3 - 2 * t)


def tracked(d, xy, t, f, fill, tr=0):
    x, y = xy
    for ch in t:
        d.text((x, y), ch, font=f, fill=fill)
        x += d.textlength(ch, font=f) + tr


def onde_audio(fichier, debut, fin, n=74):
    """volume réel de la voix, en n barres"""
    brut = subprocess.run(['ffmpeg', '-v', 'error', '-ss', str(debut), '-t', str(fin - debut), '-i', fichier,
                           '-ac', '1', '-ar', '16000', '-f', 's16le', '-'], capture_output=True, check=True).stdout
    a = np.frombuffer(brut, np.int16).astype(np.float32) / 32768
    a = a[:len(a) // n * n].reshape(n, -1)
    return np.sqrt((a ** 2).mean(1)).tolist()


def photo(c, cw, ph):
    """vraie photo de l'émission, mur assombri pour rester dans l'ambiance des autres stories"""
    im = cv2.imread(c['photo']).astype(np.float32)
    m = cv2.imread(c['masque'], 0).astype(np.float32) / 255
    m = cv2.erode((m > .5).astype(np.float32), cv2.getStructuringElement(cv2.MORPH_ELLIPSE, (5, 5)))
    m = cv2.GaussianBlur(m, (0, 0), 1.5)[..., None]
    mic = np.zeros_like(m)
    if c.get('micro'):
        pol = np.zeros(im.shape[:2], np.float32)
        cv2.fillPoly(pol, [(np.array(c['micro'], np.float32) * 16).astype(np.int32)], 1, shift=4, lineType=cv2.LINE_AA)
        mic = cv2.GaussianBlur(cv2.erode(pol, np.ones((3, 3), np.uint8)), (0, 0), 1.2)[..., None]
        m = np.maximum(m, mic)
    h, wd = im.shape[:2]
    X = np.arange(wd)[None, :, None] / wd
    Y = np.arange(h)[:, None, None] / h
    fond = im * np.array([.56, .46, .29], np.float32)
    fond *= .62 + .5 * np.exp(-(((X - .52) / .42) ** 2 + ((Y - .35) / .5) ** 2))
    o = fond * (1 - m) + im * .97 * m
    if c.get('voisin'):
        o *= 1 - (1 - mic) * .80 * ss((X - .80) / .14)
        o *= 1 - (1 - mic) * .85 * ss((X - .835) / .05) * ss((Y - .50) / .10)
    if c.get('ombre'):
        v = np.zeros(im.shape[:2], np.float32)
        cv2.fillPoly(v, [np.array(c['ombre'], np.int32)], 1)
        v = cv2.GaussianBlur(v, (0, 0), 14)[..., None]
        bruno = np.clip(m - mic, 0, 1)
        o *= 1 - .90 * v * (1 - np.maximum(mic, bruno))
    o = np.clip(o, 0, 255).astype(np.uint8)
    x0, y0, w = c['cadre']
    z = o[y0:y0 + int(round(w * ph / cw)), x0:x0 + w]
    z = cv2.resize(z, (cw, ph), interpolation=cv2.INTER_LANCZOS4)
    z = cv2.addWeighted(z, 1.35, cv2.GaussianBlur(z, (0, 0), 1.6), -.35, 0)
    return Image.fromarray(cv2.cvtColor(z, cv2.COLOR_BGR2RGB))


def story(c, sortie, bouton=True):
    onde = c.get('onde') or onde_audio(c['audio'], c['debut'], c['fin'])
    po = Image.open(POCHETTE).convert('RGB')
    bg = po.crop((330, 0, 1099, 1366)).resize((W, H), Image.LANCZOS).filter(ImageFilter.GaussianBlur(34))
    im = Image.fromarray((np.asarray(bg).astype(np.float32) * .46).astype(np.uint8))
    d = ImageDraw.Draw(im)

    def box(y, txt, f, pad=(26, 16)):
        w = d.textlength(txt, font=f)
        bb = f.getbbox(txt)
        h = bb[3] - bb[1]
        x = (W - w) / 2
        d.rounded_rectangle([x - pad[0], y, x + w + pad[0], y + h + 2 * pad[1]], radius=14, fill=(0, 0, 0))
        d.text((x, y + pad[1] - bb[1]), txt, font=f, fill=(255, 255, 255))
        return h + 2 * pad[1]

    y = 250
    y += box(y, 'AUSSI EN PODCAST !!', FN('ExtraBold', 72)) + 16
    y += box(y, 'AVEC ' + c['nom'].upper(), FN('ExtraBold', 52)) + 12
    y += box(y, 'EN VOITURE, AU SPORT, EN ALLANT AU MATCH', FN('ExtraBold', 28), pad=(20, 12))

    cw, ph, card_h, S = 980, 505, 751, 3
    cx, cy = (W - cw) // 2, int(y + 70)
    a = np.asarray(photo(c, cw, ph)).astype(np.float32)
    t = ss((np.arange(ph)[:, None, None] / ph - .80) / .20)
    a = a * (1 - t) + np.array([18, 18, 18], np.float32) * t
    card = Image.new('RGB', (cw, card_h), (18, 18, 18))
    card.paste(Image.fromarray(a.astype(np.uint8)), (0, 0))

    # onde sonore
    ov = Image.new('RGBA', (cw * S, 90 * S), (0, 0, 0, 0))
    q = ImageDraw.Draw(ov)
    v = np.array(onde) ** .62
    v = v / v.max()
    n, L, R, c0 = len(v), 36, cw - 36, 45
    pas, joue = (R - L) / n, int(n * .27)
    for i, k in enumerate(v):
        hh = max(4, k * 33)
        x = L + pas * (i + .5)
        q.rounded_rectangle([(x - 3.4) * S, (c0 - hh) * S, (x + 3.4) * S, (c0 + hh) * S], radius=3.4 * S,
                            fill=TEAL + (255,) if i < joue else (255, 255, 255, 150))
    ov = ov.resize((cw, 90), Image.LANCZOS)
    card.paste(ov, (0, ph - 2), ov)
    cd = ImageDraw.Draw(card)

    # étiquette PODCAST
    bf = FN('ExtraBold', 26)
    tw = sum(cd.textlength(ch, font=bf) + 2 for ch in 'PODCAST') - 2
    bw, bh, N = int(tw + 92), 54, (6, 18, 34, 255)
    ov = Image.new('RGBA', (bw * S, bh * S), (0, 0, 0, 0))
    q = ImageDraw.Draw(ov)
    q.rounded_rectangle([0, 0, bw * S - 1, bh * S - 1], radius=bh * S // 2, fill=TEAL + (255,))
    mx, my = 36 * S, 25 * S
    q.rounded_rectangle([mx - 6 * S, my - 13 * S, mx + 6 * S, my + 5 * S], radius=6 * S, fill=N)
    q.arc([mx - 11 * S, my - 10 * S, mx + 11 * S, my + 11 * S], 0, 180, fill=N, width=int(2.8 * S))
    q.line([mx, my + 11 * S, mx, my + 16 * S], fill=N, width=int(2.8 * S))
    ov = ov.resize((bw, bh), Image.LANCZOS)
    card.paste(ov, (28, 26), ov)
    tracked(cd, (28 + 60, 26 + 11), 'PODCAST', bf, (6, 18, 34), 2)

    # pochette de l'émission et textes
    m = Image.new('L', (560, 560), 0)
    ImageDraw.Draw(m).rounded_rectangle([0, 0, 559, 559], radius=56, fill=255)
    card.paste(po.resize((124, 124), Image.LANCZOS), (28, ph + 94), m.resize((124, 124), Image.LANCZOS))
    tx, s = 176, 34
    while cd.textlength(c['titre'], font=FN('Bold', s)) > cw - tx - 28:
        s -= 1
    cd.text((tx, ph + 88), c['titre'], font=FN('Bold', s), fill=(255, 255, 255))
    cd.text((tx, ph + 134), c['sous'], font=FN('SemiBold', 32), fill=(255, 255, 255))
    cd.text((tx, ph + 183), 'Podcast  •  ' + c['duree'], font=FN('Medium', 26), fill=(170, 170, 170))

    mk = Image.new('L', (cw * 2, card_h * 2), 0)
    ImageDraw.Draw(mk).rounded_rectangle([0, 0, cw * 2 - 1, card_h * 2 - 1], radius=44, fill=255)
    sh = Image.new('L', (W, H), 0)
    ImageDraw.Draw(sh).rounded_rectangle([cx + 6, cy + 16, cx + cw + 6, cy + card_h + 16], radius=22, fill=170)
    im = Image.composite(Image.new('RGB', (W, H), (0, 0, 0)), im, sh.filter(ImageFilter.GaussianBlur(22)))
    im.paste(card, (cx, cy), mk.resize((cw, card_h), Image.LANCZOS))
    d = ImageDraw.Draw(im)

    txt, f = "ÉCOUTER L'ÉPISODE", FN('ExtraBold', 44)
    y2 = int(cy + card_h + 110)
    pw = d.textlength(txt, font=f) + 130
    px = (W - pw) / 2
    if bouton:
        d.rounded_rectangle([px, y2, px + pw, y2 + 96], radius=22, fill=(255, 255, 255))
        ix, iy = px + 36, y2 + 48
        for dx in (0, 22):
            d.rounded_rectangle([ix + dx - 2, iy - 14, ix + dx + 30, iy + 14], radius=14, outline=(221, 42, 123), width=6)
        d.text((px + 100, y2 + 20), txt, font=f, fill=(30, 30, 30))
    box(y2 + 130, 'SUR SPOTIFY', FN('ExtraBold', 38), pad=(22, 14))
    im.save(sortie, quality=94, subsampling=0)
    print(sortie, '| bouton x %.0f-%.0f, y %d-%d (poser le sticker lien pile dessus)' % (px, px + pw, y2, y2 + 96))


if __name__ == '__main__':
    conf = os.path.abspath(sys.argv[1])
    c = json.load(open(conf, encoding='utf-8'))
    for k in ('photo', 'masque', 'audio'):
        if c.get(k):
            c[k] = os.path.join(os.path.dirname(conf), c[k])
    os.makedirs(sys.argv[2], exist_ok=True)
    story(c, os.path.join(sys.argv[2], 'story_podcast.jpg'))
    story(c, os.path.join(sys.argv[2], 'story_podcast_snap.jpg'), bouton=False)
