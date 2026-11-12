---
name: nettt-snippet
description: Create, check and publish a Nettt snippet — a self-contained piece of web content (report, dashboard, advice page, explainer) in Nettt house style, published on its own URL and embedded via an iframe in a client's site or CMS. Use this skill for requests like "make a snippet", "turn this into a report page", "put this online as an artifact", "make an embeddable page for the client", "publish this as a standalone URL", or whenever someone wants a visual deliverable instead of plain text.
license: MIT
metadata:
  author: Nettt
---

# Nettt Snippet

A snippet is free-form HTML, CSS and JavaScript that Nettt Snippets wraps in its own document shell
and publishes at a URL. The client pastes one iframe. You only ever supply the *content* — never an
`<html>`, `<head>` or `<body>`.

All tools in this skill live on the **Nettt Snippets MCP** server (connected via `mcp.n3ttt.nl` or
`snippets.n3ttt.nl`, depending on how the project is set up). Reference them by their short names
(`list-projects`, `create-snippet`, `publish-snippet`, …) — the full tool prefix depends on how the
server is connected (e.g. `mcp__nettt-mcp-tools__snippets_...` locally, something else via a
claude.ai connector). Match by intent, never hardcode a prefix.

## Workflow

Follow these steps in order. Never skip step 1 or step 4: those two decide whether the snippet ends
up looking like Nettt at all, and whether it can be published in the first place.

### 1. Fetch the building blocks

Call **`list-projects`**, **`list-themes`** and **`list-components`**. You get back the house-style
tokens and ready-made markup. Copy that markup and adapt it; never invent your own layout. That's
the only thing that keeps every snippet from looking slightly different.

Does the client have their own brand? Lock it in once with **`save-theme`** (only the tokens that
differ) and link it with **`configure-project`**. After that, the same markup renders in their
colours and fonts without touching the HTML.

Every snippet belongs to a project. Pass a project slug to `create-snippet` (e.g. `craith-lab`); if
the project doesn't exist yet it gets created. The project determines the theme and the domains that
client's snippets are allowed to embed on, so set that up once.

### 2. Decide what goes on the page

Short and concrete, in this order: what is it about, what's the main message, which numbers or
sections belong on it, and what should the reader do next. Unsure about scope or audience? Ask the
user once instead of guessing.

### 3. Decide the language, then write the content

Read **[references/authoring.md](./references/authoring.md)** before writing a single line of HTML.
It covers the house-style rules, the tokens, and — more importantly — what's off the table because a
snippet runs in a sandbox.

Nettt and nearly all of its clients are Dutch, so **default to Dutch** for everything the reader will
see, unless the source material, the request, or the user tells you otherwise. If the target audience
or language isn't obvious from the request, ask once rather than guessing — this instruction file,
tool names, class names and the `spec` stay English regardless of the content language.

Need images? When you can run a shell command, call **`request-snippet-image-upload`** with the
`slug`, `filename` and `alt`, and run the `curl --upload-file` command it returns. The file goes
straight from disk to Nettt and the upload answers with the `src` to put in the HTML. The URL is
valid for 15 minutes and works once. Only without a shell, and only for small images, fall back to
**`add-snippet-image`** with the file as base64: base64 has to be written out character by
character, and one wrong character corrupts the image. Nettt hosts the image and serves it sized to
fit; pointing at an external host isn't allowed and gets rejected.

Then call **`create-snippet`** with `project`, `title`, `body_html`, optionally `styles` and
`script`, and always `spec`: the brief this snippet came from. Free-form HTML has no schema to
regenerate against later; that `spec` is the only thing that lets you rebuild it a year from now.

### 4. Check and fix

`create-snippet` returns findings immediately. Still something open? Call **`lint-snippet`**. Every
finding states what's wrong and what's expected instead, so fix it in one pass and lint again. Don't
publish "to see if it works" — errors block publishing anyway.

### 5. Show it

Open the preview URL from step 3 with the **agent-browser** skill and take a screenshot. Show it to
the user before you publish. A linter can't see an ugly page.

### 6. Process feedback

Use **`update-snippet`** with the full new content. Changes land in the open draft; a published
version is never rewritten, so what's live stays live until you publish again.

### 7. Publish and hand off

Call **`publish-snippet`**. The URL you get back is unguessable and never indexed, so there's no
"public or not" choice anymore. Set `allowed_origins` to the client's domains if they need to differ
from the project default.

Hand the user: the public URL, the embed block to paste, and the CSP rules for a client site with a
strict policy. All three are in `publish-snippet`'s response.

See **[references/publishing.md](./references/publishing.md)** for the tools, their arguments, and
what to do if publishing is refused.

## Management

These tools are the management surface.

| Want to | Tool |
| --- | --- |
| See which snippets exist | `list-snippets` (optionally filter on `project`) |
| See everything about one snippet, including embed code | `get-snippet` |
| Roll back to an earlier published version | `rollback-snippet` |
| Remove an image | `remove-snippet-image` |
| Permanently delete a snippet | `delete-snippet` — ask the user first |

Marc can also see and delete every snippet from the snippets.n3ttt.nl homepage; that's reachable only
from a Nettt address.

## What to watch for

- **Language is a decision, not a default.** Dutch for the client-facing content unless told
  otherwise or the material clearly points elsewhere — but decide it deliberately, ask when unclear.
  Code, class names and the `spec` are always English.
- **No AI tells.** If the copy reads stiffly or there's a parade of em dashes, run the
  `nettt-fix-writing-style` skill before publishing.
- **Numbers must be correct.** Never invent data to fill a chart. Don't have the numbers? Ask for
  them or leave the block out.
- **One snippet is one topic.** If it turns into a patchwork, split it into two.

## Keeping this skill up to date

This skill ships with the `nettt/nettt-tools` package and is shared by every Nettt project. If something in it is wrong, outdated or missing, do not edit the copy in this project (`.ai/skills/`, `.claude/skills/`, `.agents/skills/`): the next package update overwrites it. Tell the user what is wrong and advise fixing it in the `nettt-tools` repository, followed by a release and `composer update nettt/nettt-tools` in the projects. Keep the proposed fix generic, so it works for every project that uses this skill and not only this one.

The same applies to the tools the skill relies on, such as `nettt:*` artisan commands, the vm06 scripts or MCP tools. If one of them is missing, fails or behaves differently than described here, first check whether this project runs an older `nettt/nettt-tools` version and advise updating it. If the latest version has the same problem, advise upgrading the tool in its own repository. Do not work around it with a project-specific fix.
