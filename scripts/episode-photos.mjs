// Photo de l'émission pour chaque nouvel épisode qui n'en a pas encore :
// image tirée de la vidéo elle-même (plan du plateau, sans le texte de la miniature YouTube).
// Jamais de plan à plusieurs caméras, et cadrage sur les personnes : le bandeau du bas et le logo sont coupés.
// Une photo déposée à la main dans public/photos/<id>.* reste prioritaire et n'est jamais remplacée.
import { readFile, writeFile, readdir } from 'node:fs/promises';
import { appendFileSync } from 'node:fs';
import sharp from 'sharp';
import { planMultiple } from './lib/plan-multiple.mjs';

const DIR = 'public/photos';
const DAYS = 21;
const have = new Set((await readdir(DIR)).map((f) => f.replace(/\.(jpe?g|webp|png)$/i, '')));
const data = JSON.parse(await readFile('data/content.json', 'utf8'));
const since = Date.now() - DAYS * 86_400_000;
const emissions = data.videos.filter((v) => v.kind !== 'short' && v.durationSec >= 600);
const todo = emissions.filter((v) => new Date(v.publishedAt).getTime() >= since && !have.has(v.id))
  .sort((a, b) => a.publishedAt.localeCompare(b.publishedAt)); // du plus ancien au plus récent : la photo d'un épisode peut servir au suivant

// Images que YouTube extrait de la vidéo (milieu, début, fin), de la meilleure à la moins bonne
const frames = ['maxres2', 'maxres1', 'maxres3', 'sd2', 'sd1', 'sd3', 'hq2'];
/** Garde les 82 % du haut à gauche : les visages, sans le bandeau de sujet ni le logo en coin */
const cadrer = async (buf) => {
  const m = await sharp(buf).metadata();
  return sharp(buf).extract({ left: 0, top: 0, width: Math.round(m.width * 0.82), height: Math.round(m.height * 0.82) }).resize(1280, 720, { fit: 'cover' }).webp({ quality: 82 }).toBuffer();
};
const ecrire = async (v, buf, d) => { await writeFile(`${DIR}/${v.id}.webp`, buf); have.add(v.id); made++; console.log(`Photo ${v.id} (${d}) : ${v.title}`); };

let made = 0;
for (const v of todo) {
  let secours = null, fait = false;
  for (const f of frames) {
    try {
      const r = await fetch(`https://i.ytimg.com/vi/${v.id}/${f}.jpg`);
      if (!r.ok) continue;
      const buf = Buffer.from(await r.arrayBuffer());
      const m = await sharp(buf).metadata();
      if ((m.width ?? 0) < 600) continue; // image de remplacement de YouTube
      // recadrage 16:9 (les formats sd/hq ont des bandes noires)
      const img = await sharp(buf).trim({ threshold: 20 }).resize(1280, 720, { fit: 'cover' }).webp({ quality: 90 }).toBuffer();
      if (await planMultiple(img)) { secours ??= img; continue; }
      await ecrire(v, await cadrer(img), f); fait = true;
      break;
    } catch (e) { console.warn(v.id, f, String(e)); }
  }
  if (fait || !secours) continue;
  // Que des plans à plusieurs caméras : le même invité est là toute la semaine, on reprend la photo d'un épisode voisin
  const jour = new Date(v.publishedAt).getTime();
  const voisin = emissions.find((x) => x.id !== v.id && x.show === v.show && have.has(x.id) && Math.abs(new Date(x.publishedAt).getTime() - jour) < 5 * 86_400_000);
  const photo = voisin && await readFile(`${DIR}/${voisin.id}.webp`).catch(() => null);
  await ecrire(v, photo && !(await planMultiple(photo)) ? photo : secours, photo ? `photo de ${voisin.id}` : 'plan général, faute de mieux');
}
if (process.env.GITHUB_OUTPUT) appendFileSync(process.env.GITHUB_OUTPUT, `photos=${made > 0}\n`);
