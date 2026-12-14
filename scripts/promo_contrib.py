# Articles des contributeurs tout juste publiés : fabrique leur story (même modèle que nos actus)
# et les ajoute à la file « promo/a-programmer.json » (story Instagram, Facebook, Snapchat + posts Facebook, X et LinkedIn),
# que la tâche programmée de Claude vide ensuite.
import json, os, sys, datetime
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from story_actu import make

def couper(t, n):
    t = ' '.join(str(t).split())
    return t if len(t) <= n else t[: t[: n - 1].rfind(' ')] + '…'

nouveaux = json.load(open('promo-nouveaux.json'))
f = 'promo/a-programmer.json'
file = json.load(open(f)) if os.path.exists(f) else []
for a in nouveaux:
    if not a.get('image') or any(x['slug'] == a['slug'] for x in file):
        continue
    d = f"public/promo/contributeurs/{a['slug']}"
    os.makedirs(d, exist_ok=True)
    make(a['image'], couper(a['titre'], 80), f'{d}/story.jpg')
    from PIL import Image
    # Photo des posts Facebook et LinkedIn : verticale 4:5 (1080x1350) comme RMC Sport, recadrée au centre
    im = Image.open(a['image']).convert('RGB'); w, h = im.size
    if w / h > 4 / 5:
        cw = round(h * 4 / 5); im = im.crop(((w - cw) // 2, 0, (w - cw) // 2 + cw, h))
    else:
        ch = round(w * 5 / 4); im = im.crop((0, (h - ch) // 2, w, (h - ch) // 2 + ch))
    im.resize((1080, 1350), Image.LANCZOS).save(f'{d}/post.jpg', quality=90)
    file.append({
        'slug': a['slug'], 'titre': a['titre'], 'chapo': a.get('chapo', ''), 'auteur': a.get('auteur', ''),
        'lien': f"https://unifoottv.fr/actualites/{a['slug']}/",
        'story': f"https://unifoottv.fr/promo/contributeurs/{a['slug']}/story.jpg",
        'image': f"https://unifoottv.fr/promo/contributeurs/{a['slug']}/post.jpg",
        'ajoute': datetime.datetime.now(datetime.timezone.utc).strftime('%Y-%m-%dT%H:%M:%SZ'),
        'instagram': False, 'facebook_story': False, 'snapchat': False, 'facebook_post': False, 'x_post': False, 'linkedin_post': False,
    })
    print('Story prête :', a['slug'])
json.dump(file, open(f, 'w'), ensure_ascii=False, indent=1)
