---
name: nettt-xd-to-md
description: Generate a complete Markdown style document from an Adobe XD developer/spec link — typography in rem (1rem = 16px), HEX color palette, border-radius, shadows, spacing/grid, components, font licensing, a block inventory mapped against the Nettt statamicstarter, and Tailwind v4 advice. It also archives every source asset (artboards, thumbnails, embedded images) into the documentation folder. Use when given an Adobe XD share/spec URL and asked for a style guide. Client-agnostic — works for any project.
user-invocable: true
argument-hint: <xd-developer-link> [output-dir]
allowed-tools: Bash, Read, Write, Edit, WebSearch, WebFetch
---

# Nettt XD → Markdown style document

Turn a published Adobe XD developer/spec link into a complete, self-contained style
document for implementation. The heavy lifting (fetching + archiving + token
extraction) is fully automated by a bundled script; you only compose the final doc.

**This skill is client-agnostic.** Nothing is hardcoded to a single project — the
slug, output folder, fonts, colors and blocks all come from the supplied link.

## Inputs

- `$1` — **required** Adobe XD link, either `https://xd.adobe.com/view/<id>/` or `.../specs/`.
- `$2` — optional output directory. If omitted, default to `prompts/documentation/<slug>/`
  where `<slug>` is the kebab-cased XD project name (known only after step 2, so run the
  pipeline into a temp dir first if you must, or pass an explicit dir).

## Step 1 — Run the automated pipeline

Get today's date and run the bundled pipeline. It fetches the spec page, manifest, all
published artboards, every embedded image, the thumbnails, writes `source.json`, and
extracts design tokens to `extracted.json`. Stdlib only, idempotent.

`SKILL_DIR` is the directory containing this SKILL.md (its path is provided to you when the
skill is invoked — this skill may be installed globally in `~/.claude/skills/nettt-xd-to-md`
or inside a project). The bundled scripts live in `$SKILL_DIR/scripts/`.

```bash
SKILL_DIR="<the directory this SKILL.md lives in>"   # e.g. ~/.claude/skills/nettt-xd-to-md
TODAY="$(date +%F)"
python3 "$SKILL_DIR/scripts/xd_fetch.py" "<xd-link>" "<out-dir>" --iso-now "$TODAY" \
  [--pdf <vector-export.pdf>] [--thumb-dpi 96]
```

- If the script reports it cannot find the manifest URL, the share link is private or
  expired — ask the user to re-publish "Share for Development" in XD and resend the link.
- The archive lands in `<out-dir>/xd-spec-export/` (manifest, `*.agc`, `thumbnails/`,
  `resources/` + `resources/index.json`, `source.json`, `extracted.json`).
- **Hi-res thumbnails**: the CDN only serves ~960px-wide artboard thumbnails (blurry for a
  1920px design). If a **vector PDF export** of the same artboards is available, the script
  rasterizes it with `pdftoppm` (poppler) and replaces each thumbnail with a crisp render,
  mapping PDF pages to artboards by aspect ratio. It auto-detects a `*.pdf` sibling in
  `<out-dir>`; otherwise pass `--pdf <path>`. Tune sharpness with `--thumb-dpi` (default 96 ≈
  2560px wide; use 144 for ~3840px). No PDF or no `pdftoppm` → CDN thumbnails are kept.
  If the user wants hi-res but provides no PDF, ask them for a PDF export from XD
  (File ▸ Export, or Share ▸ PDF) — XD does not expose a higher-res raster otherwise.

## Step 2 — Read the extracted tokens and look at the screens

1. Read `<out-dir>/xd-spec-export/extracted.json` and `source.json`.
2. Read each PNG in `xd-spec-export/thumbnails/` with the Read tool to see the actual
   design — you need the visuals to name sections, buttons, icons, the logo, and to map
   font sizes to roles. The token JSON tells you *what*; the thumbnails tell you *where*.

### Key facts about the data
- **Typography**: `extracted.json.typography.scale` already applies the rule — every px is
  rounded to the **nearest even integer, ties up**, *then* divided by 16 for rem
  (15→16→`1rem`, 17→18→`1.125rem`, 25→26→`1.625rem`). Report `rem | original px → rounded px | weight | role`.
- **Arial = likely substitution.** XD renders an unavailable brand font as Arial in the
  published spec. If a family is `Arial`, treat it as the placeholder for the real brand
  sans-serif and say so explicitly. Cross-check against the original `.xd` file's fonts if
  the user has it (e.g. Komet for Online Natuursteen). Never present Arial as the intended font without this caveat.
- **Colors**: group **near-identical** HEX values (anti-aliasing produces e.g. `#CD5408`/
  `#CD530A`/`#CD5309` for one brand orange) into a single swatch; pick the most frequent as
  canonical. Classify each as brand / neutral / text / background / border by usage.
- **Border-radius** values are real web px (artboard layout width is 1920 at a 12-col grid);
  convert to rem as given. State the rounded-vs-sharp verdict.
- **Shadows**: only `visible` drop shadows are counted. Zero ⇒ the design is flat; say so.
- **Spacing/grid**: `extracted.json.spacing.artboards.<slug>` has layout width, columns,
  gutter and margins.

## Step 3 — Rename the embedded resources by content

The pipeline saves images under `xd-spec-export/resources/` with hash filenames and a
`resources/index.json` listing each file with its dimensions and an empty `describedName`.
Give every image a logical, content-describing name:

1. Resources are usually WebP. The Read tool may not preview WebP — convert for viewing:
   `for f in resources/*.webp; do sips -s format png "$f" --out "/tmp/resview/$(basename "${f%.webp}").png"; done`
   (use the manifest dimensions in `index.json` as a hint: ultra-wide = banner/hero,
   square = product/avatar, tiny-wide = logo/rating bar).
2. Read each converted image and decide a short **kebab-case** name describing the content
   (e.g. `logo-online-natuursteen`, `hero-houses-facade`, `product-hardsteen-vensterbank`,
   `customer-service-agent`, `reviews-slider`, `delivery-vans-fleet`, `marble-texture-background`).
3. Rename the real `.webp` files to those names and set `describedName` in `index.json`
   (keep the `hash` field for traceability back to the XD component).

## Step 4 — Font licensing (WebSearch)

For each **real** font family (exclude the Arial substitution placeholder, but name the
brand font it stands in for), use WebSearch to determine:
foundry, the site where it is licensed, and whether a paid **webfont** license is required.
Common sources: Google Fonts (free), Adobe Fonts, MyFonts, TypeMates, Latinotype, etc.
Link the license page. If a font is free on Google Fonts, say so.

## Step 5 — Block / section inventory

Compare the sections seen in the artboards against the Nettt standard starter blocks.

1. If a local **statamicstarter** checkout is available, re-scan it at runtime (the baseline
   drifts) for the current handles: `resources/fieldsets/page_builder*.yaml`, the richtext
   sets in `resources/fieldsets/richtext.yaml`, and `resources/views/components/page_builder/`.
   Locate it without hardcoding a path — try, in order:
   - a `STATAMICSTARTER_PATH` environment variable, if set;
   - a `statamicstarter` sibling of the current project (e.g. `../statamicstarter` or
     `$(git rev-parse --show-toplevel)/../statamicstarter`);
   - `find` it under the user's projects dir, e.g.
     `find "$HOME" -maxdepth 4 -type d -name statamicstarter 2>/dev/null | head -1`.
   If no checkout is found, fall back to the baseline list below (it's kept current here).
2. Baseline standard handles:
   - Page builder: `text`, `text-image`, `slider`, `hotspots`, `faqs`, `latest_news`,
     `employees`, `logo_slider`, `text_cols`, `form`
   - Richtext (Bard): `highlighted_text`, `gallery`, `buttons`, `image`, `video`, `form`
   - Layout: header (`navigation/_main` + `_main_mobile`, search), footer (logo/address/
     socials/2 menu cols/legal+cookie nav), breadcrumbs, `cover_block_basic` (hero).
   - Sliders use **Swiper.js**; galleries use **Fancybox**.
3. For every distinct section in the design (hero/cover, sliders/carousels, product grid,
   USP/trust bar, reviews/testimonials, image+text, CTA blocks, FAQ/accordion, nav/header,
   footer, …) tag it **standard** (reuse an existing block), **variant** (existing block
   needs a restyle) or **new** (build a custom block), with the matching standard handle and
   a one-line note on the work implied. Call out sliders and the footer/header explicitly.

## Step 6 — Compose `stijldocument.md` (English)

Write `<out-dir>/stijldocument.md` with these sections, in order:

1. **Source materials** — XD link + publish info from `source.json`, the artboard list, and
   relative links into `xd-spec-export/` (manifest, `.agc`, `resources/`, `thumbnails/`).
2. **Typography** — base `1rem = 16px`, the even-rounding rule stated, then the type-scale
   table `rem | original px → rounded px | weight | role`.
3. **Font licensing** — per family: foundry, license site (linked), webfont required y/n,
   substitution caveats.
4. **Color palette** — HEX swatch table with role and usage frequency; gradients separately.
5. **Border-radius** — verdict + the radius values in rem.
6. **Shadows** — ready CSS `box-shadow` values, or "no shadows used (flat design)".
7. **Spacing & grid** — layout width, columns, gutter, margins (px + rem).
8. **Buttons & components** — recurring button/component styles (fill, radius, padding,
   text style, states) read from the thumbnails + tokens.
9. **Iconography & logo** — icon style and logo variants/colors observed.
10. **Artboard thumbnails** — embed/link each PNG from `xd-spec-export/thumbnails/`.
11. **Block / section inventory** — the table from step 4.
12. **Tailwind implementation advice** — concrete Tailwind v4 mapping: `@theme` font-size
    tokens (rem), color tokens, `--radius-*`, `--shadow-*`, and `font-family` registration
    with the licensed webfonts. Keep consistent with the project's Tailwind v4 setup.

    **Nettt colour convention (required):** define every colour in `@theme` as
    `--color-ttt-<hue>`, always naming the actual hue (`orange`, `red`, `green`, `blue`,
    `navy`, `gray`, `ink`, `black`…) and prefixing it with **`ttt`** so the generated
    utilities read `text-ttt-orange`, `bg-ttt-green`, `border-ttt-red` and never collide
    with Tailwind's built-in palette. This mirrors the starter's `--color-nettt-*` tokens
    (statamicstarter `resources/css/site.css`), just with the shorter `ttt` prefix. Add
    `-dark`/`-light` suffixes for hover/tint variants (e.g. `--color-ttt-orange-dark`). Map
    the canonical brand orange to `--color-ttt-orange`; keep pure white/black as Tailwind's
    `white`/`black` unless a custom near-black is needed (then `--color-ttt-ink`). Example:

    ```css
    @theme {
      --color-ttt-orange:      #CD5408; /* brand / primary */
      --color-ttt-orange-dark: #B4490A; /* hover */
      --color-ttt-green:       #2CB864;
      --color-ttt-red:         #E5083F;
      --color-ttt-gray-light:  #F3F3F3;
      --color-ttt-border:      #E5E5E5;
    }
    /* usage: bg-ttt-orange hover:bg-ttt-orange-dark text-white border-ttt-border */
    ```

Mirror the table style already used in any existing `typografie-spec.md` in the repo.

## Step 7 — Report

Tell the user where the document and the archive live, the headline findings (fonts +
substitution note, brand colors, radius verdict, shadow verdict), and any follow-ups
(e.g. webfont licenses to buy, blocks that need building).

## Notes
- Published-spec access tokens are long-lived but not permanent. A 400/empty response means
  re-publish the link in XD.
- Re-running is safe: the pipeline skips files already downloaded.
- Vector/icon shapes live as path data inside the `.agc` JSON, not as separate SVG files;
  only raster images are extracted into `resources/`.

## Keeping this skill up to date

This skill ships with the `nettt/nettt-tools` package and is shared by every Nettt project. If something in it is wrong, outdated or missing, do not edit the copy in this project (`.ai/skills/`, `.claude/skills/`, `.agents/skills/`): the next package update overwrites it. Tell the user what is wrong and advise fixing it in the `nettt-tools` repository, followed by a release and `composer update nettt/nettt-tools` in the projects. Keep the proposed fix generic, so it works for every project that uses this skill and not only this one.

The same applies to the tools the skill relies on, such as `nettt:*` artisan commands, the vm06 scripts or MCP tools. If one of them is missing, fails or behaves differently than described here, first check whether this project runs an older `nettt/nettt-tools` version and advise updating it. If the latest version has the same problem, advise upgrading the tool in its own repository. Do not work around it with a project-specific fix.
