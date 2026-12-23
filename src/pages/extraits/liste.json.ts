// Tous les extraits, en version courte : la page Extraits n'en écrit que les premiers et charge la suite à la demande
import type { APIRoute } from 'astro';
import { shorts, thumbSrcset, formatDuration, fr } from '~/lib/content';
export const GET: APIRoute = () => {
  const l = shorts.map((v) => ({ i: v.id, t: fr(v.title), h: v.themes.join(' '), d: formatDuration(v.durationSec), f: thumbSrcset(v).largest.replace(`https://i.ytimg.com/vi/${v.id}/`, '') }));
  return new Response(JSON.stringify(l), { headers: { 'Content-Type': 'application/json; charset=utf-8' } });
};
