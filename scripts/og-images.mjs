// Copies des photos d'actu, refaites à chaque construction du site (dossiers ignorés par Git) :
//   og/    JPG 1200 × 630 pour l'aperçu des liens (Facebook ne lit pas le WebP)
//   mini/  WebP 640 px pour les listes et les cartes
//   moyen/ WebP 1080 px pour la grande photo sur téléphone (2 à 4 fois plus légère que l'originale)
import { readdir, readFile, stat, mkdir } from 'node:fs/promises';
import path from 'node:path';
import sharp from 'sharp';

const src = 'public/actualites';
const copies = {
  og: ['jpg', (i) => i.resize(1200, 630, { fit: 'cover' }).jpeg({ quality: 85 })],
  mini: ['webp', (i) => i.resize(640, 360, { fit: 'cover' }).webp({ quality: 74 })],
  moyen: ['webp', (i) => i.resize(1080, 1080, { fit: 'inside', withoutEnlargement: true }).webp({ quality: 72 })],
};
for (const d of Object.keys(copies)) await mkdir(path.join(src, d), { recursive: true });

// Les photos placées dans le texte (« -2.webp »…) ne s'affichent jamais dans une liste : aperçu de lien seulement
const principales = new Set();
for (const f of await readdir('src/content/actualites')) {
  if (!f.endsWith('.md')) continue;
  const m = (await readFile(`src/content/actualites/${f}`, 'utf8')).match(/^image:\s*["']?\/actualites\/([^\s"']+)/m);
  if (m) principales.add(m[1]);
}

const taches = [];
for (const f of await readdir(src)) {
  if (!/\.(webp|png|jpe?g)$/i.test(f)) continue;
  for (const [d, [ext, faire]] of Object.entries(copies)) {
    if (d !== 'og' && !principales.has(f)) continue;
    taches.push(async () => {
      const dest = path.join(src, d, f.replace(/\.(webp|png|jpe?g)$/i, `.${ext}`));
      const [a, b] = await Promise.all([stat(path.join(src, f)), stat(dest).catch(() => null)]);
      if (b && b.mtimeMs >= a.mtimeMs) return;
      await faire(sharp(path.join(src, f))).toFile(dest);
    });
  }
}
await Promise.all(Array.from({ length: 4 }, async () => { for (let t; (t = taches.shift()); ) await t(); }));
