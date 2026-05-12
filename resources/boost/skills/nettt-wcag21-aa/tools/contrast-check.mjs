#!/usr/bin/env node
/**
 * WCAG 2.1 contrast checker (1.4.3 & 1.4.6)
 *
 * Modes:
 *   node contrast-check.mjs '#354190' '#ffffff'
 *     → single pair
 *
 *   node contrast-check.mjs --pairs '[{"fg":"#fff","bg":"#000","label":"x"}]'
 *     → JSON array
 *
 *   node contrast-check.mjs --tailwind ./tailwind.config.cjs
 *     → matrix of all theme.extend.colors (alle bg × text combinaties)
 *
 *   node contrast-check.mjs --tailwind ./tailwind.config.cjs --against '#fff,#000'
 *     → elke kleur getest tegen wit en zwart
 *
 * Geen externe dependencies; standalone Node ≥ 18.
 */

import { pathToFileURL } from 'node:url';
import { resolve } from 'node:path';
import { existsSync } from 'node:fs';

// ─── WCAG-formules ───────────────────────────────────────────────────

function hexToRgb(hex) {
    let h = hex.replace(/^#/, '').trim();
    if (h.length === 3) {
        h = h.split('').map((c) => c + c).join('');
    }
    if (!/^[0-9a-fA-F]{6}$/.test(h)) {
        throw new Error(`Invalid hex color: ${hex}`);
    }
    return {
        r: parseInt(h.slice(0, 2), 16),
        g: parseInt(h.slice(2, 4), 16),
        b: parseInt(h.slice(4, 6), 16),
    };
}

function relativeLuminance({ r, g, b }) {
    const channel = (c) => {
        const s = c / 255;
        return s <= 0.03928 ? s / 12.92 : Math.pow((s + 0.055) / 1.055, 2.4);
    };
    return 0.2126 * channel(r) + 0.7152 * channel(g) + 0.0722 * channel(b);
}

function contrastRatio(hex1, hex2) {
    const L1 = relativeLuminance(hexToRgb(hex1));
    const L2 = relativeLuminance(hexToRgb(hex2));
    const [hi, lo] = L1 > L2 ? [L1, L2] : [L2, L1];
    return (hi + 0.05) / (lo + 0.05);
}

function classify(ratio) {
    return {
        ratio: Math.round(ratio * 100) / 100,
        aaNormal: ratio >= 4.5,
        aaLarge: ratio >= 3,
        aaaNormal: ratio >= 7,
        aaaLarge: ratio >= 4.5,
    };
}

// ─── Output helpers ──────────────────────────────────────────────────

const C = {
    reset: '\x1b[0m',
    green: '\x1b[32m',
    red: '\x1b[31m',
    yellow: '\x1b[33m',
    dim: '\x1b[2m',
    bold: '\x1b[1m',
};

function tick(pass) {
    return pass ? `${C.green}✓${C.reset}` : `${C.red}✗${C.reset}`;
}

function printPair(fg, bg, label) {
    const result = classify(contrastRatio(fg, bg));
    const head = label ? `${C.bold}${label}${C.reset}\n` : '';
    console.log(
        `${head}Foreground : ${fg}\n` +
        `Background : ${bg}\n` +
        `Ratio      : ${C.bold}${result.ratio.toFixed(2)}:1${C.reset}\n` +
        `  AA normal  ${tick(result.aaNormal)}  (≥ 4.5)\n` +
        `  AA large   ${tick(result.aaLarge)}  (≥ 3)\n` +
        `  AAA normal ${tick(result.aaaNormal)}  (≥ 7)\n` +
        `  AAA large  ${tick(result.aaaLarge)}  (≥ 4.5)\n`
    );
}

// ─── Tailwind config extractie ───────────────────────────────────────

async function loadTailwindColors(configPath) {
    const abs = resolve(process.cwd(), configPath);
    if (!existsSync(abs)) {
        throw new Error(`Tailwind config niet gevonden: ${abs}`);
    }
    const mod = await import(pathToFileURL(abs).href);
    const config = mod.default || mod;
    const colors = config?.theme?.extend?.colors || config?.theme?.colors || {};
    return flattenColors(colors);
}

function flattenColors(obj, prefix = '') {
    const flat = {};
    for (const [key, val] of Object.entries(obj)) {
        const name = prefix ? `${prefix}-${key}` : key;
        if (typeof val === 'string') {
            if (/^#[0-9a-fA-F]{3,8}$/.test(val)) {
                flat[name] = val;
            }
        } else if (val && typeof val === 'object') {
            if (val.DEFAULT && typeof val.DEFAULT === 'string') {
                flat[name] = val.DEFAULT;
            }
            Object.assign(flat, flattenColors(val, name));
        }
    }
    return flat;
}

function printMatrix(colors, against) {
    const labels = Object.keys(colors);
    const targets = against
        ? against.split(',').map((c) => c.trim())
        : ['#ffffff', '#000000'];

    console.log(`\n${C.bold}Contrast matrix${C.reset} (${labels.length} brand-kleuren × ${targets.length} targets)\n`);

    const header = ['color'.padEnd(28), 'hex'.padEnd(10), ...targets.map((t) => t.padEnd(10))];
    console.log(header.join(' '));
    console.log('─'.repeat(header.join(' ').length));

    for (const label of labels) {
        const hex = colors[label];
        const row = [label.padEnd(28), hex.padEnd(10)];
        for (const target of targets) {
            try {
                const r = classify(contrastRatio(hex, target));
                const color = r.aaNormal ? C.green : r.aaLarge ? C.yellow : C.red;
                row.push(`${color}${r.ratio.toFixed(2).padEnd(6)}${tick(r.aaNormal)}${C.reset}`);
            } catch {
                row.push('—'.padEnd(10));
            }
        }
        console.log(row.join(' '));
    }

    console.log(`\n${C.dim}Legenda: ✓ = AA normal (≥4.5:1) — ${C.green}groen${C.reset}${C.dim} = AA pass, ${C.yellow}geel${C.reset}${C.dim} = AA large only (≥3), ${C.red}rood${C.reset}${C.dim} = fail${C.reset}\n`);
}

// ─── CLI ─────────────────────────────────────────────────────────────

function parseArgs(argv) {
    const args = { positional: [], flags: {} };
    for (let i = 0; i < argv.length; i++) {
        const a = argv[i];
        if (a.startsWith('--')) {
            const key = a.slice(2);
            const next = argv[i + 1];
            if (next && !next.startsWith('--')) {
                args.flags[key] = next;
                i++;
            } else {
                args.flags[key] = true;
            }
        } else {
            args.positional.push(a);
        }
    }
    return args;
}

function usage() {
    console.log(`
WCAG 2.1 contrast checker

USAGE
  node contrast-check.mjs <fg-hex> <bg-hex>
  node contrast-check.mjs --pairs '<json>'
  node contrast-check.mjs --tailwind <path-to-config> [--against '#fff,#000']

EXAMPLES
  node contrast-check.mjs '#354190' '#ffffff'
  node contrast-check.mjs --tailwind ./tailwind.config.cjs
  node contrast-check.mjs --pairs '[{"fg":"#fff","bg":"#000","label":"white-on-black"}]'

WCAG-DREMPELS
  AA normal (4.5:1)   — body text
  AA large (3:1)      — ≥18pt regulier of ≥14pt bold
  AAA normal (7:1)    — body text (verhoogd)
  AAA large (4.5:1)   — large text (verhoogd)
`);
}

async function main() {
    const args = parseArgs(process.argv.slice(2));

    if (args.flags.help || args.flags.h || (args.positional.length === 0 && Object.keys(args.flags).length === 0)) {
        usage();
        process.exit(0);
    }

    try {
        if (args.flags.tailwind) {
            const colors = await loadTailwindColors(args.flags.tailwind);
            const labels = Object.keys(colors);
            if (labels.length === 0) {
                console.error('Geen brand-kleuren gevonden in tailwind config (gezocht in theme.extend.colors / theme.colors).');
                process.exit(1);
            }
            printMatrix(colors, args.flags.against);
            return;
        }

        if (args.flags.pairs) {
            const arr = JSON.parse(args.flags.pairs);
            for (const { fg, bg, label } of arr) {
                printPair(fg, bg, label);
            }
            return;
        }

        if (args.positional.length === 2) {
            printPair(args.positional[0], args.positional[1]);
            return;
        }

        usage();
        process.exit(1);
    } catch (e) {
        console.error(`${C.red}Error:${C.reset} ${e.message}`);
        process.exit(1);
    }
}

main();
