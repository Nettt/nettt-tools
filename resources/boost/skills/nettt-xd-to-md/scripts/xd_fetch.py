#!/usr/bin/env python3
"""Fully automated Adobe XD spec → local archive pipeline.

Given a public Adobe XD developer/spec link, this downloads everything needed to
build a style document and archives it into <out-dir>/xd-spec-export/:

  - manifest.json            raw XD manifest
  - <artboard>.agc           per published-artboard graphics (JSON)
  - thumbnails/<board>.png    rendered screen per artboard
  - resources/<hash>.<ext>    every embedded raster asset, auto-classified
  - source.json              url / docId / project name / artboards / fetchedAt
  - extracted.json           design tokens (via xd_extract.py)

Stdlib only (urllib/json/re). Idempotent: existing non-empty files are skipped.
Client-agnostic: nothing is hardcoded to a specific project.

Usage:
    python3 xd_fetch.py "<xd-developer-link>" <out-dir> [--iso-now <ISO8601>]

<out-dir> is the documentation folder for the design (e.g.
prompts/documentation/<slug>). The xd-spec-export/ subfolder is created inside it.
"""

from __future__ import annotations

import glob
import json
import os
import re
import shutil
import struct
import subprocess
import sys
import time
import urllib.request
import urllib.error

import xd_extract

DEFAULT_THUMB_DPI = 96  # 1920pt artboard -> ~2560px wide; bump for more detail

CDN = "https://cdn-sharing.adobecc.com/content/storage/id/urn:aaid:sc:US:{doc}"
SPEC_HEADERS = {"User-Agent": "Mozilla/5.0 (nettt-xd-to-md)"}


def http_get(url: str, retries: int = 3, binary: bool = False):
    last = None
    for attempt in range(retries):
        try:
            req = urllib.request.Request(url, headers=SPEC_HEADERS)
            with urllib.request.urlopen(req, timeout=60) as resp:
                data = resp.read()
                return data if binary else data.decode("utf-8", "replace")
        except (urllib.error.URLError, urllib.error.HTTPError) as e:
            last = e
            time.sleep(1.5 * (attempt + 1))
    raise SystemExit(f"Failed to fetch {url}\n  {last}")


def normalize_link(link: str) -> str:
    """Accept .../view/<id> or .../view/<id>/specs/ and return the /specs/ form."""
    link = link.strip().rstrip("/")
    if not link.endswith("/specs"):
        link = link + "/specs"
    return link + "/"


def find_manifest_url(spec_html: str) -> str:
    m = re.search(
        r"https://cdn-sharing\.adobecc\.com/[^\"'\s]*component_id=manifest[^\"'\s]*",
        spec_html,
    )
    if not m:
        raise SystemExit(
            "Could not find the manifest URL in the spec page. The share link may be "
            "private or expired — re-publish 'Share for Development' in XD."
        )
    return m.group(0).replace("&amp;", "&")


def parse_cdn_params(manifest_url: str):
    doc = re.search(r"urn:aaid:sc:US:([0-9a-f-]+)", manifest_url).group(1)
    api_key = re.search(r"api_key=([^&]+)", manifest_url).group(1)
    token = re.search(r"access_token=([^&]+)", manifest_url).group(1)
    return doc, api_key, token


def component_url(doc, api_key, token, component_id):
    # NOTE: the ;revision=0 matrix param is REQUIRED — without it the CDN 400s.
    base = CDN.format(doc=doc)
    return f"{base};revision=0?component_id={component_id}&api_key={api_key}&access_token={token}"


def sniff_ext(data: bytes) -> str:
    if data[:8] == b"\x89PNG\r\n\x1a\n":
        return "png"
    if data[:3] == b"\xff\xd8\xff":
        return "jpg"
    if data[:6] in (b"GIF87a", b"GIF89a"):
        return "gif"
    if data[:4] == b"RIFF" and data[8:12] == b"WEBP":
        return "webp"
    head = data[:256].lstrip()
    if head[:5].lower() == b"<?xml" or head[:4].lower() == b"<svg":
        return "svg"
    return "bin"


def collect_components(node, out):
    """Recursively gather every component (with its id/path) from the manifest tree."""
    if isinstance(node, dict):
        for comp in node.get("components", []) or []:
            cid = comp.get("component_id") or comp.get("id")
            if cid:
                out.append({
                    "id": cid,
                    "path": comp.get("path"),
                    "type": comp.get("type"),
                    "rel": comp.get("rel"),
                    "width": comp.get("width"),
                    "height": comp.get("height"),
                })
        for child in node.get("children", []) or []:
            collect_components(child, out)
    return out


def png_dims(path):
    """Read (width, height) from a PNG header — stdlib only, no PIL."""
    with open(path, "rb") as fh:
        head = fh.read(24)
    if head[:8] != b"\x89PNG\r\n\x1a\n":
        return None
    return struct.unpack(">II", head[16:24])


def render_hires_thumbnails(pdf_path, boards, export_dir, dpi):
    """Rasterize a vector PDF export at high DPI and map each page to the artboard
    whose CDN thumbnail has the closest aspect ratio (height/width). Overwrites the
    low-res CDN thumbnails. Requires `pdftoppm` (poppler) on PATH."""
    if not shutil.which("pdftoppm"):
        print("      pdftoppm not found — keeping CDN thumbnails (install poppler for hi-res)")
        return 0
    thumb_dir = os.path.join(export_dir, "thumbnails")
    tmp_prefix = os.path.join(thumb_dir, "_hires")
    try:
        subprocess.run(
            ["pdftoppm", "-png", "-r", str(dpi), pdf_path, tmp_prefix],
            check=True, capture_output=True,
        )
    except subprocess.CalledProcessError as e:
        print(f"      pdftoppm failed ({e.returncode}) — keeping CDN thumbnails")
        return 0
    pages = sorted(glob.glob(tmp_prefix + "*.png"))
    if not pages:
        return 0
    page_aspect = []
    for p in pages:
        d = png_dims(p)
        page_aspect.append((p, (d[1] / d[0]) if d and d[0] else 0))
    # Greedy one-to-one match: each artboard thumbnail -> closest-aspect page.
    replaced = 0
    used = set()
    for b in boards:
        cdn = os.path.join(thumb_dir, f"{b['slug']}.png")
        if not exists_nonempty(cdn):
            continue
        d = png_dims(cdn)
        target = (d[1] / d[0]) if d and d[0] else 0
        best, best_diff = None, 1e9
        for i, (p, asp) in enumerate(page_aspect):
            if i in used:
                continue
            diff = abs(asp - target)
            if diff < best_diff:
                best, best_diff = i, diff
        if best is not None:
            used.add(best)
            shutil.move(page_aspect[best][0], cdn)
            replaced += 1
    for p in pages:  # clean any unmatched leftovers
        if os.path.exists(p):
            os.remove(p)
    return replaced


def artboard_graphics(manifest):
    """Return [{name, agc_id, thumb_id}] for published artboards only."""
    boards = []

    def walk(node):
        if isinstance(node, dict):
            if node.get("path", "").startswith("artboard-"):
                name = node.get("name") or node.get("path")
                agc_id = thumb_id = None
                for comp in node.get("components", []) or []:
                    if comp.get("path") == "thumbnailGraphicContent.png":
                        thumb_id = comp.get("id")
                for child in node.get("children", []) or []:
                    if child.get("path") == "graphics":
                        for comp in child.get("components", []) or []:
                            if comp.get("path") == "graphicContent.agc":
                                agc_id = comp.get("id")
                if agc_id:
                    boards.append({"name": name, "agc_id": agc_id, "thumb_id": thumb_id})
            for child in node.get("children", []) or []:
                walk(child)

    walk(manifest)
    return boards


def slugify(name: str) -> str:
    s = re.sub(r"[^a-zA-Z0-9]+", "-", (name or "")).strip("-").lower()
    return s or "artboard"


def write_bytes(path, data):
    with open(path, "wb") as fh:
        fh.write(data)


def exists_nonempty(path):
    return os.path.isfile(path) and os.path.getsize(path) > 0


def main(argv):
    if len(argv) < 3:
        raise SystemExit(
            'usage: xd_fetch.py "<xd-link>" <out-dir> '
            "[--iso-now <ISO8601>] [--pdf <path>] [--thumb-dpi <n>]"
        )
    link = argv[1]
    out_dir = argv[2]
    iso_now = argv[argv.index("--iso-now") + 1] if "--iso-now" in argv else ""
    pdf_arg = argv[argv.index("--pdf") + 1] if "--pdf" in argv else None
    thumb_dpi = int(argv[argv.index("--thumb-dpi") + 1]) if "--thumb-dpi" in argv else DEFAULT_THUMB_DPI

    export_dir = os.path.join(out_dir, "xd-spec-export")
    os.makedirs(os.path.join(export_dir, "thumbnails"), exist_ok=True)
    os.makedirs(os.path.join(export_dir, "resources"), exist_ok=True)

    spec_url = normalize_link(link)
    print(f"[1/6] Fetching spec page: {spec_url}")
    html = http_get(spec_url)
    project_name = ""
    m = re.search(r'name="twitter:title" content="([^"]+)"', html)
    if m:
        project_name = m.group(1)
    publish_date = ""
    m = re.search(r'content="(\d+ Screens?, Published on [^"]+)"', html)
    if m:
        publish_date = m.group(1)

    manifest_url = find_manifest_url(html)
    doc, api_key, token = parse_cdn_params(manifest_url)
    print(f"      docId={doc}  project={project_name!r}")

    print("[2/6] Downloading manifest")
    manifest_raw = http_get(manifest_url)
    manifest = json.loads(manifest_raw)
    write_bytes(os.path.join(export_dir, "manifest.json"), manifest_raw.encode("utf-8"))
    if not project_name:
        project_name = manifest.get("name", "")

    boards = artboard_graphics(manifest)
    print(f"[3/6] Downloading {len(boards)} artboard graphics (.agc)")
    board_names = []
    for b in boards:
        slug = slugify(b["name"])
        board_names.append({"name": b["name"], "slug": slug})
        agc_path = os.path.join(export_dir, f"{slug}.agc")
        if not exists_nonempty(agc_path):
            data = http_get(component_url(doc, api_key, token, b["agc_id"]), binary=True)
            write_bytes(agc_path, data)
        if b["thumb_id"]:
            thumb_path = os.path.join(export_dir, "thumbnails", f"{slug}.png")
            if not exists_nonempty(thumb_path):
                data = http_get(component_url(doc, api_key, token, b["thumb_id"]), binary=True)
                write_bytes(thumb_path, data)

    print("[4/6] Downloading embedded resources (images)")
    comps = collect_components(manifest, [])
    seen = set()
    res_count = 0
    res_index = []
    for comp in comps:
        cid = comp["id"]
        if cid in seen:
            continue
        seen.add(cid)
        rel = comp.get("rel")
        path = comp.get("path") or ""
        # Skip the structural components already handled / not assets.
        if path in ("graphicContent.agc", "interactions.json", "globalResources.json"):
            continue
        if rel == "thumbnail" or path.endswith(".agc"):
            continue
        # Resource components have a hash-like path under resources/.
        if not re.fullmatch(r"[0-9a-f]{16,}", path):
            continue
        try:
            data = http_get(component_url(doc, api_key, token, cid), binary=True)
        except SystemExit:
            continue
        if not data:
            continue
        ext = sniff_ext(data)
        fname = f"{path[:16]}.{ext}"
        dest = os.path.join(export_dir, "resources", fname)
        if not exists_nonempty(dest):
            write_bytes(dest, data)
            res_count += 1
        res_index.append({
            "file": fname,
            "hash": path[:16],
            "width": comp.get("width"),
            "height": comp.get("height"),
            "describedName": None,  # filled in by the rename step (see SKILL.md)
        })
    # index.json gives dimensions + a slot for descriptive names. The skill renames the
    # files by content (needs vision) and updates this index.
    with open(os.path.join(export_dir, "resources", "index.json"), "w", encoding="utf-8") as fh:
        json.dump({"resources": sorted(res_index, key=lambda r: r["file"])}, fh, indent=2)
    print(f"      saved {res_count} resource file(s)")

    # Hi-res thumbnails: rasterize a vector PDF export when available; else keep CDN PNGs.
    pdf_path = pdf_arg
    if not pdf_path:
        siblings = sorted(glob.glob(os.path.join(out_dir, "*.pdf")))
        pdf_path = siblings[0] if siblings else None
    if pdf_path and os.path.isfile(pdf_path):
        print(f"      hi-res thumbnails from PDF ({os.path.basename(pdf_path)} @ {thumb_dpi}dpi)")
        n = render_hires_thumbnails(pdf_path, board_names, export_dir, thumb_dpi)
        print(f"      replaced {n} thumbnail(s) with hi-res renders")
    else:
        print("      no vector PDF found — thumbnails stay at CDN resolution (pass --pdf for hi-res)")

    print("[5/6] Writing source.json")
    source = {
        "url": link,
        "specUrl": spec_url,
        "docId": doc,
        "projectName": project_name,
        "publishInfo": publish_date,
        "artboards": board_names,
        "fetchedAt": iso_now,
    }
    with open(os.path.join(export_dir, "source.json"), "w", encoding="utf-8") as fh:
        json.dump(source, fh, indent=2)

    print("[6/6] Extracting design tokens")
    tokens = xd_extract.extract_dir(export_dir)
    with open(os.path.join(export_dir, "extracted.json"), "w", encoding="utf-8") as fh:
        json.dump(tokens, fh, indent=2)

    fams = ", ".join(sorted(tokens["typography"]["families"]))
    print("\nDone.")
    print(f"  archive       : {export_dir}")
    print(f"  artboards     : {len(board_names)} ({', '.join(b['slug'] for b in board_names)})")
    print(f"  resources     : {res_count}")
    print(f"  font families : {fams}")
    print(f"  type sizes    : {len(tokens['typography']['scale'])}")
    print(f"  fill colors   : {len(tokens['colors']['fills'])}")
    print(f"  radius        : {tokens['borderRadius']['verdict']} ({len(tokens['borderRadius']['values'])} values)")
    print(f"  shadows       : {len(tokens['shadows'])}")


if __name__ == "__main__":
    sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
    main(sys.argv)
