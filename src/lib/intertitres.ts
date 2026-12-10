// Lignes où le contributeur indique une photo à sa façon (« et photo3 », « [photo 4] et photo 5 », « ## Photo 2 »…)
// → une ligne « [photo N] » par photo, seule entre deux paragraphes
export function marquesPhotos(texte: string): string {
  return String(texte || '').replace(/\r/g, '').split('\n').map((ligne) => {
    const l = ligne.replace(/^\s*#+\s*/, '').replace(/\*\*/g, '').trim().toLowerCase();
    if (!/photo/.test(l) || !/\d/.test(l) || l.length > 60) return ligne;
    if (l.replace(/photos?|\bet\b|[\[\]()\d\s,&+.:;n°-]/g, '') !== '') return ligne;
    return '\n' + (l.match(/\d+/g) || []).map((n) => `[photo ${Number(n)}]`).join('\n\n') + '\n';
  }).join('\n').replace(/\n{3,}/g, '\n\n');
}
export const estMarquePhoto = (b: string) => /^\[photo \d+\]$/.test(b.trim());

// Repère les intertitres écrits « à la main » par les contributeurs (ligne seule, courte, sans point final,
// souvent en majuscules ou en gras) et les transforme en « ## Intertitre », affiché en gras sur le site.
export function intertitres(texte: string): string {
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

// Place les photos 2, 3… dans le texte : sur leur marqueur « [photo N] », sinon réparties entre les paragraphes
// (même logique que la publication, pour que l'aperçu montre l'article tel qu'il sera)
export function placerPhotos(texte: string, photos: { n: number; html: string }[]): string {
  const parN = new Map(photos.map((p) => [p.n, p]));
  const places = new Set<number>();
  const t = String(texte).replace(/^[ \t]*\[[ \t]*photo[ \t]*(\d+)[ \t]*\][ \t]*$/gim, (_m, n) => {
    const ph = parN.get(Number(n));
    if (!ph || places.has(ph.n)) return '';
    places.add(ph.n); return ph.html;
  }).replace(/\n{3,}/g, '\n\n');
  const reste = photos.filter((p) => !places.has(p.n));
  if (!reste.length) return t;
  const blocs = t.split(/\n{2,}/);
  const ok = blocs.map((b, i) => (i < blocs.length - 1 && !/^#|^<figure/.test(b.trim()) && !/^#|^<figure/.test((blocs[i + 1] || '').trim()) ? i : -1)).filter((i) => i >= 0);
  const cibles = ok.length ? ok : [blocs.length - 1];
  const choix = new Map<number, string[]>();
  reste.forEach((ph, k) => {
    const i = cibles[Math.min(cibles.length - 1, Math.floor(((k + 1) * cibles.length) / (reste.length + 1)))];
    choix.set(i, [...(choix.get(i) || []), ph.html]);
  });
  return blocs.map((b, i) => (choix.has(i) ? [b, ...choix.get(i)!].join('\n\n') : b)).join('\n\n');
}
