// Régions et départements : utilisés pour classer les actus par lieu.
export const regions = {
  'auvergne-rhone-alpes': 'Auvergne-Rhône-Alpes', 'bourgogne-franche-comte': 'Bourgogne-Franche-Comté', 'bretagne': 'Bretagne',
  'centre-val-de-loire': 'Centre-Val de Loire', 'corse': 'Corse', 'grand-est': 'Grand Est', 'hauts-de-france': 'Hauts-de-France',
  'ile-de-france': 'Île-de-France', 'normandie': 'Normandie', 'nouvelle-aquitaine': 'Nouvelle-Aquitaine', 'occitanie': 'Occitanie',
  'pays-de-la-loire': 'Pays de la Loire', 'provence-alpes-cote-d-azur': "Provence-Alpes-Côte d'Azur", 'outre-mer': 'Outre-mer',
};
const d = (region, liste) => Object.entries(liste).map(([code, nom]) => [code, { nom, region }]);
export const departements = Object.fromEntries([
  ...d('auvergne-rhone-alpes', { '01': 'Ain', '03': 'Allier', '07': 'Ardèche', 15: 'Cantal', 26: 'Drôme', 38: 'Isère', 42: 'Loire', 43: 'Haute-Loire', 63: 'Puy-de-Dôme', 69: 'Rhône', 73: 'Savoie', 74: 'Haute-Savoie' }),
  ...d('bourgogne-franche-comte', { 21: "Côte-d'Or", 25: 'Doubs', 39: 'Jura', 58: 'Nièvre', 70: 'Haute-Saône', 71: 'Saône-et-Loire', 89: 'Yonne', 90: 'Territoire de Belfort' }),
  ...d('bretagne', { 22: "Côtes-d'Armor", 29: 'Finistère', 35: 'Ille-et-Vilaine', 56: 'Morbihan' }),
  ...d('centre-val-de-loire', { 18: 'Cher', 28: 'Eure-et-Loir', 36: 'Indre', 37: 'Indre-et-Loire', 41: 'Loir-et-Cher', 45: 'Loiret' }),
  ...d('corse', { '2A': 'Corse-du-Sud', '2B': 'Haute-Corse' }),
  ...d('grand-est', { '08': 'Ardennes', 10: 'Aube', 51: 'Marne', 52: 'Haute-Marne', 54: 'Meurthe-et-Moselle', 55: 'Meuse', 57: 'Moselle', 67: 'Bas-Rhin', 68: 'Haut-Rhin', 88: 'Vosges' }),
  ...d('hauts-de-france', { '02': 'Aisne', 59: 'Nord', 60: 'Oise', 62: 'Pas-de-Calais', 80: 'Somme' }),
  ...d('ile-de-france', { 75: 'Paris', 77: 'Seine-et-Marne', 78: 'Yvelines', 91: 'Essonne', 92: 'Hauts-de-Seine', 93: 'Seine-Saint-Denis', 94: 'Val-de-Marne', 95: "Val-d'Oise" }),
  ...d('normandie', { 14: 'Calvados', 27: 'Eure', 50: 'Manche', 61: 'Orne', 76: 'Seine-Maritime' }),
  ...d('nouvelle-aquitaine', { 16: 'Charente', 17: 'Charente-Maritime', 19: 'Corrèze', 23: 'Creuse', 24: 'Dordogne', 33: 'Gironde', 40: 'Landes', 47: 'Lot-et-Garonne', 64: 'Pyrénées-Atlantiques', 79: 'Deux-Sèvres', 86: 'Vienne', 87: 'Haute-Vienne' }),
  ...d('occitanie', { '09': 'Ariège', 11: 'Aude', 12: 'Aveyron', 30: 'Gard', 31: 'Haute-Garonne', 32: 'Gers', 34: 'Hérault', 46: 'Lot', 48: 'Lozère', 65: 'Hautes-Pyrénées', 66: 'Pyrénées-Orientales', 81: 'Tarn', 82: 'Tarn-et-Garonne' }),
  ...d('pays-de-la-loire', { 44: 'Loire-Atlantique', 49: 'Maine-et-Loire', 53: 'Mayenne', 72: 'Sarthe', 85: 'Vendée' }),
  ...d('provence-alpes-cote-d-azur', { '04': 'Alpes-de-Haute-Provence', '05': 'Hautes-Alpes', '06': 'Alpes-Maritimes', 13: 'Bouches-du-Rhône', 83: 'Var', 84: 'Vaucluse' }),
  ...d('outre-mer', { 971: 'Guadeloupe', 972: 'Martinique', 973: 'Guyane', 974: 'La Réunion', 976: 'Mayotte' }),
]);
