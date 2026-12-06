<?php

namespace App\Http\Middleware;

use App\Support\Locale;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;

/**
 * Picks the language for this request: ?lang=fr (remembered in a cookie and on the account), then the cookie,
 * then the signed-in user's saved language, then the browser's Accept-Language, then the install default.
 */
class SetLocale
{
    public function handle(Request $request, Closure $next)
    {
        if (! Locale::multi()) {
            app()->setLocale(Locale::default());

            return $next($request);
        }
        $asked = Locale::normalise($request->query('lang'));
        $user = $request->user();
        $locale = $asked
            ?? Locale::normalise($request->cookie('lang'))
            ?? ($user ? Locale::normalise($user->locale ?? null) : null)
            ?? Locale::fromHeader($request->header('Accept-Language'))
            ?? Locale::default();
        app()->setLocale($locale);

        // App users: the first request with a supported phone language saves it for their texts and emails.
        if (! $asked && $request->is('api/*') && $request->bearerToken() && ($fromPhone = Locale::fromHeader($request->header('Accept-Language')))) {
            try {
                $apiUser = auth('sanctum')->user();
                if ($apiUser && empty($apiUser->locale)) {
                    Locale::remember($apiUser->id, $fromPhone);
                }
            } catch (\Throwable) {
            }
        }
        if ($asked && $user && ($user->locale ?? null) !== $asked) {
            try {
                Locale::remember($user->id, $asked);
            } catch (\Throwable) {
            }
        }
        $response = $next($request);
        if ($asked && ! $request->is('api/*') && method_exists($response, 'withCookie')) {
            $response->withCookie(Cookie::make('lang', $asked, 60 * 24 * 365));
        }

        return $response;
    }
}
