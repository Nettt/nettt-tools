<?php

declare(strict_types=1);

use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

$tools = dirname(__DIR__, 3).'/resources/boost/skills/nettt-test-development/tools';
$node = (new ExecutableFinder)->find('node');

/**
 * @return array<int, array{severity: string, rule: string, file: string, line: int}>
 */
function securityStaticFindings(string $node, string $tools): array
{
    $fixture = dirname(__DIR__, 2).'/Fixtures/security';
    $output = tempnam(sys_get_temp_dir(), 'nettt-security-').'.json';

    // The Blade example ships as a stub, because a .blade.php fixture would be picked up as a view.
    copy($fixture.'/resources/views/profile.blade.php.stub', $fixture.'/resources/views/profile.blade.php');

    try {
        $process = new Process([$node, $tools.'/security-static.mjs', '--root='.$fixture, '--out='.$output]);
        $process->mustRun();

        return json_decode(file_get_contents($output), true)['findings'];
    } finally {
        @unlink($fixture.'/resources/views/profile.blade.php');
        @unlink($output);
    }
}

it('judges every output context in the security probe self-test', function () use ($tools, $node) {
    $process = new Process([$node, $tools.'/security-probe.mjs', '--self-test']);
    $process->run();

    expect($process->getExitCode())->toBe(0, $process->getOutput().$process->getErrorOutput())
        ->and($process->getOutput())->toContain('cases passed')->not->toContain('FAIL');
})->skip($node === null, 'node is not installed');

it('refuses to probe a host that is not a local .test site', function () use ($tools, $node) {
    $process = new Process([$node, $tools.'/security-probe.mjs', '--base=https://www.example.com', '--out='.sys_get_temp_dir()]);
    $process->run();

    expect($process->getExitCode())->toBe(1)
        ->and($process->getErrorOutput())->toContain('only runs against a local .test site');
})->skip($node === null, 'node is not installed');

it('finds the unsafe patterns in templates and code with the static security pass', function () use ($tools, $node) {
    $found = collect(securityStaticFindings($node, $tools))
        ->map(fn (array $finding): string => $finding['severity'].' '.$finding['rule'].' '.basename($finding['file']).':'.$finding['line'])
        ->all();

    expect($found)->toContain(
        'high request-in-javascript search.antlers.html:1',
        'review value-echo search.antlers.html:3',
        'review value-echo search.antlers.html:5',
        'high request-unencoded search.antlers.html:9',
        'review variable-in-javascript search.antlers.html:10',
        'review raw-output search.antlers.html:11',
        'high request-in-javascript search.antlers.html:13',
        'high html-sink search.antlers.html:15',
        'high request-in-javascript profile.blade.php:1',
        'high request-unencoded profile.blade.php:2',
        'review raw-output profile.blade.php:3',
        'high raw-sql OrderController.php:12',
        'review column-from-request OrderController.php:14',
        'high mass-assignment OrderController.php:17',
        'review upload-client-name OrderController.php:18',
        'high open-redirect OrderController.php:20',
        'review state-changing-get web.php:5',
    );
})->skip($node === null, 'node is not installed');

it('leaves encoded and harmless output alone in the static security pass', function () use ($tools, $node) {
    $lines = collect(securityStaticFindings($node, $tools))
        ->map(fn (array $finding): string => basename($finding['file']).':'.$finding['line'])
        ->all();

    expect($lines)->not->toContain(
        'search.antlers.html:2',  // get: is HTML-encoded by Statamic, safe in a quoted attribute
        'search.antlers.html:4',  // | sanitize
        'search.antlers.html:6',  // option values from the CMS
        'search.antlers.html:8',  // plain text variable: only a request can prove it, that is the probe's job
        'search.antlers.html:14', // | to_json
        'profile.blade.php:4',    // Blade encodes for HTML
        'profile.blade.php:5',    // @js()
        'OrderController.php:13', // bindings
        'web.php:6',
    );
})->skip($node === null, 'node is not installed');

it('ships the security section in the Boost guideline without Blade syntax that would be rendered', function () {
    $guideline = file_get_contents(dirname(__DIR__, 3).'/resources/boost/guidelines/core.blade.php');
    $section = substr($guideline, (int) strpos($guideline, '# Security for every new feature'));

    expect($guideline)->toContain('# Security for every new feature')
        ->and($section)->not->toContain('{{')
        ->not->toContain('{!!')
        ->not->toMatch('/(?<![\w`])@[a-z]+\(/');
});

it('gives the development test skill a security step with its own verdict', function () {
    $skill = dirname(__DIR__, 3).'/resources/boost/skills/nettt-test-development';

    expect(file_get_contents($skill.'/SKILL.md'))->toContain('## Step 9: Security', 'security-probe.mjs', 'security-static.mjs')
        ->and(file_get_contents($skill.'/references/report-template.md'))->toContain('| Beveiliging | GO / NO-GO |')
        ->and(file_get_contents($skill.'/references/checklist.md'))->toContain('## 8. Security')
        ->and(file_exists($skill.'/references/security.md'))->toBeTrue();
});
