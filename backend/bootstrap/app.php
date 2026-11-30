<?php

use App\Exceptions\ApiException;
use App\Http\Middleware\EnsureAdminHasPermission;
use App\Http\Middleware\EnsureAdminIsActive;
use App\Http\Middleware\EnsureIdempotency;
use App\Http\Middleware\EnsureStudentIsVerified;
use App\Http\Middleware\ThrottleLogins;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\Routing\Exceptions\InvalidSignatureException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Illuminate\Http\Exceptions\ThrottleRequestsException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'admin.active' => EnsureAdminIsActive::class,
            'permission' => EnsureAdminHasPermission::class,
            'idempotent' => EnsureIdempotency::class,
            'login.throttle' => ThrottleLogins::class,
            'student.verified' => EnsureStudentIsVerified::class,
            'admin.mfa' => \App\Http\Middleware\EnsureAdminMfa::class,
        ]);

        // An API client is never redirected to a login page (there is none): 401 JSON instead.
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('api/*') ? null : '/');

        // Trusted proxies from config (read per request, works with config:cache).
        $middleware->replace(\Illuminate\Http\Middleware\TrustProxies::class, \App\Http\Middleware\TrustProxies::class);
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);

        // Role checks run BEFORE route-model binding: a role without the permission gets 403
        // whether or not the id exists (no existence oracle, security review L-4).
        $middleware->prependToPriorityList(
            before: \Illuminate\Routing\Middleware\SubstituteBindings::class,
            prepend: EnsureAdminHasPermission::class,
        );
        $middleware->prependToPriorityList(
            before: EnsureAdminHasPermission::class,
            prepend: \App\Http\Middleware\EnsureAdminMfa::class,
        );
        $middleware->prependToPriorityList(
            before: \App\Http\Middleware\EnsureAdminMfa::class,
            prepend: EnsureAdminIsActive::class,
        );
        $middleware->api(prepend: [
            \App\Http\Middleware\ForceJsonResponse::class,
            \App\Http\Middleware\EnforceHttps::class,
            \App\Http\Middleware\NormalizeEmail::class,
            \App\Http\Middleware\SetApiLocale::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*'),
        );

        // Business-rule refusals (wrong role, 409 state conflicts...) are normal answers,
        // not server faults: don't write them to the error log.
        $exceptions->dontReport([ApiException::class, \DomainException::class]);

        // Never keep card codes or passwords in flashed input.
        $exceptions->dontFlash(['password', 'current_password', 'new_password', 'code', 'activation_code', 'backup_code']);

        // Unified error body for the API: { "code": "...", "message": "...", "field": "..."? }

        $exceptions->render(fn (ApiException $e, Request $request) => $request->is('api/*')
            ? response()->json($e->toArray(), $e->status(), $e->headers)
            : null);

        $exceptions->render(function (\DomainException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            $status = $e->getCode();
            if ($status < 400 || $status > 499) {
                $status = 409;
            }

            $code = match ($status) {
                401 => 'unauthenticated',
                403 => 'forbidden',
                404 => 'not_found',
                409 => 'conflict',
                422 => 'unprocessable',
                default => 'domain_error',
            };

            // Services throw ApiException (specific code, Arabic message). A bare DomainException
            // left anywhere keeps its generic code; its text is developer English, so the client
            // gets the Arabic text of the generic code instead.
            return response()->json(['code' => $code, 'message' => trans("app.{$code}", [], 'ar')], $status);
        });

        // Keep Laravel's {message, errors} shape and add code + first failing field.
        $exceptions->render(fn (ValidationException $e, Request $request) => $request->is('api/*')
            ? response()->json([
                'code' => 'validation_failed',
                'message' => $e->getMessage(),
                'field' => array_key_first($e->errors()),
                'errors' => $e->errors(),
            ], $e->status)
            : null);

        $exceptions->render(fn (AuthenticationException $e, Request $request) => $request->is('api/*')
            ? response()->json(['code' => 'unauthenticated', 'message' => trans('app.unauthenticated', [], 'ar')], 401)
            : null);

        $exceptions->render(fn (AuthorizationException|AccessDeniedHttpException $e, Request $request) => $request->is('api/*')
            ? response()->json(['code' => 'forbidden', 'message' => trans('app.forbidden', [], 'ar')], 403)
            : null);

        $exceptions->render(fn (InvalidSignatureException $e, Request $request) => $request->is('api/*')
            ? response()->json(['code' => 'invalid_or_expired_link', 'message' => trans('app.invalid_or_expired_link', [], 'ar')], 403)
            : null);

        $exceptions->render(fn (NotFoundHttpException $e, Request $request) => $request->is('api/*')
            ? response()->json(['code' => 'not_found', 'message' => trans('app.not_found', [], 'ar')], 404)
            : null);

        // Rate limits (throttle:<name>): same shape as the login throttle.
        $exceptions->render(function (ThrottleRequestsException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }
            $retryAfter = (int) ($e->getHeaders()['Retry-After'] ?? 60);

            return response()->json([
                'code' => 'too_many_requests',
                'message' => trans('app.too_many_requests', ['seconds' => $retryAfter], 'ar'),
                'retry_after' => $retryAfter,
            ], 429, $e->getHeaders());
        });

        $exceptions->render(fn (MethodNotAllowedHttpException $e, Request $request) => $request->is('api/*')
            ? response()->json(['code' => 'method_not_allowed', 'message' => trans('app.method_not_allowed', [], 'ar')], 405, $e->getHeaders())
            : null);

        // Any other HTTP error, and every unexpected exception: a fixed body. Never a stack
        // trace, SQL, file path or env value, whatever the exception message says. With
        // APP_DEBUG=true (local only) Laravel's detailed page is kept for debugging.
        $exceptions->render(function (\Throwable $e, Request $request) {
            if (! $request->is('api/*') || config('app.debug')) {
                return null;
            }
            if ($e instanceof HttpExceptionInterface) {
                return response()->json(['code' => 'http_error', 'message' => trans('app.http_error', [], 'ar')], $e->getStatusCode(), $e->getHeaders());
            }

            return response()->json(['code' => 'server_error', 'message' => trans('app.server_error', [], 'ar')], 500);
        });
    })->create();
