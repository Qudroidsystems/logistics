<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Auth;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',  
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'role' => \Spatie\Permission\Middleware\RoleMiddleware::class,
            'permission' => \Spatie\Permission\Middleware\PermissionMiddleware::class,
            'role_or_permission' => \Spatie\Permission\Middleware\RoleOrPermissionMiddleware::class,
            'force.password' => \App\Http\Middleware\ForcePasswordChange::class,
            'remote.portal' => \App\Http\Middleware\VerifyRemotePortal::class,
            'maintenance.mode' => \App\Http\Middleware\MaintenanceMode::class,
            'api.client' => \App\Http\Middleware\AuthenticateApiClient::class,
            'marketplace' => \App\Http\Middleware\MarketplaceOnly::class,
        ]);

        // Temporary passwords (staff-created accounts) must be changed first.
        $middleware->web(append: [\App\Http\Middleware\MaintenanceMode::class, \App\Http\Middleware\FeatureRouteGuard::class, \App\Http\Middleware\ForcePasswordChange::class, \App\Http\Middleware\LogActivity::class]);

        // Who is acting, for the data-change audit trail; then two-step sign-in where it is required.
        $middleware->web(append: [\App\Http\Middleware\AuditContext::class, \App\Http\Middleware\RequireTwoFactor::class]);

        // Forms sent in the background (public/js/async-forms.js): their redirect comes back as JSON. Outermost, so it
        // also sees sign-in and password-change redirects, and keeps the session cookie.
        $middleware->web(prepend: [\App\Http\Middleware\AsyncForms::class]);

        // Browser security headers on every web page (HSTS, no framing by other sites, no MIME sniffing).
        $middleware->web(append: [\App\Http\Middleware\SecurityHeaders::class]);
        $middleware->api(append: [\App\Http\Middleware\AuditContext::class]);

        $middleware->validateCsrfTokens(except: [
            'webhook/*',
            'payment/callback',
        ]);

        // ============================================
        // REPLACE THE DEFAULT CSRF MIDDLEWARE WITH CUSTOM ONE
        // ============================================
        // Laravel 11+ puts ValidateCsrfToken (not VerifyCsrfToken) in the web
        // group, so that is the class that has to be swapped out.
        $middleware->replace(
            \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
            \App\Http\Middleware\CustomVerifyCsrfToken::class
        );
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Built-in error tracking: grouped and counted on Ops > System, staff told about new ones.
        $exceptions->report(function (\Throwable $e) {
            app(\App\Modules\System\ErrorReports::class)->record($e);
        });

        // Fallback for an expired session / CSRF token anywhere else.
        // Laravel turns TokenMismatchException into an HttpException(419)
        // before render callbacks run, so match the 419 status here.
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e, $request) {
            if ($e->getStatusCode() !== 419) {
                return null; // let Laravel handle every other HTTP error
            }
            $intendedUrl = $request->fullUrl();

            if ($request->expectsJson()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Session expired. Please login again.',
                    'redirect' => route('login', [], false)
                ], 419);
            }

            if (Auth::check()) {
                Auth::logout();
            }

            $request->session()->flush();
            $request->session()->regenerate();

            return redirect()->route('login')
                ->with('session_expired', true)
                ->with('error', 'Your session has expired. Please login again.')
                ->with('intended', $intendedUrl);
        });
    })->create();