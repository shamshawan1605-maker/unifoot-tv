// Photo de l'émission pour chaque nouvel épisode qui n'en a pas encore :
// image tirée de la vidéo elle-même (plan du plateau, sans le texte de la miniature YouTube).
// RÈGLE : une seule personne bien cadrée, l'invité si possible. Jamais de plan double ou triple, jamais de bandeau ni de logo.
// Si rien ne convient, pas de photo du tout : l'accueil montre alors la miniature YouTube de l'épisode.
// Une photo déposée à la main dans public/photos/<id>.* reste prioritaire et n'est jamais remplacée.
import { readFile, writeFile, readdir } from 'node:fs/promises';
import { appendFileSync } from 'node:fs';
import sharp from 'sharp';
import { planMultiple } from './lib/plan-multiple.mjs';
import { photoPersonne, photoDuPlanDouble } from './lib/plan-personne.mjs';

const DIR = 'public/photos';
const DAYS = 21;
const have = new Set((await readdir(DIR)).map((f) => f.replace(/\.(jpe?g|webp|png)$/i, '')));
const data = JSON.parse(await readFile('data/content.json', 'utf8'));
const since = Date.now() - DAYS * 86_400_000;
const emissions = data.videos.filter((v) => v.kind !== 'short' && v.durationSec >= 600);
const todo = emissions.filter((v) => new Date(v.publishedAt).getTime() >= since && !have.has(v.id))
  .sort((a, b) => a.publishedAt.localeCompare(b.publishedAt)); // du plus ancien au plus récent : la photo d'un épisode peut servir au suivant

// Images que YouTube extrait de la vidéo (milieu, début, fin). Les petites ne servent que s'il n'y a pas de grande.
const YT = process.env.YTIMG || 'https://i.ytimg.com';
const GRANDES = ['maxres2', 'maxres1', 'maxres3'], PETITES = ['sd2', 'sd1', 'sd3', 'hq2'];
const ecrire = async (v, buf, d) => { await writeFile(`${DIR}/${v.id}.webp`, buf); have.add(v.id); made++; console.log(`Photo ${v.id} (${d}) : ${v.title}`); };
/** Le mercredi qui ouvre la semaine de diffusion : l'invité est le même du mercredi au dimanche */
const semaine = (v) => { const d = new Date(new Date(v.publishedAt).getTime() + 3_600_000); d.setUTCDate(d.getUTCDate() - ((d.getUTCDay() + 4) % 7)); return d.toISOString().slice(0, 10); };

let made = 0;
for (const v of todo) {
  const bons = [], doubles = [];
  for (const f of [...GRANDES, ...PETITES]) {
    if (f === PETITES[0] && (bons.length || doubles.length)) break;
    try {
      const r = await fetch(`${YT}/vi/${v.id}/${f}.jpg`);
      if (!r.ok) continue;
      const buf = Buffer.from(await r.arrayBuffer());
      const m = await sharp(buf).metadata();
      if ((m.width ?? 0) < 600) continue; // image de remplacement de YouTube
      // Les formats sd/hq (4:3) ont des bandes noires : on les retire. Une image déjà en 16:9 reste entière.
      const large = Math.abs(m.width / m.height - 16 / 9) < 0.03;
      const img = await (large ? sharp(buf) : sharp(buf).trim({ threshold: 20 })).resize(1280, 720, { fit: 'cover' }).webp({ quality: 92 }).toBuffer();
      if (await planMultiple(img)) { doubles.push([f, img]); continue; }
      // Rien si personne n'est cadrable seul, ou si la détection manque : mieux vaut la miniature YouTube qu'un plan à deux
      const p = await photoPersonne(img);
      if (p) bons.push({ f, ...p });
    } catch (e) { console.warn(v.id, f, String(e)); }
  }
  bons.sort((a, b) => b.note - a.note);
  if (bons.length) { await ecrire(v, bons[0].photo, bons[0].f); continue; }
  // Que des plans à plusieurs caméras : on ne garde que la case de l'invité…
  const cases = [];
  for (const [f, img] of doubles) { const c = await photoDuPlanDouble(img).catch(() => null); if (c) cases.push({ f, ...c }); }
  cases.sort((a, b) => b.note - a.note);
  if (cases.length) { await ecrire(v, cases[0].photo, `${cases[0].f}, case de l'invité`); continue; }
  // … sinon la photo d'un autre épisode de la même semaine, où l'invité est le même
  const voisin = emissions.find((x) => x.id !== v.id && x.show === v.show && have.has(x.id) && semaine(x) === semaine(v));
  const photo = voisin && await readFile(`${DIR}/${voisin.id}.webp`).catch(() => null);
  if (photo && !(await planMultiple(photo))) await ecrire(v, photo, `photo de ${voisin.id}`);
  else console.log(`Pas de photo correcte pour ${v.id} : miniature YouTube sur l'accueil`);
}
if (process.env.GITHUB_OUTPUT) appendFileSync(process.env.GITHUB_OUTPUT, `photos=${made > 0}\n`);
