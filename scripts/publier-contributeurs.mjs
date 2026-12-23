// Met en ligne les articles des contributeurs validés dans l'espace admin (statut « valide »).
// 1. lit https://unifoottv.fr/api/espace.php?action=a_publier
// 2. écrit src/content/actualites/<slug>.md + la photo (public/actualites/<slug>.webp)
// 3. sortie GitHub « nouveaux=true » si des articles ont été ajoutés (le workflow construit, enregistre et met en ligne)
// Après la mise en ligne, le workflow appelle « confirmer » pour chaque id (statut publié + mail au contributeur).
import { writeFile, access, mkdir, appendFile, rm, readdir, readFile } from 'node:fs/promises';
import sharp from 'sharp';
import heicConvert from 'heic-convert';
import { classerRubrique, classerLieu } from '../src/lib/classer.mjs';
import { rubriqueParSlug } from '../config/rubriques.mjs';
// Lignes où le contributeur indique une photo à sa façon (« et photo3 », « [photo 4] et photo 5 », « ## Photo 2 »…)
// → une ligne « [photo N] » par photo, seule entre deux paragraphes
function marquesPhotos(texte) {
  return String(texte || '').replace(/\r/g, '').split('\n').map((ligne) => {
    const l = ligne.replace(/^\s*#+\s*/, '').replace(/\*\*/g, '').trim().toLowerCase();
    if (!/photo/.test(l) || !/\d/.test(l) || l.length > 60) return ligne;
    if (l.replace(/photos?|\bet\b|[\[\]()\d\s,&+.:;n°-]/g, '') !== '') return ligne;
    return '\n' + (l.match(/\d+/g) || []).map((n) => `[photo ${Number(n)}]`).join('\n\n') + '\n';
  }).join('\n').replace(/\n{3,}/g, '\n\n');
}
const estMarquePhoto = (b) => /^\[photo \d+\]$/.test(b.trim());

function intertitres(texte) {
  return String(texte || '').replace(/\r/g, '').split(/\n{2,}/).map((b) => {
    const l = b.trim();
    if (!l || l.includes('\n') || l.startsWith('#') || estMarquePhoto(l)) return b;
    const gras = l.match(/^\*\*(.+)\*\*$/);
    const t = (gras ? gras[1] : l).trim();
    if (t.length < 3 || t.length > 90) return b;
    if (/[.,;…"»)]$/.test(t) || /^[«"(-]/.test(t)) return b;
    const lettres = t.replace(/[^A-Za-zÀ-ÿ]/g, '');
    const maj = lettres.replace(/[^A-ZÀ-ÖØ-Þ]/g, '').length;
    const toutMaj = lettres.length >= 4 && maj / lettres.length > 0.8;
    if (gras || toutMaj || t.length <= 70) return '## ' + t;
    return b;
  }).join('\n\n');
}

// Photos dans le texte : une ligne « [photo 2] » devient la photo 2 ; les photos sans marqueur sont réparties entre les paragraphes
function figure(ph, titre) {
  const alt = String(titre || '').replace(/[<>"]/g, '');
  return `<figure class="art__fig art__fig--in"><img src="${ph.src}" alt="${alt}" width="${ph.w}" height="${ph.h}" loading="lazy" />${ph.credit ? `<figcaption>Photo : ${String(ph.credit).replace(/[<>]/g, '')}</figcaption>` : ''}</figure>`;
}
export function placerPhotos(texte, photos, titre) {
  const parN = new Map(photos.map((p) => [p.n, p]));
  const places = new Set();
  let t = String(texte).replace(/^[ \t]*\[[ \t]*photo[ \t]*(\d+)[ \t]*\][ \t]*$/gim, (m, n) => {
    const ph = parN.get(Number(n));
    if (!ph || places.has(ph.n)) return '';
    places.add(ph.n); return figure(ph, titre);
  }).replace(/\n{3,}/g, '\n\n');
  const reste = photos.filter((p) => !places.has(p.n));
  if (!reste.length) return t;
  const blocs = t.split(/\n{2,}/);
  // points d'insertion : après un paragraphe de texte (pas un intertitre, pas une photo)
  const ok = blocs.map((b, i) => i < blocs.length - 1 && !/^#|^<figure/.test(b.trim()) && !/^#|^<figure/.test((blocs[i + 1] || '').trim()) ? i : -1).filter((i) => i >= 0);
  const cibles = ok.length ? ok : [blocs.length - 1];
  const choix = new Map();
  reste.forEach((ph, k) => {
    const i = cibles[Math.min(cibles.length - 1, Math.floor(((k + 1) * cibles.length) / (reste.length + 1)))];
    choix.set(i, [...(choix.get(i) || []), ph]);
  });
  return blocs.map((b, i) => (choix.has(i) ? [b, ...choix.get(i).map((ph) => figure(ph, titre))].join('\n\n') : b)).join('\n\n');
}

// Photos d'iPhone (HEIC) : sharp ne sait pas toujours les lire, on les convertit d'abord en JPEG
const lirePhoto = async (b) => {
  try { await sharp(b).resize(64, 64, { fit: 'inside' }).raw().toBuffer(); return b; } catch {} // décodage complet, pas seulement l'en-tête
  try { return Buffer.from(await heicConvert({ buffer: b, format: 'JPEG', quality: 0.92 })); } catch (e) { console.log('conversion HEIC impossible :', e.message); return b; }
};

const API = 'https://unifoottv.fr/api/espace.php';
// L'hébergeur répond parfois par une page anti-robot au lieu des données : on réessaie, puis on laisse le prochain passage s'en charger
let d = null;
for (let essai = 1; essai <= 4 && !d; essai++) {
  try {
    const r = await fetch(`${API}?action=a_publier`, { headers: { 'User-Agent': 'unifoot-publication' } });
    d = await r.json();
  } catch (e) {
    console.log(`essai ${essai} : réponse illisible (${e.message.slice(0, 60)})`);
    if (essai < 4) await new Promise((ok) => setTimeout(ok, 15000));
  }
}
if (!d) {
  console.log('Serveur injoignable pour le moment : rien de publié, nouvel essai au prochain passage');
  if (process.env.GITHUB_OUTPUT) await appendFile(process.env.GITHUB_OUTPUT, 'nouveaux=false\n');
  process.exit(0);
}
const ids = [];
const existe = (f) => access(f).then(() => true, () => false);
const yaml = (s) => JSON.stringify(String(s ?? ''));
const couper = (t, max) => { t = t.replace(/\s+/g, ' ').trim(); if (t.length <= max) return t; const c = t.slice(0, max - 1); return c.slice(0, c.lastIndexOf(' ')) + '…'; };

await mkdir('public/actualites', { recursive: true });
const promo = []; // nouveaux articles : story + post Facebook à programmer
for (const a of d.articles || []) {
  const slug = String(a.slug).replace(/[^a-z0-9-]/g, '').slice(0, 90);
  const md = `src/content/actualites/${slug}.md`;
  if (await existe(md)) { ids.push(a.id); continue; } // déjà écrit : il reste à confirmer
  const texte = intertitres(marquesPhotos(a.texte || '')).replace(/\r/g, '').replace(/^#\s+/gm, '## ').replace(/^(##\s*)\*\*(.+?)\*\*\s*$/gm, '$1$2').trim();
  let texteFinal = texte;
  let chapo = a.chapo ? couper(a.chapo, 400) : couper(texte.replace(/^##.*$/gm, ''), 218);
  if (chapo.length < 40) chapo = couper(texte.replace(/^##.*$/gm, ''), 218);
  // Photo : la première qui se convertit (les HEIC peuvent échouer)
  let image = '', credit = '';
  for (const p of a.photos || []) {
    try {
      const b = await lirePhoto(Buffer.from(await (await fetch(`${API}?action=photo_pub&id=${a.id}&f=${encodeURIComponent(p.f)}`)).arrayBuffer()));
      await sharp(b).rotate().resize(1600, 900, { fit: 'cover', withoutEnlargement: false }).webp({ quality: 82 }).toFile(`public/actualites/${slug}.webp`);
      image = `/actualites/${slug}.webp`; credit = p.credit || '';
      break;
    } catch (e) { console.log('photo ignorée', p.f, e.message); }
  }
  // Photos suivantes : placées dans le texte (marqueur [photo 2]…) ou réparties entre les paragraphes
  const autres = [];
  for (const [i, p] of (a.photos || []).entries()) {
    if (i === 0 && image) continue;
    const n = i + 1;
    try {
      const b = await lirePhoto(Buffer.from(await (await fetch(`${API}?action=photo_pub&id=${a.id}&f=${encodeURIComponent(p.f)}`)).arrayBuffer()));
      const info = await sharp(b).rotate().resize(1600, 1600, { fit: 'inside', withoutEnlargement: true }).webp({ quality: 80 }).toFile(`public/actualites/${slug}-${n}.webp`);
      autres.push({ n, src: `/actualites/${slug}-${n}.webp`, w: info.width, h: info.height, credit: p.credit || '' });
    } catch (e) { console.log('photo ignorée', p.f, e.message); }
  }
  texteFinal = placerPhotos(texte, autres, a.titre);
  const titre = couper(a.titre, 118);
  const rubrique = classerRubrique(titre, chapo, texte);
  const lieu = classerLieu(titre, chapo, texte, a.region);
  const fm = [
    '---',
    `titre: ${yaml(titre)}`,
    `date: ${new Date().toISOString()}`,
    `chapo: ${yaml(chapo)}`,
    image ? `image: ${image}` : null,
    image ? `imageAlt: ${yaml(titre)}` : null,
    credit ? `credit: ${yaml(credit)}` : null,
    `auteur: ${yaml(a.auteur)}`,
    `themes: [${rubriqueParSlug.get(rubrique).themes[0]}]`,
    `rubrique: ${rubrique}`,
    lieu.region ? `region: ${lieu.region}` : null,
    lieu.dept ? `dept: "${lieu.dept}"` : null,
    'brouillon: false',
    '---',
    '',
    texteFinal,
    a.propre_club ? `\n*Article écrit par un membre du club.*` : '',
    '',
  ].filter((l) => l !== null).join('\n');
  await writeFile(md, fm);
  ids.push(a.id);
  promo.push({ slug, titre, chapo, auteur: a.auteur, image: image ? `public${image}` : '' });
  console.log('Article ajouté :', slug);
}
// Articles retirés du site depuis l'espace admin
const retires = [];
for (const a of d.retirer || []) {
  const slug = String(a.slug).replace(/[^a-z0-9-]/g, '').slice(0, 90);
  for (const f of [`src/content/actualites/${slug}.md`, `public/actualites/${slug}.webp`, `public/actualites/og/${slug}.jpg`]) await rm(f, { force: true });
  retires.push(a.id);
  console.log('Article retiré :', slug);
}
// Images des actus de la rédaction déposées sur le serveur (faites sur Grok) : on les récupère si elles manquent
let images = 0;
for (const f of await readdir('src/content/actualites')) {
  if (!f.endsWith('.md')) continue;
  const m = (await readFile(`src/content/actualites/${f}`, 'utf8')).match(/^image:\s*\/actualites\/([a-z0-9-]+)\.webp\s*$/m);
  if (!m || (await existe(`public/actualites/${m[1]}.webp`))) continue;
  try {
    const r2 = await fetch(`${API}?action=depot_voir&nom=${m[1]}`);
    if (!r2.ok) continue;
    await sharp(Buffer.from(await r2.arrayBuffer())).resize(1600, 900, { fit: 'cover' }).webp({ quality: 82 }).toFile(`public/actualites/${m[1]}.webp`);
    images++; console.log('Image récupérée :', m[1]);
  } catch (e) { console.log('image impossible', m[1], e.message); }
}
if (promo.length) await writeFile('promo-nouveaux.json', JSON.stringify(promo));
if (process.env.GITHUB_OUTPUT) await appendFile(process.env.GITHUB_OUTPUT, `retires=${retires.join(',')}\n`);
if (process.env.GITHUB_OUTPUT) await appendFile(process.env.GITHUB_OUTPUT, `ids=${ids.join(',')}\nnouveaux=${ids.length || retires.length || images ? 'true' : 'false'}\n`);
console.log(ids.length ? `${ids.length} article(s) à mettre en ligne` : 'Aucun article validé en attente');
