"""تولید دارایی‌های گرافیکی اصلی پروژه با Pillow؛ نیازی به سرویس تصویر آنلاین ندارد."""
from pathlib import Path
from PIL import Image, ImageDraw, ImageFont, ImageFilter
import math
import random
import os

ROOT = Path(__file__).resolve().parents[1]
OUT = ROOT / 'public' / 'assets' / 'img'
OUT.mkdir(parents=True, exist_ok=True)
FONT = ROOT / 'public' / 'assets' / 'fonts' / 'vazir' / 'Vazirmatn-Bold.ttf'
REGULAR = ROOT / 'public' / 'assets' / 'fonts' / 'vazir' / 'Vazirmatn-Regular.ttf'


def font(size, bold=True):
    return ImageFont.truetype(str(FONT if bold else REGULAR), size)


def gradient(w, h, start, end, vertical=False):
    image = Image.new('RGB', (w, h))
    px = image.load()
    for y in range(h):
        for x in range(w):
            t = (y / max(1, h - 1)) if vertical else ((x / max(1, w - 1)) * .65 + (y / max(1, h - 1)) * .35)
            px[x, y] = tuple(round(start[i] * (1 - t) + end[i] * t) for i in range(3))
    return image


def glow(image, box, color, blur=70):
    layer = Image.new('RGBA', image.size, (0, 0, 0, 0))
    d = ImageDraw.Draw(layer)
    d.ellipse(box, fill=color)
    layer = layer.filter(ImageFilter.GaussianBlur(blur))
    image.alpha_composite(layer)


def text(draw, xy, value, size, fill=(255, 255, 255), anchor='la', bold=True):
    # libraqm در برخی محیط‌ها نصب نیست؛ متن بدون جهت‌دهی اضافی رندر می‌شود.
    draw.text(xy, value, font=font(size, bold), fill=fill, anchor=anchor)


def scissors(draw, x, y, scale=1, color=(238, 190, 104, 255)):
    w = max(2, int(8 * scale))
    draw.ellipse((x - 65 * scale, y - 15 * scale, x - 15 * scale, y + 35 * scale), outline=color, width=w)
    draw.ellipse((x - 65 * scale, y + 65 * scale, x - 15 * scale, y + 115 * scale), outline=color, width=w)
    draw.line((x - 20 * scale, y + 25 * scale, x + 150 * scale, y + 100 * scale), fill=color, width=w)
    draw.line((x - 20 * scale, y + 75 * scale, x + 150 * scale, y), fill=color, width=w)
    draw.ellipse((x + 135 * scale, y + 40 * scale, x + 155 * scale, y + 60 * scale), fill=color)


def face(draw, cx, cy, scale=1, color=(238, 190, 104, 255)):
    draw.ellipse((cx - 120 * scale, cy - 150 * scale, cx + 120 * scale, cy + 150 * scale), outline=color, width=max(2, int(7 * scale)))
    draw.arc((cx - 75 * scale, cy - 45 * scale, cx - 15 * scale, cy + 5 * scale), 200, 340, fill=color, width=max(2, int(6 * scale)))
    draw.arc((cx + 15 * scale, cy - 45 * scale, cx + 75 * scale, cy + 5 * scale), 200, 340, fill=color, width=max(2, int(6 * scale)))
    draw.arc((cx - 45 * scale, cy + 35 * scale, cx + 45 * scale, cy + 95 * scale), 15, 165, fill=color, width=max(2, int(6 * scale)))
    draw.arc((cx - 130 * scale, cy - 190 * scale, cx + 130 * scale, cy + 50 * scale), 180, 350, fill=color, width=max(2, int(12 * scale)))


def base(w, h, c1, c2, accent):
    im = gradient(w, h, c1, c2).convert('RGBA')
    glow(im, (int(w * .55), -int(h * .25), int(w * 1.15), int(h * .55)), accent + (80,), 100)
    glow(im, (-int(w * .2), int(h * .55), int(w * .45), int(h * 1.2)), (40, 190, 180, 45), 100)
    d = ImageDraw.Draw(im, 'RGBA')
    for x in range(0, w, 80):
        d.line((x, 0, x, h), fill=(255, 255, 255, 10), width=1)
    for y in range(0, h, 80):
        d.line((0, y, w, y), fill=(255, 255, 255, 8), width=1)
    return im, d


def save(im, name):
    # عکس‌های عکاسی تولیدشده را بازنویسی نمی‌کنیم؛ برای بازسازی fallback از FORCE_ASSETS=1 استفاده کنید.
    if (OUT / name).exists() and os.environ.get('FORCE_ASSETS') != '1':
        return
    im.convert('RGB').save(OUT / name, quality=92, optimize=True)


# اسلایدرها
for i, (title, subtitle, colors) in enumerate([
    ('استایل تو، تخصص ما', 'RESERVATION  /  ARIA BARBER', ((12, 20, 38), (31, 55, 79), (235, 180, 85))),
    ('هنر پیرایش مردانه', 'CRAFT  /  DETAIL  /  STYLE', ((19, 27, 43), (62, 43, 55), (235, 180, 85))),
    ('یاد بگیر، حرفه‌ای شو', 'ARIA  /  BARBER ACADEMY', ((10,  thirty := 30,  forty := 40), (20, 75, 80), ( seventy := 70, 200, 180))),
], 1):
    im, d = base(1600, 900, *colors)
    scissors(d, 1110, 280, 2.1, colors[2] + (220,))
    d.rounded_rectangle((110, 190, 850, 690), radius=35, fill=(5, 12, 25, 75), outline=(255, 255, 255, 25), width=2)
    text(d, (180, 285), title, 62)
    text(d, (185, 390), subtitle, 23, (225, 230, 235), bold=False)
    d.line((185, 465, 570, 465), fill=colors[2] + (255,), width=5)
    text(d, (185, 535), 'BOOK  •  CARE  •  GROW', 25, (225, 230, 235), bold=False)
    save(im, f'slider-{i}.jpg')

# پرتره آرایشگران
palettes = [((19, 28, 45), ( fifty := 50,  seventy := 70,  ninety := 90), (235, 180, 85)), ((25,  thirty := 30,  forty := 40), ( forty := 40,  eighty := 80,  ninety := 90), ( seventy := 70, 200, 180)), (( thirty := 30,  twenty := 20,  forty := 40), ( eighty := 80,  forty := 40,  sixty := 60), (240, 140, 120))]
for i, colors in enumerate(palettes, 1):
    im, d = base(600, 750, *colors)
    d.ellipse((120, 90, 480, 450), fill=(255, 255, 255, 18), outline=colors[2] + (180,), width=4)
    # silhouette
    d.ellipse((205, 145, 395, 355), fill=(8, 15, 28, 220))
    d.rounded_rectangle((145, 340, 455, 650), radius=100, fill=(8, 15, 28, 220))
    d.arc((175, 105, 425, 355), 180, 350, fill=colors[2] + (255,), width=15)
    text(d, (300, 625), f'BARBER  0{i}', 25, colors[2], anchor='mm')
    save(im, f'barber-{i}.jpg')

# نمونه‌کارها
model_names = ['CLASSIC', 'HIGHLIGHT', 'TEXTURE', 'FADE', 'CARE', 'FORMAL']
for i, name in enumerate(model_names, 1):
    colors = [((15, 25,  forty := 40), ( thirty := 30,  sixty := 60,  eighty := 80), (235, 180, 85)), (( twenty := 20,  thirty := 30,  fifty := 50), ( forty := 40,  eighty := 80,  ninety := 90), ( seventy := 70, 200, 180)), (( thirty := 30,  twenty := 20,  forty := 40), ( ninety := 90,  fifty := 50,  sixty := 60), (240, 140, 120))][(i - 1) % 3]
    im, d = base(800, 800, *colors)
    if i % 2:
        face(d, 400, 350, 1.25, colors[2] + (220,))
    else:
        scissors(d, 270, 280, 1.5, colors[2] + (220,))
    d.rounded_rectangle((70, 625, 730, 745), radius=22, fill=(5, 12, 25, 150))
    text(d, (400, 680), name,  thirty := 30, colors[2], anchor='mm')
    save(im, f'model-{i}.jpg')

# مقالات
for i, (name, colors) in enumerate([
    ('HAIR CARE', ((12, 25,  forty := 40), ( twenty := 20,  seventy := 70,  eighty := 80), ( seventy := 70, 200, 180))),
    ('FACE CARE', (( thirty := 30,  twenty := 20,  forty := 40), ( eighty := 80,  forty := 40,  sixty := 60), (240, 140, 120))),
    ('HAIR STYLE', ((15, 25,  forty := 40), ( fifty := 50,  seventy := 70,  ninety := 90), (235, 180, 85))),
], 1):
    im, d = base(1000, 650, *colors)
    if i == 2:
        face(d, 730, 300, 1.0, colors[2] + (220,))
    else:
        for j in range(5):
            d.arc((580 + j * 18, 130 + j * 12, 900 - j * 18, 520 - j * 12), 200, 340, fill=colors[2] + (180,), width=8)
    text(d, (90, 250), name, 48, colors[2])
    text(d, (95, 340), 'ARIA  /  EDUCATION', 22, (230, 235, 240), bold=False)
    save(im, f'blog-{["hair", "face", "style"][i-1]}.jpg')

# گالری
for i in range(1, 7):
    colors = [((12,  twenty := 20,  thirty := 30), ( forty := 40,  sixty := 60,  eighty := 80), (235, 180, 85)), (( ten := 10,  thirty := 30,  forty := 40), ( twenty := 20,  eighty := 80,  ninety := 90), ( seventy := 70, 200, 180))][i % 2]
    im, d = base(1000, 700, *colors)
    if i % 3 == 0:
        face(d, 500, 300, 1.1, colors[2] + (200,))
    elif i % 3 == 1:
        scissors(d, 330, 250, 1.5, colors[2] + (200,))
    else:
        for j in range(4):
            d.rounded_rectangle((180 + j * 40, 150 + j * 30, 800 - j * 40, 520 - j * 30), radius=30, outline=colors[2] + (150,), width=5)
    text(d, (500, 610), f'ARIA  /  GALLERY  0{i}', 25, colors[2], anchor='mm')
    save(im, f'gallery-{i}.jpg')

# آیکون PWA
for size in (192, 512):
    im = gradient(size, size, (12, 20, 38), ( thirty := 30,  sixty := 60,  eighty := 80)).convert('RGBA')
    d = ImageDraw.Draw(im)
    d.rounded_rectangle((size * .08, size * .08, size * .92, size * .92), radius=size * .2, fill=(235, 180, 85, 255))
    text(d, (size / 2, size / 2), 'A', int(size * .52), (12, 20, 38), anchor='mm')
    im.convert('RGB').save(OUT / f'icon-{size}.png', optimize=True)

print(f'Generated {len(list(OUT.glob("*.jpg")))} JPG and 2 PNG assets in {OUT}')
