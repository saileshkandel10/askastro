#!/usr/bin/env python3
"""Generate the ASK ASTRO PWA icon set from the brand mark.

Brand: navy #11152C, royal #292448, gold #C49A52, ivory #F6F1E8.
Mark: gold crescent moon + star inside a thin gold ring (matches the
MoonStar brand mark used in resources/js/Components/ui/BrandMark.vue).
Maskable variants keep all artwork inside the 80% safe zone on a
full-bleed navy background. Requires Pillow. Run from repo root:

    python3 scripts/generate-pwa-icons.py
"""
import math
import os

from PIL import Image, ImageDraw

NAVY = (0x11, 0x15, 0x2C)
ROYAL = (0x29, 0x24, 0x48)
GOLD = (0xC4, 0x9A, 0x52)
GOLD_LIGHT = (0xE3, 0xC8, 0x8F)
IVORY = (0xF6, 0xF1, 0xE8)

OUT = os.path.join(os.path.dirname(__file__), "..", "public", "icons")


def star(draw, cx, cy, r, fill):
    pts = []
    for i in range(8):
        ang = math.pi / 2 + i * math.pi / 4
        rad = r if i % 2 == 0 else r * 0.32
        pts.append((cx + rad * math.cos(ang), cy - rad * math.sin(ang)))
    draw.polygon(pts, fill=fill)


def render(size, maskable=False):
    ss = 4  # supersample
    s = size * ss
    img = Image.new("RGB", (s, s), NAVY)
    d = ImageDraw.Draw(img, "RGBA")
    # subtle royal radial-ish disc behind the mark
    d.ellipse([-s * 0.25, -s * 0.35, s * 1.25, s * 1.15], fill=ROYAL + (110,))
    # artwork scale: maskable safe zone is the central 80%
    scale = 0.72 if maskable else 0.92
    cx = cy = s / 2
    ring_r = s * 0.40 * scale
    ring_w = max(2, int(s * 0.012 * scale))
    d.ellipse([cx - ring_r, cy - ring_r, cx + ring_r, cy + ring_r],
              outline=GOLD + (255,), width=ring_w)
    # crescent: gold disc minus offset navy disc
    moon_r = s * 0.27 * scale
    mx, my = cx - s * 0.05 * scale, cy + s * 0.02 * scale
    layer = Image.new("RGBA", (s, s), (0, 0, 0, 0))
    ld = ImageDraw.Draw(layer)
    ld.ellipse([mx - moon_r, my - moon_r, mx + moon_r, my + moon_r], fill=GOLD + (255,))
    off = moon_r * 0.55
    ld.ellipse([mx - moon_r + off, my - moon_r - off * 0.45,
                mx + moon_r + off, my + moon_r - off * 0.45], fill=(0, 0, 0, 0))
    # punch the offset disc out properly via alpha compositing mask
    mask = Image.new("L", (s, s), 0)
    md = ImageDraw.Draw(mask)
    md.ellipse([mx - moon_r, my - moon_r, mx + moon_r, my + moon_r], fill=255)
    md.ellipse([mx - moon_r + off, my - moon_r - off * 0.45,
                mx + moon_r + off, my + moon_r - off * 0.45], fill=0)
    gold = Image.new("RGBA", (s, s), GOLD + (255,))
    img.paste(gold, (0, 0), mask)
    d = ImageDraw.Draw(img, "RGBA")
    # star at upper right of crescent + two small ivory dots
    star(d, cx + s * 0.20 * scale, cy - s * 0.19 * scale, s * 0.085 * scale, GOLD_LIGHT)
    for dx, dy, r in [(0.26, 0.10, 0.016), (-0.24, -0.24, 0.013), (0.05, 0.30, 0.012)]:
        rr = s * r * scale
        d.ellipse([cx + s * dx * scale - rr, cy + s * dy * scale - rr,
                   cx + s * dx * scale + rr, cy + s * dy * scale + rr], fill=IVORY + (220,))
    return img.resize((size, size), Image.LANCZOS)


def main():
    os.makedirs(OUT, exist_ok=True)
    targets = [
        ("icon-192.png", 192, False),
        ("icon-512.png", 512, False),
        ("icon-maskable-192.png", 192, True),
        ("icon-maskable-512.png", 512, True),
        ("apple-touch-icon.png", 180, True),
        ("icon-96.png", 96, False),
    ]
    for name, size, maskable in targets:
        render(size, maskable).save(os.path.join(OUT, name), optimize=True)
        print(name, size)


if __name__ == "__main__":
    main()
