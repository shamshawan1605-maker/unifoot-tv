import sys,json
from PIL import Image,ImageDraw,ImageFont,ImageFilter,ImageEnhance
import os
R=os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
F=os.path.join(R,'tools/promo/fnt/Inter-ExtraBold.ttf')
LOGO=os.path.join(R,'tools/promo/assets/LOGO_crop.png')
W,H=1080,1920
def wrap(d,t,f,maxw):
    out=[];cur=''
    for w in t.split():
        x=(cur+' '+w).strip()
        if d.textlength(x,font=f)<=maxw: cur=x
        else: out.append(cur);cur=w
    out.append(cur);return out
def make(img,title,out):
    im=Image.open(img).convert('RGB')
    s=max(W/im.width,H/im.height); bg=im.resize((int(im.width*s)+1,int(im.height*s)+1)).crop((0,0,W,H)) if False else None
    bg=im.resize((int(im.width*s)+1,int(im.height*s)+1)); bx=(bg.width-W)//2; bg=bg.crop((bx,0,bx+W,H)).filter(ImageFilter.GaussianBlur(40)); bg=ImageEnhance.Brightness(bg).enhance(0.45)
    d=ImageDraw.Draw(bg)
    lg=Image.open(LOGO).convert('RGBA'); lw=200; lg=lg.resize((lw,int(lg.height*lw/lg.width))); bg.paste(lg,((W-lw)//2,150),lg)
    f1=ImageFont.truetype(F,66); t='NOUVEL ARTICLE'; tw=d.textlength(t,font=f1)
    d.rounded_rectangle(((W-tw)/2-28,290,(W+tw)/2+28,368),12,fill='black'); d.text((W/2,329),t,font=f1,fill='white',anchor='mm')
    pw=960; ph=int(pw*im.height/im.width); ph=min(ph,540); p=im.resize((pw,int(pw*im.height/im.width))); p=p.crop((0,(p.height-ph)//2,pw,(p.height-ph)//2+ph))
    m=Image.new('L',(pw,ph),0); ImageDraw.Draw(m).rounded_rectangle((0,0,pw,ph),22,fill=255); bg.paste(p,(60,415),m)
    f2=ImageFont.truetype(F,54); y=415+ph+60
    for ln in wrap(d,title,f2,880):
        lw2=d.textlength(ln,font=f2); d.rounded_rectangle(((W-lw2)/2-22,y,(W+lw2)/2+22,y+74),10,fill='black'); d.text((W/2,y+37),ln,font=f2,fill='white',anchor='mm'); y+=81
    bx0,by0,bx1,by1=295,1420,785,1518
    d.rounded_rectangle((bx0,by0,bx1,by1),18,fill='white')
    f3=ImageFont.truetype(F,48); t='LIRE L\'ARTICLE'; tw=d.textlength(t,font=f3); ix=(W-tw-70)/2
    c=(224,40,110); cy=(by0+by1)/2
    for dx in (0,24): d.ellipse((ix+dx,cy-15,ix+dx+30,cy+15),outline=c,width=7)
    d.text((ix+70,cy),t,font=f3,fill='black',anchor='lm')
    f4=ImageFont.truetype(F,34); d.text((W/2,1568),'SUR UNIFOOTTV.FR',font=f4,fill='white',anchor='mm')
    bg.save(out,quality=90)
if __name__ == "__main__":
    for it in json.load(open(sys.argv[1])): make(*it)
