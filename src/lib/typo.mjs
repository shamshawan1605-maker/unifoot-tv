// Typographie des articles (texte Markdown) : pas de « ? » ni de « 1 » d'un score tout seul au début d'une ligne.
//   espace insécable avant ? ! : ; » et après «, dans les grands nombres (« 450 000 »), entre un nombre et son unité, entre le jour et le mois
//   scores (« 2-1 », « 3 – 0 ») et saisons (« 2026-2027 ») jamais coupés en deux
const NB = '\u00a0';
/** Légende sous une photo, à partir du crédit écrit par l'auteur : jamais « Photo : Photo Pexels » ni « Photo : Illustration… » */
export function legendePhoto(credit) {
  const c = String(credit || '').trim();
  if (!c) return '';
  if (/^(ia|image ia)$/i.test(c)) return 'Illustration générée par IA';
  if (/^(illustration|image|visuel)/i.test(c)) return c.charAt(0).toUpperCase() + c.slice(1);
  const nom = c.replace(/^(photos?|cr[ée]dits?( photos?)?|©)\s*[:\-]?\s*/i, '').replace(/^(facebook|instagram)\s*:\s*/i, (_, r) => `${r.charAt(0).toUpperCase()}${r.slice(1).toLowerCase()} `);
  return `Photo${NB}: ${nom || c}`;
}
const MOIS = 'janvier|février|mars|avril|mai|juin|juillet|août|septembre|octobre|novembre|décembre';
/** Sert aussi aux titres et aux chapôs (fonction fr de content.ts) */
export const espaces = (s) => String(s)
  .replace(/\s+([?!:;»])/g, `${NB}$1`)
  .replace(/«\s+/g, `«${NB}`)
  .replace(/(\d) (?=\d{3}(?!\d))/g, `$1${NB}`)
  .replace(/(\d) +(?=(?:%|€|euros?|km|ans?|min)(?![\p{L}]))/gu, `$1${NB}`)
  .replace(new RegExp(`(\\d|1er) (?=(?:${MOIS})(?!\\p{L}))`, 'gu'), `$1${NB}`);
const SCORE = /\d{1,4} ?[-–] ?\d{1,4}(?!\d)/g;
function decouper(valeur) {
  const t = espaces(valeur), r = [];
  let i = 0;
  for (const m of t.matchAll(SCORE)) {
    if (m.index > i) r.push({ type: 'text', value: t.slice(i, m.index) });
    r.push({ type: 'element', tagName: 'span', properties: { className: ['nb'] }, children: [{ type: 'text', value: m[0] }] });
    i = m.index + m[0].length;
  }
  if (!r.length) return [{ type: 'text', value: t }];
  if (i < t.length) r.push({ type: 'text', value: t.slice(i) });
  return r;
}
const SAUTER = new Set(['code', 'pre', 'script', 'style']);
function visiter(noeud) {
  if (!noeud.children || SAUTER.has(noeud.tagName)) return;
  noeud.children = noeud.children.flatMap((e) => {
    if (e.type === 'text') return decouper(e.value);
    // Photos placées dans le texte (HTML écrit tel quel dans la fiche) : même règle de légende que la photo principale
    if (e.type === 'raw') { e.value = e.value.replace(/(<figcaption>)Photo : (.*?)(?=<\/figcaption>)/g, (_, b, c) => b + legendePhoto(c)); return [e]; }
    if (e.tagName === 'figcaption' && e.children?.length === 1 && e.children[0].type === 'text') {
      e.children[0].value = legendePhoto(e.children[0].value.replace(/^\s*Photo\s*:\s*/, ''));
      return [e];
    }
    visiter(e);
    return [e];
  });
}
/** Extension « rehype » branchée dans astro.config.mjs */
export const typoArticles = () => visiter;
