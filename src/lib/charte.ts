// Charte du contributeur : ce qu'il faut pour qu'un article soit publié, et ce qui le fait refuser.
// Affichée sur /contributeurs/, dans l'onglet « Écrire » de l'espace, et reprise dans l'accord de contribution.
export const charte: { e: string; t: string; d: string }[] = [
  { e: '⚽', t: 'Du foot amateur, rien d’autre', d: 'National 1 et en dessous, jeunes, féminines, futsal, arbitres, bénévoles. Pas de Ligue 1, de Ligue 2 ni de foot pro.' },
  { e: '👀', t: 'Du terrain', d: 'Ce que tu as vu, entendu, les gens que tu as rencontrés et leurs mots (des citations). Pas un texte d’opinion ou une fiche générale.' },
  { e: '✍️', t: 'Écrit par toi, avec tes mots', d: 'Jamais de copier-coller d’un autre média, et pas de texte généré par une IA envoyé tel quel.' },
  { e: '✅', t: 'Des faits vérifiés', d: 'Scores, noms, dates, divisions exacts. Ta source indiquée (club, district, témoin direct, document).' },
  { e: '🤝', t: 'Aucune attaque', d: 'Pas d’accusation, pas d’insulte, pas de règlement de comptes. Une affaire (violence, triche, conflit) seulement avec une décision officielle (district, ligue, justice) ou un communiqué, et en donnant la parole à chacun.' },
  { e: '🧒', t: 'Les mineurs protégés', d: 'Jamais le nom d’un mineur dans une affaire. Pas de photo d’un mineur reconnaissable sans l’accord de ses parents.' },
  { e: '🔍', t: 'La transparence', d: 'Tu dis si tu écris sur ton propre club. Aucun cadeau ni argent d’un club pour un article.' },
  { e: '📐', t: 'Le bon format', d: 'Un titre clair, un chapô d’une ou deux phrases, 250 à 600 mots, au moins une vraie photo, en version propre (sans signature ni logo écrit dessus), avec le nom du photographe en crédit : il s’affiche sous la photo. Un article à la fois.' },
];
export const refus: string[] = [
  'Un sujet de foot pro, ou sans lien avec le foot amateur.',
  'Un texte copié, ou généré par une IA sans travail personnel.',
  'Une accusation, une attaque ou une rumeur contre une personne, un club ou une instance.',
  'Des faits faux ou impossibles à vérifier.',
  'De la promotion : pour soi, un club, une liste, un candidat ou une entreprise.',
];
