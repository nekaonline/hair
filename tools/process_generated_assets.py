"""کراپ و آماده‌سازی دارایی‌های عکاسی تولیدشده برای کارت‌ها و گالری."""
from pathlib import Path
from PIL import Image, ImageOps, ImageEnhance

ROOT = Path(__file__).resolve().parents[1]
IMG = ROOT / 'public' / 'assets' / 'img'


def fit(source, target, size, centering=(0.5, 0.5), flip=False):
    image = Image.open(IMG / source).convert('RGB')
    if flip:
        image = ImageOps.mirror(image)
    image = ImageOps.fit(image, size, method=Image.Resampling.LANCZOS, centering=centering)
    image = ImageEnhance.Contrast(image).enhance(1.04)
    image = ImageEnhance.Color(image).enhance(1.05)
    image.save(IMG / target, quality=91, optimize=True)


fit('slider-1.jpg', 'model-5.jpg', (800, 800), (0.62, 0.52))
fit('barber-1.jpg', 'model-6.jpg', (800, 800), (0.5, 0.35))
fit('slider-2.jpg', 'blog-hair.jpg', (1000, 650), (0.5, 0.48))
fit('barber-3.jpg', 'blog-face.jpg', (1000, 650), (0.5, 0.35))
fit('model-3.jpg', 'blog-style.jpg', (1000, 650), (0.5, 0.35))
for index, (source, centering) in enumerate([
    ('slider-1.jpg', (0.5, 0.5)), ('slider-2.jpg', (0.5, 0.5)),
    ('slider-3.jpg', (0.5, 0.5)), ('barber-1.jpg', (0.5, 0.35)),
    ('barber-2.jpg', (0.5, 0.35)), ('model-4.jpg', (0.5, 0.35)),
], 1):
    fit(source, f'gallery-{index}.jpg', (1000, 700), centering, flip=index % 2 == 0)
print('Processed generated photography into portfolio, blog and gallery assets.')
