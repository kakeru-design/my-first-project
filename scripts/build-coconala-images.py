# ココナラ用の画像(サービス画像・プロフィール・カバー)を文字と図形だけで作る。AIは使わない。
# python3 scripts/build-coconala-images.py → docs/kantei/images/
import math, random
from PIL import Image, ImageDraw, ImageFont, ImageFilter
import os; ROOT=os.path.dirname(os.path.dirname(os.path.abspath(__file__))); F=ROOT+'/sites/uranai/plugins/uranai-tools/fonts/'
OUT=ROOT+'/docs/kantei/images/'
MIN=F+'ShipporiMincho-Bold.ttf'; GB=F+'ZenKakuGothicNew-Bold.ttf'; GM=F+'ZenKakuGothicNew-Medium.ttf'
DEEP=(43,26,74); MID=(75,42,131); GOLD=(201,162,39); GOLDL=(243,211,107); LAV=(243,239,250); ROSE=(214,51,108)
def f(p,s): return ImageFont.truetype(p,s)
def bg(w,h,seed=1):
    im=Image.new('RGB',(w,h),DEEP); px=im.load()
    cx,cy=w/2,-h*0.1; R=math.hypot(w,h)
    for y in range(h):
        for x in range(0,w):
            t=min(1,math.hypot(x-cx,y-cy)/R*1.3)
            px[x,y]=tuple(int(MID[i]*(1-t)+DEEP[i]*t) for i in range(3))
    d=ImageDraw.Draw(im); rnd=random.Random(seed)
    for _ in range(int(w*h/9000)):
        x,y=rnd.random()*w,rnd.random()*h; r=rnd.choice([1,1,1.5,2]); a=rnd.randint(90,200)
        d.ellipse((x-r,y-r,x+r,y+r),fill=(min(255,200+a//4),min(255,190+a//4),255))
    return im
def moon(im,cx,cy,r):
    # 三日月(図形): 金の円から背景色の円をずらして抜く
    glow=Image.new('L',im.size,0); ImageDraw.Draw(glow).ellipse((cx-r*1.5,cy-r*1.5,cx+r*1.5,cy+r*1.5),fill=70)
    glow=glow.filter(ImageFilter.GaussianBlur(r*0.5)); im.paste(Image.new('RGB',im.size,GOLDL),(0,0),glow)
    m=Image.new('L',im.size,0); md=ImageDraw.Draw(m)
    md.ellipse((cx-r,cy-r,cx+r,cy+r),fill=255); md.ellipse((cx-r+r*0.55,cy-r-r*0.25,cx+r+r*0.55,cy+r-r*0.25),fill=0)
    im.paste(Image.new('RGB',im.size,GOLDL),(0,0),m)
def frame(d,w,h,m=28):
    d.rectangle((m,m,w-m,h-m),outline=GOLD,width=2); d.rectangle((m+10,m+10,w-m-10,h-m-10),outline=(140,112,40),width=1)
def ctext(d,y,t,font,fill,w):
    bw=d.textlength(t,font=font); d.text(((w-bw)/2,y),t,font=font,fill=fill)
def hr(d,y,w,len_=220):
    d.line((w/2-len_/2,y,w/2-14,y),fill=GOLD,width=2); d.line((w/2+14,y,w/2+len_/2,y),fill=GOLD,width=2)
    d.polygon([(w/2,y-7),(w/2+7,y),(w/2,y+7),(w/2-7,y)],fill=GOLD)

# サービスA 1枚目
W,H=1220,1016; im=bg(W,H,1); moon(im,W/2,250,62); d=ImageDraw.Draw(im); frame(d,W,H)
ctext(d,360,'12星座 × 九星気学',f(GB,46),GOLDL,W)
ctext(d,430,'じっくりメール鑑定',f(MIN,104),LAV,W)
hr(d,600,W,360)
ctext(d,635,'恋愛・仕事・これからの流れを、',f(GM,44),LAV,W)
ctext(d,695,'あなたのためだけに読み解きます',f(GM,44),LAV,W)
ctext(d,800,'鑑定師  月詠灯',f(MIN,48),GOLDL,W)
im.save(OUT+'service-a-1.png')

# サービスA 2枚目(内容)
im=bg(W,H,2); d=ImageDraw.Draw(im); frame(d,W,H)
ctext(d,120,'鑑定でお伝えすること',f(MIN,64),GOLDL,W); hr(d,220,W,360)
items=['生まれ持った性質と、いまのお悩みとの関わり','ご相談についての流れと、これからの見通し','運気が上がりやすい月と、その時期にすること','今日からできる、小さな一歩']
for i,t in enumerate(items):
    tf=f(GM,38); L=max(d.textlength(x,font=tf) for x in items); x0=(W-(L+80))/2
    y=290+i*120; d.ellipse((x0,y+4,x0+50,y+54),outline=GOLD,width=3); ctext_n=str(i+1)
    nf=f(GB,30); d.text((x0+25-d.textlength(ctext_n,font=nf)/2,y+10),ctext_n,font=nf,fill=GOLDL)
    d.text((x0+80,y+6),t,font=tf,fill=LAV)
ctext(d,800,'約1,500〜2,000字の鑑定文を、3日以内にお届けします',f(GM,36),GOLDL,W)
im.save(OUT+'service-a-2.png')

# サービスA 3枚目(流れ)
im=bg(W,H,3); d=ImageDraw.Draw(im); frame(d,W,H)
ctext(d,120,'お届けまでの流れ',f(MIN,64),GOLDL,W); hr(d,220,W,360)
steps=[('ご購入','トークルームで生年月日とご相談内容を'),('鑑定','星座と九星気学から、丁寧に読み解きます'),('お届け','3日以内に鑑定文をお送りします'),('ご質問','鑑定文について1回までお答えします')]
for i,(a,b) in enumerate(steps):
    bf=f(GM,38); L=max(d.textlength(x[1],font=bf) for x in steps); x0=(W-(200+30+L))/2
    y=280+i*130
    d.rounded_rectangle((x0,y,x0+200,y+80),radius=40,fill=(95,61,196))
    af=f(GB,38); d.text((x0+100-d.textlength(a,font=af)/2,y+16),a,font=af,fill=LAV)
    d.text((x0+230,y+20),b,font=bf,fill=LAV)
    if i<3: d.polygon([(x0+92,y+92),(x0+108,y+92),(x0+100,y+108)],fill=GOLD)
im.save(OUT+'service-a-3.png')

# サービスB
im=bg(W,H,4); moon(im,W/2,270,56); d=ImageDraw.Draw(im); frame(d,W,H)
ctext(d,370,'いまのあなたに必要な',f(GM,50),LAV,W)
ctext(d,450,'ひとこと鑑定',f(MIN,112),GOLDL,W)
hr(d,620,W,360)
ctext(d,660,'12星座と九星気学から、約400字でお届けします',f(GM,40),LAV,W)
ctext(d,790,'鑑定師  月詠灯',f(MIN,48),GOLDL,W)
im.save(OUT+'service-b-1.png')

# プロフィール 800x800(円形に切り抜かれる前提で中央に)
S=800; im=bg(S,S,5); d=ImageDraw.Draw(im)
d.ellipse((90,90,710,710),outline=GOLD,width=4)
moon(im,400,230,54); d=ImageDraw.Draw(im)
ctext(d,300,'灯',f(MIN,300),LAV,S)
im.save(OUT+'profile.png')

# カバー 1280x420
W2,H2=1280,420; im=bg(W2,H2,6); moon(im,180,210,70); d=ImageDraw.Draw(im)
d.text((330,105),'鑑定師  月詠灯',font=f(MIN,72),fill=LAV)
d.text((334,215),'12星座 × 九星気学で、迷うあなたの足元を照らします',font=f(GM,36),fill=GOLDL)
d.text((334,280),'恋愛 ・ 仕事 ・ これからの流れ',font=f(GM,30),fill=LAV)
im.save(OUT+'cover.png')
print('ok')
