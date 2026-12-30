<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Support;

use Illuminate\Http\Request;
use Illuminate\Routing\Events\RouteMatched;
use Nettt\NetttTools\Http\Middleware\IgnorePartialValidationHeader;
use Nettt\NetttTools\Http\Middleware\RejectPhpUploads;

final class RequestGuards
{
    public static function attach(RouteMatched $event): void
    {
        $guards = self::guardsFor($event->request);

        if ($guards === []) {
            return;
        }

        $middleware = $event->route->gatherMiddleware();

        $event->route->computedMiddleware = [...$middleware, ...array_diff($guards, $middleware)];
    }

    /** @return array<int, class-string> */
    private static function guardsFor(Request $request): array
    {
        $guards = [];

        if ($request->headers->has(IgnorePartialValidationHeader::HEADER)) {
            $guards[] = IgnorePartialValidationHeader::class;
        }

        if ($request->files->count() > 0) {
            $guards[] = RejectPhpUploads::class;
        }

        return $guards;
    }
}
