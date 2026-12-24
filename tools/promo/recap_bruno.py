"""Carrousel récap « La semaine avec Bruno Durand » : même style que son affiche (barre teal à gauche, nom en grand)"""
import numpy as np, sys
from PIL import Image, ImageDraw, ImageFont, ImageFilter
F='/home/claude/uft/tools/promo/fnt/'; FN=lambda w,n: ImageFont.truetype(F+'Inter-%s.ttf'%w,n)
BR='/home/claude/uft/public/brand/'; TEAL=(34,195,211); W,H=1080,1350; NAVY=np.array([6,14,24],np.float32); P='/home/claude/uft/public/promo/'
def tracked(d,xy,t,f,fill,tr=0):
    x,y=xy
    for ch in t: d.text((x,y),ch,font=f,fill=fill); x+=d.textlength(ch,font=f)+tr
    return x
def larg(d,t,f,tr): return sum(d.textlength(c,font=f)+tr for c in t)-tr
def logos(im,cy=88):
    d=ImageDraw.Draw(im); u=Image.open(BR+'logo-480.png').convert('RGBA'); u.thumbnail((180,86)); m=Image.open('melun.png').convert('RGBA'); m.thumbnail((104,104),Image.LANCZOS)
    f=FN('SemiBold',34); xw=d.textlength('×',font=f); tot=u.width+26+xw+26+m.width; x=int((W-tot)//2)
    im.paste(u,(x,cy-u.height//2),u); d.text((x+u.width+26,cy-24),'×',font=f,fill=(255,255,255)); im.paste(m,(int(x+u.width+52+xw),cy-m.height//2),m)
def barre(d,y,actif):
    f=FN('ExtraBold',20); g=14; x0=56; sw=(W-2*x0-2*g)/3
    for i,p in enumerate(('1RE PÉRIODE','2E PÉRIODE','PROLONGATIONS')):
        x=x0+i*(sw+g); on=i==actif or actif<0
        d.rounded_rectangle([x,y,x+sw,y+8],radius=4,fill=TEAL if on else ((52,104,118) if i<actif else (48,60,74)))
        d.text((x+(sw-d.textlength(p,font=f))/2,y+22),p,font=f,fill=(255,255,255) if on else (150,162,174))
def pied(d,g,dr=None):
    f=FN('ExtraBold',21); tracked(d,(56,1284),g,f,TEAL,2)
    if dr: tracked(d,(W-56-larg(d,dr,f,2),1284),dr,f,(255,255,255),2)
def lignes(d,t,f,w):
    if '|' in t: return t.split('|')
    o=[];c=''
    for m in t.split():
        z=(c+' '+m).strip()
        if d.textlength(z,font=f)>w and c: o.append(c); c=m
        else: c=z
    o=o+[c]
    if len(o)==2:                      # deux lignes equilibrees, pas de mot seul
        m=t.split(); o=list(min(((' '.join(m[:k]),' '.join(m[k:])) for k in range(1,len(m)) if d.textlength(' '.join(m[:k]),font=f)<=w and d.textlength(' '.join(m[k:]),font=f)<=w and m[k-1] not in (':','de','du','le','la','et','un')),key=lambda q:max(d.textlength(q[0],font=f),d.textlength(q[1],font=f))))
    return o
def couverture(src,out,x0=262,w=864,glisse=True):
    p=Image.open(src).convert('RGB').crop((x0,0,x0+w,1080)).resize((W,H),Image.LANCZOS).filter(ImageFilter.UnsharpMask(2,60,2))
    a=np.asarray(p).astype(np.float32); yy=np.mgrid[0:H,0:W][0]/H
    g=np.clip((yy-.50)/.17,0,1)**1.2*.98; top=np.clip((.17-yy)/.17,0,1)**1.2*.55
    a=a*(1-top[...,None])+NAVY*top[...,None]; a=a*(1-g[...,None])+NAVY*g[...,None]
    im=Image.fromarray(np.clip(a,0,255).astype(np.uint8)); logos(im); d=ImageDraw.Draw(im); X=86; d.rectangle([56,820,64,1142],fill=TEAL)
    tracked(d,(X,818),'LA SEMAINE AVEC',FN('ExtraBold',30),TEAL,4); tracked(d,(X-2,858),'BRUNO',FN('ExtraBold',72),(255,255,255),-1); tracked(d,(X-4,928),'DURAND',FN('ExtraBold',150),(255,255,255),-4)
    d.text((X,1106),"Son parcours fou, son modèle de jeu et l'Arabie saoudite.",font=FN('SemiBold',31),fill=(255,255,255))
    barre(d,1186,-1); pied(d,'3 ÉPISODES  •  YOUTUBE ET SPOTIFY','FAIS GLISSER  →' if glisse else None); im.save(out,quality=94,subsampling=0)
def episode(i,vig,per,titre,sujet,out,fond):
    v=Image.open(vig).convert('RGB'); b=v.crop(fond).resize((W,H),Image.LANCZOS).filter(ImageFilter.GaussianBlur(40)); yy=(np.mgrid[0:H,0:W][0]/H)[...,None]
    k=.62-.52*np.clip((yy-.25)/.45,0,1); im=Image.fromarray(np.clip(np.asarray(b).astype(np.float32)*k+NAVY*(1-k),0,255).astype(np.uint8)); logos(im)
    cw=984; ch=int(cw*9/16); cx,cy=48,196; sh=Image.new('L',(W,H),0); ImageDraw.Draw(sh).rounded_rectangle([cx+6,cy+18,cx+cw+6,cy+ch+18],radius=28,fill=190)
    im=Image.composite(Image.new('RGB',(W,H),(0,0,0)),im,sh.filter(ImageFilter.GaussianBlur(24)))
    mk=Image.new('L',(cw*2,ch*2),0); ImageDraw.Draw(mk).rounded_rectangle([0,0,cw*2-1,ch*2-1],radius=52,fill=255); im.paste(v.resize((cw,ch),Image.LANCZOS).filter(ImageFilter.UnsharpMask(1.2,40,2)),(cx,cy),mk.resize((cw,ch),Image.LANCZOS))
    d=ImageDraw.Draw(im); X=86; ft=FN('ExtraBold',58); L=lignes(d,titre,ft,W-X-56); fs=FN('SemiBold',33); S=lignes(d,sujet,fs,W-X-56); y0=828
    tracked(d,(X,y0),per,FN('ExtraBold',30),TEAL,4); y=y0+50
    for l in L: tracked(d,(X-2,y),l,ft,(255,255,255),-1); y+=70
    y+=14
    for l in S: d.text((X,y),l,font=fs,fill=(205,216,226)); y+=44
    d.rectangle([56,y0+2,64,y-4],fill=TEAL); barre(d,1186,i); pied(d,'ÉPISODE %d/3  •  DISPO SUR YOUTUBE ET SPOTIFY'%(i+1),'→' if i<2 else None); im.save(out,quality=94,subsampling=0); print(out,len(L),len(S),y)
if __name__=='__main__':
    couverture(sys.argv[1] if len(sys.argv)>1 else 'rec_1663.5.png','recap_1.jpg')
    couverture(sys.argv[1] if len(sys.argv)>1 else 'rec_1663.5.png','recap_facebook.jpg',glisse=False)   # Facebook : une seule image
    episode(0,P+'bruno_v1_vignette.jpg','PREMIÈRE PÉRIODE',"Il part en Espagne sans|prévenir ses parents","20 euros en poche, et son père qui|débarque à Madrid pour le ramener.",'recap_2.jpg',(560,0,1280,300))
    episode(1,P+'bruno_v2_vignette.jpg','DEUXIÈME PÉRIODE',"Modèle de jeu : c'est quoi|et comment le construire ?","Comment des U17 derniers du championnat|ont gagné la Coupe de Paris.",'recap_3.jpg',(640,0,1280,300))
    episode(2,'vignette.png','PROLONGATIONS',"Arabie saoudite :|l'argent facile, vrai ou faux ?","Salaires, contrats, passeport :|ce qu'il a vraiment vécu à Riyad.",'recap_4.jpg',(0,0,200,420))
    o=Image.new('RGB',(4*560-20,675),(40,40,40))
    for k in range(4): o.paste(Image.open('recap_%d.jpg'%(k+1)).resize((540,675),Image.LANCZOS),(k*560,0))
    o.save('/tmp/recap.jpg',quality=91)
