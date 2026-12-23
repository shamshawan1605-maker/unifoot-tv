// Rubriques des actualités. « themes » relie la rubrique aux extraits vidéo de l'émission.
export const rubriques = [
  { slug: 'coupes', nom: 'Coupes', intro: "Coupe de France, coupes régionales et exploits des petits poucets.", themes: ['vie-des-clubs'] },
  { slug: 'championnats', nom: 'Championnats', intro: "Du National 1 au District : résultats, enjeux et transferts des clubs amateurs.", themes: ['vie-des-clubs'] },
  { slug: 'histoires', nom: 'Belles histoires', intro: "Les parcours, les bénévoles et les moments qui font aimer le foot amateur.", themes: ['benevoles', 'vie-des-clubs'] },
  { slug: 'violences', nom: 'Violences', intro: "Agressions, racisme, matchs arrêtés : les faits et les sanctions.", themes: ['arbitrage', 'parents'] },
  { slug: 'jeunes', nom: 'Jeunes', intro: "École de foot, Gambardella, formation : l'actu des jeunes joueurs et de leurs éducateurs.", themes: ['formation', 'educateurs', 'parents'] },
  { slug: 'feminines', nom: 'Féminines', intro: "Les équipes, les joueuses et les compétitions féminines.", themes: ['vie-des-clubs', 'formation'] },
  { slug: 'arbitrage', nom: 'Arbitrage', intro: "Arbitres et délégués : vocations, outils et vie sur le terrain.", themes: ['arbitrage'] },
  { slug: 'reglement', nom: 'Règlement et conseils', intro: "Licences, sanctions, sécurité, santé : ce qu'il faut savoir quand on est dans un club.", themes: ['educateurs', 'arbitrage'] },
  { slug: 'clubs', nom: 'Vie des clubs', intro: "Finances, terrains, projets et instances : le quotidien des clubs amateurs.", themes: ['vie-des-clubs', 'benevoles'] },
  { slug: 'futsal', nom: 'Futsal et cie', intro: "Futsal, futnet et eFoot côté amateur.", themes: ['vie-des-clubs'] },
];
export const rubriqueParSlug = new Map(rubriques.map((r) => [r.slug, r]));
