# Writing a snippet

## What you supply

Only the content. The shell — doctype, charset, viewport, house-style tokens, the Tailwind browser
build and the resize script — gets wrapped around it. Ship your own `<html>`, `<head>` or `<body>`
and the linter rejects the snippet (`E_DOC_STRUCTURE`).

Three fields:

| Field | What goes in it |
| --- | --- |
| `body_html` | The markup. Tailwind utility classes work as normal. |
| `styles` | Only CSS you can't do with utilities. Optional. |
| `script` | Only behaviour that genuinely needs JavaScript. Optional. |

## The outer wrapper

Start every snippet with the same wrapper. It sets the margin evenly on all sides — equal whitespace
left, right, top and bottom — and keeps the snippet from touching the edge of the frame:

```html
<article class="font-nettt text-nettt-ink p-10">
    ... the blocks from the catalogue ...
</article>
```

Don't use `mx-auto max-w-*` on that wrapper: the width is set by the column the client pastes the
snippet into, and a max-width would give it more whitespace left and right than top and bottom.
Control line length with `max-w-3xl` on the paragraphs themselves, not on the wrapper.

## House style

The Nettt tokens are available both as Tailwind classes and as CSS variables:

| Token | Tailwind | What for |
| --- | --- | --- |
| `--color-nettt-pink` | `bg-nettt-pink`, `text-nettt-pink` | Accent, one per screen |
| `--color-nettt-ink` | `text-nettt-ink` | Body text — black, which reads calmer over a full page |
| `--color-nettt-darkblue` | `text-nettt-darkblue` | Headings and accents |
| `--color-nettt-gray` | `bg-nettt-gray` | Cards and surfaces |
| `--color-nettt-blue` / `-green` / `-orange` / `-purple` | same | Charts and accents |
| `--color-nettt-success` / `-warning` / `-danger` | `text-nettt-success` … | Status labels — use these, not `nettt-green`, which is a bright lime that's unreadable on white |
| `--font-heading` | `font-heading` | Headings |
| `--font-nettt` | `font-nettt` | Body text |
| `--radius-nettt` | `rounded-nettt` | Large, rounded surfaces |

**Never use a hardcoded colour or `font-family`.** Tokens get overridden per client theme; a
hardcoded `#c42069` stays pink in a blue client theme. The linter warns about it, and with a theme
that has `strict_theme` it's a hard error. Need a fallback in plain CSS?
`var(--color-nettt-pink, #c42069)`.

Call `list-themes` for the current values — this table is a memory aid, not the source of truth.

## What's off the table

A snippet runs in an iframe with `sandbox="allow-scripts"` and no `allow-same-origin`. That isn't a
setting you can work around; it's the reason free-form JavaScript on a client site is safe to ship at
all. Concretely:

- **No `localStorage`, `sessionStorage`, `indexedDB` or cookies.** They throw a `SecurityError`. Bake
  data into the HTML at publish time instead.
- **No `window.parent` or `window.top`.**
- **No modals, dropdowns, tooltips or lightboxes that need to escape the frame.** That's fundamentally
  impossible — the frame has a fixed width and only grows in height. Put expandable content in the
  flow instead (a `<details>`, an accordion that lengthens the page).
- **No `position: fixed`.** It sticks to the frame, not to the client's page.
- **No external scripts** except from `cdnjs.cloudflare.com` and `cdn.jsdelivr.net`. Pull Chart.js
  from cdnjs; everything else inline.
- **No images from a third-party host.** That leaks the visitor's IP address (GDPR). Upload them with
  `request-snippet-image-upload` (or `add-snippet-image` without a shell) and use the `src` you get back.
- **No inline `on*` attributes.** Use `addEventListener` in the `script` field.
- **No nested `<iframe>`, `<object>` or `<embed>`.**

## Images

The upload returns a path shaped like `/thumb/1600x/snippets/…`. The number is the size:

| Shape | Meaning |
| --- | --- |
| `1600x` | max 1600px wide, aspect ratio preserved |
| `x600` | max 600px tall |
| `c800x600` | cropped to exactly 800×600 |

Don't request bigger than you need; a hero can be `1600x`, a logo in a row belongs at `400x`. If the
path doesn't exist, a neutral placeholder comes back instead of a broken image.

## Accessibility

Nettt delivers WCAG 2.1 AA. The linter enforces the minimum; the rest is on you.

- Every `<img>` has an `alt`. Decorative? Then `alt=""`.
- Start with one `<h1>` and don't skip heading levels.
- Tables get a `<thead>` with `<th>`.
- Animations respect `prefers-reduced-motion`.
- Contrast: dark-blue text on white or `nettt-gray` is safe. Pink on white isn't, for body text —
  use it as an accent, not as a text colour under 18px.

## Language

Nettt and nearly all of its clients are Dutch, so default the reader-facing copy to Dutch unless the
source material, the request, or the user says otherwise. When the target language or audience isn't
obvious from the brief, ask once instead of guessing — don't silently pick English because this skill
file is in English. Whatever language the content ends up in, apply the same house-style and
readability rules; for Dutch copy, run it past the `nettt-fix-writing-style` skill before publishing
if it reads stiffly.

## Shape

- A snippet gets scanned, not read. Short paragraphs, lots of whitespace, numbers in cards.
- Responsive: `sm:` and `md:` are enough. The frame is as wide as the client's column, so design for
  320px to 1200px.
- No fixed widths above 320px, no horizontally scrolling page. Put wide tables in their own
  `overflow-x-auto` container (like the `table` component does).
- Close with a `cta` or `closing` block so the page doesn't end abruptly.
