# Fusionne promo/a-programmer.json en conflit pendant un rebase :
# version distante (:2, déjà à jour de la programmation) + entrées nouvelles de notre commit (:3).
import json, subprocess
P = 'promo/a-programmer.json'
lire = lambda n: json.loads(subprocess.run(['git', 'show', f':{n}:{P}'], capture_output=True, text=True, check=True).stdout)
base, nous = lire(2), lire(3)
cle = lambda x: (x.get('slug'), x.get('auteur'))
vus = {cle(x) for x in base}
base += [x for x in nous if cle(x) not in vus]
open(P, 'w').write(json.dumps(base, ensure_ascii=False, indent=1))
print('a-programmer.json fusionné :', len(base), 'entrées')
