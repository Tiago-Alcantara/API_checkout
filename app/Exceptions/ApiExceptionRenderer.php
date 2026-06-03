<?php

namespace App\Exceptions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * Renders every exception thrown on an API request as a consistent JSON
 * envelope: { "message": ..., "errors"?: {...} }.
 */
class ApiExceptionRenderer
{
    public static function register(Exceptions $exceptions): void
    {
        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null; // Let the default handler deal with non-API requests.
            }

            return self::toJson($e);
        });
    }

    protected static function toJson(Throwable $e): JsonResponse
    {
        return match (true) {
            $e instanceof ValidationException => new JsonResponse([
                'message' => $e->getMessage(),
                'errors' => $e->errors(),
            ], 422),

            $e instanceof ModelNotFoundException,
            $e instanceof NotFoundHttpException => new JsonResponse([
                'message' => 'Recurso não encontrado.',
            ], 404),

            $e instanceof AuthorizationException => new JsonResponse([
                'message' => 'Ação não autorizada.',
            ], 403),

            $e instanceof HttpExceptionInterface => new JsonResponse([
                'message' => $e->getMessage() ?: 'Erro na requisição.',
            ], $e->getStatusCode()),

            default => new JsonResponse([
                'message' => config('app.debug')
                    ? $e->getMessage()
                    : 'Erro interno do servidor.',
            ], 500),
        };
    }
}
