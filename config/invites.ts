// Les invités passés sur UNIFOOT TV (bandeau « Ils sont passés chez UNIFOOT TV » de l'accueil).
// Chaque invité renvoie vers son émission (identifiant de la vidéo YouTube).
// Photo portrait : mets un fichier dans public/invites/ (ex. public/invites/wilo-footix.webp, format vertical 3:4)
// et indique-le dans photo. Sans photo, c'est la photo de l'épisode (public/photos/) ou la miniature YouTube qui s'affiche.
// Le rôle reprend uniquement ce qui est dit dans le titre de l'émission.

export interface Invite {
  name: string;
  role?: string;
  video: string;
  photo?: string;
  /** Lien du clic (sinon : la page de l'émission sur le site) */
  link?: string;
}

export const invites: Invite[] = [
  { name: 'Souleymane Cissé', role: 'Coach des U19 Nationaux du Racing CFF', video: 'ZZDJqYUn5Z8', photo: '/invites/souleymane-cisse.webp', link: 'https://www.youtube.com/watch?v=ZZDJqYUn5Z8' },
  { name: 'Kévin Gallou', role: 'Coach des U19 Nationaux du FC Versailles', video: 'mNcnI4gb4bE', photo: '/invites/kevin-gallou.webp', link: 'https://www.youtube.com/watch?v=mNcnI4gb4bE' },
  { name: 'Mohamed Sissako', role: 'Formé au FC Lorient', video: 'su31wdK0fLA', photo: '/invites/mohamed-sissako.webp', link: 'https://www.youtube.com/watch?v=su31wdK0fLA' },
  { name: 'Sylvain De Wirdt', role: '20 ans dans le football espagnol', video: 'hOZ-fENkFoE', photo: '/invites/sylvain-de-wirdt.webp', link: 'https://www.youtube.com/watch?v=hOZ-fENkFoE' },
  { name: 'Wilo Footix', role: 'Arbitre et créateur de contenu', video: 'p9Acoe81iAE', photo: '/invites/wilo-footix.webp', link: 'https://www.youtube.com/watch?v=p9Acoe81iAE' },
  { name: 'Gauthier Diafutua', role: 'Ancien pro passé par Watford', video: 'Oun_cmc9KhY' },
  { name: 'Santiago Cucci', role: 'Président de l’Aviron Bayonnais FC', video: 'hsDgxLIhlmw' },
  { name: 'Nicolas Maurice-Belay', role: 'Ancien pro (Monaco, Sochaux, Bordeaux)', video: '1ciBWk1oK0c', photo: '/invites/nicolas-maurice-belay.webp', link: 'https://www.youtube.com/watch?v=1ciBWk1oK0c&t=2913s' },
  { name: 'Sambou Tati', role: 'Président du Roissy FC', video: '5Eg9G9zh3XE', photo: '/invites/sambou-tati.webp' },
  { name: 'Emmanuel Dorado', role: 'Sainte-Geneviève FC', video: 'X4dpWkIbFJA', photo: '/invites/emmanuel-dorado.webp', link: 'https://www.youtube.com/watch?v=X4dpWkIbFJA&t=2777s' },
  { name: 'Boulaya', video: 'O5Zbz6sV52c', photo: '/invites/boulaya.webp', link: 'https://www.youtube.com/watch?v=O5Zbz6sV52c&t=26s' },
  { name: 'Romain', role: 'Arrêt Flash', video: 'v4QIAYF9hV4', photo: '/invites/romain-bontaz.webp', link: 'https://www.youtube.com/watch?v=v4QIAYF9hV4' },
  { name: 'Alexis Lefebvre', video: '6wa0xC6JVqI', photo: '/invites/alexis-lefebvre.webp', link: 'https://www.youtube.com/watch?v=6wa0xC6JVqI&t=130s' },
  { name: 'Oussama Moueddene', role: 'Coach U17 National de Montrouge', video: 'lG51nKqw8Aw', photo: '/invites/oussama-moueddene.webp', link: 'https://www.youtube.com/watch?v=lG51nKqw8Aw&t=1427s' },
  { name: 'Fabio Frasconi', role: 'U19 National', video: 'sUAM1QH1wFU', photo: '/invites/fabio-frasconi.webp' },
  { name: 'Baptiste Monveneur', video: 'J679xfI93t0', photo: '/invites/baptiste-monveneur.webp', link: 'https://www.youtube.com/watch?v=J679xfI93t0&t=13s' },
  { name: 'Kaou Diallo', role: 'Responsable préformation au PSG', video: 'h-J8Fzf5dUg', photo: '/invites/kaou-diallo.webp', link: 'https://www.youtube.com/watch?v=h-J8Fzf5dUg&t=8842s' },
  { name: 'Nadim Saïd', role: 'De Clairefontaine à la Ligue 2', video: 'pT1ISQbEcKw', photo: '/invites/nadim-said.webp', link: 'https://www.youtube.com/watch?v=pT1ISQbEcKw&t=4223s' },
  { name: 'Teddy Bartouche-Selbonne', role: 'Gardien en Ligue 2', video: 'VZCpLxeNmUE', photo: '/invites/teddy-bartouche-selbonne.webp', link: 'https://www.youtube.com/watch?v=VZCpLxeNmUE&t=2s' },
  { name: 'Patrice Ribaton', role: 'Institut international Sadio Mané', video: 'HGKzHbZ3dVU', photo: '/invites/patrice-ribaton.webp', link: 'https://www.youtube.com/watch?v=HGKzHbZ3dVU&t=2500s' },
  { name: 'Hassan Baillon', role: 'Président de club', video: '8vg0jnjg3JE' },
  { name: 'Jasmine Cherchali', role: 'Football ghanéen', video: 'aN87fPkn5FA', photo: '/invites/jasmine-cherchali.webp', link: 'https://www.youtube.com/watch?v=aN87fPkn5FA&t=332s' },
  { name: 'Ousmane Diaby', role: 'Directeur technique de l’ES Nanterre', video: 'sRCapZvROEM', photo: '/invites/ousmane-diaby.webp', link: 'https://www.youtube.com/watch?v=sRCapZvROEM&t=4033s' },
  { name: 'Bakary Sylla', role: 'Coach U17 National de Montfermeil', video: 'v-D0tKlJeJ4', photo: '/invites/bakary-sylla.webp', link: 'https://www.youtube.com/watch?v=v-D0tKlJeJ4&t=5418s' },
  { name: 'Rafik Masmoudi', role: 'Santé du sportif', video: 'LEnUyKq5yEg' },
  { name: 'Samy Guenfoud', role: 'FC Montreuil', video: 'ACqtc0FIJiY', photo: '/invites/samy-guenfoud.webp', link: 'https://www.youtube.com/watch?v=ACqtc0FIJiY&t=24s' },
  { name: 'Alexandre Lafitte', role: 'Entraîneur champion à 28 ans', video: 'aecg1tCuiCw', photo: '/invites/alexandre-lafitte.webp', link: 'https://www.youtube.com/watch?v=aecg1tCuiCw&t=185s' },
  { name: 'Siné', role: 'FC 93', video: '8fwOMO2Auko', photo: '/invites/sine-fc93.webp', link: 'https://www.youtube.com/watch?v=8fwOMO2Auko&t=6881s' },
  { name: 'Kevin', role: 'FC 93', video: '8fwOMO2Auko', photo: '/invites/kevin-fc93.webp', link: 'https://www.youtube.com/watch?v=8fwOMO2Auko&t=6881s' },
  { name: 'Karim Mazeghrane', role: 'Adjoint N2 du FC 93', video: 'Rh76HVm7emM', photo: '/invites/karim-mazeghrane.webp', link: 'https://www.youtube.com/watch?v=Rh76HVm7emM&t=11s' },
  { name: 'Stevens', role: 'Coach U17 National de Brétigny', video: '-7Q6hEi2hiE', photo: '/invites/stevens-bretigny.webp', link: 'https://www.youtube.com/watch?v=-7Q6hEi2hiE&t=14s' },
  { name: 'Mohamed Segueni', role: 'Agent FFF', video: 'TdWJqqwuCpU', photo: '/invites/mohamed-segueni.webp', link: 'https://www.youtube.com/watch?v=TdWJqqwuCpU&t=5606s' },
  { name: 'Fanny Roussel', role: 'Nutrition et hygiène de vie des jeunes', video: 'eJBT5pYwDDY', photo: '/invites/fanny-roussel.webp', link: 'https://www.youtube.com/watch?v=eJBT5pYwDDY&t=9298s' },
  { name: 'Hassoun Camara', role: 'CF Montréal', video: '9YIkfAuQaQ0', photo: '/invites/hassoun-camara.webp', link: 'https://www.youtube.com/watch?v=9YIkfAuQaQ0&t=44s' },
  { name: 'Marinos Papageorgopoulos', role: 'Directeur technique de l’Académie du CF Montréal', video: 'aXXdX76j0OA', photo: '/invites/marinos-papageorgopoulos.webp', link: 'https://www.youtube.com/watch?v=aXXdX76j0OA&t=45s' },
  { name: 'Ludovic Baal', role: 'Ancien pro (Lens, Rennes, Brest)', video: '3SYbuYS-zq4', photo: '/invites/ludovic-baal.webp', link: 'https://www.youtube.com/watch?v=3SYbuYS-zq4&t=300s' },
  { name: 'Ismaël Bamba', role: 'Du Paris FC à Villejuif', video: 'GHIhYpBtXKs', photo: '/invites/ismael-bamba.webp', link: 'https://www.youtube.com/watch?v=GHIhYpBtXKs&t=3481s' },
  { name: 'Mohamed Tazamoucht', role: 'Entraîneur en Île-de-France', video: 'N_mH0lAhhM0', photo: '/invites/mohamed-tazamoucht.webp', link: 'https://www.youtube.com/watch?v=N_mH0lAhhM0&t=5191s' },
  { name: 'Petrus Florian', role: 'Fondateur de l’association Petrus Flo', video: 'HxIGzyNN4O0', photo: '/invites/petrus-florian.webp', link: 'https://www.youtube.com/watch?v=HxIGzyNN4O0&t=2796s' },
  { name: 'Ludo da Silva', role: 'Fondateur de la Football School Academy', video: '3Wx8kGq6HcE', photo: '/invites/ludo-da-silva.webp', link: 'https://www.youtube.com/watch?v=3Wx8kGq6HcE&t=3268s' },
  { name: 'Nicolas Khamsopha', role: 'Réalisateur de « Projet 2036 »', video: 'mUrtBPnCuw0', photo: '/invites/nicolas-khamsopha.webp', link: 'https://www.youtube.com/watch?v=mUrtBPnCuw0&t=1270s' },
  { name: 'Mamadou Diakité', role: 'Ancien pro, formé à Caen', video: '1VOrpNQUb-4', photo: '/invites/mamadou-diakite.webp', link: 'https://www.youtube.com/watch?v=1VOrpNQUb-4&t=2201s' },
  { name: 'Kevin Goba', role: 'Ancien pro (Châteauroux)', video: 'suw6AzjvoXE', photo: '/invites/kevin-goba.webp', link: 'https://www.youtube.com/watch?v=suw6AzjvoXE&t=4114s' },
  { name: 'Benjamin Morel', role: 'Coach N2 de l’AS Villers-Houlgate', video: 'nrbWDuq4zws', photo: '/invites/benjamin-morel.webp', link: 'https://www.youtube.com/watch?v=nrbWDuq4zws&t=66s' },
  { name: 'Yacoub Yassine', role: 'Entraîneur de l’US Chantilly', video: 'glIkdFI_Jdo', photo: '/invites/yacoub-yassine.webp', link: 'https://www.youtube.com/watch?v=glIkdFI_Jdo&t=578s' },
  { name: 'Chardel Makaya', role: 'Formé au Havre AC', video: 'glIkdFI_Jdo', photo: '/invites/chardel-makaya.webp', link: 'https://www.youtube.com/watch?v=glIkdFI_Jdo&t=578s' },
  { name: 'Marc Bascol-Munuera', video: 'Xg4dipLTXbo', photo: '/invites/marc-bascol-munuera.webp', link: 'https://www.youtube.com/watch?v=Xg4dipLTXbo&t=1s' },
  { name: 'Raymond Domenech', role: 'Ancien sélectionneur de l’équipe de France', video: '08uQBnGleeU', photo: '/invites/raymond-domenech.webp', link: 'https://www.youtube.com/watch?v=08uQBnGleeU&t=1401s' },
  { name: 'Florentin Pogba', role: 'Footballeur professionnel', video: '4VV1qqZP0SA', photo: '/invites/florentin-pogba.webp', link: 'https://www.youtube.com/watch?v=4VV1qqZP0SA&t=5360s' },
  { name: 'Cyrille Dolce', role: 'Éducateur U15 de l’OL', video: 'baE7JyC3O3E', photo: '/invites/cyrille-dolce.webp', link: 'https://www.youtube.com/watch?v=baE7JyC3O3E&t=2235s' },
  { name: 'Nasser Larguet', role: 'Invité de L’Entre 2', video: '7OTcr_ng22o', photo: '/invites/nasser-larguet.webp', link: 'https://www.youtube.com/watch?v=7OTcr_ng22o&t=6s' },
  { name: 'Coach Mamad', role: 'Coach et créateur de contenu', video: 'DzJbUail5TI', photo: '/invites/coach-mamad.webp', link: 'https://www.youtube.com/watch?v=DzJbUail5TI&t=5182s' },
  { name: 'Patrick La Spina', role: 'Entraîneur technique (Foot-Lab)', video: 'XtCm0UHqn48', photo: '/invites/patrick-la-spina.webp', link: 'https://www.youtube.com/watch?v=XtCm0UHqn48&t=2411s' },
  { name: 'Gaël Diarra', role: 'Coach U16 R1 de l’ES Nanterre', video: 'RZ63ZCUK-yo', photo: '/invites/gael-diarra.webp', link: 'https://www.youtube.com/watch?v=RZ63ZCUK-yo&t=4s' },
  { name: 'Sami Benchebana', role: 'Identification des talents chez Footsider', video: 'rgUT3FG6yuU', photo: '/invites/sami-benchebana.webp', link: 'https://www.youtube.com/watch?v=rgUT3FG6yuU&t=3860s' },
  { name: 'Wesley Ngo Baheng', role: 'Ancien pro à Newcastle', video: 'QZFxU3CdqxI', photo: '/invites/wesley-ngo-baheng.webp', link: 'https://www.youtube.com/watch?v=QZFxU3CdqxI&t=1531s' },
  { name: 'Laurent Fellous', role: 'Avocat en droit du sport', video: 'zgUvz0RdTZU', photo: '/invites/laurent-fellous.webp', link: 'https://www.youtube.com/watch?v=zgUvz0RdTZU&t=11s' },
  { name: 'Frédéric Advice-Desruisseaux', role: 'Ex-coach du Paris 13 Atletico (N2)', video: 'jfatOAWbNZ4', photo: '/invites/frederic-advice-desruisseaux.webp', link: 'https://www.youtube.com/watch?v=jfatOAWbNZ4&t=5874s' },
  { name: 'Angelo Michaud', role: 'Recruteur de l’En Avant Guingamp', video: 'RX7X2JazkpQ', photo: '/invites/angelo-michaud.webp', link: 'https://www.youtube.com/watch?v=RX7X2JazkpQ&t=1s' },
  { name: 'Samy Mandessi-Bell', role: 'Coach U17 National de Montrouge FC 92', video: 'TYzv5Ka2Wd8', photo: '/invites/samy-mandessi-bell.webp', link: 'https://www.youtube.com/watch?v=TYzv5Ka2Wd8&t=2024s' },
  { name: 'Laurent Édriat', role: 'Coach mental', video: 'IZB_6o68dNc', photo: '/invites/laurent-edriat.webp', link: 'https://www.youtube.com/watch?v=IZB_6o68dNc&t=200s' },
  { name: 'Eduardo Moreira', role: 'US Créteil Lusitanos', video: 'hXtk6iq_ZX4' },
  { name: 'Emmanuel Trégoat', video: 'ipWYwxavW8w' },
  { name: 'Himed Hamma', role: 'Entraîneur et recruteur du DFCO', video: '01NRbe6cioA' },
  { name: 'Yacine Hamened', video: 'rt8yqZUBwDI' },
];
