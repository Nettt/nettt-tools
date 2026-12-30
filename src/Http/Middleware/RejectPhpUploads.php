<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Nettt\NetttTools\Support\PhpUploadScanner;
use Statamic\Sites\Sites;
use Symfony\Component\HttpFoundation\Response;

final class RejectPhpUploads
{
    private const MESSAGE_KEY = 'nettt-tools::uploads.php_extension';

    private const STATAMIC_FORM_ROUTE = 'statamic.forms.submit';

    public function handle(Request $request, Closure $next): Response
    {
        if (config('nettt-tools.uploads.block_php_extensions', true) === false) {
            return $next($request);
        }

        $keys = PhpUploadScanner::refusedKeys($request);

        if ($keys === []) {
            return $next($request);
        }

        if ($request->routeIs(self::STATAMIC_FORM_ROUTE)) {
            throw $this->statamicFormException($request, $keys);
        }

        throw $this->exception($keys, app()->getLocale());
    }

    /** @param array<int, string> $keys */
    private function exception(array $keys, string $locale): ValidationException
    {
        return ValidationException::withMessages(array_fill_keys($keys, [$this->message($locale)]));
    }

    /** @param array<int, string> $keys */
    private function statamicFormException(Request $request, array $keys): ValidationException
    {
        $fields = array_map(fn (string $key): string => preg_replace('/(\.\d+)+$/', '', $key), $keys);

        $exception = $this->exception($fields, $this->statamicFormLocale());

        if ($request->ajax()) {
            $exception->response = response()->json([
                'message' => $exception->getMessage(),
                'errors' => collect($exception->errors())->flatten()->all(),
                'error' => collect($exception->errors())->map(fn (array $messages): string => $messages[0])->all(),
            ], $exception->status);

            return $exception;
        }

        $form = $request->route('form');

        return $exception
            ->errorBag('form.'.(is_object($form) ? $form->handle() : $form))
            ->redirectTo($this->statamicErrorRedirect($request));
    }

    private function statamicErrorRedirect(Request $request): string
    {
        $redirect = $request->input('_error_redirect');

        if (is_string($redirect) && preg_match('#^/(?![/\\\\])#', $redirect) === 1) {
            return $redirect;
        }

        return url()->previous();
    }

    private function statamicFormLocale(): string
    {
        $site = app()->bound(Sites::class) ? app(Sites::class)->findByUrl(url()->previous()) : null;

        return $site?->lang() ?? app()->getLocale();
    }

    private function message(string $locale): string
    {
        $language = Str::before(str_replace('-', '_', $locale), '_');

        foreach ([$locale, $language] as $candidate) {
            if (Lang::hasForLocale(self::MESSAGE_KEY, $candidate)) {
                return Lang::get(self::MESSAGE_KEY, [], $candidate);
            }
        }

        return Lang::get(self::MESSAGE_KEY, [], 'en');
    }
}
