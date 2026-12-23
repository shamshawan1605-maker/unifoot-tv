// Repère une image « plan général » (plusieurs caméras dans la même image) : l'accueil veut une personne bien cadrée.
// Une couture nette traverse alors l'image en son milieu (haut/bas ou gauche/droite).
import sharp from 'sharp';
const W = 320, H = 180;
/** Part de la ligne (0 à 1) où l'image change brusquement, comparée aux lignes voisines */
function couture(px, vertical) {
  const long = vertical ? H : W, large = vertical ? W : H, milieu = large / 2;
  const v = (a, b) => (vertical ? px[a * W + b] : px[b * W + a]); // a : le long de la couture, b : en travers
  let mieux = 0;
  for (let m = milieu - 3; m <= milieu + 3; m++) {
    let n = 0;
    for (let a = 0; a < long; a++) {
      const saut = Math.abs(v(a, m - 1) - v(a, m + 1));
      const autour = [-9, -7, -5, 5, 7, 9].map((d) => Math.abs(v(a, m + d - 1) - v(a, m + d + 1))).sort((x, y) => x - y)[3];
      if (saut > 18 && saut > autour * 2) n++;
    }
    mieux = Math.max(mieux, n / long);
  }
  return mieux;
}
export async function scoreMulti(image) {
  const px = await sharp(image).resize(W, H, { fit: 'fill' }).greyscale().raw().toBuffer();
  return Math.max(couture(px, false), couture(px, true));
}
/** true si l'image contient plusieurs caméras */
export const planMultiple = async (image) => (await scoreMulti(image)) > 0.5;
