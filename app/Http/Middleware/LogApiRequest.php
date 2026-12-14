<?php

namespace App\Http\Middleware;

use App\Models\ApiRequestLog;
use App\Models\ApiToken;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Jurnalul cererilor API (docs/PLAN.md §4). Înregistrează și cererile care se termină cu excepție
 * (validare, autorizare, 404), pe care le mapăm la codul HTTP pe care îl va primi clientul.
 */
class LogApiRequest
{
    public function handle(Request $request, Closure $next): Response
    {
        $started = hrtime(true);

        try {
            $response = $next($request);
        } catch (Throwable $exception) {
            $this->record($request, $this->statusFor($exception), $started);

            throw $exception;
        }

        $this->record($request, $response->getStatusCode(), $started);

        return $response;
    }

    private function record(Request $request, int $status, int $started): void
    {
        $token = $request->user()?->currentAccessToken();
        $apiToken = $token instanceof ApiToken ? $token : null;

        ApiRequestLog::query()->create([
            'company_id' => $apiToken?->company_id,
            'personal_access_token_id' => $apiToken?->getKey(),
            'method' => $request->method(),
            'path' => '/'.ltrim($request->path(), '/'),
            'status' => $status,
            'ip' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 255),
            'duration_ms' => (int) round((hrtime(true) - $started) / 1_000_000),
            'created_at' => now(),
        ]);
    }

    private function statusFor(Throwable $exception): int
    {
        return match (true) {
            $exception instanceof HttpExceptionInterface => $exception->getStatusCode(),
            $exception instanceof ValidationException => 422,
            $exception instanceof AuthenticationException => 401,
            $exception instanceof AuthorizationException => 403,
            $exception instanceof ModelNotFoundException => 404,
            default => 500,
        };
    }
}
