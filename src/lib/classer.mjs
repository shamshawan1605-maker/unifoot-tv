// Classement automatique d'une actu (rubrique + lieu) à partir de son titre et de son texte.
// Sert aux nouveaux articles ; une rubrique ou un lieu écrit dans la fiche de l'article passe toujours en premier.
import { departements, regions } from '../../config/lieux.mjs';
const net = (s) => String(s || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[’`]/g, "'").toLowerCase();
const R = [
  ['futsal', /futsal|futnet|ecoupe|e-?foot\b/],
  ['feminines', /feminin|joueuse|footballeuse/],
  ['arbitrage', /gopro|devenir arbitre|delegue de district|arbitre international|vocations? .*arbitr|soutien.*arbitres/],
  ['violences', /violen|agress|racis|insult|menace|bagarre|frappe par|mortier|couteau|plainte|jet de |match arrete|discrimin|hospitalis|ans de suspension|mois de suspension|affaires disciplinaires/],
  ['coupes', /coupe|32es|16es|8e tour|7e tour|petit poucet/],
  ['reglement', /reglement|suspension|disciplin|obligation|licence|assurance|droits?\b|arrete municipal|defibrillateur|buvette|lois du jeu|footclubs|securite|certificat|blessure|synthetique|treve hivernale/],
  ['jeunes', /gambardella|\bu ?(6|7|8|9|1\d)s?\b|ecole de foot|formation|educateur|jeunes?\b|enfants?\b|tournoi/],
  ['championnats', /national [123]|\bn[123]\b|regional [123]|\br[123]\b|\bd[1-5]\b|departemental|derby|journee|championnat|leader|classement/],
  ['clubs', /dncg|district|ligue|fff\b|financ|budget|president|subvention|stade|terrain/],
  ['histoires', /parcours|histoire|benevole|passion|reve|anniversaire|noel|telethon/],
];
export function classerRubrique(titre, chapo = '', texte = '') {
  const t = net(titre), c = net(chapo), x = net(texte).slice(0, 2500);
  let best = 'clubs', max = 0;
  R.forEach(([slug, re], i) => {
    const g = new RegExp(re.source, 'g');
    const s = Math.min(2, (t.match(g) || []).length) * 6 + Math.min(2, (c.match(g) || []).length) * 2 + Math.min(4, (x.match(g) || []).length) * 0.5 - i * 0.1;
    if (s > max) { max = s; best = slug; }
  });
  return best;
}
const ambigus = new Set(['Loire', 'Nord', 'Lot', 'Manche', 'Vienne', 'Paris', 'Var', 'Cher', 'Eure', 'Aube', 'Jura', 'Rhône', 'Indre', 'Ain', 'Aude', 'Landes', 'Oise', 'Somme', 'Orne', 'Marne', 'Drôme', 'Tarn', 'Meuse', 'Moselle', 'Savoie', 'Gard', 'Gers']);
const mot = (nom) => new RegExp(`(?<![\\w-])${net(nom).replace(/[-' ]/g, "[-' ]")}(?![\\w-])`, 'g');
/** Lieu sûr seulement : un département (ou une région) nettement plus cité que les autres. Sinon rien. */
export function classerLieu(titre, chapo = '', texte = '', regionDonnee = '') {
  const tout = `${net(titre)} . ${net(titre)} . ${net(chapo)} . ${net(texte)}`;
  const compte = Object.entries(departements).map(([code, d]) => {
    let n = 0;
    for (const m of tout.matchAll(mot(d.nom))) {
      if (ambigus.has(d.nom) && !/(district|departement|coupe) (de la |de l'|du |des |de |d')$|\((la |le |l')?$/.test(tout.slice(Math.max(0, m.index - 24), m.index))) continue;
      n++;
    }
    return [code, n];
  }).filter((x) => x[1]).sort((a, b) => b[1] - a[1]);
  if (compte.length && compte[0][1] >= 2 && (!compte[1] || compte[0][1] >= compte[1][1] * 2)) return { region: departements[compte[0][0]].region, dept: compte[0][0] };
  const donnee = net(regionDonnee);
  if (donnee) for (const [slug, nom] of Object.entries(regions)) if (donnee.includes(net(nom)) || donnee.replace(/[^a-z]+/g, '-').includes(slug)) return { region: slug };
  const r = Object.entries(regions).map(([slug, nom]) => [slug, (tout.match(mot(nom)) || []).length]).filter((x) => x[1]).sort((a, b) => b[1] - a[1]);
  if (r.length && r[0][1] >= 2 && (!r[1] || r[0][1] >= r[1][1] * 2)) return { region: r[0][0] };
  return {};
}
