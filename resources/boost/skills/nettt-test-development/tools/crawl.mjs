#!/usr/bin/env node
/**
 * Development crawler: loads every URL of a site in Chromium and collects what a development review needs.
 *
 * Per URL: HTTP status, console and page errors, failed requests, SEO meta, JSON-LD types, heading
 * outline, images without alt or that fail to load, cards with one link that are not clickable as a
 * whole, axe-core WCAG 2.2 AA violations and full-page screenshots per viewport width. Internal links
 * found on the pages are checked once each. Writes report.json and a contact sheet index.html.
 *
 * Usage:
 *   node crawl.mjs --base=https://www.site.test --out=/tmp/check
 *     [--urls=/a,/b] [--sitemap=/sitemap.xml] [--widths=375,768,1024,1500,1920]
 *     [--consent="Alles toestaan"] [--user=name:password] [--no-screenshots] [--no-axe]
 *     [--ignore-https-errors] [--accepted-colors=#ff6b6b,#123456]
 *
 * URLs come from --urls, else from the sitemap, and always include a not found page.
 * --accepted-colors lists brand colours the client accepted below WCAG contrast: colour-contrast
 * results that involve one of them are moved to acceptedContrast instead of counting as violations.
 * Playwright and axe-core are resolved from the project's node_modules.
 */
import { createRequire } from 'node:module';
import { mkdirSync, writeFileSync, existsSync } from 'node:fs';
import { join, resolve } from 'node:path';

const require = createRequire(join(process.cwd(), 'package.json'));
const { chromium } = require('playwright');

const options = Object.fromEntries(
    process.argv.slice(2).map((argument) => {
        const [key, ...value] = argument.replace(/^--/, '').split('=');
        return [key, value.length ? value.join('=') : true];
    }),
);

if (!options.base || !options.out) {
    console.error('Usage: node crawl.mjs --base=https://www.site.test --out=/path/to/output [options]');
    process.exit(1);
}

const base = options.base.replace(/\/$/, '');
const outputDirectory = resolve(options.out);
const widths = (options.widths ?? '375,768,1024,1500,1920').split(',').map(Number);
const desktopWidth = widths.includes(1500) ? 1500 : Math.max(...widths);
const takeScreenshots = !options['no-screenshots'];
const runAxe = !options['no-axe'];
const axeSource = runAxe ? readAxeSource() : null;
const acceptedColors = (options['accepted-colors'] ?? '').toLowerCase().split(',').filter(Boolean);

mkdirSync(join(outputDirectory, 'screenshots'), { recursive: true });

function readAxeSource() {
    try {
        return require('fs').readFileSync(require.resolve('axe-core/axe.min.js'), 'utf8');
    } catch {
        console.warn('axe-core not found in node_modules: accessibility checks are skipped (npm i -D axe-core).');
        return null;
    }
}

function slugFor(url) {
    const path = new URL(url).pathname.replace(/^\/|\/$/g, '');
    return path === '' ? 'home' : path.replace(/[^a-z0-9]+/gi, '-');
}

async function sitemapUrls(context) {
    const response = await context.request.get(base + (options.sitemap ?? '/sitemap.xml'));
    if (!response.ok()) {
        console.warn(`Sitemap answered ${response.status()}; pass --urls instead.`);
        return [base + '/'];
    }
    const locations = [...(await response.text()).matchAll(/<loc>([^<]+)<\/loc>/g)].map((match) => match[1].trim());
    return locations.map((location) => base + new URL(location).pathname);
}

async function acceptConsent(page) {
    if (!options.consent) {
        return;
    }
    const button = page.getByRole('button', { name: options.consent, exact: true });
    if (await button.isVisible().catch(() => false)) {
        await button.click();
        await page.waitForTimeout(300);
    }
}

/** Scrolls to the bottom in steps so lazy images load and scroll-triggered animations finish. */
async function scrollThrough(page) {
    await page.evaluate(async () => {
        const step = window.innerHeight * 0.75;
        for (let position = 0; position < document.body.scrollHeight; position += step) {
            window.scrollTo(0, position);
            await new Promise((done) => setTimeout(done, 120));
        }
        window.scrollTo(0, 0);
    });
    await page.waitForTimeout(400);
}

function collectPageFacts() {
    const meta = (selector, attribute = 'content') => document.querySelector(selector)?.getAttribute(attribute) ?? null;

    const headings = [...document.querySelectorAll('h1, h2, h3, h4, h5, h6')]
        .filter((heading) => heading.offsetParent !== null || heading.getClientRects().length)
        .map((heading) => ({ level: Number(heading.tagName[1]), text: heading.textContent.trim().replace(/\s+/g, ' ').slice(0, 80) }));
    const skippedLevels = headings
        .filter((heading, index) => index > 0 && heading.level - headings[index - 1].level > 1)
        .map((heading) => `h${heading.level} "${heading.text}"`);

    const jsonLdTypes = [...document.querySelectorAll('script[type="application/ld+json"]')].flatMap((script) => {
        try {
            const data = JSON.parse(script.textContent);
            const nodes = data['@graph'] ?? [data];
            return nodes.map((node) => node['@type']).flat();
        } catch {
            return ['INVALID JSON'];
        }
    });

    const images = [...document.images];
    const imagesWithoutAlt = images.filter((image) => !image.hasAttribute('alt')).map((image) => image.currentSrc || image.src);
    const brokenImages = images.filter((image) => image.complete && image.naturalWidth === 0 && (image.currentSrc || image.src)).map((image) => image.currentSrc || image.src);

    const links = [...document.querySelectorAll('a[href]')]
        .map((anchor) => anchor.href)
        .filter((href) => href.startsWith(location.origin))
        .map((href) => href.split('#')[0]);

    const describe = (element) => {
        const classes = [...element.classList].slice(0, 3).join('.');
        return `${element.tagName.toLowerCase()}${classes ? '.' + classes : ''} "${element.textContent.trim().replace(/\s+/g, ' ').slice(0, 50)}"`;
    };

    const isInside = (hit, anchor) => hit === anchor || anchor.contains(hit);
    const unclickableCards = [];
    const seenCards = new Set();
    for (const card of document.querySelectorAll('article, li, [class*="card"]')) {
        const anchors = [...card.querySelectorAll('a[href]')];
        const uniqueHrefs = new Set(anchors.map((anchor) => anchor.href));
        const hasCardContent = card.querySelector('img, picture, h2, h3, h4');
        const box = card.getBoundingClientRect();
        if (uniqueHrefs.size !== 1 || !hasCardContent || box.width < 120 || box.height < 120 || card.closest('nav, header, footer')) {
            continue;
        }
        if ([...seenCards].some((seen) => seen.contains(card) || card.contains(seen))) {
            continue;
        }
        seenCards.add(card);
        card.scrollIntoView({ block: 'center' });
        const rect = card.getBoundingClientRect();
        const inset = 12;
        const points = [
            [rect.left + rect.width / 2, rect.top + rect.height / 2],
            [rect.left + inset, rect.top + inset],
            [rect.right - inset, rect.top + inset],
            [rect.left + inset, rect.bottom - inset],
            [rect.right - inset, rect.bottom - inset],
        ].filter(([x, y]) => y > 0 && y < window.innerHeight && x > 0 && x < window.innerWidth);
        const missed = points.filter(([x, y]) => {
            const hit = document.elementFromPoint(x, y);
            return hit && card.contains(hit) && !anchors.some((anchor) => isInside(hit, anchor));
        });
        if (missed.length) {
            unclickableCards.push({ card: describe(card), href: anchors[0].getAttribute('href'), missedPoints: `${missed.length}/${points.length}` });
        }
    }
    window.scrollTo(0, 0);

    return {
        lang: document.documentElement.lang || null,
        title: document.title,
        titleLength: document.title.length,
        description: meta('meta[name="description"]'),
        descriptionLength: meta('meta[name="description"]')?.length ?? 0,
        canonical: meta('link[rel="canonical"]', 'href'),
        robots: meta('meta[name="robots"]'),
        ogTitle: meta('meta[property="og:title"]'),
        ogImage: meta('meta[property="og:image"]'),
        describedBy: meta('link[rel="describedby"]', 'href'),
        h1Count: headings.filter((heading) => heading.level === 1).length,
        headings,
        skippedLevels,
        jsonLdTypes,
        imagesWithoutAlt,
        brokenImages,
        links: [...new Set(links)],
        unclickableCards,
        horizontalOverflow: document.documentElement.scrollWidth > window.innerWidth + 1,
    };
}

/** Debug toolbars cover content and fail contrast checks; they are not part of the site. */
const DEBUG_TOOLBAR_CSS = '.phpdebugbar, #debugbar, .sf-toolbar { display: none !important; }';

/**
 * Every width gets a fresh page: resizing a loaded page leaves sliders and other script-measured
 * layouts at the old width, which shows defects a visitor never sees.
 */
async function screenshotAt(context, url, slug, width) {
    const page = await context.newPage();
    await page.setViewportSize({ width, height: 900 });
    await page.goto(url, { waitUntil: 'networkidle' }).catch(() => {});
    await page.addStyleTag({ content: DEBUG_TOOLBAR_CSS });
    await acceptConsent(page);
    await scrollThrough(page);
    const horizontalOverflow = await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth + 1);
    const file = join('screenshots', slug, `${width}.jpg`);
    await page.screenshot({ path: join(outputDirectory, file), fullPage: true, type: 'jpeg', quality: 70 });
    await page.close();
    return { width, file, horizontalOverflow };
}

async function axeViolations(page) {
    if (!axeSource) {
        return { violations: [], acceptedContrast: 0 };
    }
    await page.addScriptTag({ content: axeSource });
    const results = await page.evaluate(() =>
        window.axe.run({ exclude: [['.phpdebugbar'], ['#debugbar']] }, { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'] } }),
    );
    const involvesAcceptedColor = (node) => acceptedColors.some((color) => (node.failureSummary ?? '').toLowerCase().includes(color));
    const violations = [];
    let acceptedContrast = 0;
    for (const violation of results.violations) {
        let nodes = violation.nodes;
        if (violation.id === 'color-contrast' && acceptedColors.length) {
            acceptedContrast += nodes.filter(involvesAcceptedColor).length;
            nodes = nodes.filter((node) => !involvesAcceptedColor(node));
        }
        if (!nodes.length) {
            continue;
        }
        violations.push({
            id: violation.id,
            impact: violation.impact,
            help: violation.help,
            count: nodes.length,
            targets: nodes.slice(0, 5).map((node) => ({ target: node.target.join(' '), summary: node.failureSummary?.split('\n')[1]?.trim() })),
        });
    }
    return { violations, acceptedContrast };
}

async function main() {
    const browser = await chromium.launch();
    const contextOptions = {
        ignoreHTTPSErrors: Boolean(options['ignore-https-errors']),
        viewport: { width: desktopWidth, height: 900 },
        reducedMotion: 'reduce',
    };
    if (options.user) {
        const [username, ...password] = options.user.split(':');
        contextOptions.httpCredentials = { username, password: password.join(':') };
    }
    const context = await browser.newContext(contextOptions);

    const urls = options.urls ? options.urls.split(',').map((path) => base + path) : await sitemapUrls(context);
    const notFoundProbe = base + '/development-check-page-that-does-not-exist';
    urls.push(notFoundProbe);

    const pages = [];
    const allLinks = new Set();

    for (const url of [...new Set(urls)]) {
        const page = await context.newPage();
        const consoleMessages = [];
        const failedRequests = [];
        const expectsNotFound = url === notFoundProbe;
        page.on('console', (message) => ['error', 'warning'].includes(message.type()) && !(expectsNotFound && message.text().includes('404')) && consoleMessages.push(`${message.type()}: ${message.text()}`));
        page.on('pageerror', (error) => consoleMessages.push(`pageerror: ${error.message}`));
        page.on('requestfailed', (request) => failedRequests.push(`${request.failure()?.errorText} ${request.url()}`));
        page.on('response', (response) => response.status() >= 400 && response.url() !== url && failedRequests.push(`${response.status()} ${response.url()}`));

        const response = await page.goto(url, { waitUntil: 'networkidle' }).catch((error) => ({ status: () => `ERROR ${error.message}` }));
        await page.addStyleTag({ content: DEBUG_TOOLBAR_CSS }).catch(() => {});
        await acceptConsent(page);
        await scrollThrough(page);

        const facts = await page.evaluate(collectPageFacts);
        facts.links.filter((link) => link !== notFoundProbe).forEach((link) => allLinks.add(link));
        const { violations, acceptedContrast } = await axeViolations(page);

        const slug = slugFor(url);
        const screenshots = [];
        if (takeScreenshots) {
            mkdirSync(join(outputDirectory, 'screenshots', slug), { recursive: true });
            for (const width of widths) {
                screenshots.push(await screenshotAt(context, url, slug, width));
            }
        }

        pages.push({ url, slug, status: response?.status(), consoleMessages, failedRequests: [...new Set(failedRequests)], ...facts, links: undefined, axe: violations, acceptedContrast, screenshots });
        console.log(`${response?.status()} ${url} | console ${consoleMessages.length} | axe ${violations.length} | cards ${facts.unclickableCards.length}`);
        await page.close();
    }

    const brokenLinks = [];
    for (const link of allLinks) {
        const response = await context.request.get(link, { maxRedirects: 0 }).catch(() => null);
        const status = response?.status() ?? 'ERROR';
        if (status === 'ERROR' || status >= 400) {
            brokenLinks.push({ link, status });
        }
    }

    await browser.close();

    const report = { base, crawledAt: new Date().toISOString(), widths, pages, brokenLinks, checkedLinks: allLinks.size };
    writeFileSync(join(outputDirectory, 'report.json'), JSON.stringify(report, null, 2));
    writeFileSync(join(outputDirectory, 'index.html'), contactSheet(report));
    console.log(`\n${pages.length} pages, ${allLinks.size} links checked, ${brokenLinks.length} broken. Output: ${outputDirectory}`);
}

function contactSheet(report) {
    const escape = (text) => String(text ?? '').replace(/[&<>"]/g, (character) => `&#${character.charCodeAt(0)};`);
    const rows = report.pages
        .map(
            (page) => `<section><h2>${escape(page.status)} ${escape(page.url)}</h2>
<p>${escape(page.title)} | axe ${page.axe.length} | console ${page.consoleMessages.length} | unclickable cards ${page.unclickableCards.length}</p>
<div class="shots">${page.screenshots.map((shot) => `<a href="${shot.file}"><figure><img loading="lazy" src="${shot.file}"><figcaption>${shot.width}px${shot.horizontalOverflow ? ' - overflow!' : ''}</figcaption></figure></a>`).join('')}</div></section>`,
        )
        .join('\n');
    return `<!doctype html><meta charset="utf-8"><title>Development check</title>
<style>body{font:14px system-ui;margin:16px;background:#fff;color:#111}.shots{display:flex;gap:12px;align-items:flex-start;overflow-x:auto}figure{margin:0}img{width:220px;border:1px solid #ccc}section{border-top:1px solid #ddd;padding:8px 0}</style>
<h1>Development check ${escape(report.base)}</h1><p>${escape(report.crawledAt)}</p>${rows}`;
}

if (!existsSync(join(process.cwd(), 'node_modules', 'playwright'))) {
    console.warn('Run this from the project root, where node_modules/playwright is installed.');
}

main().catch((error) => {
    console.error(error);
    process.exit(1);
});
