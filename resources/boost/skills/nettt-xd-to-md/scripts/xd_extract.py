#!/usr/bin/env python3
"""Extract design tokens from downloaded Adobe XD artboard graphics (.agc files).

Parses ONLY published artboards (never the XD pasteboard, which accumulates stray
fonts from pasted elements). Produces a single machine-readable extracted.json with
typography, colors, border-radius, shadows and spacing.

Stdlib only — no pip installs. Usable standalone:

    python3 xd_extract.py <export-dir>

where <export-dir> contains <artboard>.agc files (and optionally manifest.json).
Writes <export-dir>/extracted.json.
"""

from __future__ import annotations

import glob
import json
import math
import os
import sys
from collections import defaultdict

REM_BASE_PX = 16  # 1rem = 16px (fixed)


def round_even_up(px: float) -> int:
    """Round a px value to the nearest even integer, ties up.

    15 -> 16, 17 -> 18, 25 -> 26, 30 -> 30. Odd integers go up to the next even.
    """
    n = int(math.floor(px + 0.5))  # round half up to nearest int
    if n % 2 != 0:
        n += 1
    return n


def px_to_rem(px: float) -> float:
    """Round px to an even integer first, then convert to rem on a 16px base."""
    return round(round_even_up(px) / REM_BASE_PX, 4)


def hex_from_rgb(value: dict) -> str:
    r = int(round(value.get("r", 0)))
    g = int(round(value.get("g", 0)))
    b = int(round(value.get("b", 0)))
    return "#{:02X}{:02X}{:02X}".format(r, g, b)


def color_to_hex(color: dict):
    """Return (hex, alpha) for an XD color object, or None if unsupported."""
    if not isinstance(color, dict):
        return None
    value = color.get("value")
    if not isinstance(value, dict):
        return None
    alpha = color.get("alpha", 1)
    return hex_from_rgb(value), round(float(alpha), 4)


class Extractor:
    def __init__(self):
        self.fonts = defaultdict(lambda: {"count": 0, "size_counts": defaultdict(int), "artboards": set()})
        self.fills = defaultdict(lambda: {"count": 0, "artboards": set(), "alphas": set()})
        self.strokes = defaultdict(int)
        self.gradients = []
        self.radii = defaultdict(int)  # individual non-zero corner radius -> count
        self.rect_total = 0
        self.rect_rounded = 0
        self.shadows = []  # visible drop shadows
        self.artboards = {}  # name -> {width, height}

    def walk(self, node, board):
        if isinstance(node, dict):
            self._visit(node, board)
            for v in node.values():
                self.walk(v, board)
        elif isinstance(node, list):
            for v in node:
                self.walk(v, board)

    def _visit(self, n, board):
        # Artboard dimensions + layout grid (lives under meta.ux.gridStyle)
        if n.get("type") == "artboard":
            grid = (((n.get("meta") or {}).get("ux") or {}).get("gridStyle") or {})
            self.artboards[board] = {
                "layoutWidthPx": grid.get("defaultLayoutWidth"),
                "columns": grid.get("columns"),
                "gutterPx": grid.get("gutter"),
                "rowSpacingPx": grid.get("rowSpacing"),
                "columnSpacingPx": grid.get("columnSpacing"),
                "marginLeftPx": grid.get("marginLeft"),
                "marginRightPx": grid.get("marginRight"),
            }

        style = n.get("style")
        if isinstance(style, dict):
            self._font(style, board)
            self._fill(style, board)
            self._stroke(style)
            self._shadow(style, board)

        # Border radius on rect shapes
        shape = n.get("shape")
        if isinstance(shape, dict) and shape.get("type") in ("rect", "rectangle"):
            self.rect_total += 1
            r = shape.get("r")
            corners = r if isinstance(r, list) else ([r] if r else [])
            nonzero = [c for c in corners if c]
            if nonzero:
                self.rect_rounded += 1
                for c in nonzero:
                    self.radii[float(c)] += 1

    def _font(self, style, board):
        f = style.get("font")
        if not isinstance(f, dict):
            return
        fam = f.get("family", "?")
        fstyle = f.get("style", "")
        psn = f.get("postscriptName", "")
        size = f.get("size")
        key = (fam, fstyle, psn)
        rec = self.fonts[key]
        rec["count"] += 1
        rec["artboards"].add(board)
        if size:
            rec["size_counts"][round(float(size), 2)] += 1

    def _fill(self, style, board):
        fill = style.get("fill")
        if not isinstance(fill, dict):
            return
        ftype = fill.get("type")
        if ftype == "solid":
            res = color_to_hex(fill.get("color"))
            if res:
                hex_, alpha = res
                rec = self.fills[hex_]
                rec["count"] += 1
                rec["artboards"].add(board)
                rec["alphas"].add(alpha)
        elif ftype in ("linearGradient", "radialGradient", "gradient"):
            stops = []
            grad = fill.get("gradient") or {}
            for s in (grad.get("stops") or fill.get("stops") or []):
                res = color_to_hex(s.get("color"))
                if res:
                    stops.append({"offset": s.get("offset"), "hex": res[0], "alpha": res[1]})
            if stops:
                self.gradients.append({"type": ftype, "stops": stops, "artboard": board})

    def _stroke(self, style):
        stroke = style.get("stroke")
        if isinstance(stroke, dict) and stroke.get("type") not in (None, "none"):
            res = color_to_hex(stroke.get("color"))
            if res:
                self.strokes[res[0]] += 1

    def _shadow(self, style, board):
        for flt in (style.get("filters") or []):
            if flt.get("type") != "dropShadow":
                continue
            if not flt.get("visible"):
                continue  # XD keeps hidden shadows around; only count applied ones
            for ds in flt.get("params", {}).get("dropShadows", []):
                res = color_to_hex(ds.get("color"))
                hex_, alpha = res if res else ("#000000", 1)
                self.shadows.append({
                    "dx": ds.get("dx", 0),
                    "dy": ds.get("dy", 0),
                    "blur": ds.get("r", 0),
                    "hex": hex_,
                    "alpha": alpha,
                    "artboard": board,
                })

    # ---- output building -------------------------------------------------

    def build(self):
        return {
            "remBasePx": REM_BASE_PX,
            "roundingRule": "nearest even integer, ties up, before px->rem",
            "typography": self._typography(),
            "colors": self._colors(),
            "gradients": self.gradients,
            "borderRadius": self._radius(),
            "shadows": self._shadows_out(),
            "spacing": {"artboards": self.artboards},
        }

    def _typography(self):
        scale = []
        for (fam, fstyle, psn), rec in self.fonts.items():
            for size, count in sorted(rec["size_counts"].items()):
                even = round_even_up(size)
                scale.append({
                    "family": fam,
                    "style": fstyle,
                    "postscriptName": psn,
                    "originalPx": size,
                    "roundedPx": even,
                    "rem": round(even / REM_BASE_PX, 4),
                    "count": count,
                    "artboards": sorted(rec["artboards"]),
                })
        scale.sort(key=lambda r: (-r["roundedPx"], r["family"]))
        families = {}
        for (fam, fstyle, psn), rec in self.fonts.items():
            fdata = families.setdefault(fam, {"styles": set(), "count": 0, "artboards": set()})
            fdata["styles"].add(fstyle)
            fdata["count"] += rec["count"]
            fdata["artboards"].update(rec["artboards"])
        families_out = {
            fam: {
                "styles": sorted(d["styles"]),
                "count": d["count"],
                "artboards": sorted(d["artboards"]),
            }
            for fam, d in families.items()
        }
        return {"families": families_out, "scale": scale}

    def _colors(self):
        out = []
        for hex_, rec in self.fills.items():
            out.append({
                "hex": hex_,
                "count": rec["count"],
                "artboards": sorted(rec["artboards"]),
                "alphas": sorted(rec["alphas"]),
            })
        out.sort(key=lambda c: -c["count"])
        strokes = [{"hex": h, "count": c} for h, c in sorted(self.strokes.items(), key=lambda x: -x[1])]
        return {"fills": out, "strokes": strokes}

    def _radius(self):
        radii = []
        for px, count in sorted(self.radii.items()):
            radii.append({
                "px": px,
                "rem": round(round_even_up(px) / REM_BASE_PX, 4),
                "count": count,
            })
        radii.sort(key=lambda r: -r["count"])
        ratio = (self.rect_rounded / self.rect_total) if self.rect_total else 0
        verdict = "rounded" if ratio >= 0.5 else "mostly sharp"
        return {
            "verdict": verdict,
            "roundedRectRatio": round(ratio, 2),
            "rectTotal": self.rect_total,
            "rectRounded": self.rect_rounded,
            "values": radii,
        }

    def _shadows_out(self):
        # Dedupe identical shadows, format as CSS box-shadow.
        seen = {}
        for s in self.shadows:
            key = (s["dx"], s["dy"], s["blur"], s["hex"], s["alpha"])
            seen.setdefault(key, {"count": 0, "artboards": set(), **s})
            seen[key]["count"] += 1
            seen[key]["artboards"].add(s["artboard"])
        out = []
        for key, s in seen.items():
            rgba = _rgba(s["hex"], s["alpha"])
            out.append({
                "css": f"{s['dx']}px {s['dy']}px {s['blur']}px {rgba}",
                "remCss": f"{px_to_rem(s['dx'])}rem {px_to_rem(s['dy'])}rem {px_to_rem(s['blur'])}rem {rgba}",
                "count": s["count"],
                "artboards": sorted(s["artboards"]),
            })
        return out


def _rgba(hex_, alpha):
    h = hex_.lstrip("#")
    r, g, b = int(h[0:2], 16), int(h[2:4], 16), int(h[4:6], 16)
    return f"rgba({r}, {g}, {b}, {round(alpha, 3)})"


def extract_dir(export_dir: str) -> dict:
    ex = Extractor()
    agc_files = sorted(glob.glob(os.path.join(export_dir, "*.agc")))
    if not agc_files:
        raise SystemExit(f"No .agc files found in {export_dir}")
    for fp in agc_files:
        board = os.path.basename(fp)[:-4]
        with open(fp, "r", encoding="utf-8") as fh:
            ex.walk(json.load(fh), board)
    return ex.build()


def main(argv):
    if len(argv) < 2:
        raise SystemExit("usage: xd_extract.py <export-dir>")
    export_dir = argv[1]
    result = extract_dir(export_dir)
    out_path = os.path.join(export_dir, "extracted.json")
    with open(out_path, "w", encoding="utf-8") as fh:
        json.dump(result, fh, indent=2)
    fams = ", ".join(sorted(result["typography"]["families"]))
    print(f"Wrote {out_path}")
    print(f"  font families : {fams}")
    print(f"  type sizes    : {len(result['typography']['scale'])}")
    print(f"  fill colors   : {len(result['colors']['fills'])}")
    print(f"  radius values : {len(result['borderRadius']['values'])} ({result['borderRadius']['verdict']})")
    print(f"  shadows       : {len(result['shadows'])}")


if __name__ == "__main__":
    main(sys.argv)
