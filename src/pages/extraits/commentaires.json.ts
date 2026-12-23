// Commentaires YouTube des extraits récents, lus par le lecteur d'extraits quand on l'ouvre.
// Dans un fichier à part : écrits dans les pages, ils obligeaient à renvoyer tous les articles à chaque nouveau commentaire.
import type { APIRoute } from 'astro';
import { shorts } from '~/lib/content';
export const GET: APIRoute = () => {
  const r: Record<string, { n: number; c: unknown }> = {};
  for (const v of shorts) if (v.comments?.length) r[v.id] = { n: v.commentCount ?? v.comments.length, c: v.comments };
  return new Response(JSON.stringify(r), { headers: { 'Content-Type': 'application/json; charset=utf-8' } });
};
