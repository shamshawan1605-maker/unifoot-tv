// Parties de Kick in the Foot qui ne sortiront pas une semaine donnée.
// semaine = date du mercredi de la semaine (AAAA-MM-JJ)
// parties : 3 = Avant-match, 4 = Première période, 5 = Deuxième période, 6 = Prolongations
// La case affiche alors « Pas de diffusion cette semaine » au lieu de « À venir ».
export const sansDiffusion: { semaine: string; parties: (3 | 4 | 5 | 6)[] }[] = [
  { semaine: '2026-12-09', parties: [6] }, // pas de Prolongations cette semaine
];
