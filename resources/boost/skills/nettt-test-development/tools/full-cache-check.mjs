#!/usr/bin/env node
/**
 * Full-page cache check: proves a local Statamic site still works when nginx serves the static files.
 *
 * Run it only while STATAMIC_STATIC_CACHING_STRATEGY=full is active on a local .test site (see SKILL.md,
 * step 10). Per URL it loads the page once to write the static file, then loads it again in a fresh
 * browser context and checks:
 *   - whether a static file was written and whether the second response came from that file (no PHP);
 *   - that an excluded page (from cache-exclusions.php) has no static file;
 *   - that the static file holds no POST form outside {{ nocache }} (a cached form carries a stale
 *     CSRF token and a stale SpamGuard timer);
 *   - that every POST form on the served page has a filled _token after the nocache regions loaded;
 *   - console errors, page errors, failed requests, and that Alpine and Swiper initialised.
 * With --submit=/path it fills the first POST form on that cached page with test data and submits it.
 *
 * Usage:
 *   node full-cache-check.mjs --base=https://www.site.test --out=/path/to/output
 *     [--urls=/a,/b] [--sitemap=/sitemap.xml] [--exclusions=exclusions.json]
 *     [--static-dir=public/static] [--submit=/contact] [--consent="Alles toestaan"]
 *     [--ignore-https-errors]
 */
import { createRequire } from 'node:module';
import { existsSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs';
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
    console.error('Usage: node full-cache-check.mjs --base=https://www.site.test --out=/path/to/output [options]');
    process.exit(1);
}

const base = options.base.replace(/\/$/, '');

if (!new URL(base).hostname.endsWith('.test')) {
    console.error('This check toggles local caching and only runs against a local .test site.');
    process.exit(1);
}

const outputDirectory = resolve(options.out);
const staticDirectory = resolve(options['static-dir'] ?? 'public/static');
const exclusions = options.exclusions ? JSON.parse(readFileSync(options.exclusions, 'utf8')) : null;
const excludedPaths = new Set((exclusions?.pages ?? []).filter((page) => page.excluded).map((page) => page.path));
const POST_FORM = /<form\b[^>]*\bmethod\s*=\s*["']?post/gi;

mkdirSync(outputDirectory, { recursive: true });

/** Mirrors the file name the Statamic file cacher writes and the Herd/Valet driver serves. */
function staticFileFor(url) {
    const { pathname, search } = new URL(url);
    const path = pathname === '/' ? '/' : pathname.replace(/\/$/, '');
    return join(staticDirectory, `${path === '/' ? '' : path}_${search.replace(/^\?/, '')}.html`);
}

async function sitemapUrls(context) {
    const response = await context.request.get(base + (options.sitemap ?? '/sitemap.xml'));
    if (!response.ok()) {
        console.warn(`Sitemap answered ${response.status()}; pass --urls instead.`);
        return [base + '/'];
    }
    const locations = [...(await response.text()).matchAll(/<loc>([^<]+)<\/loc>/g)].map((match) => match[1].trim());
    return locations.map((location) => base + new URL(location).pathname + new URL(location).search);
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

function collectScriptFacts() {
    const postForms = [...document.querySelectorAll('form')].filter((form) => form.method.toLowerCase() === 'post');
    return {
        alpineLoaded: Boolean(window.Alpine),
        alpineComponents: document.querySelectorAll('[x-data]').length,
        swipers: document.querySelectorAll('.swiper').length,
        swipersInitialized: document.querySelectorAll('.swiper-initialized').length,
        unreplacedNocache: document.querySelectorAll('.nocache[data-nocache]').length,
        postForms: postForms.map((form) => {
            const token = form.querySelector('input[name="_token"]')?.value ?? null;
            return {
                action: form.getAttribute('action'),
                tokenFilled: Boolean(token) && !token.includes('STATAMIC_CSRF_TOKEN'),
                hasSpamGuardTimer: Boolean(form.querySelector('input[name="_spam_guard_rendered_at"]')),
            };
        }),
    };
}

async function fillAndSubmitFirstPostForm(page) {
    const form = page.locator('form[method="post" i], form[method="POST"]').first();
    if (!(await form.count())) {
        return { submitted: false, reason: 'no POST form on the page' };
    }

    const fields = await form.locator('input, textarea, select').all();
    for (const field of fields) {
        if (!(await field.isVisible().catch(() => false)) || (await field.isDisabled())) {
            continue;
        }
        const tag = await field.evaluate((element) => element.tagName.toLowerCase());
        const type = ((await field.getAttribute('type')) ?? '').toLowerCase();
        if (tag === 'select') {
            const values = await field.locator('option').evaluateAll((items) => items.map((item) => item.value).filter(Boolean));
            values.length && (await field.selectOption(values[0]));
        } else if (tag === 'textarea') {
            await field.fill('Dit is een testbericht om het formulier met de volledige paginacache te controleren. Graag negeren.');
        } else if (type === 'checkbox' || type === 'radio') {
            await field.check().catch(() => {});
        } else if (type === 'email') {
            await field.fill('cachetest@nettt.nl');
        } else if (type === 'tel') {
            await field.fill('0612345678');
        } else if (type === 'number') {
            await field.fill('1');
        } else if (type === 'date') {
            await field.fill('2026-01-01');
        } else if (['', 'text', 'url', 'search'].includes(type)) {
            await field.fill(type === 'url' ? 'https://www.nettt.nl' : 'Cachetest');
        }
    }

    await page.waitForTimeout(4000);
    const urlBeforeSubmit = page.url();
    const postResponse = page.waitForResponse((response) => response.request().method() === 'POST', { timeout: 15000 }).catch(() => null);
    await form.locator('button[type="submit"], input[type="submit"]').first().click();
    const response = await postResponse;
    await page.waitForLoadState('networkidle').catch(() => {});

    const pageBefore = new URL(urlBeforeSubmit);
    const landedOn = new URL(page.url());

    return {
        submitted: true,
        status: response?.status() ?? null,
        redirectedTo: response?.headers().location ?? null,
        landedOn: landedOn.href,
        landedOnOtherPage: landedOn.pathname !== pageBefore.pathname,
        visibleErrors: await page.locator('[role="alert"]').allInnerTexts(),
        visibleStatus: await page.locator('[role="status"]').allInnerTexts(),
    };
}

async function main() {
    const browser = await chromium.launch();
    const contextOptions = { ignoreHTTPSErrors: Boolean(options['ignore-https-errors']), viewport: { width: 1500, height: 900 } };
    const warmContext = await browser.newContext(contextOptions);
    const urls = [...new Set(options.urls ? options.urls.split(',').map((path) => base + path) : await sitemapUrls(warmContext))];

    const results = [];

    for (const url of urls) {
        const warmPage = await warmContext.newPage();
        await warmPage.goto(url, { waitUntil: 'networkidle' }).catch(() => {});
        await warmPage.close();

        const path = new URL(url).pathname.replace(/(.)\/$/, '$1');
        const label = path + new URL(url).search;
        const staticFile = staticFileFor(url);
        const isCached = existsSync(staticFile);
        const cachedPostForms = isCached ? (readFileSync(staticFile, 'utf8').match(POST_FORM) ?? []).length : 0;

        const context = await browser.newContext(contextOptions);
        const page = await context.newPage();
        const errors = [];
        const failedRequests = [];
        page.on('console', (message) => message.type() === 'error' && errors.push(message.text()));
        page.on('pageerror', (error) => errors.push(`pageerror: ${error.message}`));
        page.on('response', (response) => {
            if (response.status() < 400) {
                return;
            }
            const nocacheUrl = response.url().includes('/!/nocache') ? JSON.parse(response.request().postData() ?? '{}').url : null;
            failedRequests.push(`${response.status()} ${response.url()}${nocacheUrl ? ` for ${nocacheUrl}` : ''}`);
        });

        const response = await page.goto(url, { waitUntil: 'networkidle' }).catch(() => null);
        await page.waitForTimeout(500);
        await acceptConsent(page);
        const headers = response ? await response.allHeaders() : {};
        // Herd and Valet serve the static file through a small PHP shim, so x-powered-by is no signal; Laravel's cookies are.
        const servedByLaravel = /laravel_session|XSRF-TOKEN/i.test(headers['set-cookie'] ?? '');
        const scripts = await page.evaluate(collectScriptFacts);
        const submission = options.submit === path ? await fillAndSubmitFirstPostForm(page) : null;

        const findings = [];
        excludedPaths.has(path) && isCached && findings.push('excluded page was written to the static cache');
        cachedPostForms && findings.push(`${cachedPostForms} POST form(s) in the static file, outside nocache: stale CSRF token and SpamGuard timer`);
        isCached && servedByLaravel && findings.push('static file exists but the second request still ran through Laravel');
        scripts.postForms.some((form) => !form.tokenFilled) && findings.push('POST form without a filled CSRF token');
        scripts.unreplacedNocache && findings.push(`${scripts.unreplacedNocache} nocache region(s) not replaced`);
        scripts.alpineComponents && !scripts.alpineLoaded && findings.push('x-data present but Alpine did not load');
        scripts.swipers > scripts.swipersInitialized && findings.push(`${scripts.swipers - scripts.swipersInitialized} slider(s) not initialised`);
        errors.length && findings.push(`${errors.length} console/page error(s)`);
        failedRequests.length && findings.push(`${failedRequests.length} failed request(s)`);
        submission?.submitted && (submission.status >= 400 || submission.visibleErrors.length) && findings.push(`form submission failed: status ${submission.status}, errors ${submission.visibleErrors.join(' | ')}`);
        submission?.landedOnOtherPage && findings.push(`after submitting, the visitor lands on ${submission.landedOn} instead of the form page`);

        results.push({ url, path, isCached, servedByLaravel, excluded: excludedPaths.has(path), cachedPostForms, scripts, errors, failedRequests, submission, findings });
        console.log(`${findings.length ? 'FAIL' : 'ok  '} ${isCached ? 'cached ' : 'dynamic'} ${label}${findings.length ? '\n       - ' + findings.join('\n       - ') : ''}`);
        await context.close();
    }

    await browser.close();
    writeFileSync(join(outputDirectory, 'full-cache-report.json'), JSON.stringify(results, null, 2));

    const failing = results.filter((result) => result.findings.length);
    console.log(`\n${results.filter((result) => result.isCached).length}/${results.length} pages cached, ${failing.length} with findings.`);
    console.log(`Report: ${join(outputDirectory, 'full-cache-report.json')}`);
    process.exit(failing.length ? 1 : 0);
}

main();
