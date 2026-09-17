<?php

declare(strict_types=1);

use Nettt\NetttTools\Support\EnvFile;

it('replaces an existing key', function () {
    $contents = "APP_NAME=Nettt\nAPP_URL=https://nettt.n3ttt.nl\nMAIL_URL=https://nettt.n3ttt.nl\n";

    expect(EnvFile::set($contents, 'APP_URL', 'https://www.nettt.nl'))
        ->toBe("APP_NAME=Nettt\nAPP_URL=https://www.nettt.nl\nMAIL_URL=https://nettt.n3ttt.nl\n");
});

it('appends a missing key', function () {
    expect(EnvFile::set("APP_NAME=Nettt\n", 'REMOTE_SITE_FOLDER', 'www.nettt.nl'))
        ->toBe("APP_NAME=Nettt\nREMOTE_SITE_FOLDER=www.nettt.nl\n");
});

it('does not treat values with regex or backreference characters specially', function () {
    expect(EnvFile::set("APP_KEY=old\n", 'APP_KEY', 'base64:a$1\\0b'))
        ->toBe("APP_KEY=base64:a$1\\0b\n");
});

it('only matches the exact key', function () {
    expect(EnvFile::has("MY_APP_URL=x\n", 'APP_URL'))->toBeFalse()
        ->and(EnvFile::has("APP_URL=x\n", 'APP_URL'))->toBeTrue();
});
