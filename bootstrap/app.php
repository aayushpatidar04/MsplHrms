<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RequestContext;
use App\Support\BusinessRuleException;
use App\Support\Correlation;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php', api: __DIR__.'/../routes/api.php', commands: __DIR__.'/../routes/console.php', channels: __DIR__.'/../routes/channels.php', health: '/up')
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(RequestContext::class);
        $middleware->web(append: [HandleInertiaRequests::class]);
        $middleware->redirectUsersTo('/');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*') || $request->expectsJson());
        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('api/*') || $e instanceof BusinessRuleException) {
                return null;
            }
            [$status, $code, $message] = match (true) {
                $e instanceof ValidationException => [422, 'VALIDATION', $e->getMessage()],
                $e instanceof AuthenticationException => [401, 'UNAUTHENTICATED', 'Please sign in again.'],
                $e instanceof ThrottleRequestsException => [429, 'RATE_LIMITED', 'Too many requests.'],
                $e instanceof ModelNotFoundException, $e->getPrevious() instanceof ModelNotFoundException => [404, 'NOT_FOUND', 'Not found, or outside your access.'],
                $e instanceof HttpExceptionInterface => [$e->getStatusCode(), 'HTTP_'.$e->getStatusCode(), $e->getMessage() ?: (Response::$statusTexts[$e->getStatusCode()] ?? 'Error')],
                default => [500, 'SERVER_ERROR', 'Something went wrong. Quote the request id to support.'],
            };

            return response()->json(['success' => false, 'error' => array_filter(['code' => $code, 'message' => $message, 'fields' => $e instanceof ValidationException ? $e->errors() : null]), 'request_id' => Correlation::id()], $status, $e instanceof HttpExceptionInterface ? $e->getHeaders() : []);
        });
        $exceptions->respond(function (Response $response, Throwable $e, Request $request) {
            if (in_array($response->getStatusCode(), [403, 404, 419, 422, 500, 503], true) && ! $request->expectsJson() && ! $request->is('api/*') && ! config('app.debug')) {
                if ($response->getStatusCode() === 419) {
                    return back()->with('error', 'The page expired. Please try again.');
                }

                return Inertia::render('Error', ['status' => $response->getStatusCode(), 'message' => $response->getStatusCode() < 500 && $e instanceof HttpExceptionInterface ? $e->getMessage() : null, 'requestId' => Correlation::id()])->toResponse($request)->setStatusCode($response->getStatusCode());
            }

            return $response;
        });
    })->create();
