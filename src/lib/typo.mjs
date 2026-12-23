// Typographie des articles (texte Markdown) : pas de « ? » ni de « 1 » d'un score tout seul au début d'une ligne.
//   espace insécable avant ? ! : ; » et après «, entre un nombre et % ou €
//   scores (« 2-1 », « 3 – 0 ») et saisons (« 2026-2027 ») jamais coupés en deux
const NB = '\u00a0';
const espaces = (s) => s
  .replace(/[ \u00a0]+([?!:;»])/g, `${NB}$1`)
  .replace(/«[ \u00a0]+/g, `«${NB}`)
  .replace(/(\d)[ ]+([%€])/g, `$1${NB}$2`);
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
    visiter(e);
    return [e];
  });
}
/** Extension « rehype » branchée dans astro.config.mjs */
export const typoArticles = () => visiter;
