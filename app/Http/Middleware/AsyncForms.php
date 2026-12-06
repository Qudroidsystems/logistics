<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Forms sent in the background by public/js/async-forms.js carry "X-Async-Form: 1". Their controllers stay as they
 * are (validate, act, redirect back with a message); this turns the redirect into {"redirect": url} so the page can
 * fetch just that page and update itself in place instead of reloading. The flash message waits in the session for
 * that fetch, exactly as it would for a normal redirect.
 *
 * Runs outside the session middleware, so session cookies set on the redirect are carried over.
 */
class AsyncForms
{
    public const HEADER = 'X-Async-Form';

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if (! $request->headers->has(self::HEADER) || ! $response instanceof RedirectResponse) {
            return $response;
        }

        $json = new JsonResponse(['redirect' => $response->getTargetUrl()]);
        foreach ($response->headers->getCookies() as $cookie) {
            $json->headers->setCookie($cookie);
        }
        $json->headers->set('Cache-Control', 'no-store');

        return $json;
    }
}
