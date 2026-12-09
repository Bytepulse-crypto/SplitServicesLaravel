<?php

namespace App\Exceptions;

use App\Support\ApiResponse;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * @var array<class-string<\Throwable>, \Psr\Log\LogLevel::*>
     */
    protected $levels = [
        //
    ];

    /**
     * @var array<int, class-string<\Throwable>>
     */
    protected $dontReport = [
        ApiException::class,
    ];

    /**
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    public function register(): void
    {
        $this->reportable(function (Throwable $e) {
            //
        });
    }

    public function render($request, Throwable $e)
    {
        if ($request->is('api/*') && ! $e instanceof HttpResponseException) {
            return $this->renderApi($request, $e);
        }

        return parent::render($request, $e);
    }

    private function renderApi($request, Throwable $e): JsonResponse
    {
        if ($e instanceof ApiException) {
            return ApiResponse::fail($e->getMessage(), $e->status, $e->errors);
        }

        if ($e instanceof ValidationException) {
            $message = collect($e->errors())->flatten()->first() ?: 'The given data was invalid.';

            return ApiResponse::fail((string) $message, 400);
        }

        if ($e instanceof AuthenticationException) {
            return ApiResponse::fail('Authentication required', 401);
        }

        if ($e instanceof NotFoundHttpException || $e instanceof MethodNotAllowedHttpException || $e instanceof ModelNotFoundException) {
            return ApiResponse::fail(
                'Route not found: '.$request->method().' '.$request->getPathInfo(),
                404
            );
        }

        $status = $e instanceof HttpExceptionInterface ? $e->getStatusCode() : 500;
        if ($status < 400 || $status > 599) {
            $status = 500;
        }

        $debug = (bool) config('app.debug');
        if ($status === 500) {
            $message = $debug && $e->getMessage() !== '' ? $e->getMessage() : 'Internal server error';
        } else {
            $message = $e->getMessage() !== '' ? $e->getMessage() : 'Error';
        }

        if ($debug && $status === 500) {
            return response()->json([
                'success' => false,
                'message' => $message,
                'stack' => $e->getTraceAsString(),
            ], $status, [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }

        return ApiResponse::fail($message, $status);
    }
}
