"""Builds the WPZOOM AI mark: the WPZOOM framework's serif W (glyph e600 of wpzoom-icon) plus two sparkles.

All geometry is in a 1024 box, y down. Variants differ in W scale/position and sparkle placement.
"""
import json, sys

# The W outline from the font glyph, absolute points in font units (y up, ascent 960).
W_FONT = [
    (199.424, 619.776), (337.664, 186.624), (386.048, 186.624), (521.984, 497.664), (657.152, 186.624),
    (705.536, 186.624), (841.472, 619.776), (895.232, 619.776), (895.232, 697.344), (680.192, 697.344),
    (680.192, 619.776), (749.312, 619.776), (672.512, 354.048), (547.328, 648.192), (501.248, 648.192),
    (376.064, 354.048), (293.888, 619.776), (360.704, 619.776), (360.704, 697.344), (145.664, 697.344),
    (145.664, 619.776),
]
W_PTS = [(x, 960 - y) for x, y in W_FONT]          # y down
WX0, WX1 = min(p[0] for p in W_PTS), max(p[0] for p in W_PTS)
WY0, WY1 = min(p[1] for p in W_PTS), max(p[1] for p in W_PTS)


def fmt(v):
    return ('%.1f' % v).rstrip('0').rstrip('.')


def w_path(scale, x, y):
    """W scaled by `scale`, its bounding box's top-left placed at (x, y)."""
    pts = [((px - WX0) * scale + x, (py - WY0) * scale + y) for px, py in W_PTS]
    return 'M' + ' L'.join(f'{fmt(a)} {fmt(b)}' for a, b in pts) + ' Z'


def sparkle(cx, cy, r, k=0.16):
    """Four-point star with concave sides."""
    c = r * k
    return (f'M{fmt(cx)} {fmt(cy - r)} Q{fmt(cx + c)} {fmt(cy - c)} {fmt(cx + r)} {fmt(cy)} '
            f'Q{fmt(cx + c)} {fmt(cy + c)} {fmt(cx)} {fmt(cy + r)} '
            f'Q{fmt(cx - c)} {fmt(cy + c)} {fmt(cx - r)} {fmt(cy)} '
            f'Q{fmt(cx - c)} {fmt(cy - c)} {fmt(cx)} {fmt(cy - r)} Z')


SQUARE = 'M128 0H896C966.7 0 1024 57.3 1024 128V896C1024 966.7 966.7 1024 896 1024H128C57.3 1024 0 966.7 0 896V128C0 57.3 57.3 0 128 0Z'

W_W = WX1 - WX0
W_H = WY1 - WY0

VARIANTS = {
    # A: W slightly smaller, lowered and left; big sparkle top-right, small one beside it.
    'A': dict(w=(0.8, 112, 470), sparkles=[(790, 260, 150), (590, 175, 66)]),
    # B: W full width lowered; sparkles sit in the band above it.
    'B': dict(w=(0.86, (1024 - W_W * 0.86) / 2, 450), sparkles=[(770, 225, 130), (590, 150, 58)]),
    # C: W centred and smaller; one big sparkle over the top-right serif, a small one top-left of it.
    'C': dict(w=(0.74, 120, 500), sparkles=[(805, 285, 165), (610, 165, 62), (905, 520, 0)]),
}


def build(name):
    v = VARIANTS[name]
    w = w_path(*v['w'])
    sp = [sparkle(cx, cy, r) for cx, cy, r in v['sparkles'] if r]
    return {'w': w, 'sparkles': sp}


if __name__ == '__main__':
    json.dump({n: build(n) for n in VARIANTS} | {'square': SQUARE}, sys.stdout)
