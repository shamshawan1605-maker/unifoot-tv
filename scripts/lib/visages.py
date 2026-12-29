#!/usr/bin/env python3
"""Repère les visages d'une image : position, taille, et si la personne est de face.
Usage : python3 visages.py image.jpg  ->  JSON, du visage le plus grand au plus petit (positions de 0 à 1).
Modèle : YuNet (OpenCV Zoo, licence MIT). Aucune reconnaissance : on ne sait pas QUI est sur l'image."""
import json, os, sys
import cv2
img = cv2.imread(sys.argv[1])
h, w = img.shape[:2]
det = cv2.FaceDetectorYN.create(os.path.join(os.path.dirname(os.path.abspath(__file__)), 'visages.onnx'), '', (w, h), 0.7, 0.3, 50)
_, r = det.detect(img)
out = []
for f in (r if r is not None else []):
    x, y, fw, fh = map(float, f[:4])
    oeil_d, oeil_g, nez = float(f[4]), float(f[6]), float(f[8])
    ecart = abs(oeil_g - oeil_d) or 1e-6
    # 1 = de face (nez entre les deux yeux), 0 = de profil
    face = max(0.0, 1 - abs((nez - (oeil_d + oeil_g) / 2) / ecart)) * min(1.0, ecart / (0.38 * fw))
    out.append(dict(x=round((x + fw / 2) / w, 4), y=round((y + fh / 2) / h, 4), l=round(fw / w, 4), h=round(fh / h, 4), face=round(face, 2), sur=round(float(f[14]), 2)))
out.sort(key=lambda v: -v['h'] * v['l'])
print(json.dumps(out))
