<?php

/**
 * Laravel 12 Bootstrap Template
 *
 * This is a template for the new bootstrap/app.php structure.
 * Adjust based on specific project requirements.
 */

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // ============================================
        // CUSTOM MIDDLEWARE ALIASES
        // Move from old app/Http/Kernel.php
        // ============================================
        $middleware->alias([
            // Example:
            // 'custom-middleware' => \App\Http\Middleware\CustomMiddleware::class,
        ]);

        // ============================================
        // WEB MIDDLEWARE GROUP MODIFICATIONS
        // ============================================
        // $middleware->web(append: [
        //     \App\Http\Middleware\CustomWebMiddleware::class,
        // ]);

        // ============================================
        // API MIDDLEWARE GROUP MODIFICATIONS
        // ============================================
        // $middleware->api(prepend: [
        //     \App\Http\Middleware\CustomApiMiddleware::class,
        // ]);

        // ============================================
        // TRUST PROXIES CONFIGURATION
        // Was in TrustProxies.php middleware
        // ============================================
        $middleware->trustProxies(at: '*');

        // ============================================
        // CSRF EXCEPTIONS
        // Was in VerifyCsrfToken.php middleware
        // ============================================
        // $middleware->validateCsrfTokens(except: [
        //     'stripe/*',
        //     'webhook/*',
        // ]);

        // ============================================
        // PREVENT REQUESTS DURING MAINTENANCE
        // Was in PreventRequestsDuringMaintenance.php
        // ============================================
        // $middleware->preventRequestsDuringMaintenance(except: [
        //     'api/health',
        // ]);

        // ============================================
        // ENCRYPT COOKIES EXCEPTIONS
        // Was in EncryptCookies.php middleware
        // ============================================
        // $middleware->encryptCookies(except: [
        //     'cookie_name',
        // ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // ============================================
        // EXCEPTION HANDLING
        // Move from old app/Exceptions/Handler.php
        // ============================================

        // Don't report certain exceptions
        // $exceptions->dontReport([
        //     \App\Exceptions\CustomException::class,
        // ]);

        // Don't flash certain input on validation errors
        $exceptions->dontFlash([
            'current_password',
            'password',
            'password_confirmation',
        ]);

        // Custom exception rendering
        // $exceptions->render(function (NotFoundHttpException $e, Request $request) {
        //     if ($request->is('api/*')) {
        //         return response()->json(['message' => 'Not found'], 404);
        //     }
        // });

        // Sentry or other error tracking
        // $exceptions->reportable(function (Throwable $e) {
        //     \Sentry\captureException($e);
        // });
    })
    ->create();
