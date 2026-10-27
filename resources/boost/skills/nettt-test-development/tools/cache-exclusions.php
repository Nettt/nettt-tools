<?php

/**
 * Audits the static cache exclusions of a Statamic site against the pages that carry a form.
 *
 * A page with a form must be in the "Uitsluiten uit cache" global (settings.exclude_from_cache) or
 * in static_caching.exclude.urls, unless the form is rendered inside {{ nocache }}; the browser check
 * (full-cache-check.mjs) proves the latter. The audit also lists stale references (deleted entries)
 * and excluded pages that no longer have a form.
 *
 * Usage, from the project root:
 *   php .claude/skills/nettt-test-development/tools/cache-exclusions.php [--out=exclusions.json]
 *
 * Exits with 1 when a page with a form is not excluded or a reference is stale.
 */

use Illuminate\Contracts\Console\Kernel;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\Form;
use Statamic\Facades\GlobalSet;

require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$options = getopt('', ['out::', 'global::', 'field::']);
$globalHandle = $options['global'] ?? 'settings';
$fieldHandle = $options['field'] ?? 'exclude_from_cache';

$formHandles = Form::all()->map->handle()->all();

function containsForm(mixed $value, array $formHandles): bool
{
    if (! is_array($value)) {
        return false;
    }

    if (($value['type'] ?? null) === 'form' || ($value['attrs']['values']['type'] ?? null) === 'form') {
        return true;
    }

    foreach ($value as $key => $item) {
        $isFormReference = is_string($key) && str_contains($key, 'form')
            && (is_string($item) || is_array($item))
            && array_intersect((array) $item, $formHandles) !== [];

        if ($isFormReference || containsForm($item, $formHandles)) {
            return true;
        }
    }

    return false;
}

function matchesPattern(string $path, string $pattern): bool
{
    $isLeadingWildcard = str_starts_with($pattern, '*');
    $isTrailingWildcard = str_ends_with($pattern, '*');
    $core = trim($pattern, '*');

    return match (true) {
        $isLeadingWildcard && $isTrailingWildcard => str_contains($path, $core),
        $isLeadingWildcard => str_ends_with($path, $core),
        $isTrailingWildcard => str_starts_with($path, $core),
        default => $path === $pattern,
    };
}

$excludedIds = GlobalSet::findByHandle($globalHandle)?->inDefaultSite()?->get($fieldHandle);
$hasExclusionField = $excludedIds !== null;
$excludedIds = (array) ($excludedIds ?? []);
$excludedUrls = config('statamic.static_caching.exclude.urls', []);

$staleIds = array_values(array_filter($excludedIds, fn (string $id) => Entry::find($id) === null));

$pages = [];

foreach (Collection::all() as $collection) {
    if (! $collection->route(null) && ! $collection->routes()->filter()->count()) {
        continue;
    }

    foreach ($collection->queryEntries()->where('published', true)->get() as $entry) {
        $url = $entry->url();

        if (! $url) {
            continue;
        }

        $path = '/'.ltrim(parse_url($url, PHP_URL_PATH) ?? '', '/');
        $byGlobal = in_array($entry->id(), $excludedIds, true);
        $byConfig = collect($excludedUrls)->contains(fn (string $pattern) => matchesPattern($path, $pattern));

        $pages[] = [
            'id' => $entry->id(),
            'collection' => $collection->handle(),
            'title' => $entry->get('title'),
            'path' => $path,
            'hasForm' => containsForm($entry->data()->all(), $formHandles),
            'excluded' => $byGlobal || $byConfig,
            'excludedBy' => $byGlobal ? 'global' : ($byConfig ? 'config' : null),
        ];
    }
}

$report = [
    'strategy' => config('statamic.static_caching.strategy'),
    'excluderClass' => config('statamic.static_caching.exclude.class'),
    'exclusionField' => $hasExclusionField ? "{$globalHandle}.{$fieldHandle}" : null,
    'excludedUrls' => $excludedUrls,
    'staleIds' => $staleIds,
    'formsNotExcluded' => array_values(array_filter($pages, fn (array $page) => $page['hasForm'] && ! $page['excluded'])),
    'excludedWithoutForm' => array_values(array_filter($pages, fn (array $page) => $page['excludedBy'] === 'global' && ! $page['hasForm'])),
    'pages' => $pages,
];

$json = json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

if (isset($options['out'])) {
    file_put_contents($options['out'], $json);
}

echo 'Exclusion field: '.($report['exclusionField'] ?? 'missing')."\n";
echo 'Pages with a form: '.count(array_filter($pages, fn (array $page) => $page['hasForm']))."\n";

foreach ($report['formsNotExcluded'] as $page) {
    echo "FORM NOT EXCLUDED  {$page['path']}  ({$page['title']}, {$page['id']})\n";
}

foreach ($staleIds as $id) {
    echo "STALE REFERENCE    {$id}\n";
}

foreach ($report['excludedWithoutForm'] as $page) {
    echo "EXCLUDED, NO FORM  {$page['path']}  ({$page['title']})\n";
}

exit($report['formsNotExcluded'] || $staleIds ? 1 : 0);
