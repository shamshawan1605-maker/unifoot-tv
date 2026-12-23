// Nom de l'invité affiché avec une vidéo. La détection automatique (scripts/lib/enrich.ts) prend parfois le début d'un titre
// pour un nom (« Carton rouge », « Stade Rennais ») : ici, on ne garde que les noms sûrs.
import type { Video } from '~/types';
import { invites } from '@config/invites';

const net = (s: string) => s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[’`]/g, "'").toLowerCase();
/** Invités reçus qui ne sont pas dans config/invites.ts (anciennes émissions) */
const autres = [
  'Himed Hamma', 'Yacine Hamened', 'Emmanuel Trégoat', 'Eduardo Moreira', 'Cyrille Dolce', 'Angelo Michaud', 'Nasser Larguet', 'Raymond Domenech',
  'Florentin Pogba', 'Tarek Sakali', 'Rayan Chalel', 'Virginie Guillin', 'Alexandre Jaquin', 'Marc Bascol-Munuera', 'Hassan Baillon', 'La Maniane',
];
// Un prénom seul (« Romain », « Kevin ») serait trouvé dans trop de titres : noms de deux mots et plus
const connus = [...new Set([...invites.map((i) => i.name), ...autres])].filter((n) => /\s/.test(n)).map((n) => ({ n, cle: net(n) }));
const majuscule = /^(?:\p{Lu}[\p{L}'’.-]*|de|du|da|le|la|el|ben|dos|di|van|von)$/u;
const estUnNom = (s: string) => { const m = s.trim().split(/\s+/); return m.length >= 2 && m.length <= 4 && m.every((x) => majuscule.test(x)) && /\p{Ll}/u.test(s) && !/kitf|partie|part\b|n[123]\b/i.test(s); };

export function nomInvite(v: Pick<Video, 'id' | 'kind' | 'title' | 'description' | 'guest'>): string | undefined {
  if (v.kind === 'episode') {
    const fiche = invites.filter((i) => i.video === v.id).map((i) => i.name);
    if (fiche.length) return fiche.join(' et ');
  }
  const t = net(v.title);
  const c = connus.find((x) => t.includes(x.cle));
  if (c) return c.n;
  if (v.kind !== 'episode') return undefined;
  // « … (Prénom Nom, coach de …) », même si la parenthèse n'est pas refermée
  const p = v.title.match(/\(\s*([^(),]{3,40}),[^()]*\)?\s*$/u);
  if (p && estUnNom(p[1])) return p[1].trim();
  // Nom annoncé clairement : « avec Prénom Nom » dans le titre ou « Invité : Prénom Nom » dans la description
  if (v.guest && estUnNom(v.guest)) {
    const g = net(v.guest).replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    if (new RegExp(`\\b(avec|feat\\.?|ft\\.?) ${g}`).test(t) || new RegExp(`invitee?s? *: *${g}`).test(net(v.description))) return v.guest;
  }
  return undefined;
}

/** Titre YouTube prêt pour le site : sans « #shorts » ni autre mot-dièse (« KITF #23 », un numéro d'épisode, reste), et avec sa parenthèse fermée si elle a été oubliée */
export function titrePropre(titre: string) {
  const t = titre.replace(/(^|\s)#\p{L}[\p{L}\p{N}_]*/gu, ' ').replace(/\s{2,}/g, ' ').trim() || titre;
  return t.lastIndexOf('(') > t.lastIndexOf(')') ? `${t.replace(/[\s,;:]+$/, '')})` : t;
}
