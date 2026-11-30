<?php

namespace App\Support;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class ApiExceptionRenderer
{
    /**
     * Ошибки сопоставляются по HTTP-статусу, а не по классу исключения: ещё до render-callback'ов
     * Handler::prepareException() заменяет AuthorizationException, ModelNotFoundException
     * и TokenMismatchException на HTTP-исключения.
     *
     * @var array<int, array{string, string}>
     */
    private const array ERRORS = [
        401 => ['unauthenticated', 'Authentication is required.'],
        403 => ['forbidden', 'This action is not allowed.'],
        404 => ['not_found', 'The requested resource was not found.'],
        405 => ['method_not_allowed', 'The HTTP method is not allowed.'],
        419 => ['csrf_token_mismatch', 'The CSRF token is invalid.'],
        429 => ['too_many_requests', 'Too many requests.'],
        500 => ['server_error', 'The server could not process the request.'],
    ];

    public function __construct(private readonly bool $debug) {}

    public function render(Throwable $exception): ?JsonResponse
    {
        return match (true) {
            // Уже несёт готовый ответ: Laravel разворачивает его после render-callback'ов.
            $exception instanceof HttpResponseException => null,
            $exception instanceof ValidationException => response()->json(['errors' => $exception->errors()], 422),
            $exception instanceof AuthenticationException => $this->error(401),
            $exception instanceof HttpExceptionInterface => $this->error(
                $exception->getStatusCode(),
                $exception->getHeaders(),
            ),
            default => $this->error(500, debug: $this->debug ? $this->debugDetails($exception) : null),
        };
    }

    /**
     * @param  array<string, mixed>  $headers
     * @param  array{exception: class-string, message: string, file: string, line: int}|null  $debug
     */
    private function error(int $status, array $headers = [], ?array $debug = null): JsonResponse
    {
        [$code, $message] = self::ERRORS[$status] ?? ['http_error', 'The request could not be completed.'];

        $body = ['code' => $code, 'message' => $message];

        if ($debug !== null) {
            $body['debug'] = $debug;
        }

        // В сообщении исключения может оказаться битый UTF-8, а ответ с ошибкой всё равно нужно собрать.
        return response()->json($body, $status, $headers, JSON_INVALID_UTF8_SUBSTITUTE);
    }

    /**
     * @return array{exception: class-string, message: string, file: string, line: int}
     */
    private function debugDetails(Throwable $exception): array
    {
        return [
            'exception' => $exception::class,
            'message' => $exception->getMessage(),
            'file' => $exception->getFile(),
            'line' => $exception->getLine(),
        ];
    }
}
