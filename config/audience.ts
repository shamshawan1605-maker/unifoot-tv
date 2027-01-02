// Chiffres d'audience. Mis à jour automatiquement chaque jour depuis Metricool (scripts/update-audience.mjs).
// Ces chiffres sont affichés tels quels : n'y mets que des données vérifiées.

export const audienceUpdatedAt = '2027-01';

// Vues : Instagram + Facebook + YouTube sur les 30 derniers jours (Metricool, 1 janv. 2027)
export const audienceHighlights = [
  { value: '11 M', label: 'vues par mois sur nos réseaux' },
  { value: '227 K', label: 'abonnés sur nos réseaux' },
];

// Abonnés par réseau (source : Metricool, 1 janv. 2027)
export const audienceByNetwork = [
  { network: 'TikTok', value: '119 K' },
  { network: 'Facebook', value: '57 K' },
  { network: 'Instagram', value: '29 K' },
  { network: 'YouTube', value: '18 K' },
  { network: 'X', value: '3,6 K' },
  { network: 'LinkedIn', value: '1,2 K' },
];
