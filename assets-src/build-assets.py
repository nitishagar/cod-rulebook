#!/usr/bin/env python3
"""Build listing banner + icon in a Sarvam-inspired palette (near-black,
saffron orange, cream). Outputs land in assets-src/ for the SVN /assets dir.
"""
import os

from PIL import Image, ImageDraw, ImageFont

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
OUT = os.path.join(ROOT, "assets-src")
os.makedirs(OUT, exist_ok=True)

INK = (12, 10, 9)          # near-black maroon
SAFFRON = (255, 107, 26)   # saffron orange
SAFFRON_DEEP = (194, 65, 12)
CREAM = (255, 247, 237)
MUTED = (214, 193, 173)

FONT_BOLD = "/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf"
FONT_REG = "/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf"


def vgradient(size, top, bottom):
    img = Image.new("RGB", size, top)
    px = img.load()
    w, h = size
    for y in range(h):
        t = y / max(h - 1, 1)
        px[0, y]  # touch
        r = int(top[0] + (bottom[0] - top[0]) * t)
        g = int(top[1] + (bottom[1] - top[1]) * t)
        b = int(top[2] + (bottom[2] - top[2]) * t)
        for x in range(w):
            px[x, y] = (r, g, b)
    return img


def coin(draw, cx, cy, r):
    draw.ellipse([cx - r, cy - r, cx + r, cy + r], fill=SAFFRON)
    draw.ellipse([cx - r, cy - r, cx + r, cy + r], outline=SAFFRON_DEEP, width=max(2, r // 12))
    inner = int(r * 0.68)
    draw.ellipse([cx - inner, cy - inner, cx + inner, cy + inner], outline=CREAM, width=max(2, r // 18))


def banner():
    img = vgradient((1544, 500), (24, 16, 14), INK)
    d = ImageDraw.Draw(img)
    # Glow arcs bottom-right.
    for i, rad in enumerate((360, 300, 240)):
        shade = (60 + i * 40, 30 + i * 18, 18 + i * 8)
        d.ellipse([1544 - rad, 500 - rad, 1544 + rad, 500 + rad], outline=shade, width=3)
    # Coin stack motif.
    coin(d, 1290, 250, 120)
    coin(d, 1290, 215, 120)
    coin(d, 1290, 180, 120)
    d.text((1290, 180), "\u20b9", font=ImageFont.truetype(FONT_BOLD, 110), fill=INK, anchor="mm")
    # Wordmark.
    d.text((110, 175), "COD Rulebook", font=ImageFont.truetype(FONT_BOLD, 104), fill=CREAM)
    d.text((112, 300), "for WooCommerce", font=ImageFont.truetype(FONT_REG, 54), fill=SAFFRON)
    d.text((112, 385), "COD fees and hide-rules. Free, no code, both checkouts.",
           font=ImageFont.truetype(FONT_REG, 34), fill=MUTED)
    img.save(os.path.join(OUT, "banner-1544x500.png"))


def icon():
    img = vgradient((256, 256), (30, 20, 16), INK)
    d = ImageDraw.Draw(img)
    d.rounded_rectangle([8, 8, 248, 248], radius=44, outline=SAFFRON, width=6)
    coin(d, 128, 118, 62)
    coin(d, 128, 96, 62)
    d.text((128, 96), "\u20b9", font=ImageFont.truetype(FONT_BOLD, 56), fill=INK, anchor="mm")
    d.text((128, 205), "COD", font=ImageFont.truetype(FONT_BOLD, 44), fill=CREAM, anchor="mm")
    img.save(os.path.join(OUT, "icon-256x256.png"))


banner()
icon()
print("assets-src: banner + icon written")
