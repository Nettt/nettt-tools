#!/usr/bin/env node
/**
 * Static security pass: lists the code patterns a probe can miss because no crawled page reaches them.
 *
 * Templates (resources/views): request data that is output without encoding, values written into
 * JavaScript (x-data, x-init, event attributes, <script> blocks), raw output and HTML sinks.
 * JavaScript (resources/js): innerHTML and friends. PHP (app, routes): raw SQL with variables, sorting
 * and redirects taken from the request, mass assignment, dangerous calls, CSRF exemptions, uploads that
 * keep the client's file name, state-changing GET routes and debug leftovers.
 *
 * Severity "high" means request data demonstrably reaches the spot; "review" means a human or agent has
 * to trace where the value comes from. It reads files only and has no dependencies.
 *
 * Usage:
 *   node security-static.mjs [--root=/path/to/project] [--out=/path/to/static.json] [--paths=resources/views,app]
 */
import { readFileSync, readdirSync, statSync, existsSync, writeFileSync } from 'node:fs';
import { join, resolve, relative } from 'node:path';

const options = Object.fromEntries(
    process.argv.slice(2).map((argument) => {
        const [key, ...value] = argument.replace(/^--/, '').split('=');
        return [key, value.length ? value.join('=') : true];
    }),
);

const root = resolve(options.root && options.root !== true ? options.root : process.cwd());
const paths = (options.paths && options.paths !== true ? options.paths : 'resources/views,resources/js,app,routes').split(',');
const findings = [];

const JS_ATTRIBUTE = /^(on[a-z]+|x-(data|init|show|bind|on|text|html|model|if|for|effect|id)([:.].*)?|[@:][\w.:-]+|v-[\w.:-]+|wire:[\w.:-]+)$/i;
// Statamic HTML-encodes get, post, old and get_post in the cascade: safe as text and in a quoted attribute,
// not inside JavaScript. Every other variable is output raw.
const ANTLERS_SANITIZED_REQUEST = /^(get|post|old|get_post)\s*[:.[]/;
const ANTLERS_RAW_REQUEST = /^(current_full_url|last_segment|segment_\d+)\b/;
const ANTLERS_ENCODED = /\|\s*(sanitize|entities|urlencode|rawurlencode|to_json|slugify|to_int|to_float|md5|length|count)\b/;
const ANTLERS_NOT_OUTPUT = /^(\/|#|if\b|elseif\b|else\b|unless\b|endif\b|switch\b|once\b|section\b|yield\b|slot\b|stack\b|push\b|prepend\b|partial\b|nocache\b|cache\b|svg\b|vite\b|mix\b|glide\b|asset\b|assets\b|collection\b|nav\b|form\b|taxonomy\b|search\b|loop\b|foreach\b|trans\b|trans_choice\b|csrf_\w+|config:|site:|env:|now\b|link\b|route\b|dump\b|\$)/;
const ANTLERS_PLAIN_VALUE = /^(slug|id|key|handle|url|permalink|index|count|csrf_token|locale|title)$/;
const BLADE_REQUEST = /request\(|\$request\b|\bold\(|\$_(GET|POST|REQUEST)|->(input|query)\(|Request::/;
const BLADE_HARMLESS = /^\s*(__\(|trans\(|route\(|asset\(|config\(|csrf_token\(|url\(|Vite::|\$loop\b|\$attributes\b|\$slot\b|Js::from\(|json_encode\(|@?js\()/;

function add(severity, rule, file, line, excerpt, advice) {
    if (findings.some((finding) => finding.rule === rule && finding.line === line && finding.file === relative(root, file))) {
        return;
    }
    findings.push({ severity, rule, file: relative(root, file), line, excerpt: excerpt.trim().slice(0, 200), advice });
}

function filesIn(directory, files = []) {
    if (!existsSync(directory)) {
        return files;
    }
    if (statSync(directory).isFile()) {
        files.push(directory);
        return files;
    }
    for (const entry of readdirSync(directory)) {
        const path = join(directory, entry);
        if (statSync(path).isDirectory()) {
            ['node_modules', 'vendor', 'build', 'dist'].includes(entry) || filesIn(path, files);
        } else {
            files.push(path);
        }
    }
    return files;
}

/** The attribute a position on this line sits in, judged from the text before it. */
function attributeBefore(prefix) {
    const match = prefix.match(/([@:]?[\w.:-]+)\s*=\s*(["'])((?:(?!\2).)*)$/);
    return match ? match[1].toLowerCase() : null;
}

function outputContext(prefix, inScript) {
    if (inScript) {
        return { type: 'js', label: '<script> block' };
    }
    const attribute = attributeBefore(prefix);
    if (attribute && JS_ATTRIBUTE.test(attribute)) {
        return { type: 'js', label: `${attribute} attribute` };
    }
    if (attribute) {
        return { type: 'attribute', label: `${attribute} attribute`, attribute };
    }
    return { type: 'text', label: 'HTML text' };
}

function scanTemplate(file, contents) {
    const isBlade = file.endsWith('.blade.php');
    let inScript = false;

    contents.split('\n').forEach((line, index) => {
        const number = index + 1;
        const scriptOpens = /<script\b(?![^>]*\bsrc=)[^>]*>/i.test(line);
        const lineInScript = inScript || scriptOpens;

        if (!isBlade) {
            for (const match of line.matchAll(/\{\{\s*([^{}]*?)\s*\}\}/g)) {
                const expression = match[1];
                if (!expression || ANTLERS_NOT_OUTPUT.test(expression)) {
                    continue;
                }
                const context = outputContext(line.slice(0, match.index), lineInScript);
                const prefix = line.slice(0, match.index);
                const sanitizedRequest = ANTLERS_SANITIZED_REQUEST.test(expression);
                const rawRequest = ANTLERS_RAW_REQUEST.test(expression);
                const encoded = ANTLERS_ENCODED.test(expression);
                const asJson = /\|\s*to_json\b/.test(expression);
                const variable = expression.split('|')[0].trim();
                const plainVariable = /^[a-z_][\w:.]*$/i.test(variable) && !sanitizedRequest && !rawRequest;
                const formValue = (context.attribute === 'value' && !/<option\b/i.test(line)) || /<textarea\b[^>]*>\s*$/i.test(prefix);

                if (/\|\s*raw\b/.test(expression)) {
                    add('review', 'raw-output', file, number, line, 'Raw output: prove the value can never hold visitor input.');
                } else if ((sanitizedRequest || rawRequest) && context.type === 'js' && !asJson) {
                    add('high', 'request-in-javascript', file, number, line, `Request data in a ${context.label}. HTML encoding does not protect a JavaScript string: read the value in JavaScript (URLSearchParams) or pass it with | to_json outside quotes.`);
                } else if (rawRequest && !encoded) {
                    add('high', 'request-unencoded', file, number, line, `Request data in ${context.label} without encoding: add | sanitize.`);
                } else if (plainVariable && !encoded && context.type === 'js' && !asJson) {
                    add('review', 'variable-in-javascript', file, number, line, `Variable in a ${context.label}. Trace where it comes from; visitor or editor input needs | to_json (outside quotes) here.`);
                } else if (plainVariable && !encoded && formValue && !ANTLERS_PLAIN_VALUE.test(variable)) {
                    add('review', 'value-echo', file, number, line, 'A form field that shows a variable again. Antlers outputs variables raw: when it comes from the request (view model, controller, tag, form old value), add | sanitize.');
                }
            }
        }

        if (isBlade) {
            for (const match of line.matchAll(/\{!!\s*(.*?)\s*!!\}/g)) {
                BLADE_REQUEST.test(match[1])
                    ? add('high', 'request-unencoded', file, number, line, 'Request data through {!! !!}. Use {{ }}.')
                    : add('review', 'raw-output', file, number, line, 'Unescaped Blade output: prove the value can never hold visitor input, or use {{ }}.');
            }
            for (const match of line.matchAll(/\{\{\s*(.*?)\s*\}\}/g)) {
                const context = outputContext(line.slice(0, match.index), lineInScript);
                if (context.type !== 'js' || BLADE_HARMLESS.test(match[1])) {
                    continue;
                }
                BLADE_REQUEST.test(match[1])
                    ? add('high', 'request-in-javascript', file, number, line, `Request data in a ${context.label}. {{ }} encodes for HTML, not for JavaScript: use @js() or Js::from().`)
                    : add('review', 'variable-in-javascript', file, number, line, `Variable in a ${context.label}. {{ }} encodes for HTML, not for JavaScript: use @js() or Js::from() when it can hold visitor or editor input.`);
            }
        }

        scanSinks(file, line, number);

        if (scriptOpens && !/<\/script>/i.test(line.slice(line.search(/<script/i)))) {
            inScript = true;
        } else if (/<\/script>/i.test(line)) {
            inScript = false;
        }
    });
}

function scanSinks(file, line, number) {
    if (/\b(x-html|v-html)\s*=|\.(innerHTML|outerHTML)\s*\+?=|insertAdjacentHTML\(|document\.write(ln)?\(|dangerouslySetInnerHTML|\beval\(|new Function\(/.test(line)) {
        const fromLocation = /location\.|searchParams|URLSearchParams|document\.referrer|window\.name/.test(line);
        add(fromLocation ? 'high' : 'review', 'html-sink', file, number, line, 'Writes HTML or code from a value. Use textContent / x-text, or prove the value is never visitor input.');
    }
}

function scanPhp(file, contents) {
    const isRoutes = /(^|\/)routes\//.test(relative(root, file));

    contents.split('\n').forEach((line, index) => {
        const number = index + 1;
        const trimmed = line.trim();
        if (/^(\/\/|\*|\/\*|#)/.test(trimmed)) {
            return;
        }
        const fromRequest = /\$request\b|request\(|->(input|query)\(|\$_(GET|POST|REQUEST)/.test(line);

        if (/(whereRaw|orWhereRaw|selectRaw|orderByRaw|havingRaw|groupByRaw|fromRaw|DB::raw|DB::select|DB::statement|DB::unprepared)\s*\(/.test(line) && (/"[^"]*(\{?\$\w)/.test(line) || /\.\s*\$\w|\$\w+(->\w+(\([^)]*\))?)*\s*\./.test(line))) {
            add(fromRequest ? 'high' : 'review', 'raw-sql', file, number, line, 'Raw SQL built with a variable. Use bindings (?) and a whitelist for column and direction names.');
        }
        if (/->(orderBy|orderByDesc|sortBy|sortByDesc|groupBy|pluck|select)\(\s*(\$request|request\()/.test(line)) {
            add('review', 'column-from-request', file, number, line, 'Column name taken from the request. Map it through a whitelist of allowed columns.');
        }
        if (/redirect\([^)]*(\$request|request\()|->(to|away|intended)\(\s*(\$request|request\()/.test(line)) {
            add('high', 'open-redirect', file, number, line, 'Redirect target taken from the request. Allow only relative paths or known hosts.');
        }
        if (/(create|update|fill|forceFill|forceCreate|insert|updateOrCreate|firstOrCreate|make)\(\s*(\$request->(all|input|except|post)\(|request\(\)->(all|input|except)\()/.test(line)) {
            add('high', 'mass-assignment', file, number, line, 'Unvalidated request data into a model. Use $request->validated() or only().');
        }
        if (/(^|[^\w>:$])(unserialize|eval|shell_exec|exec|passthru|system|proc_open|popen)\s*\(/.test(line)) {
            add(fromRequest ? 'high' : 'review', 'dangerous-call', file, number, line, 'Dangerous call: prove no visitor input reaches it.');
        }
        if (/getClientOriginalName\(\)|getClientOriginalExtension\(\)/.test(line)) {
            add('review', 'upload-client-name', file, number, line, 'The client decides this name or extension. Generate the name, validate mime type and extension, store outside the public folder when possible.');
        }
        if (/validateCsrfTokens\(|\$except\s*=|withoutMiddleware\([^)]*Csrf/.test(line)) {
            add('review', 'csrf-exempt', file, number, line, 'CSRF exemption: each exempt route needs another proof of origin (signature, token).');
        }
        if (/(^|[^\w>:$])(dd|dump|ray|var_dump|print_r)\s*\(/.test(line)) {
            add('review', 'debug-leftover', file, number, line, 'Debug call left in the code.');
        }
        if (/\{!!.*!!\}/.test(line)) {
            add('review', 'raw-output', file, number, line, 'Unescaped Blade output in PHP-rendered markup.');
        }
        if (isRoutes && /Route::(get|any|match)\(/.test(line) && /(delete|remove|destroy|clear|flush|empty|reset|logout|impersonate|approve|toggle|send|import|migrate|seed)/i.test(line)) {
            add('review', 'state-changing-get', file, number, line, 'A GET route that seems to change state: make it a POST with CSRF and authorisation.');
        }
    });
}

for (const path of paths) {
    for (const file of filesIn(join(root, path))) {
        const contents = /\.(html|php|js|ts|vue|mjs)$/.test(file) ? readFileSync(file, 'utf8') : null;
        if (contents === null) {
            continue;
        }
        if (/\.(antlers\.html|antlers\.php|blade\.php)$/.test(file)) {
            scanTemplate(file, contents);
        } else if (file.endsWith('.php')) {
            scanPhp(file, contents);
        } else {
            contents.split('\n').forEach((line, index) => scanSinks(file, line, index + 1));
        }
    }
}

const order = { high: 0, review: 1 };
findings.sort((first, second) => order[first.severity] - order[second.severity] || first.file.localeCompare(second.file) || first.line - second.line);
const counts = { high: findings.filter((finding) => finding.severity === 'high').length, review: findings.filter((finding) => finding.severity === 'review').length };

for (const finding of findings) {
    console.log(`${finding.severity.padEnd(6)} ${finding.rule.padEnd(22)} ${finding.file}:${finding.line}  ${finding.excerpt.slice(0, 110)}`);
}
console.log(`\n${counts.high} high, ${counts.review} to review.`);

if (options.out && options.out !== true) {
    writeFileSync(resolve(options.out), JSON.stringify({ root, counts, findings }, null, 2));
}
