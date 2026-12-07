#!/usr/bin/env node
/**
 * Security probe: attacks a local .test site with marker payloads and reports what comes back unencoded.
 *
 * Discovers every input it can find (query parameters in links, GET and POST form fields, route segments,
 * parameters read in templates and controllers, request headers), sends each one a marker with the
 * characters that break out of HTML text, an attribute and a JavaScript string, and reads the raw response
 * to see in which context the marker landed and which characters survived. Every exploitable reflection is
 * then confirmed in Chromium with a payload that calls a marker function: "executed" means script ran.
 *
 * Checks, in three groups (--checks=inputs,forms,site; default all):
 *   inputs  reflected XSS per context, DOM XSS, hostile input that causes a 500 or an SQL error,
 *           open redirects, stack traces and debug output.
 *   forms   (needs --post) POST forms: reflection of old input, stored input shown again, CSRF,
 *           redirect fields, upload of a .php file. --rate-limit also floods each form.
 *   site    exposed files, security headers, cookie flags, non-public routes without login,
 *           public API endpoints, POST routes without CSRF and login throttling (the last two need --post).
 *
 * Usage:
 *   node security-probe.mjs --base=https://www.site.test --out=/path/to/output
 *     [--urls=/a,/b?x=1] [--params=q,sort] [--checks=inputs,forms,site] [--post] [--rate-limit]
 *     [--sitemap=/sitemap.xml] [--per-section=3] [--max-pages=60] [--concurrency=4] [--no-source] [--no-exec]
 *     [--consent="Alles toestaan"] [--user=name:password] [--ignore-https-errors] [--allow-mail]
 *   node security-probe.mjs --self-test
 *
 * --urls limits the run to those pages (no sitemap, no link discovery): use it to attack only what a
 * ticket touched. --params adds parameter names the discovery cannot see.
 * --post submits forms. It stores submissions and may send mail, so it refuses to run unless the
 * project's .env has MAIL_MAILER=log (or array); delete the test submissions afterwards.
 * Run it from the project root: Playwright comes from the project's node_modules, parameter names from
 * resources/views, app/ and routes/, and routes from `php artisan route:list --json`.
 * Output: security.json and security.md in --out. Only .test hosts are accepted.
 */
import { createRequire } from 'node:module';
import { mkdirSync, writeFileSync, existsSync, readFileSync, readdirSync, statSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { execFileSync } from 'node:child_process';

const options = Object.fromEntries(
    process.argv.slice(2).map((argument) => {
        const [key, ...value] = argument.replace(/^--/, '').split('=');
        return [key, value.length ? value.join('=') : true];
    }),
);

/* ------------------------------------------------------------------------------------------------
 * Reflection analysis: pure functions, covered by --self-test.
 * ---------------------------------------------------------------------------------------------- */

const SENTINEL = 'qzq';
/** Marker, then the characters that break out of a JS string, an attribute and HTML text. */
const polyglot = (id) => `${id}'"<x>\\${SENTINEL}`;

const JS_ATTRIBUTE = /^(on[a-z]+|x-(data|init|show|bind|on|text|html|model|modelable|if|for|effect|id)([:.].*)?|[@:][\w.:-]+|v-[\w.:-]+|wire:[\w.:-]+)$/i;
const URL_ATTRIBUTE = /^(href|src|action|formaction|data|poster|xlink:href)$/i;
const RAW_TEXT = ['script', 'style'];
const ESCAPABLE_TEXT = ['textarea', 'title'];

function decodeEntities(text) {
    return text
        .replace(/&#x([0-9a-f]+);?/gi, (_, hex) => String.fromCodePoint(parseInt(hex, 16)))
        .replace(/&#(\d+);?/g, (_, code) => String.fromCodePoint(Number(code)))
        .replace(/&quot;/g, '"')
        .replace(/&apos;/g, "'")
        .replace(/&lt;/g, '<')
        .replace(/&gt;/g, '>')
        .replace(/&amp;/g, '&');
}

/** Returns the quote character of the JS string that is still open at the end of `code`, or null. */
function openJsString(code) {
    let quote = null;
    for (let index = 0; index < code.length; index++) {
        const character = code[index];
        if (quote) {
            if (character === '\\') {
                index++;
            } else if (character === quote) {
                quote = null;
            }
        } else if (character === '"' || character === "'" || character === '`') {
            quote = character;
        } else if (character === '/' && code[index + 1] === '/') {
            const lineEnd = code.indexOf('\n', index);
            index = lineEnd === -1 ? code.length : lineEnd;
        } else if (character === '/' && code[index + 1] === '*') {
            const commentEnd = code.indexOf('*/', index + 2);
            index = commentEnd === -1 ? code.length : commentEnd + 1;
        }
    }
    return quote;
}

function hasUnescaped(text, character) {
    for (let index = text.indexOf(character); index !== -1; index = text.indexOf(character, index + 1)) {
        let backslashes = 0;
        while (text[index - 1 - backslashes] === '\\') {
            backslashes++;
        }
        if (backslashes % 2 === 0) {
            return true;
        }
    }
    return false;
}

/** Where in the document does `offset` sit: text, comment, tag, attribute value, script or style. */
function contextAt(html, offset) {
    let index = 0;
    let rawText = null;
    let scriptType = '';
    let rawTextStart = 0;

    while (index < offset) {
        if (rawText) {
            const closing = html.toLowerCase().indexOf(`</${rawText}`, index);
            if (closing === -1 || closing >= offset) {
                if (ESCAPABLE_TEXT.includes(rawText)) {
                    return { type: 'text', element: rawText };
                }
                return { type: rawText, scriptType, contentStart: rawTextStart };
            }
            index = html.indexOf('>', closing) + 1 || html.length;
            rawText = null;
            continue;
        }
        if (html.startsWith('<!--', index)) {
            const end = html.indexOf('-->', index + 4);
            if (end === -1 || end + 3 > offset) {
                return { type: 'comment' };
            }
            index = end + 3;
            continue;
        }
        if (html[index] === '<' && /[a-zA-Z/]/.test(html[index + 1] ?? '')) {
            const closingTag = html[index + 1] === '/';
            let cursor = index + (closingTag ? 2 : 1);
            const nameStart = cursor;
            while (cursor < html.length && /[^\s/>]/.test(html[cursor])) {
                cursor++;
            }
            const tag = html.slice(nameStart, cursor).toLowerCase();
            let typeAttribute = '';

            while (cursor < html.length && html[cursor] !== '>') {
                if (/[\s/]/.test(html[cursor])) {
                    cursor++;
                    continue;
                }
                const attributeStart = cursor;
                while (cursor < html.length && /[^\s=>]/.test(html[cursor])) {
                    cursor++;
                }
                const attribute = html.slice(attributeStart, cursor).toLowerCase();
                let afterName = cursor;
                while (/\s/.test(html[afterName] ?? '')) {
                    afterName++;
                }
                if (html[afterName] !== '=') {
                    if (offset >= attributeStart && offset < cursor) {
                        return { type: 'tag', tag };
                    }
                    continue;
                }
                cursor = afterName + 1;
                while (/\s/.test(html[cursor] ?? '')) {
                    cursor++;
                }
                const quote = html[cursor] === '"' || html[cursor] === "'" ? html[cursor] : '';
                const valueStart = quote ? cursor + 1 : cursor;
                let valueEnd;
                if (quote) {
                    valueEnd = html.indexOf(quote, valueStart);
                    valueEnd = valueEnd === -1 ? html.length : valueEnd;
                } else {
                    valueEnd = valueStart;
                    while (valueEnd < html.length && /[^\s>]/.test(html[valueEnd])) {
                        valueEnd++;
                    }
                }
                if (offset >= valueStart && offset <= valueEnd) {
                    return { type: 'attribute', tag, attribute, quote, valueStart, valueEnd };
                }
                if (attribute === 'type') {
                    typeAttribute = html.slice(valueStart, valueEnd).toLowerCase();
                }
                cursor = quote ? valueEnd + 1 : valueEnd;
            }
            if (cursor >= offset) {
                return { type: 'tag', tag };
            }
            index = cursor + 1;
            if (!closingTag && (RAW_TEXT.includes(tag) || ESCAPABLE_TEXT.includes(tag))) {
                rawText = tag;
                scriptType = typeAttribute;
                rawTextStart = index;
            }
            continue;
        }
        index++;
    }
    if (rawText) {
        return ESCAPABLE_TEXT.includes(rawText) ? { type: 'text', element: rawText } : { type: rawText, scriptType, contentStart: rawTextStart };
    }
    return { type: 'text' };
}

/**
 * Finds every place where the marker `id` came back and judges it.
 * Returns [{ context, detail, exploitable, why, excerpt, payloads }], payloads being the executing
 * payloads to confirm it with (`N` is replaced by the hit number).
 */
function analyzeReflections(body, id) {
    const reflections = [];
    const haystack = body.toLowerCase();
    const needle = id.toLowerCase();

    for (let offset = haystack.indexOf(needle); offset !== -1; offset = haystack.indexOf(needle, offset + needle.length)) {
        const after = body.slice(offset + id.length, offset + id.length + 80);
        const sentinelAt = after.toLowerCase().indexOf(SENTINEL);
        const tail = sentinelAt === -1 ? after.slice(0, 24) : after.slice(0, sentinelAt);
        const raw = { lt: tail.includes('<'), dq: tail.includes('"'), sq: tail.includes("'"), backslash: sentinelAt !== -1 && tail.match(/\\*$/)[0].length % 2 === 1 };
        const context = contextAt(body, offset);
        const excerpt = body.slice(Math.max(0, offset - 60), offset + id.length + tail.length + 12).replace(/\s+/g, ' ');
        const reflection = { context: context.type, detail: '', exploitable: false, why: '', excerpt, payloads: [] };

        if (context.type === 'text') {
            reflection.detail = context.element ? `<${context.element}>` : 'HTML text';
            reflection.exploitable = raw.lt;
            reflection.why = raw.lt ? '"<" comes back unencoded, so a tag can be injected' : '';
            reflection.payloads = context.element ? [`</${context.element}><svg onload=nxp(N)>`] : ['<svg onload=nxp(N)>'];
        } else if (context.type === 'comment') {
            reflection.detail = 'HTML comment';
            reflection.exploitable = raw.lt;
            reflection.why = raw.lt ? '">" comes back unencoded, so the comment can be closed' : '';
            reflection.payloads = ['--><svg onload=nxp(N)>'];
        } else if (context.type === 'tag') {
            reflection.detail = `inside <${context.tag}>`;
            reflection.exploitable = true;
            reflection.why = 'the value lands inside a tag, where it can add attributes';
            reflection.payloads = ['><svg onload=nxp(N)>'];
        } else if (context.type === 'attribute') {
            const quoteName = context.quote === '"' ? 'dq' : 'sq';
            const breaksAttribute = context.quote === '' ? true : raw[quoteName];
            reflection.context = 'attribute';
            reflection.detail = `${context.attribute}=${context.quote || 'unquoted'} on <${context.tag}>`;

            if (JS_ATTRIBUTE.test(context.attribute)) {
                // The browser decodes entities before the attribute is evaluated as JavaScript,
                // so HTML encoding does not protect a value inside a JS string here.
                const value = decodeEntities(body.slice(context.valueStart, offset));
                const decodedTail = decodeEntities(tail);
                const stringQuote = openJsString(value);
                reflection.context = 'js-attribute';
                if (!stringQuote) {
                    reflection.exploitable = true;
                    reflection.why = 'the value is evaluated as JavaScript outside a string';
                    reflection.payloads = ['nxp(N)', '1;nxp(N)'];
                } else if (hasUnescaped(decodedTail, stringQuote)) {
                    reflection.exploitable = true;
                    reflection.why = `the ${stringQuote} that closes the JavaScript string is not escaped for JavaScript (HTML entities are decoded before evaluation)`;
                    reflection.payloads = [`${stringQuote}+nxp(N)+${stringQuote}`, `${stringQuote};nxp(N);//`];
                }
                if (breaksAttribute && !reflection.exploitable) {
                    reflection.exploitable = true;
                    reflection.why = 'the attribute quote comes back unencoded';
                }
                if (breaksAttribute) {
                    reflection.payloads.push(`${context.quote}><svg onload=nxp(N)>`);
                }
            } else if (breaksAttribute) {
                reflection.exploitable = true;
                reflection.why = context.quote ? `${context.quote} comes back unencoded, so the attribute can be closed` : 'the attribute has no quotes, a space adds a new attribute';
                reflection.payloads = [`${context.quote}><svg onload=nxp(N)>`, `${context.quote} autofocus onfocus=nxp(N) x=${context.quote}`];
            } else if (context.attribute === 'srcdoc' || (URL_ATTRIBUTE.test(context.attribute) && offset === context.valueStart)) {
                reflection.context = 'url-attribute';
                reflection.exploitable = true;
                reflection.severity = 'medium';
                reflection.why = 'the value sets the start of a URL, so javascript: is possible (runs on click or load)';
            }
        } else if (context.type === 'script') {
            const isData = /json|template|text\/plain|importmap/.test(context.scriptType);
            const stringQuote = openJsString(body.slice(context.contentStart, offset));
            reflection.detail = isData ? `<script type="${context.scriptType}">` : stringQuote ? `JavaScript string (${stringQuote})` : 'JavaScript, outside a string';
            if (raw.lt) {
                reflection.exploitable = true;
                reflection.why = '"<" comes back unencoded, so </script> closes the block';
                reflection.payloads.push('</script><svg onload=nxp(N)>');
            }
            if (!isData && !stringQuote) {
                reflection.exploitable = true;
                reflection.why = 'the value is written into JavaScript outside a string';
                reflection.payloads.unshift('nxp(N)', '1;nxp(N)');
            } else if (!isData && hasUnescaped(tail, stringQuote)) {
                reflection.exploitable = true;
                reflection.why = `the ${stringQuote} that closes the JavaScript string is not escaped`;
                reflection.payloads.unshift(`${stringQuote}+nxp(N)+${stringQuote}`, `${stringQuote};nxp(N);//`);
            } else if (!isData && raw.backslash && !reflection.exploitable) {
                reflection.exploitable = true;
                reflection.severity = 'medium';
                reflection.why = 'a backslash is not escaped: it swallows the closing quote, which breaks the script and runs code when a second value follows on the same line';
            }
        } else if (context.type === 'style') {
            reflection.detail = '<style>';
            reflection.exploitable = raw.lt;
            reflection.why = raw.lt ? '"<" comes back unencoded, so </style> closes the block' : '';
            reflection.payloads = ['</style><svg onload=nxp(N)>'];
        }

        reflections.push(reflection);
    }
    return reflections;
}

function selfTest() {
    const id = 'nxpselftest0001';
    const sent = polyglot(id);
    const encoded = sent.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#039;');
    const cases = [
        ['HTML text, unencoded', `<h2>Resultaten voor "${sent}"</h2>`, 'text', true],
        ['HTML text, encoded', `<h2>Resultaten voor "${encoded}"</h2>`, 'text', false],
        ['attribute, unencoded', `<input type="hidden" name="q" value="${sent}">`, 'attribute', true],
        ['attribute, encoded', `<input type="hidden" name="q" value="${encoded}">`, 'attribute', false],
        ['single-quoted attribute, only double quote encoded', `<input value='${sent.replace(/"/g, '&quot;').replace(/</g, '&lt;')}'>`, 'attribute', true],
        ['unquoted attribute', `<input value=${encoded}>`, 'attribute', true],
        ['Alpine attribute, unencoded', `<form x-data="liveSearch()" x-init="query = '${sent}'">`, 'js-attribute', true],
        ['Alpine attribute, HTML-encoded only', `<form x-data="liveSearch()" x-init="query = '${encoded}'">`, 'js-attribute', true],
        ['Alpine attribute, JSON-encoded', `<form x-init="query = ${JSON.stringify(sent).replace(/</g, '\\u003C').replace(/'/g, '\\u0027').replace(/"/g, '&quot;')}">`, 'js-attribute', false],
        ['script string, unencoded', `<script>Alpine.data('f', () => ({ start: '${sent}' }))</script>`, 'script', true],
        ['script string, HTML-encoded only', `<script>const start = '${encoded}';</script>`, 'script', true],
        ['script string, JSON-encoded', `<script>const start = ${JSON.stringify(sent).replace(/</g, '\\u003C').replace(/'/g, '\\u0027')};</script>`, 'script', false],
        ['script, outside a string', `<script>const page = ${encoded};</script>`, 'script', true],
        ['textarea, unencoded', `<textarea name="m">${sent}</textarea>`, 'text', true],
        ['href start', `<a href="${encoded}">terug</a>`, 'url-attribute', true],
        ['after a script block', `<script>var a = "x";</script><p>${encoded}</p>`, 'text', false],
        ['after a comment with quotes', `<!-- it's "fine" --><p title="${encoded}">x</p>`, 'attribute', false],
    ];
    let failed = 0;
    for (const [name, html, context, exploitable] of cases) {
        const [reflection] = analyzeReflections(html, id);
        const passed = reflection && reflection.context === context && reflection.exploitable === exploitable;
        console.log(`${passed ? 'ok  ' : 'FAIL'} ${name}${passed ? '' : ` -> ${JSON.stringify(reflection)}`}`);
        failed += passed ? 0 : 1;
    }
    console.log(failed ? `${failed} of ${cases.length} failed` : `${cases.length} cases passed`);
    process.exit(failed ? 1 : 0);
}

if (options['self-test']) {
    selfTest();
}

/* ------------------------------------------------------------------------------------------------
 * Setup
 * ---------------------------------------------------------------------------------------------- */

if (!options.base || !options.out) {
    console.error('Usage: node security-probe.mjs --base=https://www.site.test --out=/path/to/output [options]');
    process.exit(1);
}

const base = options.base.replace(/\/$/, '');
if (!new URL(base).hostname.endsWith('.test')) {
    console.error('This probe sends attack payloads and only runs against a local .test site.');
    process.exit(1);
}

const outputDirectory = resolve(options.out);
const checks = new Set((options.checks === undefined || options.checks === true ? 'inputs,forms,site' : options.checks).split(','));
const subset = Boolean(options.urls);
const allowPost = Boolean(options.post);
const runId = Math.random().toString(36).slice(2, 6).padEnd(4, '0');
const projectRoot = process.cwd();

if (allowPost && !options['allow-mail']) {
    const env = existsSync(join(projectRoot, '.env')) ? readFileSync(join(projectRoot, '.env'), 'utf8') : '';
    const mailer = (env.match(/^MAIL_MAILER=(.*)$/m)?.[1] ?? '').trim().replace(/^["']|["']$/g, '');
    if (!['log', 'array'].includes(mailer)) {
        console.error(`--post submits forms, and MAIL_MAILER is "${mailer || 'not set'}" in .env. Set MAIL_MAILER=log for the duration of the test (and run php artisan config:clear), or pass --allow-mail.`);
        process.exit(1);
    }
}

mkdirSync(outputDirectory, { recursive: true });

const findings = [];
const notes = [];
const seenFindings = new Set();

function addFinding(severity, check, title, where, evidence, extra = {}) {
    const key = `${check}|${title}|${where}`;
    if (seenFindings.has(key)) {
        return;
    }
    seenFindings.add(key);
    findings.push({ severity, check, title, where, evidence, ...extra });
    console.log(`  [${severity}] ${check}: ${title} | ${where}`);
}

let markerCounter = 0;
const markers = new Map();
/** Registers one input and returns its marker id. */
function markerFor(input) {
    const id = `nxp${runId}${(markerCounter++).toString(36).padStart(4, '0')}`;
    markers.set(id, { ...input, number: markerCounter });
    return id;
}

const DEBUG_SIGNATURES = [
    [/SQLSTATE\[|Illuminate\\Database\\QueryException|You have an error in your SQL syntax|near ".{0,40}": syntax error|unrecognized token/i, 'sql'],
    [/Stack trace|vendor\/laravel\/framework|Illuminate\\[A-Z]\w+\\|class="?sf-dump|ignition|Whoops, looks like something went wrong|ErrorException|Spatie\\LaravelIgnition/i, 'trace'],
];

function debugSignature(body) {
    for (const [pattern, kind] of DEBUG_SIGNATURES) {
        const match = body.match(pattern);
        if (match) {
            return { kind, excerpt: body.slice(Math.max(0, match.index - 80), match.index + 160).replace(/\s+/g, ' ') };
        }
    }
    return null;
}

const pathOf = (url) => new URL(url, base).pathname.replace(/(.)\/$/, '$1');

/* ------------------------------------------------------------------------------------------------
 * Discovery
 * ---------------------------------------------------------------------------------------------- */

const SOURCE_PATTERNS = [
    /(?<![\w:$>])(?:get|post|old|get_post):([a-zA-Z_][\w-]*)/g,
    /\{\{\s*(?:get|post|old)\[['"]([\w-]+)['"]\]/g,
    /(?:\$request|request\(\)|Request)(?:->|::)(?:input|query|get|post|string|str|integer|float|boolean|date|enum|has|filled|old)\(\s*['"]([a-zA-Z_][\w.-]*)['"]/g,
    /\brequest\(\s*['"]([a-zA-Z_][\w.-]*)['"]/g,
    /\bold\(\s*['"]([a-zA-Z_][\w.-]*)['"]/g,
    /\$_(?:GET|POST|REQUEST)\[\s*['"]([\w-]+)['"]/g,
    /(?:URLSearchParams\([^)]*\)|searchParams)\.get\(\s*['"]([\w-]+)['"]/g,
];
const SOURCE_DIRECTORIES = ['resources/views', 'resources/js', 'app', 'routes'];
const SOURCE_EXTENSIONS = /\.(antlers\.html|antlers\.php|blade\.php|php|js|ts|vue)$/;
const REDIRECT_PARAMETERS = ['redirect', 'redirect_to', 'redirect_uri', 'return', 'return_to', 'return_url', 'returnUrl', 'next', 'url', 'target', 'continue', 'goto', 'back', 'destination', 'referer', 'to'];

function sourceFiles(directory, files = []) {
    if (!existsSync(directory)) {
        return files;
    }
    for (const entry of readdirSync(directory)) {
        const path = join(directory, entry);
        if (statSync(path).isDirectory()) {
            entry === 'node_modules' || entry === 'vendor' || sourceFiles(path, files);
        } else if (SOURCE_EXTENSIONS.test(entry)) {
            files.push(path);
        }
    }
    return files;
}

/** Parameter names the code reads from the request: they are tried on every page. */
function sourceParameters() {
    const names = new Map();
    if (options['no-source']) {
        return names;
    }
    for (const directory of SOURCE_DIRECTORIES) {
        for (const file of sourceFiles(join(projectRoot, directory))) {
            const contents = readFileSync(file, 'utf8');
            for (const pattern of SOURCE_PATTERNS) {
                for (const match of contents.matchAll(pattern)) {
                    const name = match[1].split('.')[0];
                    if (name.length <= 40 && !name.startsWith('_')) {
                        names.has(name) || names.set(name, file.replace(projectRoot + '/', ''));
                    }
                }
            }
        }
    }
    return names;
}

function projectRoutes() {
    if (!existsSync(join(projectRoot, 'artisan'))) {
        notes.push('No artisan file in the working directory: route segments and route authorisation were not checked. Run from the project root.');
        return [];
    }
    try {
        const output = execFileSync('php', ['artisan', 'route:list', '--json'], { cwd: projectRoot, encoding: 'utf8', stdio: ['ignore', 'pipe', 'ignore'], maxBuffer: 64 * 1024 * 1024 });
        return JSON.parse(output.slice(output.indexOf('[')));
    } catch (error) {
        notes.push(`php artisan route:list --json failed (${error.message.split('\n')[0]}): route segments and route authorisation were not checked.`);
        return [];
    }
}

const isAppRoute = (route) => /^(App\\|Closure)/.test(route.action ?? '') && !route.uri.startsWith('_');
const isProtected = (route) => (route.middleware ?? []).filter((name) => !/AuthGuard|RedirectIf|guest|Inertia|Swap|HandleAuthentication/i.test(name)).some((name) => /auth|can:|verified|permission|signed|Authorize/i.test(name));
const hasMethod = (route, method) => route.method.split('|').includes(method);

async function sitemapPaths(context) {
    const response = await context.request.get(base + (options.sitemap ?? '/sitemap.xml')).catch(() => null);
    if (!response?.ok()) {
        notes.push('No sitemap found: only the home page and its links were probed. Pass --urls for more.');
        return ['/'];
    }
    return [...(await response.text()).matchAll(/<loc>([^<]+)<\/loc>/g)].map((match) => new URL(match[1].trim()).pathname);
}

/** Keeps a few pages per section: pages of one collection share a template. */
function samplePaths(paths, perSection) {
    const perGroup = new Map();
    return paths.filter((path) => {
        const segments = path.split('/').filter(Boolean);
        const group = `${segments.length}:${segments[0] ?? ''}`;
        perGroup.set(group, (perGroup.get(group) ?? 0) + 1);
        return perGroup.get(group) <= perSection;
    });
}

function collectInputsFromPage() {
    const links = [...document.querySelectorAll('a[href]')].map((anchor) => anchor.href).filter((href) => href.startsWith(location.origin));
    const forms = [...document.querySelectorAll('form')].map((form, index) => ({
        index,
        method: (form.getAttribute('method') ?? 'get').toLowerCase(),
        action: form.action || location.href,
        fields: [...form.querySelectorAll('input[name], textarea[name], select[name]')].map((field) => ({
            name: field.name,
            type: field.tagName === 'INPUT' ? (field.getAttribute('type') ?? 'text').toLowerCase() : field.tagName.toLowerCase(),
            value: field.value ?? '',
        })),
    }));
    return { links, forms, hasDebugbar: Boolean(document.querySelector('.phpdebugbar, #debugbar, [class*="phpdebugbar"]')) };
}

/* ------------------------------------------------------------------------------------------------
 * Main
 * ---------------------------------------------------------------------------------------------- */

async function main() {
    const require = createRequire(join(projectRoot, 'package.json'));
    let chromium;
    try {
        ({ chromium } = require('playwright'));
    } catch {
        console.error('Playwright not found. Run this from the project root, where node_modules/playwright is installed.');
        process.exit(1);
    }

    const browser = await chromium.launch();
    const contextOptions = { ignoreHTTPSErrors: Boolean(options['ignore-https-errors']), viewport: { width: 1500, height: 900 } };
    if (options.user) {
        const [username, ...password] = options.user.split(':');
        contextOptions.httpCredentials = { username, password: password.join(':') };
    }
    const context = await browser.newContext(contextOptions);
    const hits = new Set();
    await context.exposeBinding('__nxpHit', (_source, number) => hits.add(Number(number)));
    await context.addInitScript(() => {
        window.nxp = (number) => window.__nxpHit(number);
    });

    const request = (url, init = {}) => context.request.fetch(url, { maxRedirects: 0, failOnStatusCode: false, timeout: 30000, ...init }).catch(() => null);
    const routes = checks.has('inputs') || checks.has('site') ? projectRoutes() : [];

    /* ---- pages and their inputs ---- */
    const targets = new Map(); // path -> Map(name -> { source, value })
    const addInput = (path, name, source, value = '') => {
        if (!name || /^(_token|_method)$/.test(name)) {
            return;
        }
        targets.has(path) || targets.set(path, new Map());
        targets.get(path).has(name) || targets.get(path).set(name, { source, value });
    };

    const requested = options.urls ? options.urls.split(',') : null;
    let pagePaths = requested ? requested.map(pathOf) : samplePaths([...new Set(['/', ...(await sitemapPaths(context))])], Number(options['per-section'] ?? 3));
    requested?.forEach((url) => new URL(url, base).searchParams.forEach((value, name) => addInput(pathOf(url), name, 'given URL', value)));
    pagePaths = [...new Set(pagePaths)].slice(0, Number(options['max-pages'] ?? 60));

    const postForms = [];
    const seenForms = new Set();
    let debugbarSeen = false;
    console.log(`Discovering inputs on ${pagePaths.length} page(s)...`);

    for (const path of [...pagePaths]) {
        const page = await context.newPage();
        await page.goto(base + path, { waitUntil: 'load', timeout: 20000 }).catch(() => {});
        await page.waitForTimeout(300);
        const facts = await page.evaluate(collectInputsFromPage).catch(() => ({ links: [], forms: [], hasDebugbar: false }));
        await page.close();
        debugbarSeen ||= facts.hasDebugbar;
        targets.has(path) || targets.set(path, new Map());

        for (const link of facts.links) {
            const url = new URL(link);
            const linkPath = pathOf(link);
            if (!url.search || (subset && !pagePaths.includes(linkPath))) {
                continue;
            }
            url.searchParams.forEach((value, name) => addInput(linkPath, name, `link on ${path}`, value));
        }
        for (const form of facts.forms) {
            const actionPath = pathOf(form.action);
            const key = `${form.method} ${actionPath} ${form.fields.map((field) => field.name).join(',')}`;
            if (form.method === 'get') {
                form.fields.forEach((field) => addInput(actionPath, field.name, `GET form on ${path}`, field.type === 'hidden' ? field.value : ''));
            } else if (!seenForms.has(key)) {
                seenForms.add(key);
                postForms.push({ page: path, ...form, actionPath });
            }
        }
    }

    const fromSource = sourceParameters();
    const extra = (options.params && options.params !== true ? options.params.split(',') : []).map((name) => [name, '--params']);
    for (const path of targets.keys()) {
        [...fromSource, ...extra].forEach(([name, source]) => addInput(path, name, source));
        addInput(path, 'nxprobe', 'unknown parameter (URL reflected in canonical, pagination or share links)');
    }

    const inputCount = [...targets.values()].reduce((total, inputs) => total + inputs.size, 0);
    console.log(`${targets.size} page(s), ${inputCount} parameter(s), ${postForms.length} POST form(s), ${fromSource.size} parameter name(s) from the source, ${routes.length} route(s).`);

    /* ---- helpers shared by the input checks ---- */
    const reflectionsFound = [];

    async function confirmInBrowser(buildUrl, reflection, number) {
        if (options['no-exec'] || !reflection.payloads.length) {
            return null;
        }
        for (const template of reflection.payloads) {
            const payload = template.replaceAll('N', String(number));
            const page = await context.newPage();
            await page.goto(buildUrl(payload), { waitUntil: 'load', timeout: 20000 }).catch(() => {});
            await page.waitForTimeout(500);
            await page.close();
            if (hits.has(number)) {
                return payload;
            }
        }
        return null;
    }

    async function judgeBody(body, ids, describe, buildUrlFor) {
        for (const id of ids) {
            const input = markers.get(id);
            const reflections = analyzeReflections(body, id);
            input.reflected = (input.reflected ?? 0) + reflections.length;
            for (const reflection of reflections.filter((item) => item.exploitable)) {
                const where = describe(input);
                const executedWith = buildUrlFor ? await confirmInBrowser((payload) => buildUrlFor(input, payload), reflection, input.number) : null;
                reflectionsFound.push({ ...input, ...reflection, executedWith });
                addFinding(
                    executedWith ? 'high' : reflection.severity ?? 'high',
                    'xss',
                    `Unencoded ${reflection.context} reflection${executedWith ? ', script executed' : ''}: ${reflection.detail}`,
                    where,
                    `${reflection.why}. Response: ${reflection.excerpt}`,
                    { context: reflection.context, executed: Boolean(executedWith), payload: executedWith ?? undefined, source: input.source },
                );
            }
        }
    }

    function judgeErrors(response, body, where, cause) {
        const signature = debugSignature(body);
        if (signature?.kind === 'sql') {
            addFinding('high', 'sql', 'Hostile input reaches the database and causes an SQL error', where, `${cause}. ${signature.excerpt}`);
        } else if (response.status() >= 500) {
            addFinding('medium', 'errors', `Hostile input causes a ${response.status()}`, where, `${cause}.${signature ? ' ' + signature.excerpt : ''}`);
        }
        if (signature?.kind === 'trace') {
            addFinding('low', 'debug', 'Error page shows a stack trace (local APP_DEBUG=true)', where, 'Normal locally. Production must run APP_DEBUG=false: check the server .env, never the local one.');
        }
    }

    /** Narrows a failing set of names down to the ones that cause it, by halving. */
    async function culprits(names, isBad, knownBad) {
        if (!names.length || !(knownBad || (await isBad(names)))) {
            return [];
        }
        if (names.length === 1) {
            return names;
        }
        const half = Math.ceil(names.length / 2);
        return [...(await culprits(names.slice(0, half), isBad, false)), ...(await culprits(names.slice(half), isBad, false))];
    }

    async function pool(items, size, worker) {
        const queue = [...items];
        await Promise.all(Array.from({ length: Math.min(size, queue.length) }, async () => {
            while (queue.length) {
                await worker(queue.shift());
            }
        }));
    }

    const concurrency = Number(options.concurrency ?? 4);

    const urlWith = (path, values) => {
        const url = new URL(base + path);
        Object.entries(values).forEach(([name, value]) => url.searchParams.set(name, value));
        return url.href;
    };

    /* ---- inputs: reflection, errors, redirects, DOM ---- */
    if (checks.has('inputs')) {
        console.log('Probing query parameters and form fields...');
        await pool([...targets], concurrency, async ([path, inputs]) => {
            const defaults = Object.fromEntries([...inputs].filter(([, input]) => input.value).map(([name, input]) => [name, input.value]));
            const ids = Object.fromEntries([...inputs].map(([name, input]) => [name, markerFor({ kind: 'query', path, name, source: input.source })]));
            const describe = (input) => `${input.path}?${input.name}=`;
            const buildFor = (input, payload) => urlWith(path, { ...defaults, [input.name]: payload });
            const send = (names, valueFor) => request(urlWith(path, { ...defaults, ...Object.fromEntries(names.map((name) => [name, valueFor(name)])) }));
            const hostile = (name) => polyglot(ids[name]);
            const baselineStatus = (await request(urlWith(path, defaults)))?.status();
            const differs = (response) => Boolean(response) && response.status() !== baselineStatus;

            // Parameters with a known value steer the page (a search type, a tab), so they keep that value
            // while the others are attacked together; afterwards each of them is attacked on its own.
            const free = Object.keys(ids).filter((name) => !(name in defaults));
            let together = free;
            let batch = await send(together, hostile);
            const alone = Object.keys(defaults).filter((name) => name in ids);
            if (differs(batch)) {
                const changing = await culprits(together, async (names) => differs(await send(names, hostile)), true);
                alone.push(...changing);
                together = together.filter((name) => !changing.includes(name));
                batch = await send(together, hostile);
            }
            if (batch) {
                const body = await batch.text().catch(() => '');
                await judgeBody(body, together.map((name) => ids[name]), describe, buildFor);
                judgeErrors(batch, body, path, 'Parameters filled with \'"<x>\\');
            }
            for (const name of alone) {
                const single = await send([name], hostile);
                const body = (await single?.text().catch(() => '')) ?? '';
                if (single) {
                    await judgeBody(body, [ids[name]], describe, buildFor);
                    judgeErrors(single, body, `${path}?${name}=`, `Parameter ${name} filled with '"<x>\\`);
                }
            }

            const asArrays = (names) => {
                const url = new URL(urlWith(path, Object.fromEntries(Object.entries(defaults).filter(([name]) => !names.includes(name)))));
                names.forEach((name) => url.searchParams.append(`${name}[]`, 'nxp'));
                return request(url.href);
            };
            const crashes = async (names) => ((await asArrays(names))?.status() ?? 0) >= 500;
            for (const name of await culprits(Object.keys(ids), crashes, false)) {
                const single = await asArrays([name]);
                single && judgeErrors(single, await single.text().catch(() => ''), `${path}?${name}[]=`, `Parameter ${name} sent as an array`);
            }

            // Every redirect-like parameter in one request; a hit is then attributed per name.
            const redirectNames = [...new Set([...REDIRECT_PARAMETERS, ...Object.keys(defaults).filter((name) => /^((https?:)?\/\/|\/)/.test(defaults[name]))])];
            const externalRedirect = (response) => response && response.status() >= 300 && response.status() < 400 && /^(https?:)?\/\/nxp-probe\.example/.test(response.headers().location ?? '');
            for (const target of ['https://nxp-probe.example/', '//nxp-probe.example/']) {
                if (!externalRedirect(await send(redirectNames, () => target))) {
                    continue;
                }
                for (const name of redirectNames) {
                    const response = await send([name], () => target);
                    externalRedirect(response) && addFinding('high', 'open-redirect', 'Redirects to any external address', `${path}?${name}=`, `Location: ${response.headers().location}`);
                }
            }

            // One browser load with an executing payload in every parameter and in the hash: DOM-based sinks.
            if (!options['no-exec']) {
                const domIds = Object.fromEntries(Object.keys(ids).map((name) => [name, markers.get(ids[name]).number]));
                const hashNumber = markers.get(markerFor({ kind: 'hash', path, name: '#', source: 'location.hash' })).number;
                const before = new Set(hits);
                const page = await context.newPage();
                const domValues = Object.fromEntries(Object.entries(domIds).map(([name, number]) => [name, `"><svg onload=nxp(${number})>`]));
                await page.goto(`${urlWith(path, { ...defaults, ...domValues })}#"><img src=x onerror=nxp(${hashNumber})>`, { waitUntil: 'load', timeout: 20000 }).catch(() => {});
                await page.waitForTimeout(600);
                await page.close();
                for (const number of [...hits].filter((hit) => !before.has(hit))) {
                    const input = [...markers.values()].find((marker) => marker.number === number);
                    const known = reflectionsFound.some((found) => found.number === number && found.executedWith);
                    known || addFinding('high', 'xss', 'Script executed from a parameter (DOM or reflected)', `${input.path}${input.name === '#' ? '#' : `?${input.name}=`}`, `Payload "><svg onload=nxp(${number})> ran in the browser.`, { context: 'dom', executed: true, source: input.source });
                }
            }
        });

        console.log('Probing path segments and request headers...');
        const segmentPaths = new Set(['/', ...[...targets.keys()].slice(0, 12)]);
        for (const path of segmentPaths) {
            const id = markerFor({ kind: 'segment', path, name: 'path segment', source: 'URL path' });
            const build = (input, payload) => `${base}${path === '/' ? '' : path}/${encodeURIComponent(payload)}`;
            const response = await request(build(null, polyglot(id)));
            const body = (await response?.text().catch(() => '')) ?? '';
            if (response) {
                await judgeBody(body, [id], (input) => `${input.path === '/' ? '' : input.path}/<segment>`, build);
                judgeErrors(response, body, `${path}/<segment>`, 'Path segment filled with \'"<x>\\');
            }
        }
        for (const route of routes.filter((item) => isAppRoute(item) && hasMethod(item, 'GET') && item.uri.includes('{'))) {
            const names = [...route.uri.matchAll(/\{(\w+)\??\}/g)].map((match) => match[1]);
            for (const name of names) {
                const id = markerFor({ kind: 'route', path: `/${route.uri}`, name: `{${name}}`, source: `route ${route.name ?? route.action}` });
                const build = (input, payload) => `${base}/${route.uri.replace(new RegExp(`\\{${name}\\??\\}`), encodeURIComponent(payload)).replace(/\{\w+\??\}/g, '1')}`;
                const response = await request(build(null, polyglot(id)));
                const body = (await response?.text().catch(() => '')) ?? '';
                if (response) {
                    await judgeBody(body, [id], (input) => `${input.path} ${input.name}`, build);
                    judgeErrors(response, body, `/${route.uri} {${name}}`, `Route parameter ${name} filled with '"<x>\\`);
                }
            }
        }
        const headerIds = {
            'User-Agent': markerFor({ kind: 'header', path: '/', name: 'User-Agent', source: 'request header' }),
            Referer: markerFor({ kind: 'header', path: '/', name: 'Referer', source: 'request header' }),
            'X-Forwarded-Host': markerFor({ kind: 'header', path: '/', name: 'X-Forwarded-Host', source: 'request header' }),
        };
        for (const path of [...targets.keys()].slice(0, 2)) {
            const response = await request(base + path, { headers: { 'User-Agent': polyglot(headerIds['User-Agent']), Referer: `${base}/${polyglot(headerIds.Referer)}`, 'X-Forwarded-Host': `${headerIds['X-Forwarded-Host']}.example` } });
            const body = (await response?.text().catch(() => '')) ?? '';
            await judgeBody(body, [headerIds['User-Agent'], headerIds.Referer], (input) => `${path} header ${input.name}`, null);
            if (body.includes(`${headerIds['X-Forwarded-Host']}.example`)) {
                addFinding('medium', 'host-header', 'X-Forwarded-Host is trusted and written into the page', path, 'Links or canonical URLs follow a header the visitor controls (cache poisoning, password-reset links). Check TrustProxies.');
            }
        }
    }

    /* ---- forms: POST ---- */
    const submitted = [];
    if (checks.has('forms') && !allowPost && postForms.length) {
        notes.push(`${postForms.length} POST form(s) found but not submitted: ${postForms.map((form) => `${form.actionPath} (on ${form.page})`).join(', ')}. Run again with --post (MAIL_MAILER=log) to test old-input reflection, stored input, CSRF, redirect fields and uploads.`);
    }
    if (checks.has('forms') && allowPost) {
        console.log('Submitting POST forms...');
        for (const form of postForms) {
            const where = `POST ${form.actionPath} (form on ${form.page})`;
            const textTypes = ['text', 'search', 'textarea', 'email', 'url', 'tel', 'number', 'date', 'password', ''];
            const fieldIds = Object.fromEntries(form.fields.filter((field) => textTypes.includes(field.type) && !field.name.startsWith('_')).map((field) => [field.name, markerFor({ kind: 'post', path: form.actionPath, name: field.name, source: `POST form on ${form.page}`, type: field.type })]));

            const submit = async (valueFor, attachUpload) => {
                const page = await context.newPage();
                const bodies = [];
                page.on('response', async (response) => {
                    if (new URL(response.url()).origin === new URL(base).origin && ['document', 'xhr', 'fetch'].includes(response.request().resourceType())) {
                        bodies.push({ status: response.status(), url: response.url(), method: response.request().method(), body: await response.text().catch(() => '') });
                    }
                });
                await page.goto(base + form.page, { waitUntil: 'load', timeout: 20000 }).catch(() => {});
                await page.waitForTimeout(4000); // spam timers reject a form that is sent within a few seconds
                const formHandle = page.locator('form').nth(form.index);
                if (attachUpload) {
                    for (const input of await formHandle.locator('input[type="file"]').all()) {
                        await input.setInputFiles({ name: `nxp-${runId}.php`, mimeType: 'application/x-php', buffer: Buffer.from(`<?php echo 'nxp-${runId}';`) }).catch(() => {});
                    }
                }
                bodies.length = 0;
                await formHandle
                    .evaluate((element, values) => {
                        element.noValidate = true;
                        for (const field of element.querySelectorAll('input[name], textarea[name], select[name]')) {
                            const type = (field.getAttribute('type') ?? '').toLowerCase();
                            if (field.name in values) {
                                field.value = values[field.name];
                                field.dispatchEvent(new Event('input', { bubbles: true }));
                                field.dispatchEvent(new Event('change', { bubbles: true }));
                            } else if (type === 'checkbox' || type === 'radio') {
                                field.checked = true;
                                field.dispatchEvent(new Event('change', { bubbles: true }));
                            } else if (field.tagName === 'SELECT' && field.options.length) {
                                field.selectedIndex = field.options.length - 1;
                                field.dispatchEvent(new Event('change', { bubbles: true }));
                            }
                        }
                        const submitter = element.querySelector('button[type="submit"], input[type="submit"], button:not([type])');
                        submitter ? element.requestSubmit(submitter) : element.requestSubmit();
                    }, Object.fromEntries(Object.entries(fieldIds).map(([name, id]) => [name, valueFor(name, id)])))
                    .catch(() => {});
                await page.waitForLoadState('load').catch(() => {});
                await page.waitForTimeout(2500);
                const state = await page
                    .evaluate((index) => {
                        const element = document.querySelectorAll('form')[index];
                        return {
                            entries: element ? [...new FormData(element)].filter(([, value]) => typeof value === 'string') : [],
                            invalid: document.querySelectorAll('[aria-invalid="true"], [role="alert"]').length,
                        };
                    }, form.index)
                    .catch(() => ({ entries: [], invalid: 0 }));
                await page.close();
                return { bodies, ...state };
            };

            // 1. Hostile values everywhere: validation fails and the old input is rendered again.
            const hostile = await submit((_name, id) => polyglot(id), false);
            for (const response of hostile.bodies) {
                await judgeBody(response.body, Object.values(fieldIds), (input) => `${where}, field ${input.name} (shown again after submit)`, null);
                judgeErrors({ status: () => response.status }, response.body, where, 'Fields filled with \'"<x>\\');
            }

            // 2. A submission that passes validation, with an executing payload in the free-text fields.
            const before = new Set(hits);
            const valid = await submit((name, id) => {
                const type = markers.get(id).type;
                const number = markers.get(id).number;
                return { email: `nxp-${runId}@example.test`, tel: '0612345678', url: 'https://example.test', number: '1', date: new Date().toISOString().slice(0, 10), password: `Nxp-${runId}-probe!` }[type] ?? `Security probe ${id} "><svg onload=nxp(${number})>`;
            }, true);
            const post = valid.bodies.find((response) => response.method === 'POST');
            const accepted = Boolean(post) && post.status < 400 && valid.invalid === 0;
            submitted.push({ form: where, status: post?.status ?? null, accepted, fields: Object.keys(fieldIds) });
            for (const number of [...hits].filter((hit) => !before.has(hit))) {
                const input = [...markers.values()].find((marker) => marker.number === number);
                addFinding('high', 'xss', 'Script executed from a form field after submit', `${where}, field ${input.name}`, `Payload "><svg onload=nxp(${number})> ran in the browser.`, { context: 'post', executed: true });
            }
            if (form.fields.some((field) => field.type === 'file') && accepted) {
                addFinding('medium', 'upload', 'Form accepted a .php file', where, `nxp-${runId}.php was sent and the form answered ${post.status} without a validation error. Find where it was stored and whether it is reachable; restrict mime types and extensions.`);
            }

            // 3. The same fields without a CSRF token.
            const entries = valid.entries.length ? valid.entries : hostile.entries;
            const withoutToken = Object.fromEntries(entries.filter(([name]) => name !== '_token'));
            const csrf = await request(base + form.actionPath, { method: 'POST', form: withoutToken, headers: { Accept: 'text/html' } });
            if (csrf && ![419, 401, 403, 404, 405].includes(csrf.status())) {
                addFinding('high', 'csrf', 'POST is accepted without a CSRF token', where, `Answered ${csrf.status()} instead of 419.`);
            }

            // 4. Redirect fields pointing at another site.
            const redirectFields = entries.filter(([name, value]) => /redirect|return|next/i.test(name) || (name.startsWith('_') && /^(\/|https?:)/.test(value)));
            for (const [name] of redirectFields) {
                const tampered = await request(base + form.actionPath, { method: 'POST', form: { ...Object.fromEntries(entries), [name]: 'https://nxp-probe.example/' }, headers: { Accept: 'text/html' } });
                if (tampered && /^(https?:)?\/\/nxp-probe\.example/.test(tampered.headers().location ?? '')) {
                    addFinding('high', 'open-redirect', 'Form field redirects to any external address', `${where}, field ${name}`, `Location: ${tampered.headers().location}`);
                }
            }

            // 5. Flooding, only when asked.
            if (options['rate-limit']) {
                const statuses = [];
                for (let attempt = 0; attempt < 12; attempt++) {
                    statuses.push((await request(base + form.actionPath, { method: 'POST', form: Object.fromEntries(entries), headers: { Accept: 'application/json' } }))?.status());
                }
                statuses.includes(429) || addFinding('medium', 'rate-limit', 'Form accepts 12 submissions in a row without throttling', where, `Statuses: ${statuses.join(', ')}. Spam protection may still stop real bots; decide whether a throttle is needed.`);
            }
        }

        // Stored input: does any marker of this run come back on a page that was requested without it?
        console.log('Looking for stored input on the public pages...');
        const postIds = [...markers].filter(([, input]) => input.kind === 'post').map(([id]) => id);
        for (const path of targets.keys()) {
            const response = await request(base + path);
            const body = (await response?.text().catch(() => '')) ?? '';
            if (!body.includes(`nxp${runId}`)) {
                continue;
            }
            for (const id of postIds.filter((postId) => body.includes(postId))) {
                const input = markers.get(id);
                const offset = body.indexOf(id);
                const rawPayload = body.slice(offset, offset + 80).includes('<svg onload=nxp(');
                const before = new Set(hits);
                const page = await context.newPage();
                await page.goto(base + path, { waitUntil: 'load', timeout: 20000 }).catch(() => {});
                await page.waitForTimeout(500);
                await page.close();
                const executed = hits.has(input.number) && !before.has(input.number);
                if (rawPayload || executed) {
                    addFinding('high', 'stored-xss', `Stored input is shown unencoded${executed ? ', script executed' : ''}`, `${path} (from field ${input.name} of ${input.path})`, body.slice(Math.max(0, offset - 60), offset + 100).replace(/\s+/g, ' '), { executed });
                } else {
                    notes.push(`Stored input from field ${input.name} of ${input.path} is shown on ${path}, encoded.`);
                }
            }
        }
        notes.push(`Test submissions carry the marker nxp${runId}. Open them where staff read them (CP submissions list, admin panel, notification mail in the log) to check they are encoded there too, then delete them.`);
    }

    /* ---- site-wide ---- */
    if (checks.has('site')) {
        console.log('Checking exposed files, headers, cookies and routes...');
        const EXPOSED = [
            ['/.env', /APP_KEY=|DB_PASSWORD=/, 'high'],
            ['/.env.backup', /APP_KEY=|DB_PASSWORD=/, 'high'],
            ['/.env.production', /APP_KEY=|DB_PASSWORD=/, 'high'],
            ['/.git/config', /\[core\]/, 'high'],
            ['/.git/HEAD', /^ref: /, 'high'],
            ['/storage/logs/laravel.log', /\[\d{4}-\d{2}-\d{2}/, 'high'],
            ['/composer.json', /"require"/, 'low'],
            ['/composer.lock', /"packages"/, 'low'],
            ['/package.json', /"(dev)?[dD]ependencies"/, 'low'],
            ['/vendor/composer/installed.json', /"packages"/, 'medium'],
            ['/phpinfo.php', /phpinfo\(\)|PHP Version/, 'high'],
            ['/info.php', /phpinfo\(\)|PHP Version/, 'high'],
            ['/adminer.php', /adminer/i, 'high'],
            ['/backup.sql', /INSERT INTO|CREATE TABLE/, 'high'],
            ['/database.sql', /INSERT INTO|CREATE TABLE/, 'high'],
            ['/dump.sql', /INSERT INTO|CREATE TABLE/, 'high'],
            ['/.DS_Store', /Bud1/, 'low'],
            ['/telescope', /telescope/i, 'medium'],
            ['/horizon', /horizon/i, 'medium'],
            ['/pulse', /pulse/i, 'medium'],
            ['/log-viewer', /log/i, 'medium'],
            ['/_ignition/health-check', /can_execute_commands/, 'medium'],
            ['/_debugbar/open', /\[|\{/, 'low'],
        ];
        for (const [path, signature, severity] of EXPOSED) {
            const response = await request(base + path);
            if (response?.status() === 200 && signature.test(await response.text().catch(() => ''))) {
                const devTool = /telescope|horizon|pulse|log-viewer|_ignition|_debugbar/.test(path);
                addFinding(severity, 'exposed-file', devTool ? 'Developer tool is reachable without login' : 'File is served to anyone', path, devTool ? 'Often open on purpose in the local environment: check that its gate closes it in production.' : 'The web server serves this file. It must sit outside the public folder or be blocked.');
            }
        }
        debugbarSeen && addFinding('low', 'debug', 'Debug toolbar is rendered in the pages', '/', 'Normal locally. Check DEBUGBAR_ENABLED / APP_DEBUG on the server, never bake it into static files.');

        const home = await request(base + '/');
        if (home) {
            const headers = home.headers();
            const csp = headers['content-security-policy'] ?? '';
            const missing = [
                ['x-content-type-options', 'medium', !headers['x-content-type-options']],
                ['x-frame-options or CSP frame-ancestors', 'medium', !headers['x-frame-options'] && !/frame-ancestors/.test(csp)],
                ['referrer-policy', 'low', !headers['referrer-policy']],
                ['strict-transport-security', 'low', base.startsWith('https') && !headers['strict-transport-security']],
                ['content-security-policy', 'low', !csp],
            ].filter(([, , absent]) => absent);
            for (const [name, severity] of missing) {
                addFinding(severity, 'headers', `Response header ${name} is missing`, '/', 'Measured on the local site. Headers set by the production web server do not show here: compare with `curl -I` on the live site before reporting.');
            }
            ['x-powered-by', 'server'].filter((name) => /\d/.test(headers[name] ?? '')).forEach((name) => addFinding('low', 'headers', `Header ${name} gives away a version`, '/', `${name}: ${headers[name]}`));

            const cookies = home.headersArray().filter((header) => header.name.toLowerCase() === 'set-cookie').map((header) => header.value);
            for (const cookie of cookies) {
                const name = cookie.split('=')[0];
                const flags = cookie.toLowerCase();
                const problems = [
                    !flags.includes('httponly') && name !== 'XSRF-TOKEN' && 'HttpOnly',
                    !flags.includes('samesite') && 'SameSite',
                    base.startsWith('https') && !flags.includes('secure') && 'Secure',
                ].filter(Boolean);
                problems.length && addFinding(problems.includes('HttpOnly') ? 'medium' : 'low', 'cookies', `Cookie ${name} misses ${problems.join(', ')}`, '/', 'Secure follows SESSION_SECURE_COOKIE: check the value on the server as well.');
            }
        }

        const idorCandidates = [];
        const publicAppRoutes = [];
        for (const route of routes.filter((item) => hasMethod(item, 'GET'))) {
            const uri = `/${route.uri.replace(/^\//, '')}`;
            if (route.uri.includes('{')) {
                isAppRoute(route) && idorCandidates.push({ uri, name: route.name, protected: isProtected(route), middleware: route.middleware });
                continue;
            }
            if (/logout|sign-?out/i.test(uri) || !(isProtected(route) || isAppRoute(route))) {
                continue;
            }
            const response = await request(base + uri);
            if (!response) {
                continue;
            }
            if (isProtected(route) && response.status() === 200) {
                addFinding('high', 'authorisation', 'Protected route answers 200 without login', uri, `Middleware: ${(route.middleware ?? []).join(', ')}`);
            } else if (!isProtected(route)) {
                publicAppRoutes.push({ uri, status: response.status(), action: route.action });
                if (/admin|cache|clear|flush|debug|test|tool|export|download|import|impersonate|log|backup|migrate|seed|token|secret|internal/i.test(uri) && response.status() < 400) {
                    addFinding('medium', 'authorisation', 'Route that does not look public answers without login', uri, `${route.action}, status ${response.status()}, middleware: ${(route.middleware ?? []).join(', ') || 'none'}. A GET that changes state also needs to become a POST.`);
                }
            }
        }
        for (const [path, label] of [['/api/collections', 'Statamic REST API'], ['/graphql?query={__typename}', 'GraphQL']]) {
            const response = await request(base + path);
            response?.status() === 200 && addFinding('medium', 'authorisation', `${label} answers without login`, path, 'Intended? Check which collections and fields it exposes and whether unpublished or private content is filtered.');
        }

        if (allowPost) {
            for (const route of routes.filter((item) => isAppRoute(item) && ['POST', 'PUT', 'PATCH', 'DELETE'].some((method) => hasMethod(item, method)) && !item.uri.includes('{'))) {
                const method = ['POST', 'PUT', 'PATCH', 'DELETE'].find((name) => hasMethod(route, name));
                const response = await request(`${base}/${route.uri}`, { method, headers: { Accept: 'text/html' } });
                if (response && ![419, 401, 403, 404, 405].includes(response.status()) && !/^3/.test(String(response.status()))) {
                    addFinding('medium', 'csrf', `${method} route answers without a CSRF token`, `/${route.uri}`, `Status ${response.status()}. Fine only when it is exempt on purpose and protected another way (signature, token).`);
                }
            }
            for (const loginPath of ['/cp/auth/login', '/login', '/admin/login', '/nova/login']) {
                const page = await context.newPage();
                const loaded = await page.goto(base + loginPath, { waitUntil: 'load', timeout: 20000 }).catch(() => null);
                const login = loaded?.status() === 200 ? await page.evaluate(() => {
                    const password = document.querySelector('input[type="password"]');
                    const form = password?.closest('form');
                    const token = document.querySelector('meta[name="csrf-token"]')?.content ?? form?.querySelector('input[name="_token"]')?.value ?? null;
                    const user = form?.querySelector('input[type="email"], input[name="email"], input[name="username"]');
                    return password ? { action: form?.action || location.href, token, userField: user?.name ?? 'email', passwordField: password.name || 'password', hasForm: Boolean(form) } : null;
                }).catch(() => null) : null;
                await page.close();
                if (!login) {
                    continue;
                }
                const statuses = [];
                let throttled = false;
                for (let attempt = 0; attempt < 12 && !throttled; attempt++) {
                    const response = await request(login.action, { method: 'POST', form: { _token: login.token ?? '', [login.userField]: `nxp-${runId}@example.test`, [login.passwordField]: `wrong-${attempt}` }, headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': login.token ?? '' } });
                    const body = (await response?.text().catch(() => '')) ?? '';
                    statuses.push(response?.status());
                    throttled = response?.status() === 429 || /too many|te veel|throttle|seconds|seconden/i.test(body);
                }
                if (statuses.every((status) => status === 419 || status === 404 || status === 405)) {
                    notes.push(`Login at ${loginPath} could not be replayed automatically (status ${statuses[0]}): test the lockout by hand.`);
                } else if (!throttled) {
                    addFinding('medium', 'rate-limit', 'Login does not lock out after 12 wrong passwords', loginPath, `Statuses: ${statuses.join(', ')}.`);
                }
            }
        }

        idorCandidates.length && notes.push(`Routes with an identifier in the URL (${idorCandidates.length}): open each as a visitor and as a second user with someone else's id. ${idorCandidates.slice(0, 25).map((route) => `${route.uri}${route.protected ? '' : ' [no auth middleware]'}`).join(', ')}`);
        publicAppRoutes.length && notes.push(`App routes without auth middleware, confirm each is meant to be public: ${publicAppRoutes.map((route) => `${route.uri} (${route.status})`).join(', ')}`);
    }

    await browser.close();

    /* ---- report ---- */
    const order = { high: 0, medium: 1, low: 2 };
    findings.sort((first, second) => order[first.severity] - order[second.severity]);
    const inputs = [...markers.values()].filter((input) => ['query', 'post', 'segment', 'route', 'header'].includes(input.kind));
    const counts = Object.fromEntries(['high', 'medium', 'low'].map((severity) => [severity, findings.filter((finding) => finding.severity === severity).length]));
    const report = {
        base,
        probedAt: new Date().toISOString(),
        marker: `nxp${runId}`,
        checks: [...checks],
        post: allowPost,
        pages: [...targets.keys()],
        inputsProbed: inputs.length,
        inputsReflected: inputs.filter((input) => input.reflected).length,
        verdict: counts.high ? 'NO-GO' : 'GO',
        counts,
        findings,
        submitted,
        notes,
        inputs: inputs.map(({ kind, path, name, source, reflected }) => ({ kind, path, name, source, reflected: reflected ?? 0 })),
    };
    writeFileSync(join(outputDirectory, 'security.json'), JSON.stringify(report, null, 2));

    const cell = (text) => String(text ?? '').replace(/\|/g, '\\|').replace(/\s+/g, ' ').slice(0, 300);
    const markdown = [
        `# Security probe ${base}`,
        '',
        `${report.probedAt} | marker \`${report.marker}\` | checks: ${report.checks.join(', ')}${allowPost ? ' | forms submitted' : ' | forms not submitted'}`,
        '',
        `**${report.verdict}**: ${counts.high} high, ${counts.medium} medium, ${counts.low} low. ${report.pages.length} page(s), ${report.inputsProbed} input(s) probed, ${report.inputsReflected} reflected.`,
        '',
        '| Severity | Check | Finding | Where | Evidence |',
        '| --- | --- | --- | --- | --- |',
        ...findings.map((finding) => `| ${finding.severity} | ${finding.check} | ${cell(finding.title)} | \`${cell(finding.where)}\` | ${cell(finding.evidence)} |`),
        '',
        '## Not proven by this run',
        '',
        ...notes.map((note) => `- ${note}`),
        '',
    ].join('\n');
    writeFileSync(join(outputDirectory, 'security.md'), markdown);

    console.log(`\n${report.verdict}: ${counts.high} high, ${counts.medium} medium, ${counts.low} low. ${report.inputsProbed} input(s) on ${report.pages.length} page(s). Output: ${join(outputDirectory, 'security.md')}`);
    notes.forEach((note) => console.log(`- ${note}`));
}

main().catch((error) => {
    console.error(error);
    process.exit(1);
});
