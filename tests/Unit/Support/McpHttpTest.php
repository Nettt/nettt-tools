<?php

declare(strict_types=1);

use Illuminate\Http\Client\Events\RequestSending;
use Illuminate\Http\Client\Events\ResponseReceived;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Nettt\NetttTools\NetttToolsServiceProvider;
use Nettt\NetttTools\Support\McpHttp;

it('keeps tokens away from tools that record the requests of the project', function () {
    $factory = new Factory;
    $factory->fake(['*' => Factory::response(['access_token' => 'secret'])]);
    Event::fake([RequestSending::class, ResponseReceived::class]);

    (new McpHttp($factory))->request(5)->withToken('secret')->get('/api/v1/me');

    Event::assertNotDispatched(RequestSending::class);
    Event::assertNotDispatched(ResponseReceived::class);
});

it('is not affected by the http options of the project', function () {
    Http::globalOptions(['verify' => false, 'proxy' => 'http://project.test']);
    (new NetttToolsServiceProvider(app()))->register();

    $options = app(McpHttp::class)->request(5)->getOptions();

    expect($options)->not->toHaveKeys(['verify', 'proxy'])
        ->and($options['allow_redirects'])->toBeFalse();
});

it('always calls the same address', function () {
    Http::fake();

    app(McpHttp::class)->request(5)->get('/api/v1/me');

    Http::assertSent(fn (Request $request) => $request->url() === 'https://mcp.n3ttt.nl/api/v1/me');
});
