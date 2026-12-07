# Development checklist

Tick per item: OK, finding (with ID), or n.v.t. Items marked (crawler) come from `tools/crawl.mjs`. Section 8 is filled from `tools/security-static.mjs`, `tools/security-probe.mjs` and the manual checks in `references/security.md`.

## 1. Plan van aanpak
- [ ] Every page from the sitemap/structure in the PvE exists and is in the menu as specified
- [ ] Every module/collection, block and form (with its fields) from the PvE exists
- [ ] Functional requirements: search, filters, sorting, random order, pagination, sliders
- [ ] CMS requirements: required alt text, fixed components, roles, documentation
- [ ] Integrations: analytics, cookie consent, mail, forms to the right address
- [ ] Open questions in the briefing are answered or listed as client actions

## 2. Technical
- [ ] Full test gate green (baseline)
- [ ] Every URL 200, not found page 404 with its own title (crawler)
- [ ] No console errors, failed requests or broken images (crawler)
- [ ] No broken internal links (crawler)
- [ ] Every sitemap URL answers 200
- [ ] No horizontal scroll at any width (crawler)
- [ ] Under construction covered by feature tests: outsiders get 503 and `Disallow: /`

## 3. Design
- [ ] Each design page compared at the design width: grid, spacing, type scale, colours (from the design source swatches, not sampled from PDFs), radius, icons, images and crops, header, footer
- [ ] Responsive translation at 375 / 768 / 1024: stacking order, tap targets, image crops, menu
- [ ] Wide screens (1920+): container and scaling behave as agreed

## 4. WCAG 2.2 AA
- [ ] axe-core WCAG 2.0/2.1/2.2 A+AA: no violations except accepted brand colours (crawler)
- [ ] Accepted brand colours have a mitigation (high-contrast mode) and are documented
- [ ] Cards with one link are clickable as a whole (crawler):
  - card `position: relative`; the one link gets `::after { position: absolute; inset: 0; content: '' }` (Tailwind: `after:absolute after:inset-0 after:content-['']`)
  - the link stays the real, descriptive link (button text or title), no `onclick` on the card, no second link to the same URL
  - other interactive elements inside the card sit above the stretched area (`relative z-10`)
  - watch out: a positioned element between the link and the card becomes the containing block and shrinks the clickable area
  - a browser test clicks the card outside its button and expects the navigation
- [ ] Keyboard: skip link, visible focus, focus not hidden by a sticky header (2.4.11), logical order, menus and dialogs close with Escape
- [ ] Target size at least 24x24 px (2.5.8), no drag-only interaction (2.5.7)
- [ ] Text at 200% and the large text toggle without loss of content
- [ ] Reduced motion respected; sliders have pause and do not autoplay without it
- [ ] Forms: labels, error messages linked to fields, required fields announced
- [ ] One h1 per page, no skipped heading levels (crawler), landmarks present, `lang` set
- [ ] Screen reader test (NVDA/JAWS/VoiceOver) planned when the PvE asks for it

## 5. Screenshots
- [ ] Every page at 375 / 768 / 1024 / 1500 / 1920 (crawler)
- [ ] States: desktop submenu, mobile menu, cookie popup, form errors, high contrast, large text
- [ ] The page with all blocks, so every block is shown once

## 6. Documentation
- [ ] Manifest references exist, all relative links resolve
- [ ] Every client-visible block, collection, form, role and setting has a doc
- [ ] Screenshots not older than their sources
- [ ] Changelog entries link to existing docs

## 7. SEO and GEO
- [ ] Title per page, about 60 characters max (crawler)
- [ ] Unique meta description, max 160 characters (crawler)
- [ ] Self-referencing canonical, page number kept, other query strings dropped (crawler)
- [ ] `og:title`, `og:description`, `og:image` with fallback to a page image and a site default (crawler)
- [ ] `noindex` only on pages meant to be hidden (search, example pages, thank-you pages)
- [ ] JSON-LD: Organization, WebSite, WebPage, BreadcrumbList, plus Article/FAQPage/... where the content fits (crawler)
- [ ] `sitemap.xml` and `sitemaps.xml` complete and 200-only
- [ ] `robots.txt` from the app (no static file), Content Signals, sitemap reference
- [ ] `llms.txt`: summary blockquote from the SEO description, contact line, every public collection
- [ ] `Link: <.../llms.txt>; rel="describedby"` header and `<link rel="describedby">`

## 8. Security (step 9)
- [ ] Static pass: every `high` and `review` line has a verdict (`security-static.mjs`)
- [ ] No request value or other visitor input is output unencoded, in any context: HTML text, attribute, JavaScript string in an attribute (`x-data`, `x-init`, events), `<script>` block, URL attribute (`security-probe.mjs`)
- [ ] Antlers variables that carry request data (view model, controller, tag, form `old` and `value`) have `| sanitize`; only `get:`, `post:`, `old:` are encoded by Statamic itself
- [ ] No request value is templated into a JavaScript string; it is read in JavaScript or passed as JSON outside quotes
- [ ] Hostile input (quotes, tags, arrays, long values) never causes a 500 or an SQL error
- [ ] Old input after a failed submit and stored input (submissions, comments, search logs) are encoded where visitors and staff see them, the notification mail included
- [ ] Every POST route answers 419 without CSRF token; each exemption has another proof of origin
- [ ] No redirect to an external address through a parameter or a form field
- [ ] No secret or developer file is served (`/.env`, `/.git/config`, logs, dumps, `phpinfo`); Telescope, Horizon, debug toolbar closed outside local
- [ ] Error pages show no stack trace with `APP_DEBUG=false`
- [ ] Security headers and cookie flags present, checked on live when the web server sets them
- [ ] Non-public routes, CP, admin and API answer 302/401/403 without login and without the permission; identifiers in URLs tested with a second user (IDOR)
- [ ] Uploads: type, extension and size validated, name generated, nothing executable reachable under the public folder
- [ ] Login locks out after repeated wrong passwords; forms throttled when the PvE asks for it
- [ ] Sorting, filtering and search parameters reach queries only through bindings and a whitelist of columns
- [ ] Every fix has a test that sends the hostile value and asserts the encoded result
- [ ] `.env` restored and test submissions deleted afterwards

## 9. Full-page cache (temporarily on, step 10)
- [ ] Every page with a form is in "Uitsluiten uit cache" (`cache-exclusions.php`), no stale references
- [ ] Forms rendered on every page (layout, footer, contact block) sit inside `{{ nocache }}`
- [ ] No POST form in any static file; every form has a filled CSRF token after nocache loaded
- [ ] A submission on a cached page succeeds (no 419/500) and returns to the same page with the success message
- [ ] Redirects and anchors inside nocache are absolute (a `#anchor` resolves against `/!/nocache`)
- [ ] Filters and pagination cached per allowed query string; tracking and unknown query strings stay uncached
- [ ] Excluded pages get no static file; cached pages no longer run through Laravel
- [ ] No console errors or failed requests on cached pages; Alpine, sliders, cookie popup and nocache regions work
- [ ] No server-side randomness (`sort="random"`, shuffle) that freezes under caching
- [ ] Debug toolbar off while caching, so it is not baked into the static files
- [ ] `.env`, content and `public/static` restored afterwards
