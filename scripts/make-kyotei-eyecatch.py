"""競艇解析の記事のアイキャッチ(1200x630)を作る。
既存の写真を背景にして左に見出し、右に記事の実データの簡単な図を描く。
出力: sites/kyotei/plugins/kyotei-tools/eyecatch/{slug}.jpg
"""
import pathlib
from PIL import Image, ImageDraw, ImageFilter, ImageFont

ROOT = pathlib.Path(__file__).resolve().parent.parent
OUT = ROOT / "sites/kyotei/plugins/kyotei-tools/eyecatch"
FONT_B = str(ROOT / "sites/uranai/plugins/uranai-tools/fonts/ZenKakuGothicNew-Bold.ttf")
FONT_M = str(ROOT / "sites/uranai/plugins/uranai-tools/fonts/ZenKakuGothicNew-Medium.ttf")
W, H = 1200, 630
NAVY = (8, 28, 72)
YEL = (255, 214, 0)
LANE = {1: ((255, 255, 255), (20, 20, 20)), 2: ((25, 25, 25), (255, 255, 255)), 3: ((226, 38, 38), (255, 255, 255)),
        4: ((30, 100, 220), (255, 255, 255)), 5: ((255, 214, 0), (20, 20, 20)), 6: ((30, 160, 80), (255, 255, 255))}


def f(size, bold=True):
    return ImageFont.truetype(FONT_B if bold else FONT_M, size)


def background(src, flip=False):
    im = Image.open(src).convert("RGB")
    im = im.resize((W, int(im.height * W / im.width))) if im.width / im.height < W / H else im.resize((int(im.width * H / im.height), H))
    x, y = (im.width - W) // 2, (im.height - H) // 2
    im = im.crop((x, y, x + W, y + H))
    if flip:
        im = im.transpose(Image.FLIP_LEFT_RIGHT)
    im = im.filter(ImageFilter.GaussianBlur(2))
    # 全体を暗い紺に寄せ、左ほど濃く
    ov = Image.new("RGBA", (W, H))
    d = ImageDraw.Draw(ov)
    for i in range(W):
        a = int(235 - 120 * max(0, (i - 380)) / (W - 380))
        d.line([(i, 0), (i, H)], fill=NAVY + (a,))
    return Image.alpha_composite(im.convert("RGBA"), ov).convert("RGB")


def title(d, lines, sub):
    d.text((80, 70), "競艇解析", font=f(30), fill=YEL)
    y = 130
    for ln in lines:
        d.text((80, y), ln, font=f(64), fill="white")
        y += 84
    d.text((80, y + 14), sub, font=f(28, False), fill=(200, 215, 240))


def panel(d, box):
    d.rounded_rectangle(box, 22, fill=(255, 255, 255, 30), outline=(255, 255, 255, 90), width=2)


def bars(d, x0, y0, rows, vmax, colors=None, unit="%"):
    panel(d, (x0 - 30, y0 - 30, x0 + 440, y0 + 52 * len(rows) + 10))
    for i, (lab, v) in enumerate(rows):
        y = y0 + i * 52
        d.text((x0, y + 2), lab, font=f(26), fill="white")
        bx = x0 + 165
        wv = int(180 * v / vmax)
        d.rounded_rectangle((bx, y + 6, bx + wv, y + 34), 8, fill=(colors[i] if colors else YEL))
        d.text((bx + wv + 10, y + 2), f"{v:.1f}{unit}", font=f(24), fill="white")


def lane(d, x, y, n, s=56):
    bg, fg = LANE[n]
    d.rounded_rectangle((x, y, x + s, y + s), 10, fill=bg, outline=(255, 255, 255), width=2)
    d.text((x + s / 2, y + s / 2 + 2), str(n), font=f(int(s * .62)), fill=fg, anchor="mm")


def save(im, slug):
    im.convert("RGB").save(OUT / f"{slug}.jpg", quality=86, optimize=True)
    print(slug)


def make(slug, src, lines, sub, draw, flip=False):
    im = background(src, flip)
    d = ImageDraw.Draw(im, "RGBA")
    title(d, lines, sub)
    draw(d)
    save(im, slug)


EYE = OUT
make("in-tsuyoi-kyoteijo", EYE / "sanrentan-towa.jpg", ["インが強い", "競艇場・弱い場"], "全24場の1コース1着率", lambda d: bars(
    d, 690, 150, [("大村", 66.2), ("芦屋", 64.4), ("宮島", 62.8), ("江戸川", 43.3), ("戸田", 39.6)], 70,
    [YEL, YEL, YEL, (120, 180, 255), (120, 180, 255)]), flip=True)

make("kimarite-towa", EYE / "kyotei-kaikata-kihon.jpg", ["競艇の", "決まり手とは"], "逃げ・差し・まくり…6種類の割合", lambda d: bars(
    d, 690, 120, [("逃げ", 53.3), ("まくり", 16.0), ("差し", 12.4), ("まくり差し", 11.6), ("抜き", 5.9), ("恵まれ", 0.8)], 60), flip=False)


def tenji(d):
    panel(d, (660, 140, 1120, 490))
    d.text((890, 200), "展示タイム1位の1着率", font=f(28), fill="white", anchor="mm")
    d.text((890, 300), "29.2%", font=f(110), fill=YEL, anchor="mm")
    d.text((890, 410), "6艇平均は16.7%", font=f(26, False), fill=(200, 215, 240), anchor="mm")


make("tenji-time-mikata", EYE / "motor-2rentai.jpg", ["展示タイムの", "見方"], "1位の艇はどれくらい勝つ?", tenji)


def points(d):
    panel(d, (660, 120, 1120, 510))
    d.text((890, 170), "着順点", font=f(32), fill="white", anchor="mm")
    for i, p in enumerate([10, 8, 6, 4, 2, 1]):
        x = 700 + (i % 3) * 140
        y = 220 + (i // 3) * 140
        lane(d, x + 30, y, i + 1, 60)
        d.text((x + 60, y + 95), f"{i + 1}着 {p}点", font=f(26), fill=YEL, anchor="mm")


make("tokutenritsu-towa", EYE / "course-betsu-shoritsu.jpg", ["得点率とは"], "予選の仕組みと計算方法", points, flip=True)


def glossary(d):
    words = ["逃げ", "差し", "まくり", "前づけ", "チルト", "スタート展示", "万舟券", "フライング", "得点率", "級別", "ワイド", "スロー"]
    x, y = 660, 130
    for w in words:
        tw = d.textlength(w, font=f(28)) + 40
        if x + tw > 1130:
            x, y = 660, y + 74
        d.rounded_rectangle((x, y, x + tw, y + 54), 27, fill=(255, 255, 255, 40), outline=(255, 255, 255, 140), width=2)
        d.text((x + tw / 2, y + 28), w, font=f(28), fill="white", anchor="mm")
        x += tw + 12


make("yogoshu", EYE / "kyotei-kaikata-kihon.jpg", ["競艇", "用語集"], "よく使う言葉を五十音順に", glossary)


def phone(d):
    d.rounded_rectangle((770, 90, 1010, 560), 36, fill=(15, 25, 50, 230), outline="white", width=4)
    d.rounded_rectangle((850, 108, 930, 120), 6, fill=(255, 255, 255, 120))
    for i, t in enumerate(["会員登録", "入金", "投票"]):
        y = 170 + i * 120
        d.ellipse((800, y, 856, y + 56), fill=YEL)
        d.text((828, y + 29), str(i + 1), font=f(32), fill=NAVY, anchor="mm")
        d.text((874, y + 28), t, font=f(32), fill="white", anchor="lm")


make("teleboat-hajimekata", EYE / "course-betsu-shoritsu.jpg", ["テレボートの", "始め方"], "会員登録から投票までの流れ", phone)


def bank(d):
    c = (255, 255, 255)
    d.polygon([(890, 140), (1090, 230), (690, 230)], fill=c)
    for i in range(5):
        x = 715 + i * 75
        d.rectangle((x, 250, x + 40, 430), fill=c)
    d.rectangle((690, 445, 1090, 480), fill=c)
    d.text((890, 205), "BANK", font=f(30), fill=NAVY, anchor="mm")
    d.text((890, 535), "指定銀行の口座が必要", font=f(30), fill=YEL, anchor="mm")


make("shitei-ginko-erabikata", EYE / "kaishuuritsu-towa.jpg", ["テレボートの", "指定銀行と選び方"], "口座はどこを選べばいい?", bank, flip=True)


# --- 2026-12 データ記事 ---
BLUE = (120, 180, 255)


def big(num, cap, note):
    def draw(d):
        panel(d, (660, 140, 1120, 490))
        d.text((890, 200), cap, font=f(28), fill="white", anchor="mm")
        d.text((890, 300), num, font=f(110), fill=YEL, anchor="mm")
        d.text((890, 410), note, font=f(26, False), fill=(200, 215, 240), anchor="mm")
    return draw


make("honmei-katai-race", EYE / "kaishuuritsu-towa.jpg", ["本命が堅い", "レースの見分け方"], "勝負度A〜Dで◎の1着率を比較", lambda d: bars(
    d, 690, 170, [("勝負度A", 74.4), ("勝負度B", 62.6), ("勝負度C", 48.3), ("勝負度D", 36.9)], 80,
    [YEL, YEL, BLUE, BLUE]))

make("yushosen-yosou", EYE / "course-betsu-shoritsu.jpg", ["優勝戦は", "1号艇が強い?"], "174レースの結果で見る傾向",
     big("70.7%", "優勝戦の1号艇1着率", "全レース平均は55.6%"), flip=True)

make("kyubetsu-a1-b1", EYE / "kyotei-kaikata-kihon.jpg", ["A1・A2・B1・B2", "の違い"], "級別で1号艇の1着率はどう変わる?", lambda d: bars(
    d, 690, 170, [("A1", 69.6), ("A2", 61.3), ("B1", 41.6), ("B2", 35.4)], 80, [YEL, YEL, BLUE, BLUE]))

make("mansyu-jouken", EYE / "sanrentan-towa.jpg", ["万舟券が出やすい", "レースの条件"], "1万1,000レースで見る荒れるレース",
     big("32.7%", "1号艇が負けたときの万舟率", "1号艇が勝ったときは3.5%"))

make("kaze-nami", EYE / "motor-2rentai.jpg", ["風と波で変わる", "1コースの強さ"], "強風・高波のレースの傾向", lambda d: bars(
    d, 690, 150, [("風0〜1m", 57.4), ("風6m以上", 49.1), ("波0〜2cm", 58.0), ("波6cm以上", 48.8)], 70,
    [YEL, BLUE, YEL, BLUE]), flip=True)

make("race-bangou", EYE / "motor-2rentai.jpg", ["1R〜12Rの", "傾向"], "レース番号別の1コース1着率", lambda d: bars(
    d, 690, 150, [("1R", 56.9), ("3R", 46.6), ("5R", 57.8), ("10R", 59.4), ("11R", 69.8), ("12R", 69.7)], 80,
    [YEL, BLUE, YEL, YEL, YEL, YEL]))

make("nighter-morning", EYE / "kaishuuritsu-towa.jpg", ["ナイター・", "モーニング・デイ"], "開催時間帯別の1コース1着率", lambda d: bars(
    d, 690, 190, [("モーニング", 55.9), ("デイ", 54.6), ("ナイター", 58.8)], 70), flip=True)


def wakunari(d):
    panel(d, (660, 120, 1120, 510))
    d.text((890, 170), "完全な枠なり", font=f(30), fill="white", anchor="mm")
    for i in range(6):
        lane(d, 700 + i * 66, 220, i + 1, 54)
    d.text((890, 360), "83.1%", font=f(100), fill=YEL, anchor="mm")
    d.text((890, 460), "1号艇の1コース進入は99.3%", font=f(26, False), fill=(200, 215, 240), anchor="mm")


make("shinnyu-wakunari", EYE / "course-betsu-shoritsu.jpg", ["進入は", "枠なりが基本?"], "前づけの割合と1号艇への影響", wakunari)

make("touchi-shoritsu", EYE / "sanrentan-towa.jpg", ["当地勝率は", "役に立つ?"], "全国勝率との差で見る1号艇の1着率", lambda d: bars(
    d, 690, 150, [("全国5未満", 38.1), ("全国5点台", 56.0), ("全国6点台", 68.4), ("全国7点台", 72.0)], 80,
    [BLUE, YEL, YEL, YEL]), flip=True)

make("setsu-nichime", EYE / "kyotei-kaikata-kihon.jpg", ["初日と最終日で", "傾向は変わる?"], "開催日ごとの1コース1着率", lambda d: bars(
    d, 690, 150, [("1日目", 52.1), ("2日目", 53.3), ("3日目", 53.6), ("4日目", 54.5), ("5日目", 63.6), ("6日目", 62.5)], 70,
    [BLUE, YEL, YEL, YEL, YEL, YEL]))
