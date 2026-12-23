import { getCollection, type CollectionEntry } from 'astro:content';
import { rubriqueParSlug, rubriques } from '@config/rubriques.mjs';
import { regions, departements } from '@config/lieux.mjs';
import { classerRubrique, classerLieu } from './classer.mjs';
import { isDemo, videos, thumbSrcset } from './content';

export type News = CollectionEntry<'actualites'>;

/** Actus publiées, de la plus récente à la plus ancienne */
export async function getNews(): Promise<News[]> {
  const now = Date.now();
  const keep = (e: { data: { brouillon: boolean; date: Date } }) => !e.data.brouillon && e.data.date.getTime() <= now;
  const all = (isDemo ? await getCollection('actualitesDemo', keep) : await getCollection('actualites', keep)) as News[];
  // Même heure : on départage par le nom, sinon l'ordre change à chaque construction et des pages sont renvoyées pour rien
  return all.sort((a, b) => b.data.date.getTime() - a.data.date.getTime() || (a.id < b.id ? 1 : -1));
}

export const newsPath = (n: News) => `/actualites/${n.id}/`;

/** Photo de l'actu, sinon la vignette de la vidéo liée */
export function newsImage(n: News): string | undefined {
  if (n.data.image) return n.data.image;
  const v = n.data.video ? videos.find((x) => x.id === n.data.video) : undefined;
  return v ? (thumbSrcset(v).src as string) : undefined;
}

// ===== Rubrique, lieu, mise en avant =====

const depts = departements as Record<string, { nom: string; region: string }>;
const regs = regions as Record<string, string>;
const cacheR = new Map<string, string>();
const cacheL = new Map<string, { region?: string; dept?: string }>();
export const rubriqueSlug = (n: News): string => {
  if (n.data.rubrique) return n.data.rubrique;
  if (!cacheR.has(n.id)) cacheR.set(n.id, classerRubrique(n.data.titre, n.data.chapo, n.body));
  return cacheR.get(n.id)!;
};
export const rubriqueOf = (n: News) => rubriqueParSlug.get(rubriqueSlug(n))!;
export function lieuOf(n: News): { region?: string; dept?: string; nom?: string; regionNom?: string } {
  let l: { region?: string; dept?: string } = { region: n.data.region, dept: n.data.dept };
  // Fiche déjà classée à la main (rubrique remplie) : pas de lieu = sujet national
  if (!l.region && !l.dept && !n.data.rubrique) {
    if (!cacheL.has(n.id)) cacheL.set(n.id, classerLieu(n.data.titre, n.data.chapo, n.body) as { region?: string; dept?: string });
    l = cacheL.get(n.id)!;
  }
  const region = l.region || (l.dept ? depts[l.dept].region : undefined);
  return { region, dept: l.dept, nom: l.dept ? `${depts[l.dept].nom} (${l.dept})` : region ? regs[region] : undefined, regionNom: region ? regs[region] : undefined };
}
export const rubriqueHref = (slug: string) => `/actualites/rubrique/${slug}/`;
export const regionHref = (slug: string) => `/actualites/region/${slug}/`;
export const rubriquesActives = (all: News[]) => rubriques.map((r) => ({ ...r, n: all.filter((x) => rubriqueSlug(x) === r.slug).length })).filter((r) => r.n > 0);
export const regionsActives = (all: News[]) => Object.entries(regs).map(([slug, nom]) => ({ slug, nom, n: all.filter((x) => lieuOf(x).region === slug).length })).filter((r) => r.n > 0);

/** Copie légère de la photo (640 px) pour les cartes */
export function newsMini(n: News): string | undefined {
  return n.data.image?.startsWith('/actualites/') ? n.data.image.replace(/^\/actualites\/(.+)\.(webp|png|jpe?g)$/i, '/actualites/mini/$1.webp') : newsImage(n);
}

/** Grande photo : 640, 1080 ou 1600 px selon l'écran. Avec « 88vw », un téléphone très fin prend la 1080 (2 fois plus légère que l'originale) */
export function newsSrcset(n: News): string | undefined {
  if (!n.data.image?.startsWith('/actualites/')) return undefined;
  const moyen = n.data.image.replace(/^\/actualites\/(.+)\.(webp|png|jpe?g)$/i, '/actualites/moyen/$1.webp');
  return `${newsMini(n)} 640w, ${moyen} 1080w, ${n.data.image} 1600w`;
}

/** L'accueil : la une (une: 1), puis 4 actus fortes (une: 2), complétées par les plus récentes hors règlement */
export function miseEnAvant(all: News[]) {
  const recent = all[0] ? all[0].data.date.getTime() - 5 * 86_400_000 : 0;
  const r = all.filter((n) => n.data.date.getTime() >= recent);
  const vivant = r.filter((n) => rubriqueSlug(n) !== 'reglement' && newsImage(n));
  const une = r.find((n) => n.data.une === 1) ?? r.find((n) => n.data.une === 2) ?? vivant[0] ?? all[0];
  const fortes = [...r.filter((n) => n.data.une), ...vivant, ...all].filter((n, i, t) => n !== une && t.indexOf(n) === i).slice(0, 4);
  return { une, fortes };
}

/** Actus proches : même département, même région, même rubrique, puis les plus récentes */
export function procheDe(news: News, all: News[], max = 5): News[] {
  const r = rubriqueSlug(news), l = lieuOf(news);
  const t0 = news.data.date.getTime();
  return all
    .filter((n) => n.id !== news.id && n.data.titre !== news.data.titre)
    .map((n) => {
      const m = lieuOf(n);
      const jours = Math.abs(n.data.date.getTime() - t0) / 86_400_000;
      return { n, s: (rubriqueSlug(n) === r ? 3 : 0) + (l.dept && m.dept === l.dept ? 3 : 0) + (l.region && m.region === l.region ? 1.5 : 0) + Math.max(0, 2 - jours / 7) - (rubriqueSlug(n) === 'reglement' && r !== 'reglement' ? 2 : 0) };
    })
    .sort((a, b) => b.s - a.s)
    .slice(0, max)
    .map((x) => x.n);
}

/** Titre pour les listes : « Football amateur : » est retiré, tout le site parle déjà de foot amateur */
export function titreCourt(n: News): string {
  const t = n.data.titre.replace(/^foot(ball)? amateur\s*:\s*/i, '');
  return t.charAt(0).toUpperCase() + t.slice(1);
}
/** Lieu sans le numéro du département, plus court pour les cartes */
export const lieuCourt = (n: News) => lieuOf(n).nom?.replace(/ \(\w+\)$/, '');
