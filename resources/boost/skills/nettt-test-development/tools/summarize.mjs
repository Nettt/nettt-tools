#!/usr/bin/env node
/**
 * Prints a compact digest of a crawl.mjs report.json: per page only what needs attention.
 *
 * Usage: node summarize.mjs /path/to/output/report.json
 */
import { readFileSync } from 'node:fs';

const report = JSON.parse(readFileSync(process.argv[2], 'utf8'));
const lines = [`Crawl of ${report.base} at ${report.crawledAt}: ${report.pages.length} pages, ${report.checkedLinks} links.`];

if (report.brokenLinks.length) {
    lines.push('', 'Broken internal links:', ...report.brokenLinks.map((broken) => `  ${broken.status} ${broken.link}`));
}

const seoProblems = (page) =>
    [
        page.status === 200 && !page.canonical && 'no canonical',
        page.status === 200 && !page.ogImage && 'no og:image',
        page.status === 200 && !page.description && 'no meta description',
        page.titleLength > 60 && `title ${page.titleLength} chars`,
        page.descriptionLength > 160 && `description ${page.descriptionLength} chars`,
        page.h1Count !== 1 && `${page.h1Count} h1`,
        !page.lang && 'no lang attribute',
        page.status === 200 && !page.jsonLdTypes.length && 'no JSON-LD',
        page.jsonLdTypes.includes('INVALID JSON') && 'invalid JSON-LD',
    ].filter(Boolean);

const duplicateDescriptions = Object.entries(
    report.pages.filter((page) => page.description).reduce((groups, page) => ({ ...groups, [page.description]: [...(groups[page.description] ?? []), page.slug] }), {}),
).filter(([, slugs]) => slugs.length > 1);

for (const page of report.pages) {
    const issues = [
        ...seoProblems(page),
        page.skippedLevels.length && `heading levels skipped: ${page.skippedLevels.join('; ')}`,
        ...page.axe.map((violation) => `axe ${violation.id} (${violation.impact}, ${violation.count}): ${violation.targets.map((target) => target.target).join(' | ')}`),
        page.acceptedContrast && `${page.acceptedContrast} contrast results on accepted brand colours`,
        ...page.unclickableCards.map((card) => `card not clickable as a whole: ${card.card} -> ${card.href} (missed ${card.missedPoints})`),
        page.imagesWithoutAlt.length && `images without alt: ${page.imagesWithoutAlt.join(', ')}`,
        page.brokenImages.length && `broken images: ${page.brokenImages.join(', ')}`,
        page.failedRequests.length && `failed requests: ${page.failedRequests.join(' | ')}`,
        page.consoleMessages.length && `console: ${page.consoleMessages.join(' | ')}`,
        page.screenshots.some((shot) => shot.horizontalOverflow) && `horizontal scroll at ${page.screenshots.filter((shot) => shot.horizontalOverflow).map((shot) => shot.width).join(', ')}px`,
    ].filter(Boolean);

    lines.push('', `## ${page.status} ${page.url}`, `   "${page.title}"`, ...issues.map((issue) => `   - ${issue}`));
}

if (duplicateDescriptions.length) {
    lines.push('', 'Pages sharing one meta description:', ...duplicateDescriptions.map(([description, slugs]) => `  ${slugs.join(', ')}: "${description.slice(0, 60)}…"`));
}

console.log(lines.join('\n'));
