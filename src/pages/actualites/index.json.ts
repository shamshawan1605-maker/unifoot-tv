// Titres et photos des actus récentes, lus par api/plus-lus.php (bloc « Les plus lus »)
import type { APIRoute } from 'astro';
import { getNews, newsMini, rubriqueOf, lieuCourt, titreCourt } from '~/lib/news';
import { fr } from '~/lib/content';
export const GET: APIRoute = async () => {
  const l = (await getNews()).slice(0, 150).map((n) => ({ s: n.id, t: fr(titreCourt(n)), m: [rubriqueOf(n).nom, lieuCourt(n)].filter(Boolean).join(' / '), i: newsMini(n) || '' }));
  return new Response(JSON.stringify(l), { headers: { 'Content-Type': 'application/json; charset=utf-8' } });
};
