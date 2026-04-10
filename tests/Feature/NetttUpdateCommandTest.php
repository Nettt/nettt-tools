<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;

it('registers the nettt:update command', function () {
    $commands = Artisan::all();

    expect($commands)->toHaveKey('nettt:update');
});

it('has descriptive description', function () {
    $command = Artisan::all()['nettt:update'];

    expect($command->getDescription())->toContain('post-update');
});

it('succeeds without boost or statamic mcp installed', function () {
    $this->artisan('nettt:update')
        ->assertSuccessful();
});
