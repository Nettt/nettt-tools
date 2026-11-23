# Publishing and handing off

## The tools

Everything runs through the Nettt Snippets MCP server. Names and arguments below are the short
names; the full tool prefix depends on how the server is connected (e.g.
`mcp__nettt-mcp-tools__snippets_...` locally), so match by intent rather than hardcoding one:

| Tool | Arguments | Returns |
| --- | --- | --- |
| `list-projects` | — | Projects with theme, domains and snippet count |
| `list-themes` | — | Themes with their tokens |
| `save-theme` | `slug`, `name`, `tokens`, `font_url`, `strict_theme` | Confirmation |
| `configure-project` | `project`, `name`, `theme`, `allowed_origins` | Confirmation |
| `list-components` | `key` (optional) | House-style markup to copy |
| `list-snippets` | `project` (optional) | Slug, status, project and theme per snippet |
| `get-snippet` | `slug` | Versions, URLs, embed code, current HTML/CSS/JS |
| `create-snippet` | `project`, `title`, `body_html`, `styles`, `script`, `spec`, `slug`, `description`, `theme` | Preview URL and findings |
| `update-snippet` | `slug`, `body_html`, `styles`, `script`, `spec` | Preview URL and findings |
| `lint-snippet` | `slug` | Findings |
| `publish-snippet` | `slug`, `allowed_origins` | Public URL, embed code, CSP rules |
| `rollback-snippet` | `slug`, `version` | The restored version |
| `request-snippet-image-upload` | `slug`, `filename`, `alt` | A one-time upload URL and the `curl` command; the upload returns the `src` |
| `add-snippet-image` | `slug`, `filename`, `base64`, `alt` | The `src` and sample markup — small images without a shell only |
| `remove-snippet-image` | `slug`, `image` | Confirmation |
| `delete-snippet` | `slug` | Confirmation — irreversible |

Slugs are unique per project, so the same name can exist in two projects. Every tool therefore
accepts an optional `project`; the error message tells you when you need it.

`update-snippet` **replaces** the content, it doesn't merge. Always send the full new `body_html`,
not just the changed part.

## Handling findings

Every finding has a code, the line, what's wrong, and what's expected. Fix them and lint again;
don't publish just to see if it slips through anyway.

- **`E_...`** blocks publishing. Fix it.
- **`W_...`** lets you through, but there's almost always a reason to fix it anyway — especially
  `W_HARDCODED_COLOR`, since that's exactly what breaks per-client theming.

If `publish-snippet` is refused, nothing gets published and the previous version stays live. Fix it
with `update-snippet` and try again.

## Visibility

Every snippet gets an unguessable URL and is `noindex`. There's no public-or-not choice: the URL
itself is the secret. Share it with the same care as a document share link.

Anyone repeatedly requesting non-existent snippet URLs gets blocked. Never probe for URLs; use
`list-snippets` instead.

Set `allowed_origins` to the client's domains (`["https://client.com", "https://www.client.com"]`) if
they need to differ per snippet. Usually the project already has this set correctly.

## What to hand off

Give the user these three things, in this order:

1. **The public URL** — to share or check.
2. **The embed block** — exactly as `publish-snippet` returns it, including the `<script>`. That
   script is optional: if the CMS strips it (Statamic Bard does this with raw `<script>` tags), the
   snippet still works at its measured height, it just stops resizing. Mention that when it applies.
3. **The CSP rules** — only relevant if the client site has a strict Content-Security-Policy. Mention
   them, but don't make a point of it if it doesn't apply.

## If something breaks on the client site

- **Blank area** — usually `frame-src` in the client's CSP, or `allowed_origins` missing the domain.
  The fallback link "Open in a new window" should still be visible.
- **Stuck at the fixed height** — the `<script>` got stripped or blocked. Otherwise, raise the iframe
  height manually.
- **Looks different from the preview** — almost always a hardcoded colour or font instead of a token.
  Lint again and check the warnings.
