// Choisit et cadre UNE personne dans une image de l'émission : jamais deux visages côte à côte, jamais le bandeau ni les logos.
// La caméra de l'invité (mur de pierre à droite) passe avant celle des chroniqueurs, et la personne la plus proche est l'invité.
import { execFileSync } from 'node:child_process';
import { writeFileSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';
import sharp from 'sharp';

const ICI = dirname(fileURLToPath(import.meta.url));
let pret; // OpenCV n'est installé que s'il y a vraiment une photo à faire
function outil() {
  if (pret !== undefined) return pret;
  const ok = () => { try { execFileSync('python3', ['-c', 'import cv2'], { stdio: 'ignore' }); return true; } catch { return false; } };
  if (!ok()) try { execFileSync('python3', ['-m', 'pip', 'install', '--quiet', '--user', '--break-system-packages', 'opencv-python-headless==4.12.0.88'], { stdio: 'ignore', timeout: 180_000 }); } catch { /* on fera sans */ }
  if (!(pret = ok())) console.warn('Détection de visage indisponible : pas de nouvelle photo cette fois, le prochain passage réessaiera');
  return pret;
}

/** Visages de l'image, du plus grand au plus petit (positions de 0 à 1) ; null si l'outil manque */
export async function visages(image) {
  if (!outil()) return null;
  const f = join(tmpdir(), `visage-${process.pid}.jpg`);
  try {
    writeFileSync(f, await sharp(image).jpeg({ quality: 95 }).toBuffer());
    return JSON.parse(execFileSync('python3', [join(ICI, 'visages.py'), f], { encoding: 'utf8', stdio: ['ignore', 'pipe', 'ignore'] }));
  } catch { return null; } finally { rmSync(f, { force: true }); }
}

/** Caméra de l'invité : à droite de l'image il y a le mur de pierre (plein de détails) ; côté chroniqueurs, le mur est lisse */
async function cameraInvite(image) {
  const L = 640, H = 360, px = await sharp(image).resize(L, H, { fit: 'fill' }).greyscale().raw().toBuffer();
  let s = 0, n = 0;
  for (let y = Math.round(H * 0.2); y < H * 0.4; y++) for (let x = Math.round(L * 0.88); x < L * 0.99; x++) {
    s += Math.abs(px[y * L + x] - px[y * L + x + 1]) + Math.abs(px[y * L + x] - px[(y + 1) * L + x]); n++;
  }
  return s / n > 4;
}

const borne = (v, a, b) => Math.min(Math.max(v, a), Math.max(a, b));

/** Cadre 16:9 autour de la personne la plus proche : sans l'autre visage, sans le bandeau du bas, sans les logos du haut */
export function cadre(liste) {
  const [p, ...autres] = liste;
  const gros = autres.filter((v) => v.h > p.h * 0.3);
  const gauche = Math.max(0, ...gros.filter((v) => v.x < p.x).map((v) => v.x + v.l * 0.75));
  const droite = Math.min(1, ...gros.filter((v) => v.x > p.x).map((v) => v.x - v.l * 0.75));
  if (droite - gauche < 0.44) return null; // les deux personnes sont trop proches pour être séparées
  const essai = (g, d) => {
    const t = Math.min(Math.max(p.h / 0.42, 0.5), 0.8, d - g);
    const y = borne(Math.min(p.y - t * 0.45, p.y - p.h * 0.85 - 0.02), 0, 0.83 - t);
    return { x: borne(p.x - t * 0.5, g, d - t), y, t };
  };
  // Logos en haut de l'image : UNIFOOT TV à droite, partenaire à gauche. On les évite dès que la place le permet.
  const c = essai(gauche, droite);
  if (c.y >= 0.17) return c;
  const g = Math.max(gauche, 0.09), d = Math.min(droite, 0.86);
  const tient = (a, b) => b - a >= 0.46 && p.x - p.l * 0.8 > a && p.x + p.l * 0.8 < b;
  if (tient(g, d)) return essai(g, d);
  return tient(gauche, d) ? essai(gauche, d) : c;
}

const decouper = async (image, c) => {
  const { width: w, height: h } = await sharp(image).metadata();
  const left = Math.round(c.x * w), top = Math.round(c.y * h);
  return sharp(image).extract({ left, top, width: Math.min(Math.floor(c.t * w), w - left), height: Math.min(Math.floor(c.t * h), h - top) })
    .resize(1280, 720, { fit: 'cover', kernel: 'lanczos3' }).sharpen({ sigma: 0.8 }).webp({ quality: 86 }).toBuffer();
};

/**
 * Plan double (deux caméras côte à côte) : l'invité est dans la case de gauche, on ne garde que lui.
 * On s'arrête un peu avant le bord droit de la case, où dépasse souvent le visage du voisin. null si ce n'est pas possible.
 */
export async function photoDuPlanDouble(image) {
  const liste = await visages(image);
  const p = (liste || []).find((v) => v.x < 0.4 && v.h > 0.18 && v.y > 0.25 && v.y < 0.62);
  if (!p) return null; // plan triple : tout le monde est trop petit
  const droite = Math.min(0.45, ...liste.filter((v) => v !== p && v.x > p.x && v.x < 0.52 && v.h > 0.06).map((v) => v.x - v.l * 0.75));
  const t = Math.min(0.44, droite - 0.008);
  if (t < 0.38 || p.x + p.l * 0.7 > droite) return null;
  const photo = await decouper(image, { x: borne(p.x - t * 0.5, 0.008, droite - t), y: borne(p.y - t * 0.45, 0.17, 0.77 - t), t });
  return { photo, note: p.h };
}

/** Photo d'une seule personne, avec une note (plus elle est haute, mieux c'est) ; null si personne n'est bien cadrable, undefined si l'outil manque */
export async function photoPersonne(image) {
  const liste = await visages(image);
  if (!liste) return undefined;
  const nets = liste.filter((v) => v.h > 0.12);
  const c = nets.length ? cadre(nets) : null;
  if (!c) return null;
  return { photo: await decouper(image, c), note: (await cameraInvite(image) ? 2 : 0) + nets[0].face, cadre: c, visages: nets.length };
}
