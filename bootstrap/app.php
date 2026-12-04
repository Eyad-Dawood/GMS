<?php

use App\Enums\Http\HttpStatus;
use App\Exceptions\BusinessException;
use App\Http\Middleware\CheckUserRole;
use App\Http\Middleware\EnsureSubscriptionAllowsOperation;
use App\Http\Middleware\IdentifyTenant;
use App\Http\Middleware\RequestTracingMiddleware;
use App\Http\Middleware\SetAppLocale;
use App\Models\User;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use PHPOpenSourceSaver\JWTAuth\Exceptions\JWTException;
use PHPOpenSourceSaver\JWTAuth\Exceptions\TokenExpiredException;
use PHPOpenSourceSaver\JWTAuth\Exceptions\TokenInvalidException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => CheckUserRole::class,
            'tenant' => IdentifyTenant::class,
            'subscription' => EnsureSubscriptionAllowsOperation::class,
        ]);
        $middleware->redirectUsersTo(function (Request $request): string {
            $user = $request->user('web');
            $routeName = $user instanceof User ? $user->role->defaultWebRouteName() : null;

            if ($routeName === null) {
                throw new BusinessException(__('auth.unauthorized_access'), HttpStatus::FORBIDDEN);
            }

            return route($routeName);
        });
        $middleware->throttleApi('api');
        $middleware->api(prepend: [
            RequestTracingMiddleware::class,
            SetAppLocale::class,
        ]);
    })->withExceptions(function (Exceptions $exceptions): void {
        $shouldRenderJson = static fn (Request $request): bool => $request->is('api/*') || $request->expectsJson();
        $renderJsonError = static fn (string $message, int $status, array $headers = []) => response()->json([
            'message' => $message,
            'errors' => (object) [],
        ], $status, $headers);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request, Throwable $e): bool => $shouldRenderJson($request)
        );

        $exceptions->render(function (BusinessException $e, Request $request) use ($shouldRenderJson, $renderJsonError) {
            if ($shouldRenderJson($request)) {
                return $renderJsonError($e->getMessage(), $e->getStatusCode(), $e->getHeaders());
            }
        });

        $exceptions->render(function (TokenExpiredException $e, Request $request) use ($shouldRenderJson, $renderJsonError) {
            if ($shouldRenderJson($request)) {
                return $renderJsonError(__('auth.token_expired'), HttpStatus::UNAUTHORIZED->value);
            }
        });

        $exceptions->render(function (TokenInvalidException $e, Request $request) use ($shouldRenderJson, $renderJsonError) {
            if ($shouldRenderJson($request)) {
                return $renderJsonError(__('auth.token_invalid'), HttpStatus::UNAUTHORIZED->value);
            }
        });

        $exceptions->render(function (JWTException $e, Request $request) use ($shouldRenderJson, $renderJsonError) {
            if ($shouldRenderJson($request)) {
                return $renderJsonError(__('auth.token_error'), HttpStatus::UNAUTHORIZED->value);
            }
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) use ($shouldRenderJson, $renderJsonError) {
            if ($shouldRenderJson($request)) {
                return $renderJsonError(__('auth.unauthenticated'), HttpStatus::UNAUTHORIZED->value);
            }
        });

        $exceptions->render(function (ThrottleRequestsException $e, Request $request) use ($shouldRenderJson, $renderJsonError) {
            if ($shouldRenderJson($request)) {
                return $renderJsonError(__('http-statuses.429'), HttpStatus::TOO_MANY_REQUESTS->value, $e->getHeaders());
            }
        });

    })->create();
