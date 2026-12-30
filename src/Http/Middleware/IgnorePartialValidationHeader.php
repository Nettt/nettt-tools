<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class IgnorePartialValidationHeader
{
    public const HEADER = 'Precognition-Validate-Only';

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isPrecognitive()) {
            $request->headers->remove(self::HEADER);
        }

        return $next($request);
    }
}
