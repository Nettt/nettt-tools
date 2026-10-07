---
name: nettt-documentation
description: Set up, complete and maintain the client-facing CMS documentation of a Nettt project (Statamic, Filament or Nova) in the documentation/ folder, including manifest, screenshots, in-CMS viewer, changelog page and the agent rules in CLAUDE.md and AGENTS.md. Use when the user mentions documentation, docs, klantdocumentatie, handleiding, or when a client-visible feature (block, role, taxonomy, module, field, setting) is added, changed or removed.
---

# nettt-documentation

Client-facing documentation for a Nettt project. The reader is the client who edits the site in the CMS, not a developer. One invocation, no modes: every run checks whether everything is complete and current, and fixes what is not.

## Principles

1. Write directly. Never present a proposal first. The git diff is the review.
2. Complete beats short. Be as extensive as needed, as long as it is complete and correct.
3. Every doc has screenshots. A doc without screenshots is not finished.
4. Generate from the code where possible (blocks, roles, permissions, fields). Never let docs depend on memory.
5. Client language only. No code, no file paths, no artisan or terminal commands, no config keys, no blueprint or class names.
6. No links to, and no copied text from, the official Statamic, Filament or Nova documentation. You may read those docs as a source to understand standard CMS behaviour, then write it in your own words for this project.
7. Nothing for superadmins. Nettt-only functions (globals for Nettt, blueprint management, developer tools, utilities) are never documented.
8. Docs describe this project and this CMS only. No "in Statamic you do X, in Filament Y".
9. Comments and code in English. Documentation text in the docs language of the project (see "Language").

## What lives where

```
CHANGELOG.md                     client-facing changelog, read by the viewer from the project root
CLAUDE.md, AGENTS.md             contain the managed nettt-documentation block
documentation/
  manifest.json                  inventory of everything documented, plus project settings
  01-introductie/
  02-paginas/
  03-pagebuilder-en-blokken/
    blokken/                     one doc per block
  04-menus-en-navigatie/
  05-media/
  06-modules/
  07-vindbaarheid/
  08-vertalingen/
  09-gebruikers-en-rollen/
  10-stappenplannen/
  11-hulp/
  screenshots/                   mirrors the folder structure above
  tools/                         screenshot script and its config
```

Folder and file names are Dutch slugs and identical across all Nettt projects, so a topic is always found at the same path. Folder numbers define order only. The viewer calculates the visible chapter numbers after filtering on feature and role, so numbering closes up when a chapter is hidden.

## Chapter structure

This structure is fixed. Add pages inside chapters freely, do not add or rename chapters.

```
1. Introductie
   1.1 Over deze documentatie     what is where, a list of all chapters with one line each, how to search
   1.2 Wat is er nieuw            not a file: the viewer renders CHANGELOG.md from the project root here
   1.3 Inloggen en je account
   1.4 Bewerken vanaf de website  the frontend edit button
2. Pagina's
   2.1 Pagina toevoegen
   2.2 Pagina bewerken
   2.3 Publiceren, concept en verwijderen
   2.4 Pagina aan het menu toevoegen
3. Pagebuilder en blokken
   3.1 Hoe de pagebuilder werkt
   3.2 Welk blok kies ik?         decision aid: "I want to show X" leads to a block
   3.3 Blokkenoverzicht           one page per block
4. Menu's en navigatie
5. Media
   5.1 Uploaden en mappen
   5.2 Focal point
   5.3 Alt-teksten
   5.4 Formaten en bestandsgrootte
6. Modules                        only what this site has: nieuws, events, formulieren, project modules
7. Vindbaarheid (SEO en GEO)
8. Vertalingen                    only for multilingual sites, including AI translation if present
9. Gebruikers en rollen           visible to administrators only
   9.1 Gebruikers beheren
   9.2 Rollen en wat elke rol mag
10. Stappenplannen                complete walkthroughs for recurring tasks of this client
11. Hulp nodig?                   contact with Nettt
```

Walkthroughs in chapter 10 are also linked from the topic pages they belong to.

## Doc format

Every doc starts with frontmatter:

```yaml
---
title: Pagina aan het menu toevoegen
order: 4
feature: null            # or a feature key from manifest.features, doc is hidden when the feature is off
roles: [beheerder, redacteur]   # role handles from manifest.roles, never superadmin
source: null             # internal note, e.g. "statamic 6 / navigation", never shown to the client
---
```

Titles are phrased as the task or question of the client ("Een pagina aan het menu toevoegen"), not as a system term ("Navigatiebeheer").

Fixed body for task docs:

1. One or two sentences: what you achieve with this.
2. Fastest route first if there is one (usually the frontend edit button).
3. Numbered steps, each step one action, with a screenshot wherever the screen changes.
4. Tips and common mistakes.
5. Related pages (internal links only).

Fixed body for block docs (`03-pagebuilder-en-blokken/blokken/{handle}.md`):

1. What the block is for, and when not to use it.
2. Screenshot of the result on the website.
3. Screenshot of the block in the pagebuilder.
4. Every field: client-facing name, what to enter, limits and a good example (e.g. heading max 6 words, one button).
5. Every variant: what changes, with its own screenshot of the result on the website.
6. Every setting (background, spacing, alignment, visibility and so on): what it does, with a screenshot of the settings panel and, where the effect is visual, of the result.
7. Tips for good text and images, common mistakes.
8. Blocks that combine well with this one, and alternatives.

Links between docs are relative markdown links to the `.md` file. The viewer rewrites them. Never link outside the documentation, except to the client's own website.

## Manifest

`documentation/manifest.json` is the inventory. It is the fast check, the code scan is the verification. Both run on every invocation.

```json
{
  "version": 1,
  "cms": "statamic",
  "language": "nl",
  "live": false,
  "sync_command": null,
  "features": { "news": true, "events": false, "forms": true, "translations": false, "ai_translation": false },
  "blocks": [
    {
      "handle": "hero",
      "name": "Hero",
      "origin": "starter",
      "variants": ["standaard", "met-video"],
      "settings": ["achtergrond", "uitlijning"],
      "doc": "03-pagebuilder-en-blokken/blokken/hero.md",
      "screenshots": ["hero--resultaat.png", "hero--pagebuilder.png", "hero--variant-met-video.png", "hero--instellingen.png"],
      "source_hash": "..."
    }
  ],
  "roles": [],
  "permissions": [],
  "taxonomies": [],
  "collections": [],
  "forms": [],
  "navigations": [],
  "sites": [],
  "other_functions": []
}
```

- `origin` is `starter` for everything the starter ships and `project` for everything added in the project. The difference between the two is what makes this project deviate from the standard.
- `source_hash` is a hash of the source definition (blueprint, block class, policy). A changed hash means the doc and its screenshots must be rechecked.
- `other_functions` holds every client-visible function that fits no other list (dashboard widgets, imports and exports, integrations the client notices, emails and notifications, redirects, search, cookie banner, shop parts).
- Each permission gets a Dutch client-facing label. Raw permission names are never shown.

## What to scan

Statamic: collections, blueprints and fieldsets (replicator and bard sets are the blocks, including their `instructions`), taxonomies, navigations, forms, asset containers, sites, roles and permissions, global sets that editors may edit, CP navigation customisations, addons that add client-visible screens.

Filament: resources, pages, widgets, Builder blocks, relation managers, navigation groups, policies and the permission setup in use (for example Shield or spatie/laravel-permission), panels, locale setup.

Nova: resources, flexible content layouts, tools, dashboards and cards, actions, filters, lenses, policies and `canSee` rules.

All: routes and features for logged-in users on the frontend (frontend edit button), translation and AI translation, SEO and GEO fields, media handling, mail and notifications, feature flags and config that switch client-visible functions on or off.

Also scan existing content to learn how the client really uses the site: which blocks and variants are used where, which recurring tasks exist. That feeds the block advice and chapter 10.

## Run

Do all steps on every invocation. Skip nothing because it "probably" is fine.

1. Detect the CMS and read `documentation/manifest.json` if it exists.
2. Scan the project (see "What to scan").
3. Compare three things: the scan, the manifest, and the docs and screenshots on disk.
   - In scan, not in manifest or without doc: new. Write the doc, add to manifest, make screenshots.
   - In manifest, hash changed: changed. Update the doc and remake the affected screenshots.
   - In manifest or docs, not in scan: removed. Handle as described under "Removed items".
   - Doc exists but is incomplete against the doc format, or misses screenshots: complete it.
4. Check and update features in the manifest. Docs of a disabled feature stay out of the viewer.
5. Enrich. For every block and function add what the code does not say: purpose, when not to use it, content advice, common mistakes, combinations. Then derive the walkthroughs for chapter 10 from the modules and the real content of this client (for example "Een nieuw event plaatsen, inclusief menu en SEO").
6. Regenerate "1.1 Over deze documentatie", "3.2 Welk blok kies ik?", "3.3 Blokkenoverzicht" index and "9.2 Rollen en wat elke rol mag" from the manifest.
7. Check the viewer (see "Viewer implementation"). Build or update it if it is missing or does not match this skill.
8. Check the screenshot script (see "Screenshots"). Build it if missing. Make every missing or outdated screenshot.
9. Check `CHANGELOG.md` in the root (see "Changelog"). Create it if missing. Repair broken links to docs.
10. Write or update the managed block in `CLAUDE.md` and `AGENTS.md` (see "Agent rules"). This step is mandatory.
11. Validate: every internal link resolves, every referenced screenshot exists, no orphan screenshots, no doc contains code blocks, terminal commands, file paths or external CMS documentation links, every role in frontmatter exists in the manifest.
12. Report briefly: what was added, changed and removed, and what could not be done (for example screenshots without a working local environment).

## Language

Dutch is the default. Use another language only when the user asks for it for this project. Record the docs language in `manifest.language` and in the managed block of `CLAUDE.md` and `AGENTS.md`, so every later agent writes in the same language. Folder and file names stay Dutch in every language, so paths are identical across projects.

Dutch style: informal business tone ("je"), clear and direct, short sentences. No em dashes or en dashes, straight quotes only, no emoji.

## Roles

- `roles` in frontmatter decides who sees a doc in the viewer. It is relevance, not security. Real access control stays in the CMS.
- Chapter 9 is for administrators only.
- "9.2 Rollen en wat elke rol mag" is a generated matrix of roles against capabilities, using the Dutch permission labels from the manifest. It is project specific and regenerated on every run.
- When a function is not available to a role, the docs for that role say who can do it instead of showing the steps.

## Frontend edit button

Every Nettt CMS has a frontend edit button. Document it in "1.4 Bewerken vanaf de website": log in, open the page on the website, click the button, land on the right page in the CMS. Include when the button is not shown (not logged in, no rights, page type that cannot be edited). Mention it as the fastest route at the top of every doc about editing existing content.

## Screenshots

Screenshots are made automatically by a Playwright script in the project, in `documentation/tools/`. Add an npm script `docs:screenshots` that accepts a filter, so a single part can be captured:

```
npm run docs:screenshots                      # everything missing or outdated
npm run docs:screenshots -- --only=blokken/hero
```

Requirements:

- Run against the local environment only. Never against production.
- No debug bars or developer overlays in any screenshot: Laravel Debugbar, Telescope or Clockwork toolbars, Vite or Livewire error overlays, the Statamic or Ray dev indicators. Disable them through the environment for the run and assert in the script that none is present before capturing.
- Real looking content with real images. No lorem ipsum, no placeholder images, no obvious test content.
  - If `manifest.live` is true: first sync the online data and images to the local environment with the command in `manifest.sync_command`, then capture from that data. The sync runs through the Nettt tools and pulls from the Nettt servers. If `sync_command` is null, do not guess a command: report it as an open point and capture with the data that is present locally.
  - If the site is not live: use the demo content of the starter.
- For every block: the result on the website, the block in the pagebuilder, one result screenshot per variant, and the settings panel. Find a real page where the block or variant is used. If it is used nowhere, add it to a hidden example page (not in menu, not in sitemap, noindex) filled with real text and media of the project, and capture it there.
- No personal data in screenshots. Screens that list users, form submissions, orders or customers are captured with fictitious records, not with synced client data.
- Fixed desktop viewport, CMS in the docs language, crop to the relevant part of the screen, highlight the control a step refers to where that helps.
- File names: `{doc-slug}--{what}.png`, stored under `documentation/screenshots/` in the same folder structure as the doc.
- Log in with a dedicated local user per role, credentials from the local environment file, never committed.

## Changelog

`CHANGELOG.md` in the project root is written for the client: in the docs language, plain language, only what the client notices (new block, new function, solved problem). No technical changes, no ticket or commit references.

Format:

```markdown
# Wat is er nieuw

## 7 oktober 2026

- Nieuw blok "Team" om medewerkers met foto en functie te tonen. [Meer info](documentation/03-pagebuilder-en-blokken/blokken/team.md)
- Je kunt nu een focal point instellen bij afbeeldingen in nieuwsberichten. [Meer info](documentation/05-media/focal-point.md)
```

- Newest date on top.
- Every entry about something that has a doc links to that exact doc with a relative path from the project root. The viewer rewrites those links to its own pages.
- The viewer reads this file straight from the root on every request (or with a cache that is cleared on deploy). It is never copied into `documentation/`.
- The changelog is updated at commit time by the nettt-commit skill, not by this skill. This skill only creates the file when missing, keeps the format valid and repairs links. The exception is removals handled by this skill (see "Removed items").

## Removed items

When a block, role, module or other function no longer exists: delete the doc, its screenshots and the manifest entry immediately. Repair or remove every link to it in other docs and in generated pages. If the client notices the removal, add a changelog entry. No archive folder.

## Agent rules in CLAUDE.md and AGENTS.md

Both files get the same managed block. Only touch the text between the markers, leave everything else in those files alone. Create the file if it does not exist. Fill in the docs language.

```markdown
<!-- nettt-documentation:start -->
## Client documentation (mandatory)

This project has client-facing documentation in `documentation/`, shown inside the CMS. It must always match the project. Docs language: {language}.

Whenever you add, change or remove anything the client notices in the CMS or on the website, you update the documentation in the same piece of work, before you consider the task done. This applies to every new or changed function, including but not limited to: blocks, block variants and settings, roles and permissions, taxonomies, collections and content types, modules, forms and form fields, menus and navigation, fields the client sees, features switched on or off, languages and sites, SEO and GEO fields, media handling, dashboard widgets, emails and notifications, integrations, imports and exports, shop functions, and the frontend edit button.

For each such change:
1. Follow `.claude/skills/nettt-documentation/SKILL.md` for structure, doc format and style.
2. Write or update the doc, or delete it when the function is removed.
3. Update `documentation/manifest.json`.
4. Run the screenshot script for the affected part only (`npm run docs:screenshots -- --only=...`) and include the screenshots.
5. Update generated pages that depend on it (chapter overview, "Welk blok kies ik?", block overview, role matrix) and repair links.

Purely technical changes (refactoring, dependency updates, performance) need no docs update.

`CHANGELOG.md` in the project root is client-facing and shown in the docs. It is updated at commit time by the nettt-commit skill: one plain-language entry per client-visible change, in the docs language, with a link to the matching page in `documentation/`. Never put technical changes in it.
<!-- nettt-documentation:end -->
```

## Viewer implementation

The viewer is written directly into the project, no package. A working base already exists in the Nettt projects Craith Lab, Sokkertantes and Desaer. Use the one with the same CMS as the reference for structure, styling and conventions, and build this project's viewer the same way, with these differences: the chapter structure of this skill, the changelog page, and filtering on feature and role.

Requirements for every CMS:

- Menu item "Documentatie" in the CMS for every logged-in CMS user.
- Sidebar navigation built from the folder structure and frontmatter `order`, filtered on `feature` (manifest) and `roles` (the logged-in user), with chapter numbers calculated after filtering.
- "1.2 Wat is er nieuw" is a fixed navigation item directly under "Over deze documentatie" that renders `CHANGELOG.md` from the project root.
- Markdown rendered to HTML with relative `.md` links (in docs and in the changelog) rewritten to viewer routes, and relative image paths rewritten to an authenticated route that serves from `documentation/screenshots/`.
- Docs and screenshots are only reachable when logged in to the CMS. Nothing under `documentation/` is publicly served.
- Simple search over title and text of the docs the user may see.
- Frontmatter field `source` is never rendered.
- External links in rendered docs are stripped, except links to the client's own domain.
- UI strings Dutch and translatable. Business logic in single-purpose Actions (for example `GetDocumentationNavigation`, `RenderDocumentationPage`, `RenderChangelog`, `SearchDocumentation`), thin controllers.
- Keep the docs structured so they can later be indexed for an AI assistant: stable paths, one topic per doc, headings per section.

Statamic: add a CP nav item through the CP navigation API in a service provider, register CP routes behind the CP auth middleware, render in a view that extends the CP layout. Roles come from the Statamic user's roles. Never show the item or docs for super-only functions.

Filament: add a custom Page in the panel with its own navigation item, routes inside the panel so panel auth applies. Roles come from the permission setup the project uses. Use a slug parameter for the doc path.

Nova: add a Nova Tool with a menu item. Do not build a second frontend in Vue for the content: serve the rendered docs from a Blade route behind Nova's auth middleware and show it inside the tool, the same way the reference implementation does. Roles come from the project's policies and role setup.

## Reference implementations

Read the reference for the CMS of the project before building or changing its viewer. Copy the structure, then apply the requirements above.

### Statamic: Nettt statamicstarter (complete reference)

Repository `nettt/statamicstarter`. Everything in this skill is implemented there and is the baseline every Statamic project inherits.

- `app/Support/Documentation/DocumentationLibrary.php`: reads `documentation/`, frontmatter, manifest features, role filtering (super users see everything), numbering after filtering, nesting of a sub folder under the sibling doc with the same name (`blokken/` under `blokken.md`), the fixed "Wat is er nieuw" item, path-jailed screenshot lookup, changelog lookup (`CHANGELOG.md` or `changelog.md`).
- `app/Support/Documentation/DocumentationMarkdownRenderer.php`: Markdown to HTML, relative `.md` links to viewer routes, images to the authenticated screenshot route with a cache-busting version, external links stripped except the own domain, captions from the image title, heading ids for the "Op deze pagina" list.
- `app/Actions/Documentation/{GetDocumentationNavigation,RenderDocumentationPage,RenderChangelog,SearchDocumentation}.php`: single-purpose actions. `RenderChangelog` shows `## 2026-10-07` as "7 oktober 2026" and rewrites `documentation/...` links.
- `app/Http/Controllers/Cp/DocumentationController.php`: thin controller (index, show, changelog, search, screenshot).
- `app/Providers/AppServiceProvider.php` (`registerDocumentation`): CP routes via `Statamic::pushCpRoutes` under `/cp/documentatie`, nav item through `Nav::extend` in the Top Level section with `can('access cp')`, `resources/css/cp.css` loaded with `Statamic::vite`.
- `resources/views/cp/documentation/*.blade.php`: views extending `statamic::layout`. Statamic 6 compiles Blade CP pages as a Vue template: wrap rendered content in `v-pre`, and never pass a variable called `$page` to the view (the layout uses it for the Inertia page data).
- `app/Widgets/Documentation.php` and `config/statamic/cp.php`: dashboard widget with links to the docs and the changelog.
- `lang/nl/documentation.php`: all UI strings and the chapter titles per folder key.
- `app/Console/Commands/PrepareDocumentationUsers.php` (`php artisan nettt:docs-users`): one local user per manifest role (`docs-{role}@nettt.test`, fictitious display name, password from `DOCS_USER_PASSWORD`), ignored by git through `/users/docs-*.yaml`.
- `documentation/tools/screenshots.mjs` and `documentation/tools/shots.mjs`: the Playwright runner and the shot list. The runner refuses non-local environments, switches the debug bar off in `.env` for the run, asserts no debug overlay is visible, logs in per role with a direct POST, presets the cookie consent cookie, publishes the hidden example page only during the run (restoring content and file time), writes fictitious form submissions and removes them afterwards, and only retakes shots that are missing or older than their `sources`. Shots crop to elements (`element`), can open dropdowns after scrolling (`openAfterScroll`), mark controls (`mark`, `markText`) and blur personal data (`blur`).
- `content/collections/pages/onze-werkwijze.md`: hidden draft example page with every block and variant and realistic text, used for the block screenshots.
- `tests/Feature/DocumentationViewerTest.php`: auth, role and feature filtering, numbering, link and image rewriting, changelog, search, screenshot path jail, and the step 11 validation run against the real `documentation/` folder.

### Nova: Craith Lab

Repository `craithlab`, branch `main`.

- `app/Nova/Dashboards/AdminManual.php`: an empty Nova dashboard that only adds the menu item (`MenuItem::externalLink(...)`), registered in `NovaServiceProvider::dashboards()` for users who may access the admin.
- `app/Http/Controllers/Admin/DocumentationController.php` with routes in `routes/web.php` (`admin/manual/{slug?}`, `admin/manual/assets/{path}`) behind the admin auth middleware plus an explicit authorization check, assets served with a `realpath` jail.
- `resources/views/admin/documentation.blade.php`: the rendered docs as a Blade page with sidebar, search, table of contents and image lightbox. This is the "Blade route shown inside the tool" approach the skill asks for.
- `tests/Feature/Admin/DocumentationControllerTest.php` and `tests/Feature/ChangelogDocumentationLinksTest.php`: viewer behaviour and a test that every changelog link points to an existing doc.
- Gaps compared to this skill: no role filtering, no frontmatter or manifest, relative `.md` links are not rewritten, no screenshot tooling. Add those when you build from it.

### Filament: Desaer and Sokkertantes

There is no complete Filament reference yet. Combine these two and add the rest from this skill:

- Desaer, `app/Filament/Pages/Documentation.php` with `resources/views/filament/pages/documentation.blade.php` and `lang/*/filament.php`: a panel page with a `#[Url]` property for the doc path, relative `.md` link rewriting and a `realpath` jail. It has no screenshot route, search, roles, numbering or tests.
- Sokkertantes, `app/Filament/Pages/Changelog.php` with `resources/views/filament/pages/changelog.blade.php`, `lang/nl/changelog.php` and `tests/Feature/ChangelogPageTest.php`: the changelog page, with the path from config, the H1 stripped and `## YYYY-MM-DD` shown as a readable Dutch date.
- Port the library, renderer, actions, screenshot runner and tests from the Statamic reference. Only the panel page, its route and the role source differ.

## Definition of done

- Every client-visible function found in the scan has a doc, a manifest entry and screenshots.
- Every block doc covers every field, variant and setting, each with screenshots.
- The chapter structure matches this skill, hidden chapters aside.
- The viewer works in this CMS with changelog page, role and feature filtering and search.
- `CLAUDE.md` and `AGENTS.md` contain the current managed block.
- Validation in step 11 passes.

## Keeping this skill up to date

This skill ships with the `nettt/nettt-tools` package and is shared by every Nettt project. If something in it is wrong, outdated or missing, do not edit the copy in this project (`.ai/skills/`, `.claude/skills/`, `.agents/skills/`): the next package update overwrites it. Tell the user what is wrong and advise fixing it in the `nettt-tools` repository, followed by a release and `composer update nettt/nettt-tools` in the projects. Keep the proposed fix generic, so it works for every project that uses this skill and not only this one.

The same applies to the tools the skill relies on, such as `nettt:*` artisan commands, the vm06 scripts or MCP tools. If one of them is missing, fails or behaves differently than described here, first check whether this project runs an older `nettt/nettt-tools` version and advise updating it. If the latest version has the same problem, advise upgrading the tool in its own repository. Do not work around it with a project-specific fix.
