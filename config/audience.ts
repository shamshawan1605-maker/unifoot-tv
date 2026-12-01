// Chiffres d'audience. Mis à jour automatiquement chaque jour depuis Metricool (scripts/update-audience.mjs).
// Ces chiffres sont affichés tels quels : n'y mets que des données vérifiées.

export const audienceUpdatedAt = '2026-11';

// Vues : Instagram + Facebook + YouTube sur les 30 derniers jours (Metricool, 30 nov. 2026)
export const audienceHighlights = [
  { value: '8,2 M', label: 'vues par mois sur nos réseaux' },
  { value: '222 K', label: 'abonnés sur nos réseaux' },
];

// Abonnés par réseau (source : Metricool, 30 nov. 2026)
export const audienceByNetwork = [
  { network: 'TikTok', value: '118 K' },
  { network: 'Facebook', value: '55 K' },
  { network: 'Instagram', value: '27 K' },
  { network: 'YouTube', value: '18 K' },
  { network: 'X', value: '3,4 K' },
  { network: 'LinkedIn', value: '1,1 K' },
];
