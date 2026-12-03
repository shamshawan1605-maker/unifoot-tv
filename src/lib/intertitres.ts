// Repère les intertitres écrits « à la main » par les contributeurs (ligne seule, courte, sans point final,
// souvent en majuscules ou en gras) et les transforme en « ## Intertitre », affiché en gras sur le site.
export function intertitres(texte: string): string {
  return String(texte || '').replace(/\r/g, '').split(/\n{2,}/).map((b) => {
    const l = b.trim();
    if (!l || l.includes('\n') || l.startsWith('#')) return b;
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
